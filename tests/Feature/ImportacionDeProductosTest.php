<?php

namespace Tests\Feature;

use App\Exports\PlantillaDeProductos;
use App\Exports\ProductosExport;
use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\Importacion;
use App\Models\Moneda;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\StockMovimiento;
use App\Services\ImportacionDeProductos;
use App\Support\AvanceDeExportacion;
use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\Common\Creator\ReaderEntityFactory;
use OpenSpout\Writer\Common\Creator\WriterEntityFactory;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/** Importar productos desde Excel: vista previa, aplicar por partes, exportar y volver a subir. */
class ImportacionDeProductosTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testimportacion';
    const TENANT_DOMAIN = 'testimportacion.test';

    /** @var array */
    protected $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            $proveedor = Proveedor::create(['nombre' => 'Distribuidora del Sur']);
            Proveedor::create(['nombre' => 'Otro proveedor']);
            Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true, 'es_default' => true, 'activa' => true]);
            Moneda::create(['nombre' => 'Dólar', 'codigo' => 'USD', 'simbolo' => 'U$S', 'activa' => true]);

            $sabor = Etiqueta::create(['nombre' => 'Sabor', 'visible_usuarios' => true]);
            $marca = Etiqueta::create(['nombre' => 'Marca', 'visible_usuarios' => true]);
            $gaseosas = Categoria::resolverCamino('Bebidas > Gaseosas', true);
            $gaseosas->caracteristicas()->sync([$sabor->id => ['obligatoria' => true, 'orden' => 0]]);

            $existente = Producto::create(['proveedor_id' => $proveedor->id, 'descripcion' => 'Gaseosa Cola 1,5 L', 'id_proveedor' => 'COCA-15',
                'precio' => 1000, 'moneda_id' => Moneda::where('codigo', 'ARS')->value('id'), 'disponible' => true, 'stock' => 10]);
            $existente->categorias()->attach($gaseosas->id);
            $existente->etiquetas()->attach([$sabor->id => ['valor' => 'Cola'], $marca->id => ['valor' => 'Arcor']]);

            $this->ids = ['existente' => $existente->id, 'sabor' => $sabor->id, 'marca' => $marca->id, 'gaseosas' => $gaseosas->id];
        });
    }

    protected function tearDown(): void
    {
        // Las planillas que dejan los tests (las subidas y las exportadas).
        \Storage::disk('local')->deleteDirectory('importaciones/' . self::TENANT_ID);
        \Storage::disk('local')->deleteDirectory('pruebas');
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    /** Una planilla .xlsx con estas filas (la primera, los títulos). */
    private function planilla(array $filas): UploadedFile
    {
        $ruta = sys_get_temp_dir() . '/planilla-' . uniqid() . '.xlsx';
        $escritor = WriterEntityFactory::createXLSXWriter();
        $escritor->openToFile($ruta);
        foreach ($filas as $fila) {
            $escritor->addRow(WriterEntityFactory::createRowFromArray($fila));
        }
        $escritor->close();

        return new UploadedFile($ruta, 'productos.xlsx', null, null, true);
    }

    /** Las filas de cada hoja de un .xlsx. */
    private function leerHojas(string $ruta): array
    {
        $lector = ReaderEntityFactory::createReaderFromFile($ruta);
        $lector->open($ruta);
        $hojas = [];
        foreach ($lector->getSheetIterator() as $hoja) {
            $filas = [];
            foreach ($hoja->getRowIterator() as $fila) {
                $filas[] = $fila->toArray();
            }
            $hojas[] = $filas;
        }
        $lector->close();

        return $hojas;
    }

    private function servicio(): ImportacionDeProductos
    {
        return app(ImportacionDeProductos::class);
    }

    private function aplicarTodo(Importacion $importacion): Importacion
    {
        while (!$importacion->terminada()) {
            $importacion = $this->servicio()->aplicarLote($importacion, null);
        }
        return $importacion;
    }

    /** @test */
    public function la_vista_previa_dice_que_pasaria_sin_cambiar_nada()
    {
        $this->enTenant(function () {
            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Nombre', 'Proveedor', 'Categorías', 'Precio', 'Stock', 'Sabor *', 'Marca', 'Color'],
                ['COCA-15', '', '', '', '1.250,50', '12', '', '', ''],
                ['', 'Gaseosa Naranja 2 L', 'Distribuidora del Sur', 'Bebidas > Gaseosas', '900', '5', 'Naranja', 'Arcorr', ''],
                ['', 'Agua 2 L', 'Aguas Claras', 'Bebidas > Aguas', 'mil', '', '', '', ''],
                ['', 'Sin sabor', 'Distribuidora del Sur', 'Bebidas > Gaseosas', '10', '', '', '', ''],
                ['', '', '', '', '', '', '', '', ''],
            ]), null);

            $r = $importacion->resumen;
            $this->assertSame(4, $importacion->total);          // la fila en blanco no cuenta
            $this->assertSame(1, $r['actualizar']);
            $this->assertSame(1, $r['crear']);
            $this->assertSame(2, $r['con_error']);
            $mensajes = array_column($r['errores'], 'mensaje');
            $this->assertContains('Precio: «mil» no es un precio. Escribí sólo el número, por ejemplo 1.500,50.', $mensajes);
            $this->assertContains('Falta Sabor, obligatoria en Gaseosas.', $mensajes);
            $this->assertSame(['Aguas Claras'], $r['proveedores_nuevos']);
            $this->assertSame(['Bebidas › Aguas'], $r['categorias_nuevas']);
            $this->assertSame('Arcor', $r['parecidos'][0]['existente']);
            $this->assertStringContainsString('Color', implode(' ', $r['avisos']));

            // Nada cambió todavía.
            $this->assertSame(1, Producto::count());
            $this->assertSame(10, (int) Producto::find($this->ids['existente'])->stock);
        });
    }

    /** @test */
    public function aplicar_crea_actualiza_y_deja_lo_que_no_vino_como_estaba()
    {
        $this->enTenant(function () {
            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Nombre', 'Proveedor', 'Categorías', 'Precio', 'Moneda', 'Stock', 'Se muestra en la tienda', 'Sabor', 'Imagen 1'],
                ['coca-15', '', '', '', '1.250,50', '', '12', '', '', ''],
                ['NAR-2', 'Gaseosa Naranja 2 L', 'Distribuidora del Sur', 'Bebidas > Gaseosas, Ofertas', '900', 'USD', '5', 'No', 'Naranja', 'https://ejemplo.com/naranja.jpg'],
            ]), null);
            $importacion = $this->aplicarTodo($importacion);

            $this->assertSame(Importacion::TERMINADA, $importacion->estado);
            $this->assertSame(1, $importacion->creados);
            $this->assertSame(1, $importacion->actualizados);

            // Actualizado: precio y stock (como movimiento); el resto, intacto.
            $coca = Producto::find($this->ids['existente']);
            $this->assertSame('1250.50', $coca->precio);
            $this->assertSame(12, (int) $coca->stock);
            $this->assertSame('Gaseosa Cola 1,5 L', $coca->descripcion);
            $this->assertSame(['Bebidas > Gaseosas'], $coca->categorias->map->camino()->all());
            $this->assertSame('Arcor', $coca->etiquetas()->where('etiquetas.id', $this->ids['marca'])->first()->pivot->valor);
            $this->assertSame(1, StockMovimiento::where('producto_id', $coca->id)->where('tipo', StockMovimiento::TIPO_IMPORTACION)->count());

            // Creado: con todo lo que trajo, y la categoría nueva creada.
            $naranja = Producto::conCodigo('nar-2')->first();
            $this->assertSame('Gaseosa Naranja 2 L', $naranja->descripcion);
            $this->assertSame('USD', $naranja->moneda->codigo);
            $this->assertFalse($naranja->disponible);
            $this->assertSame(5, (int) $naranja->stock);
            $this->assertSame('https://ejemplo.com/naranja.jpg', $naranja->url_imagen);
            $this->assertEqualsCanonicalizing(['Bebidas > Gaseosas', 'Ofertas'], $naranja->categorias->map->camino()->all());
            $this->assertSame('Naranja', $naranja->etiquetas->first()->pivot->valor);
        });
    }

    /** @test */
    public function exportar_y_volver_a_subir_no_cambia_nada()
    {
        $this->enTenant(function () {
            $ruta = sys_get_temp_dir() . '/exportado-' . uniqid() . '.xlsx';
            (new ProductosExport(Producto::query()))->escribir($ruta);
            $archivo = new UploadedFile($ruta, 'exportado.xlsx', null, null, true);

            $importacion = $this->aplicarTodo($this->servicio()->preparar($archivo, null));

            $this->assertSame(0, $importacion->con_error, json_encode($importacion->resumen));
            $this->assertSame(0, $importacion->actualizados, json_encode($importacion->resumen));   // queda igual: no se toca
            $this->assertSame(1, $importacion->sinCambios());
            $this->assertSame(Importacion::TERMINADA, $importacion->estado);
            $this->assertSame(1, Producto::count());
            $coca = Producto::find($this->ids['existente']);
            $this->assertSame('1000.00', $coca->precio);
            $this->assertSame(10, (int) $coca->stock);
            $this->assertSame(0, StockMovimiento::where('producto_id', $coca->id)->where('tipo', StockMovimiento::TIPO_IMPORTACION)->count());
        });
    }

    /** @test */
    public function la_vista_previa_muestra_que_cambia_y_no_toca_lo_que_queda_igual()
    {
        $this->enTenant(function () {
            $otro = Producto::create(['proveedor_id' => Proveedor::value('id'), 'descripcion' => 'Agua 2 L', 'id_proveedor' => 'AGUA-2',
                'precio' => 500, 'moneda_id' => Moneda::where('codigo', 'ARS')->value('id'), 'disponible' => true, 'stock' => 3]);
            $actualizado = $otro->updated_at->subDay();
            Producto::whereKey($otro->id)->update(['updated_at' => $actualizado]);

            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Nombre', 'Categorías', 'Precio', 'Stock', 'Se muestra en la tienda', 'Marca'],
                ['COCA-15', 'Gaseosa Cola 1,5 L', 'Bebidas > Gaseosas', '1.250', '10', 'Sí', 'arcor'],
                ['AGUA-2', 'Agua 2 L', '', '500', '3', 'Sí', ''],
            ]), null);

            $r = $importacion->resumen;
            $this->assertSame(1, $r['actualizar']);
            $this->assertSame(1, $r['sin_cambios']);
            $this->assertSame(['Precio' => 1], $r['cambios']);      // "arcor" es la misma marca
            $this->assertSame(
                ['fila' => 2, 'producto' => 'Gaseosa Cola 1,5 L', 'campo' => 'Precio', 'antes' => '1.000,00', 'despues' => '1.250,00'],
                $r['ejemplos'][0]
            );

            $importacion = $this->aplicarTodo($importacion);
            $this->assertSame(1, $importacion->actualizados);
            $this->assertSame('1250.00', Producto::find($this->ids['existente'])->precio);
            $this->assertEquals($actualizado->timestamp, Producto::find($otro->id)->updated_at->timestamp);   // ni se guardó
        });
    }

    /** @test */
    public function el_precio_con_descuento_se_pone_y_se_saca_desde_la_planilla()
    {
        $this->enTenant(function () {
            // Una planilla vieja, sin la columna, no toca la oferta.
            Producto::whereKey($this->ids['existente'])->update(['precio_oferta' => 900]);
            $this->aplicarTodo($this->servicio()->preparar($this->planilla([
                ['Código', 'Precio'],
                ['COCA-15', '1.100'],
            ]), null));
            $this->assertSame('900.00', Producto::find($this->ids['existente'])->precio_oferta);

            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Precio con descuento'],
                ['COCA-15', '850'],
            ]), null);
            $this->assertSame(['Precio con descuento' => 1], $importacion->resumen['cambios']);
            $this->aplicarTodo($importacion);
            $this->assertSame('850.00', Producto::find($this->ids['existente'])->precio_oferta);

            // 0 la saca; un texto es un error de la fila.
            $this->aplicarTodo($this->servicio()->preparar($this->planilla([
                ['Código', 'Precio con descuento'],
                ['COCA-15', '0'],
            ]), null));
            $this->assertNull(Producto::find($this->ids['existente'])->precio_oferta);

            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Precio con descuento'],
                ['COCA-15', 'barato'],
            ]), null);
            $this->assertSame('Precio con descuento: «barato» no es un precio. Escribí sólo el número, por ejemplo 1.200, o 0 para sacar la oferta.',
                $importacion->resumen['errores'][0]['mensaje']);
            $this->assertNull(Producto::find($this->ids['existente'])->precio_oferta);
        });
    }

    /** @test */
    public function el_costo_y_el_margen_recalculan_el_precio_de_los_productos_por_margen()
    {
        $this->enTenant(function () {
            $ars = Moneda::where('codigo', 'ARS')->value('id');
            Moneda::query()->update(['cotizacion' => 1]);
            Producto::whereKey($this->ids['existente'])->update([
                'modo_precio_venta' => Producto::MODO_PRECIO_MARGEN, 'precio_compra' => 800, 'moneda_compra_id' => $ars, 'margen_ganancia' => 25,
            ]);

            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Nombre', 'Proveedor', 'Precio', 'Costo', 'Margen %'],
                ['COCA-15', '', '', '1.000', '1.000', ''],                               // el Precio (el de ahora) se ignora
                ['NUEVO-1', 'Jugo 1 L', 'Distribuidora del Sur', '', '200', '50%'],      // nace por margen
                ['NUEVO-2', 'Jugo 2 L', 'Distribuidora del Sur', '900', '400', ''],      // precio fijo, con su costo anotado
            ]), null);
            $this->assertSame(['Costo' => 1], $importacion->resumen['cambios']);
            $this->assertSame([], $importacion->resumen['avisos']);
            $importacion = $this->aplicarTodo($importacion);
            $this->assertSame(0, $importacion->con_error, json_encode($importacion->resumen));

            $this->assertSame('1250.00', Producto::find($this->ids['existente'])->precio);

            $jugo = Producto::conCodigo('nuevo-1')->first();
            $this->assertTrue($jugo->esPrecioPorMargen());
            $this->assertSame('300.00', $jugo->precio);

            $jugo2 = Producto::conCodigo('nuevo-2')->first();
            $this->assertFalse($jugo2->esPrecioPorMargen());
            $this->assertSame('900.00', $jugo2->precio);
            $this->assertSame('400.00', $jugo2->precio_compra);

            // Y se exportan: lo exportado vuelve a subir sin cambiar nada.
            $ruta = sys_get_temp_dir() . '/exportado-' . uniqid() . '.xlsx';
            (new ProductosExport(Producto::query()))->escribir($ruta);
            $hoja = $this->leerHojas($ruta)[0];
            $fila = array_combine($hoja[0], $hoja[1]);
            $this->assertEquals(1000, $fila['Costo']);
            $this->assertSame('ARS', $fila['Moneda del costo']);
            $this->assertEquals(25, $fila['Margen %']);

            $deVuelta = $this->servicio()->preparar(new UploadedFile($ruta, 'exportado.xlsx', null, null, true), null);
            $this->assertSame(3, $deVuelta->resumen['sin_cambios'], json_encode($deVuelta->resumen));
        });
    }

    /** @test */
    public function las_filas_con_error_se_bajan_en_excel_con_que_corregir_y_se_vuelven_a_subir()
    {
        $this->como()->post($this->urlTenant('admin/productos/importar'), ['planilla' => $this->planilla([
            ['Código', 'Nombre', 'Proveedor', 'Precio'],
            ['BIEN-1', 'Anda bien', 'Distribuidora del Sur', '100'],
            ['MAL-1', 'Precio mal', 'Distribuidora del Sur', 'mil'],
        ])]);
        $importacion = $this->enTenant(function () { return Importacion::latest('id')->first(); });

        $respuesta = $this->como()->get($this->urlTenant('admin/importaciones/' . $importacion->id))
            ->assertOk()->assertSee('Bajar estas filas en Excel');
        $descarga = $this->como()->get($this->urlTenant('admin/importaciones/' . $importacion->id . '/errores'))->assertOk();

        $ruta = sys_get_temp_dir() . '/corregir-' . uniqid() . '.xlsx';
        copy($descarga->baseResponse->getFile()->getPathname(), $ruta);
        $filas = $this->leerHojas($ruta)[0];
        $this->assertSame(['Qué corregir', 'Código', 'Nombre', 'Proveedor', 'Precio'], $filas[0]);
        $this->assertCount(2, $filas);                                   // los títulos y la fila mala
        $this->assertStringContainsString('«mil» no es un precio', $filas[1][0]);
        $this->assertSame('MAL-1', $filas[1][1]);

        // Corregida y subida tal cual, con la columna de más: se carga sin avisos.
        $this->enTenant(function () use ($filas) {
            $filas[1][4] = '1.000';
            $corregida = $this->servicio()->preparar($this->planilla($filas), null);
            $this->assertSame(1, $corregida->resumen['crear']);
            $this->assertSame([], $corregida->resumen['avisos']);
        });
    }

    /** @test */
    public function una_foto_subida_sobrevive_a_exportar_y_volver_a_subir()
    {
        $this->enTenant(function () {
            \Storage::fake('public');
            $foto = self::TENANT_ID . '/productos/cola.jpg';
            \Storage::disk('public')->put($foto, 'x');
            Producto::whereKey($this->ids['existente'])->update(['url_imagen' => $foto]);

            $ruta = sys_get_temp_dir() . '/exportado-' . uniqid() . '.xlsx';
            (new ProductosExport(Producto::query()))->escribir($ruta);
            $hoja = $this->leerHojas($ruta)[0];
            $hoja[1][array_search('Precio', $hoja[0])] = 2000;             // cambia otra cosa: la fila se aplica
            $hoja[1][array_search('Imagen 2', $hoja[0])] = 'https://ejemplo.com/otra.jpg';

            $this->aplicarTodo($this->servicio()->preparar($this->planilla($hoja), null));

            $coca = Producto::find($this->ids['existente']);
            $this->assertSame($foto, $coca->url_imagen);                    // sigue siendo la subida, no su dirección
            $this->assertTrue(\Storage::disk('public')->exists($foto));
            $this->assertSame(['https://ejemplo.com/otra.jpg'], $coca->imagenes->pluck('url')->all());
        });
    }

    /** @test */
    public function la_plantilla_de_una_categoria_trae_sus_datos_y_marca_los_obligatorios()
    {
        $this->enTenant(function () {
            $ruta = sys_get_temp_dir() . '/plantilla-' . uniqid() . '.xlsx';
            (new PlantillaDeProductos(Categoria::find($this->ids['gaseosas'])))->escribir($ruta);

            $hojas = $this->leerHojas($ruta);
            $this->assertContains('Sabor *', $hojas[0][0]);
            $this->assertNotContains('Marca', $hojas[0][0]);     // Marca no la pide Gaseosas
            $this->assertSame('Columna', $hojas[1][0][0]);       // la hoja "Cómo completarla"

            // Para copiar y pegar: las categorías que ya existen (con lo que piden) y los valores usados.
            $this->assertContains(['Bebidas > Gaseosas', 'Sabor *'], $hojas[2]);
            $this->assertSame(['Sabor'], $hojas[3][0]);          // sólo las características de esta plantilla
            $this->assertSame(['Cola'], $hojas[3][1]);

            // La exportación las trae también, con todas las características.
            $exportado = sys_get_temp_dir() . '/exportado-' . uniqid() . '.xlsx';
            (new ProductosExport(Producto::query()))->escribir($exportado);
            $hojas = $this->leerHojas($exportado);
            $this->assertCount(3, $hojas);
            $this->assertEqualsCanonicalizing(['Marca', 'Sabor'], $hojas[2][0]);
        });
    }

    private function como(string $perfil = null)
    {
        $usuario = $this->enTenant(function () use ($perfil) {
            (new \Database\Seeders\PermisoSeeder())->run();
            return \App\Models\User::firstOrCreate(['email' => ($perfil ?: 'duenio') . '@' . self::TENANT_DOMAIN], [
                'name' => $perfil ?: 'Dueño', 'password' => bcrypt('x'), 'is_admin' => true, 'activo' => true,
                'perfil_id' => $perfil ? \App\Models\Perfil::where('nombre', $perfil)->value('id') : null,
            ]);
        });

        return $this->actingAs($usuario);
    }

    /** @test */
    public function desde_la_pantalla_se_revisa_se_aplica_por_partes_y_queda_registrado()
    {
        $this->como()->get($this->urlTenant('admin/productos/importar'))->assertOk()->assertSee('Bajá la plantilla');

        $respuesta = $this->como()->post($this->urlTenant('admin/productos/importar'), ['planilla' => $this->planilla([
            ['Código', 'Nombre', 'Proveedor', 'Precio'],
            ['AGUA-2', 'Agua 2 L', 'Distribuidora del Sur', '500'],
        ])]);
        $importacion = $this->enTenant(function () { return Importacion::latest('id')->first(); });
        $respuesta->assertRedirect($this->urlTenant('admin/importaciones/' . $importacion->id));

        $this->como()->get($this->urlTenant('admin/importaciones/' . $importacion->id))
            ->assertOk()->assertSee('Se van a crear')->assertSee('Aplicar la planilla');

        $this->como()->postJson($this->urlTenant('admin/importaciones/' . $importacion->id . '/aplicar'))
            ->assertOk()->assertJson(['estado' => 'terminada', 'creados' => 1, 'porcentaje' => 100]);

        $this->enTenant(function () use ($importacion) {
            $this->assertSame('Agua 2 L', Producto::conCodigo('agua-2')->value('descripcion'));
            $this->assertNotNull(Importacion::find($importacion->id)->user_id);
        });
        $this->como()->get($this->urlTenant('admin/productos/importar'))->assertSee('productos.xlsx')->assertSee('Aplicada');
    }

    /** @test */
    public function no_aplicar_no_cambia_nada()
    {
        $this->como()->post($this->urlTenant('admin/productos/importar'), ['planilla' => $this->planilla([
            ['Código', 'Nombre', 'Proveedor'], ['X-1', 'Algo', 'Distribuidora del Sur'],
        ])]);
        $id = $this->enTenant(function () { return Importacion::latest('id')->value('id'); });

        $this->como()->post($this->urlTenant('admin/importaciones/' . $id . '/cancelar'))->assertRedirect();
        $this->como()->postJson($this->urlTenant('admin/importaciones/' . $id . '/aplicar'))->assertStatus(422);

        $this->enTenant(function () {
            $this->assertSame(0, Producto::conCodigo('x-1')->count());
        });
    }

    /** @test */
    public function bajar_la_plantilla_y_exportar_dan_un_excel()
    {
        $this->como()->get($this->urlTenant('admin/productos/plantilla?categoria=' . $this->ids['gaseosas']))
            ->assertOk()->assertHeader('content-disposition', 'attachment; filename=plantilla-productos-gaseosas.xlsx');
        $this->como()->get($this->urlTenant('admin/productos/exportar?buscar=cola'))
            ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /** @test */
    public function al_exportar_avisa_cuantos_productos_lleva()
    {
        $this->enTenant(function () {
            $exportacion = new ProductosExport(Producto::query());
            $avisos = [];
            $ruta = sys_get_temp_dir() . '/exportado-' . uniqid() . '.xlsx';
            $exportacion->escribir($ruta, function ($hechos) use (&$avisos) { $avisos[] = $hechos; });
            unlink($ruta);

            $this->assertSame([1], $avisos);
            // Escribir no le deja el orden a la consulta: contar después no falla en PostgreSQL.
            $this->assertSame(1, $exportacion->cuantos());
        });
    }

    /** @test */
    public function la_pantalla_va_viendo_por_donde_va_la_exportacion()
    {
        $codigo = 'a1b2c3d4e5f6a7b8c9d0';
        $this->enTenant(function () use ($codigo) {
            $avance = AvanceDeExportacion::delCodigo($codigo);
            $avance->empezar(30);
            $avance->avanzar(12);
        });
        $this->como()->getJson($this->urlTenant('admin/productos/exportar/avance?codigo=' . $codigo))
            ->assertOk()->assertExactJson(['hechos' => 12, 'total' => 30]);

        // El código va en una clave de la caché: uno armado a mano no se usa.
        $this->como()->getJson($this->urlTenant('admin/productos/exportar/avance?codigo=../../config'))->assertNotFound();

        // Exportar con ese código lo usa mientras arma la planilla y lo borra al terminar.
        $this->como()->get($this->urlTenant('admin/productos/exportar?avance=' . $codigo))
            ->assertOk()->assertHeader('content-disposition', 'attachment; filename=productos-' . now()->format('Y-m-d') . '.xlsx');
        $this->enTenant(function () use ($codigo) {
            $this->assertNull(AvanceDeExportacion::delCodigo($codigo)->total());
        });
    }

    /** @test */
    public function el_operador_no_importa_ni_ve_el_boton()
    {
        $this->como('Operador')->get($this->urlTenant('admin/productos/importar'))->assertRedirect();
        $this->como('Operador')->get($this->urlTenant('admin/productos'))->assertOk()->assertDontSee('Importar desde Excel');
        $this->como()->get($this->urlTenant('admin/productos'))->assertSee('Importar desde Excel');
    }

    /** @test */
    public function sin_codigo_reconoce_el_producto_por_su_nombre_y_no_lo_duplica()
    {
        $this->enTenant(function () {
            $ars = Moneda::where('codigo', 'ARS')->value('id');
            foreach (['Yerba 1 kg', 'Yerba 1 kg', 'Azúcar 1 kg'] as $nombre) {
                Producto::create(['proveedor_id' => Proveedor::value('id'), 'descripcion' => $nombre, 'precio' => 100, 'moneda_id' => $ars, 'disponible' => true]);
            }

            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Nombre', 'Proveedor', 'Precio', 'Sabor'],
                ['', 'Gaseosa Cola 1,5 L', '', '1.000', 'Cola'],                  // ya existe y queda igual
                ['', 'Azúcar 1 kg', '', '150', ''],                                // existe sin código: se actualiza
                ['', 'Azúcar 1 kg', '', '160', ''],                                // el mismo, otra vez
                ['', 'Yerba 1 kg', '', '200', ''],                                 // hay dos: no se sabe cuál
                ['', 'Agua saborizada', 'Distribuidora del Sur', '', ''],
                ['', 'agua saborizada', 'Distribuidora del Sur', '', ''],          // repetida en la planilla
            ]), null);

            $r = $importacion->resumen;
            $mensajes = array_column($r['errores'], 'mensaje');
            $this->assertContains('Este producto ya aparece en la fila 3.', $mensajes);
            $this->assertContains('Tenés 2 productos que se llaman «Yerba 1 kg» y no se sabe cuál es. Poneles un código distinto a cada uno (en el panel) y usalo en la planilla.', $mensajes);
            $this->assertContains('«agua saborizada» ya aparece sin código en la fila 6: se crearía dos veces. Poneles código.', $mensajes);
            $this->assertSame([1, 1, 1, 3], [$r['crear'], $r['actualizar'], $r['sin_cambios'], $r['con_error']], json_encode($r));

            $this->aplicarTodo($importacion);
            $this->assertSame(1, Producto::where('descripcion', 'Azúcar 1 kg')->count());
            $this->assertSame('150.00', Producto::where('descripcion', 'Azúcar 1 kg')->value('precio'));
        });
    }

    /** @test */
    public function lee_el_csv_del_excel_en_castellano_separado_por_punto_y_coma()
    {
        $this->enTenant(function () {
            $ruta = sys_get_temp_dir() . '/planilla-' . uniqid() . '.csv';
            file_put_contents($ruta, "Código;Nombre;Proveedor;Precio\nCSV-1;Fideos tirabuzón 500 g;Distribuidora del Sur;1.234,50\n");

            $importacion = $this->servicio()->preparar(new UploadedFile($ruta, 'productos.csv', null, null, true), null);
            $this->aplicarTodo($importacion);

            $this->assertSame('1234.50', Producto::conCodigo('csv-1')->value('precio'));
        });
    }

    /**
     * Cada planilla nueva borra los archivos de las importaciones viejas para que no
     * se junten en el disco. Los registros quedan en la lista.
     *
     * @test
     */
    public function al_subir_una_planilla_se_borran_los_archivos_de_las_viejas()
    {
        $this->enTenant(function () {
            $disco = \Storage::disk('local');
            $filas = [['Código', 'Nombre', 'Proveedor', 'Precio'], ['X-1', 'Algo', 'Distribuidora del Sur', '100']];

            $casos = [
                'vieja'       => [Importacion::TERMINADA, 31],
                'reciente'    => [Importacion::TERMINADA, 29],
                'cancelada'   => [Importacion::CANCELADA, 31],
                'olvidada'    => [Importacion::REVISANDO, 8],
                'en revisión' => [Importacion::REVISANDO, 6],
                'aplicándose' => [Importacion::APLICANDO, 60],
            ];
            $importaciones = [];
            foreach ($casos as $caso => $_) {
                $importaciones[$caso] = $this->servicio()->preparar($this->planilla($filas), null);
            }
            foreach ($casos as $caso => [$estado, $dias]) {
                \DB::table('importaciones')->where('id', $importaciones[$caso]->id)
                    ->update(['estado' => $estado, 'updated_at' => now()->subDays($dias)]);
            }

            // Restos de planillas que no llegaron a ser importación: uno viejo y uno de recién.
            $restoViejo = 'importaciones/' . self::TENANT_ID . '/resto-viejo.xlsx';
            $restoNuevo = 'importaciones/' . self::TENANT_ID . '/resto-nuevo.xlsx';
            $disco->put($restoViejo, 'x');
            $disco->put($restoNuevo, 'x');
            touch($disco->path($restoViejo), now()->subDays(2)->getTimestamp());

            $this->servicio()->preparar($this->planilla($filas), null);

            foreach (['vieja', 'cancelada', 'olvidada'] as $caso) {
                foreach ($importaciones[$caso]->archivos() as $archivo) {
                    $disco->assertMissing($archivo);
                }
            }
            foreach (['reciente', 'en revisión', 'aplicándose'] as $caso) {
                foreach ($importaciones[$caso]->archivos() as $archivo) {
                    $disco->assertExists($archivo);
                }
            }
            $this->assertSame(Importacion::CANCELADA, $importaciones['olvidada']->fresh()->estado);
            $this->assertSame(Importacion::REVISANDO, $importaciones['en revisión']->fresh()->estado);
            $this->assertSame(Importacion::APLICANDO, $importaciones['aplicándose']->fresh()->estado);
            $this->assertSame(count($casos) + 1, Importacion::count());
            $disco->assertMissing($restoViejo);
            $disco->assertExists($restoNuevo);
        });
    }

    /** @test */
    public function sin_la_planilla_guardada_no_ofrece_bajar_las_filas_para_corregir()
    {
        $this->como()->post($this->urlTenant('admin/productos/importar'), ['planilla' => $this->planilla([
            ['Código', 'Nombre', 'Proveedor', 'Precio'],
            ['MAL-1', 'Precio mal', 'Distribuidora del Sur', 'mil'],
        ])]);
        $importacion = $this->enTenant(function () { return Importacion::latest('id')->first(); });

        \Storage::disk('local')->delete($importacion->archivos());

        $this->como()->get($this->urlTenant('admin/importaciones/' . $importacion->id))
            ->assertOk()
            ->assertSee('«mil» no es un precio')
            ->assertDontSee('Bajar estas filas en Excel')
            ->assertSee('ya no está guardada');
    }

    /** @test */
    public function una_planilla_que_no_se_puede_leer_no_queda_guardada()
    {
        $this->enTenant(function () {
            $ruta = sys_get_temp_dir() . '/rota-' . uniqid() . '.xlsx';
            file_put_contents($ruta, 'esto no es un Excel');

            try {
                $this->servicio()->preparar(new UploadedFile($ruta, 'rota.xlsx', null, null, true), null);
                $this->fail('Una planilla rota no se puede leer.');
            } catch (\PHPUnit\Framework\AssertionFailedError $e) {
                throw $e;
            } catch (\Throwable $e) {
                // Esperado: no se pudo leer.
            }

            $this->assertSame([], \Storage::disk('local')->files('importaciones/' . self::TENANT_ID));
        });
    }

    /** @test */
    public function una_foto_tiene_que_ser_una_direccion_de_internet()
    {
        $this->enTenant(function () {
            $importacion = $this->servicio()->preparar($this->planilla([
                ['Código', 'Imagen 1'],
                ['COCA-15', 'otra-tienda/config/logo.png'],
            ]), null);

            $this->assertSame(1, $importacion->resumen['con_error']);
            $this->assertStringContainsString('no es una dirección de internet', $importacion->resumen['errores'][0]['mensaje']);
        });
    }
}
