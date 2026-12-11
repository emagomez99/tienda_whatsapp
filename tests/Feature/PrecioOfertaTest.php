<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\Moneda;
use App\Models\Pedido;
use App\Models\PedidoProducto;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Models\Variante;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * Precio con descuento (oferta): se carga en el producto, la tienda muestra el de
 * lista tachado y cobra la oferta en el carrito y el pedido. Vacío, todo igual.
 */
class PrecioOfertaTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testoferta';
    const TENANT_DOMAIN = 'testoferta.test';

    /** @var array */
    private $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            (new PermisoSeeder())->run();
            $this->ids['proveedor'] = Proveedor::create(['nombre' => 'Mayorista'])->id;
            $this->ids['ars'] = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true, 'activa' => true, 'cotizacion' => 1])->id;
            $this->ids['categoria'] = Categoria::resolverCamino('Almacén', true)->id;
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function admin()
    {
        $usuario = $this->enTenant(function () {
            return User::firstOrCreate(['email' => 'duenio@' . self::TENANT_DOMAIN], ['name' => 'Dueño', 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true]);
        });

        return $this->actingAs($usuario);
    }

    private function formulario(array $extra = []): array
    {
        return $extra + [
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => 'Yerba 1kg', 'precio' => 1000,
            'moneda_id' => $this->ids['ars'], 'disponible' => 1, 'stock' => 10,
            'categorias' => [$this->ids['categoria']],
        ];
    }

    private function yerba(): Producto
    {
        return $this->enTenant(function () { return Producto::where('descripcion', 'Yerba 1kg')->firstOrFail(); });
    }

    private function crear(array $atributos): Producto
    {
        return $this->enTenant(function () use ($atributos) {
            $producto = Producto::create($atributos + [
                'proveedor_id' => $this->ids['proveedor'], 'moneda_id' => $this->ids['ars'], 'disponible' => true, 'stock' => 10,
            ]);
            $producto->categorias()->attach($this->ids['categoria']);

            return $producto;
        });
    }

    /** @test */
    public function se_carga_desde_el_formulario_y_se_valida()
    {
        $this->admin()->get($this->urlTenant('admin/productos/create'))->assertOk()->assertSee('Precio con descuento');

        $this->post($this->urlTenant('admin/productos'), $this->formulario(['precio_oferta' => 800]))->assertSessionHasNoErrors();
        $yerba = $this->yerba();
        $this->assertSame('800.00', $yerba->precio_oferta);
        $this->assertSame(800.0, $yerba->precioCobrado());
        $this->assertSame(1000.0, $yerba->precioAnterior());
        $this->assertSame(20, $yerba->porcentajeDeOferta());

        // La edición la muestra.
        $this->get($this->urlTenant('admin/productos/' . $yerba->id . '/edit'))->assertOk()->assertSee('value="800.00"', false);

        // Igual o más cara que el precio, o cero: no.
        $this->put($this->urlTenant('admin/productos/' . $yerba->id), $this->formulario(['precio_oferta' => 1000]))
            ->assertSessionHasErrors(['precio_oferta' => 'El precio con descuento tiene que ser menor que el precio de venta. Para sacar la oferta, dejalo vacío.']);
        $this->put($this->urlTenant('admin/productos/' . $yerba->id), $this->formulario(['precio_oferta' => 0]))->assertSessionHasErrors('precio_oferta');
        $this->put($this->urlTenant('admin/productos/' . $yerba->id), $this->formulario(['precio_oferta' => 'abc']))->assertSessionHasErrors('precio_oferta');
        $this->assertSame('800.00', $this->yerba()->precio_oferta);


        // Un pedido que no manda el campo (otro formulario, una integración) no la borra.
        $this->put($this->urlTenant('admin/productos/' . $yerba->id), $this->formulario(['precio' => 1100]))->assertSessionHasNoErrors();
        $this->assertSame('800.00', $this->yerba()->precio_oferta);

        // Vaciarla la saca.
        $this->put($this->urlTenant('admin/productos/' . $yerba->id), $this->formulario(['precio_oferta' => '']))->assertSessionHasNoErrors();
        $this->assertNull($this->yerba()->precio_oferta);
        $this->assertFalse($this->yerba()->tieneOferta());
    }

    /** @test */
    public function la_tienda_tacha_el_precio_y_cobra_la_oferta()
    {
        $yerba = $this->crear(['descripcion' => 'Yerba 1kg', 'precio' => 1000, 'precio_oferta' => 750]);
        $this->crear(['descripcion' => 'Azúcar', 'precio' => 900]);

        $this->get($this->urlTenant('categoria/almacen'))->assertOk()
            ->assertSee('<del class="text-muted producto-precio-anterior">$1.000,00</del>', false)
            ->assertSee('-25%')->assertSee('$750,00');

        $this->get($this->urlTenant('producto/' . $yerba->slugUrl() . '/' . $yerba->id))->assertOk()
            ->assertSee('$1.000,00')->assertSee('$750,00')->assertSee('-25%')
            ->assertSee('"price":"750.00"', false);   // schema.org: el que se cobra

        $this->postJson($this->urlTenant('carrito/agregar/' . $yerba->id), ['cantidad' => 2], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => true]);
        $this->get($this->urlTenant('carrito'))->assertOk()->assertSee('<del>$1.000,00</del>', false)->assertSee('1.500,00');

        $this->post($this->urlTenant('carrito/enviar'), [
            'nombre' => 'Ana', 'apellido' => 'Pérez', 'email' => 'ana@ejemplo.com', 'celular' => '1155555555',
            'direccion' => 'Calle 1', 'localidad' => 'CABA', 'provincia' => 'BA', 'cp' => '1000',
        ])->assertRedirect();

        $item = $this->enTenant(function () { return PedidoProducto::latest('id')->first(); });
        $this->assertSame('750.00', $item->precio_unitario);
        $this->assertSame('1500.00', $item->subtotal);
        $this->assertSame('1500.00', $this->enTenant(function () { return Pedido::latest('id')->first()->totales()->value('total'); }));
    }

    /** @test */
    public function ordenar_y_filtrar_por_precio_usan_la_oferta()
    {
        $this->crear(['descripcion' => 'Cara en oferta', 'precio' => 5000, 'precio_oferta' => 100]);
        $this->crear(['descripcion' => 'Mediana', 'precio' => 1000]);

        $this->get($this->urlTenant('categoria/almacen?orden=precio_menor'))->assertOk()->assertSeeInOrder(['Cara en oferta', 'Mediana']);
        $this->get($this->urlTenant('categoria/almacen?precio_hasta=500'))->assertOk()->assertSee('Cara en oferta')->assertDontSee('Mediana');
    }

    /** @test */
    public function una_oferta_que_quedo_por_encima_del_precio_no_se_aplica()
    {
        // Pasa en modo margen: el precio se recalcula y puede bajar de la oferta.
        $producto = $this->crear(['descripcion' => 'Fideos', 'precio' => 500, 'precio_oferta' => 600]);

        $this->enTenant(function () use ($producto) {
            $producto = Producto::find($producto->id);
            $this->assertFalse($producto->tieneOferta());
            $this->assertSame(500.0, $producto->precioCobrado());
            $this->assertNull($producto->precioAnteriorConMoneda());
            $this->assertSame('$500,00', $producto->precio_con_moneda);
        });
        $this->get($this->urlTenant('categoria/almacen'))->assertOk()->assertDontSee('producto-precio-anterior');

        // Por margen el formulario no la frena (el precio se calcula después): sólo no se aplica.
        $this->admin()->post($this->urlTenant('admin/productos'), $this->formulario([
            'modo_precio_venta' => 'margen', 'moneda_compra_id' => $this->ids['ars'], 'precio_compra' => 100, 'margen_ganancia' => 50,
            'precio_oferta' => 9999,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(150.0, $this->yerba()->precioCobrado());
    }

    /** @test */
    public function las_variantes_sin_precio_propio_usan_la_oferta_y_las_otras_no()
    {
        $talle = $this->enTenant(function () { return Etiqueta::create(['nombre' => 'Talle', 'visible_usuarios' => true, 'varios_valores' => true])->id; });
        $this->admin()->post($this->urlTenant('admin/productos'), $this->formulario([
            'descripcion' => 'Remera', 'precio_oferta' => 800,
            'etiquetas' => [['etiqueta_id' => $talle, 'valor' => 'S'], ['etiqueta_id' => $talle, 'valor' => 'M']],
            'variantes_enviadas' => 1,
            'variantes' => [
                ['valores' => [$talle => 'S'], 'stock' => 2, 'activa' => 1],
                ['valores' => [$talle => 'M'], 'stock' => 2, 'activa' => 1, 'precio' => 1200],
            ],
        ]))->assertSessionHasNoErrors();

        $this->enTenant(function () {
            $remera = Producto::where('descripcion', 'Remera')->firstOrFail();
            $porNombre = $remera->variantes()->with('valores')->get()->keyBy(function (Variante $v) { return $v->nombre(); });
            $porNombre->each(function (Variante $v) use ($remera) { $v->setRelation('producto', $remera); });

            $this->assertSame(800.0, (float) $porNombre['S']->precioFinal());
            $this->assertSame(1000.0, $porNombre['S']->precioAnterior());
            $this->assertSame(1200.0, (float) $porNombre['M']->precioFinal());
            $this->assertNull($porNombre['M']->precioAnterior());

            // El "Desde" de la tarjeta toma la más barata, ya con la oferta.
            $this->assertSame('Desde $800,00', $remera->precioParaMostrar());
        });
    }

    /** @test */
    public function el_titulo_con_ampersand_no_se_escapa_dos_veces_y_las_pantallas_sin_ver_llevan_a_editar()
    {
        $producto = $this->crear(['descripcion' => 'Johnson & Johnson "Baby"', 'precio' => 100]);

        $this->get($this->urlTenant('producto/' . $producto->slugUrl() . '/' . $producto->id))->assertOk()
            ->assertSee('<title>Johnson &amp; Johnson &quot;Baby&quot;', false)
            ->assertDontSee('&amp;amp;', false)
            ->assertDontSee('&amp;quot;', false);

        // /admin/productos/12 (sin "editar") daba 405: ahora lleva a editar.
        $this->admin()->get($this->urlTenant('admin/productos/' . $producto->id))
            ->assertRedirect('/admin/productos/' . $producto->id . '/edit');
        $this->get($this->urlTenant('admin/categorias/' . $this->ids['categoria']))
            ->assertRedirect('/admin/categorias/' . $this->ids['categoria'] . '/edit');
        // Y lo demás sigue igual: crear no es un id, y el PUT sigue guardando.
        $this->get($this->urlTenant('admin/categorias/create'))->assertOk();
    }
}
