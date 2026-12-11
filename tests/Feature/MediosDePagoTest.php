<?php

namespace Tests\Feature;

use App\Models\MedioDePago;
use App\Models\Moneda;
use App\Models\Pedido;
use App\Models\PedidoProducto;
use App\Models\Perfil;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * Medios de pago: del panel (prender, descuento o recargo, ajuste por producto) al
 * checkout, el pedido, el WhatsApp y el recálculo al editar el pedido.
 */
class MediosDePagoTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testmediospago';
    const TENANT_DOMAIN = 'testmediospago.test';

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
            $this->ids['aceite'] = $this->producto('Aceite', 1000)->id;
            $this->ids['cigarrillos'] = $this->producto('Cigarrillos', 3000)->id;
            $this->ids['efectivo'] = MedioDePago::where('nombre', 'Efectivo')->value('id');
            $this->ids['credito'] = MedioDePago::where('nombre', 'Tarjeta de crédito')->value('id');
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function producto(string $nombre, $precio): Producto
    {
        return Producto::create([
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => $nombre, 'precio' => $precio,
            'moneda_id' => $this->ids['ars'], 'disponible' => true, 'stock' => 50,
        ]);
    }

    /** El dueño (sin perfil: puede todo) o alguien con un perfil que sólo tiene esos permisos. */
    private function usuario(array $permisos = null)
    {
        $usuario = $this->enTenant(function () use ($permisos) {
            $perfilId = null;
            if ($permisos !== null) {
                $perfil = Perfil::create(['nombre' => 'Perfil ' . uniqid(), 'activo' => true]);
                $perfil->permisos()->sync(Permiso::whereIn('nombre', $permisos)->pluck('id'));
                $perfilId = $perfil->id;
            }

            return User::create(['name' => 'Usuario', 'email' => uniqid() . '@' . self::TENANT_DOMAIN, 'password' => bcrypt('secreto'),
                'is_admin' => true, 'activo' => true, 'perfil_id' => $perfilId]);
        });

        return $this->actingAs($usuario);
    }

    private function configurar(int $id, array $cambios): void
    {
        $this->enTenant(function () use ($id, $cambios) { MedioDePago::whereKey($id)->update($cambios); });
    }

    /** Lo que manda la pantalla de medios de pago: todos, con estos cambios. */
    private function formularioDeMedios(array $cambios): array
    {
        $medios = $this->enTenant(function () { return MedioDePago::orderBy('orden')->get(); });
        $filas = [];
        foreach ($medios as $m) {
            $filas[$m->id] = ($cambios[$m->id] ?? []) + [
                'nombre' => $m->nombre, 'icono' => $m->icono, 'detalle' => $m->detalle,
                'activo' => $m->activo ? 1 : 0, 'ajuste' => $m->ajuste, 'modo' => $m->modo, 'valor' => (float) $m->valor ?: '',
            ];
        }

        return ['medios' => $filas];
    }

    private function alCarrito(int $productoId, int $cantidad): void
    {
        $this->postJson($this->urlTenant('carrito/agregar/' . $productoId), ['cantidad' => $cantidad], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertJson(['success' => true]);
    }

    private function datosDelCliente(array $extra = []): array
    {
        return $extra + [
            'nombre' => 'Ana', 'apellido' => 'Pérez', 'email' => 'ana@ejemplo.com', 'celular' => '1155555555',
            'direccion' => 'Calle 1', 'localidad' => 'CABA', 'provincia' => 'BA', 'cp' => '1000',
        ];
    }

    private function ultimoPedido(): Pedido
    {
        return $this->enTenant(function () { return Pedido::with(['items', 'totales'])->latest('id')->firstOrFail(); });
    }

    /** El texto del WhatsApp al que redirige el envío del pedido. */
    private function mensajeDe($respuesta): string
    {
        parse_str(parse_url($respuesta->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['text'] ?? '';
    }

    /** @test */
    public function la_tienda_nace_con_los_medios_comunes_apagados_y_el_checkout_es_el_de_siempre()
    {
        $this->enTenant(function () {
            $this->assertSame(['Efectivo', 'Transferencia bancaria', 'Mercado Pago', 'Tarjeta de débito', 'Tarjeta de crédito'],
                MedioDePago::orderBy('orden')->pluck('nombre')->all());
            $this->assertSame(0, MedioDePago::where('activo', true)->count());
        });

        $this->alCarrito($this->ids['aceite'], 2);
        $this->get($this->urlTenant('carrito/checkout'))->assertOk()->assertDontSee('¿Cómo vas a pagar?');

        $respuesta = $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente())->assertRedirect();
        $this->assertStringNotContainsString('Forma de pago', $this->mensajeDe($respuesta));

        $pedido = $this->ultimoPedido();
        $this->assertNull($pedido->medio_pago_id);
        $this->assertNull($pedido->medio_pago_regla);
        $this->assertSame('2000.00', $pedido->totales->first()->total);
        $this->assertSame('0.00', $pedido->totales->first()->ajuste);
        $this->assertSame('0.00', $pedido->items->first()->ajuste_unitario);
    }

    /** @test */
    public function el_panel_guarda_descuentos_y_recargos_y_valida()
    {
        $this->usuario()->get($this->urlTenant('admin/medios-de-pago'))->assertOk()
            ->assertSee('Medios de pago')->assertSee('Efectivo')->assertSee('Cómo funcionan los medios de pago');

        $this->put($this->urlTenant('admin/medios-de-pago'), $this->formularioDeMedios([
            $this->ids['efectivo'] => ['activo' => 1, 'ajuste' => 'descuento', 'modo' => 'porcentaje', 'valor' => 10, 'detalle' => 'Pagás al retirar'],
            $this->ids['credito']  => ['activo' => 1, 'ajuste' => 'recargo', 'modo' => 'monto', 'valor' => 500],
        ]))->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('success');

        $this->enTenant(function () {
            $efectivo = MedioDePago::find($this->ids['efectivo']);
            $this->assertTrue($efectivo->activo);
            $this->assertSame('10% de descuento', $efectivo->textoDelAjuste());
            $this->assertSame('Pagás al retirar', $efectivo->detalle);
            $this->assertSame('$500,00 de recargo por compra', MedioDePago::find($this->ids['credito'])->textoDelAjuste());
        });

        // Un descuento de más del 100%, o un descuento sin cuánto: no se guarda.
        $this->put($this->urlTenant('admin/medios-de-pago'), $this->formularioDeMedios([
            $this->ids['efectivo'] => ['ajuste' => 'descuento', 'modo' => 'porcentaje', 'valor' => 150],
        ]))->assertSessionHasErrors(['medios.' . $this->ids['efectivo'] . '.valor']);
        $this->put($this->urlTenant('admin/medios-de-pago'), $this->formularioDeMedios([
            $this->ids['credito'] => ['ajuste' => 'recargo', 'valor' => ''],
        ]))->assertSessionHasErrors(['medios.' . $this->ids['credito'] . '.valor']);
        $this->put($this->urlTenant('admin/medios-de-pago'), $this->formularioDeMedios([
            $this->ids['efectivo'] => ['nombre' => ''],
        ]))->assertSessionHasErrors(['medios.' . $this->ids['efectivo'] . '.nombre']);

        // Un ícono que no es de la lista se reemplaza; nada se rompe.
        $this->put($this->urlTenant('admin/medios-de-pago'), $this->formularioDeMedios([
            $this->ids['efectivo'] => ['icono' => '"><script>alert(1)</script>'],
        ]))->assertSessionHasNoErrors();
        $this->assertSame('bi-wallet2', $this->enTenant(function () { return MedioDePago::find($this->ids['efectivo'])->icono; }));
    }

    /** @test */
    public function agregar_ordenar_y_eliminar_un_medio()
    {
        $this->usuario()->post($this->urlTenant('admin/medios-de-pago'), ['nombre' => 'Cuenta DNI', 'icono' => 'bi-phone'])
            ->assertSessionHasNoErrors();
        $this->post($this->urlTenant('admin/medios-de-pago'), ['nombre' => ' cuenta dni '])->assertSessionHasErrors('nombre');

        $nuevo = $this->enTenant(function () { return MedioDePago::where('nombre', 'Cuenta DNI')->firstOrFail(); });
        $this->assertTrue($nuevo->activo);
        $this->assertSame('Cuenta DNI', $this->enTenant(function () { return MedioDePago::orderByDesc('orden')->value('nombre'); }));

        $this->patch($this->urlTenant('admin/medios-de-pago/' . $nuevo->id . '/mover'), ['direccion' => 'arriba'])->assertRedirect();
        $this->assertSame(['Tarjeta de débito', 'Cuenta DNI', 'Tarjeta de crédito'], $this->enTenant(function () {
            return array_slice(MedioDePago::orderBy('orden')->pluck('nombre')->all(), 3);
        }));

        // Un pedido hecho con él sigue diciendo cómo se pagó después de borrarlo.
        $this->alCarrito($this->ids['aceite'], 1);
        $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $nuevo->id]))->assertRedirect();

        $this->delete($this->urlTenant('admin/medios-de-pago/' . $nuevo->id))->assertRedirect();
        $pedido = $this->ultimoPedido();
        $this->assertNull($pedido->medio_pago_id);
        $this->assertSame('Cuenta DNI', $pedido->medio_pago_nombre);
        $this->get($this->urlTenant('admin/pedidos/' . $pedido->id))->assertOk()->assertSee('Forma de pago')->assertSee('Cuenta DNI');
    }

    /** @test */
    public function sin_permiso_no_se_ve_ni_se_cambia()
    {
        $this->usuario(['dashboard.ver'])->get($this->urlTenant('admin/medios-de-pago'))->assertRedirect();
        $this->put($this->urlTenant('admin/medios-de-pago'), $this->formularioDeMedios([
            $this->ids['efectivo'] => ['activo' => 1],
        ]))->assertRedirect();
        $this->assertFalse($this->enTenant(function () { return MedioDePago::find($this->ids['efectivo'])->activo; }));

        // Con "ver" sola: entra, pero no puede guardar ni borrar.
        $this->usuario(['medios_pago.ver'])->get($this->urlTenant('admin/medios-de-pago'))->assertOk()->assertDontSee('Agregalo');
        $this->delete($this->urlTenant('admin/medios-de-pago/' . $this->ids['efectivo']))->assertRedirect();
        $this->assertNotNull($this->enTenant(function () { return MedioDePago::find($this->ids['efectivo']); }));

        // El menú la muestra sólo a quien puede verla.
        $this->usuario()->get($this->urlTenant('admin'))->assertSee('admin/medios-de-pago', false);
        $this->usuario(['dashboard.ver'])->get($this->urlTenant('admin'))->assertDontSee('admin/medios-de-pago', false);
    }

    /** @test */
    public function los_logos_vienen_puestos_se_eligen_en_el_panel_y_se_ven_en_el_checkout()
    {
        // Cada logo que se ofrece tiene su archivo.
        foreach (array_keys(MedioDePago::LOGOS) as $clave) {
            $this->assertFileExists(public_path('img/medios-pago/' . $clave . '.svg'));
        }

        // De fábrica: las tarjetas y Mercado Pago con sus logos; el efectivo, con su dibujo.
        $this->enTenant(function () {
            $this->assertSame(['visa', 'mastercard', 'amex'], MedioDePago::find($this->ids['credito'])->logos);
            $this->assertSame(['mercadopago'], MedioDePago::where('nombre', 'Mercado Pago')->first()->logos);
            $this->assertNull(MedioDePago::find($this->ids['efectivo'])->logos);
        });

        // Se eligen en el panel. Lo desconocido o repetido se descarta; sin ninguno marcado no llega el campo: queda sin logos.
        $this->usuario()->get($this->urlTenant('admin/medios-de-pago'))->assertOk()
            ->assertSee('Logos que ve tu cliente')->assertSee('img/medios-pago/visa.svg', false);
        $this->put($this->urlTenant('admin/medios-de-pago'), $this->formularioDeMedios([
            $this->ids['credito']  => ['activo' => 1, 'logos' => ['mastercard', 'visa', 'visa', '../../.env', '"><script>']],
            $this->ids['efectivo'] => ['activo' => 1],
        ]))->assertSessionHasNoErrors();
        $this->enTenant(function () {
            $this->assertSame(['mastercard', 'visa'], MedioDePago::find($this->ids['credito'])->logos);
            $this->assertNull(MedioDePago::where('nombre', 'Mercado Pago')->first()->logos);
        });

        // El checkout muestra los logos de la tarjeta y el dibujo del efectivo.
        $this->alCarrito($this->ids['aceite'], 1);
        $this->get($this->urlTenant('carrito/checkout'))->assertOk()
            ->assertSee('img/medios-pago/mastercard.svg', false)->assertSee('alt="Visa"', false)
            ->assertDontSee('img/medios-pago/amex.svg', false)
            ->assertSee('bi-cash-coin', false);
    }

    /** @test */
    public function el_cliente_elige_como_paga_y_el_pedido_guarda_el_descuento()
    {
        $this->configurar($this->ids['efectivo'], ['activo' => true, 'ajuste' => 'descuento', 'modo' => 'porcentaje', 'valor' => 10, 'detalle' => 'Alias: <b>mi.tienda</b>']);
        $this->configurar($this->ids['credito'], ['activo' => true, 'ajuste' => 'recargo', 'modo' => 'porcentaje', 'valor' => 15]);

        $this->alCarrito($this->ids['aceite'], 2);
        $this->alCarrito($this->ids['cigarrillos'], 1);

        // El carrito avisa que en efectivo hay descuento.
        $this->get($this->urlTenant('carrito'))->assertOk()->assertSee('Pagando con Efectivo: 10% de descuento');

        // El checkout ofrece los dos, con el total de cada uno ya calculado; el detalle va escapado.
        $this->get($this->urlTenant('carrito/checkout'))->assertOk()
            ->assertSee('¿Cómo vas a pagar?')->assertSee('10% de descuento')->assertSee('15% de recargo')
            ->assertSee('4.500,00')       // 5.000 - 10%
            ->assertSee('5.750,00')       // 5.000 + 15%
            ->assertSee('Alias: &lt;b&gt;mi.tienda&lt;/b&gt;', false);

        // Sin elegir, o eligiendo uno apagado: no se manda.
        $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente())->assertSessionHasErrors('medio_pago_id');
        $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $this->enTenant(function () { return MedioDePago::where('nombre', 'Mercado Pago')->value('id'); })]))
            ->assertSessionHasErrors('medio_pago_id');
        $this->assertSame(0, $this->enTenant(function () { return Pedido::count(); }));

        $respuesta = $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $this->ids['efectivo']]))->assertRedirect();
        $mensaje = $this->mensajeDe($respuesta);
        $this->assertStringContainsString('Subtotal $: 5.000,00', $mensaje);
        $this->assertStringContainsString('Descuento por pagar con Efectivo: -$500,00', $mensaje);
        $this->assertStringContainsString('*Total $: 4.500,00*', $mensaje);
        $this->assertStringContainsString('*Forma de pago:* Efectivo', $mensaje);

        $pedido = $this->ultimoPedido();
        $this->assertSame($this->ids['efectivo'], (int) $pedido->medio_pago_id);
        $this->assertSame('Efectivo', $pedido->medio_pago_nombre);
        $this->assertSame('descuento', $pedido->medio_pago_regla['ajuste']);
        $this->assertSame('4500.00', $pedido->totales->first()->total);
        $this->assertSame('-500.00', $pedido->totales->first()->ajuste);
        $this->assertSame(['-100.00', '-300.00'], $pedido->items->sortBy('id')->pluck('ajuste_unitario')->values()->all());
        // El precio del ítem sigue siendo el de lista: el descuento va aparte.
        $this->assertSame('1000.00', $pedido->items->sortBy('id')->first()->precio_unitario);

        // El panel lo muestra, con subtotal y descuento.
        $this->usuario()->get($this->urlTenant('admin/pedidos/' . $pedido->id))->assertOk()
            ->assertSee('Forma de pago')->assertSee('Efectivo')->assertSee('Subtotal')->assertSee('-$500,00')->assertSee('4.500,00');

        // Si después se cambia el descuento, el pedido no cambia.
        $this->configurar($this->ids['efectivo'], ['valor' => 50]);
        $this->assertSame('4500.00', $this->ultimoPedido()->totales->first()->total);
    }

    /** @test */
    public function el_ajuste_del_producto_manda_sobre_el_general()
    {
        $this->configurar($this->ids['efectivo'], ['activo' => true, 'ajuste' => 'descuento', 'modo' => 'porcentaje', 'valor' => 10]);

        // Desde el formulario del producto: los cigarrillos no tienen descuento en efectivo.
        $cigarrillos = $this->enTenant(function () { return Producto::find($this->ids['cigarrillos']); });
        $this->usuario()->get($this->urlTenant('admin/productos/' . $cigarrillos->id . '/edit'))->assertOk()
            ->assertSee('Descuento o recargo según cómo pague')->assertSee('Como todos (10% de descuento)');
        $this->put($this->urlTenant('admin/productos/' . $cigarrillos->id), [
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => 'Cigarrillos', 'precio' => 3000, 'moneda_id' => $this->ids['ars'],
            'disponible' => 1, 'medios_pago_enviados' => 1,
            'medios_pago' => [$this->ids['efectivo'] => ['ajuste' => 'ninguno', 'modo' => 'porcentaje', 'valor' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->enTenant(function () { return Producto::find($this->ids['cigarrillos'])->mediosDePago()->count(); }));

        $this->alCarrito($this->ids['aceite'], 2);
        $this->alCarrito($this->ids['cigarrillos'], 1);
        $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $this->ids['efectivo']]))->assertRedirect();

        // 2 x 1.000 con 10% = 1.800; cigarrillos 3.000 sin descuento.
        $this->assertSame('4800.00', $this->ultimoPedido()->totales->first()->total);

        // La ficha dice cuánto sale con cada medio, con el ajuste que corresponde a cada producto.
        // Los que no cambian el precio también se ven (la tarjeta, al precio de siempre).
        $this->configurar($this->ids['credito'], ['activo' => true]);
        $aceite = $this->enTenant(function () { return Producto::find($this->ids['aceite']); });
        auth()->logout();
        $this->get($this->urlTenant('producto/' . $aceite->slugUrl() . '/' . $aceite->id))->assertOk()
            ->assertSee('Medios de pago')->assertSeeInOrder(['Efectivo', '10% de descuento', '$900,00', 'Tarjeta de crédito', '$1.000,00'])
            ->assertSee('img/medios-pago/visa.svg', false);
        // Los cigarrillos no tienen descuento con ningún medio: una sola línea con los medios, sin precios repetidos.
        $this->get($this->urlTenant('producto/' . $cigarrillos->slugUrl() . '/' . $cigarrillos->id))->assertOk()
            ->assertSee('Medios de pago')->assertSee('Efectivo')->assertSee('Tarjeta de crédito')
            ->assertDontSee('10% de descuento')->assertDontSee('medios-ficha-precio', false);
        $this->configurar($this->ids['credito'], ['activo' => false]);

        // Volver a "Como todos" borra el ajuste propio; un formulario sin la sección no lo toca.
        $this->usuario()->put($this->urlTenant('admin/productos/' . $cigarrillos->id), [
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => 'Cigarrillos', 'precio' => 3000, 'moneda_id' => $this->ids['ars'], 'disponible' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->enTenant(function () { return Producto::find($this->ids['cigarrillos'])->mediosDePago()->count(); }));
        $this->put($this->urlTenant('admin/productos/' . $cigarrillos->id), [
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => 'Cigarrillos', 'precio' => 3000, 'moneda_id' => $this->ids['ars'],
            'disponible' => 1, 'medios_pago_enviados' => 1,
            'medios_pago' => [$this->ids['efectivo'] => ['ajuste' => 'general']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->enTenant(function () { return Producto::find($this->ids['cigarrillos'])->mediosDePago()->count(); }));

        // Un descuento sin cuánto, o de más del 100%, se frena con un mensaje claro.
        $this->put($this->urlTenant('admin/productos/' . $cigarrillos->id), [
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => 'Cigarrillos', 'precio' => 3000, 'moneda_id' => $this->ids['ars'],
            'disponible' => 1, 'medios_pago_enviados' => 1,
            'medios_pago' => [$this->ids['efectivo'] => ['ajuste' => 'descuento', 'modo' => 'porcentaje', 'valor' => '']],
        ])->assertSessionHasErrors('medios_pago.' . $this->ids['efectivo'] . '.valor');
        $this->put($this->urlTenant('admin/productos/' . $cigarrillos->id), [
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => 'Cigarrillos', 'precio' => 3000, 'moneda_id' => $this->ids['ars'],
            'disponible' => 1, 'medios_pago_enviados' => 1,
            'medios_pago' => [$this->ids['efectivo'] => ['ajuste' => 'descuento', 'modo' => 'porcentaje', 'valor' => 101]],
        ])->assertSessionHasErrors('medios_pago.' . $this->ids['efectivo'] . '.valor');
    }

    /** @test */
    public function el_monto_fijo_es_uno_por_compra_y_el_total_nunca_es_negativo()
    {
        $this->configurar($this->ids['credito'], ['activo' => true, 'ajuste' => 'recargo', 'modo' => 'monto', 'valor' => 500]);
        $this->alCarrito($this->ids['aceite'], 3);
        $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $this->ids['credito']]))->assertRedirect();
        $pedido = $this->ultimoPedido();
        $this->assertSame('3500.00', $pedido->totales->first()->total);
        $this->assertTrue($pedido->medio_pago_regla['fijo_aplica']);

        $this->configurar($this->ids['credito'], ['ajuste' => 'descuento', 'valor' => 99999]);
        $this->alCarrito($this->ids['aceite'], 1);
        $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $this->ids['credito']]))->assertRedirect();
        $this->assertSame('0.00', $this->ultimoPedido()->totales->first()->total);
    }

    /** @test */
    public function editar_el_pedido_en_el_panel_respeta_el_descuento_con_que_se_hizo()
    {
        $this->configurar($this->ids['efectivo'], ['activo' => true, 'ajuste' => 'descuento', 'modo' => 'porcentaje', 'valor' => 10]);
        $this->alCarrito($this->ids['aceite'], 1);
        $this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $this->ids['efectivo']]))->assertRedirect();
        $pedido = $this->ultimoPedido();
        $item = $pedido->items->first();

        // Cambia el descuento general después del pedido: no le importa a este pedido.
        $this->configurar($this->ids['efectivo'], ['valor' => 50]);

        // Más cantidad: el ajuste por unidad se mantiene (3 x 900).
        $this->usuario()->put($this->urlTenant('admin/pedidos/' . $pedido->id . '/productos/' . $item->id), ['cantidad' => 3])->assertRedirect();
        $this->assertSame('2700.00', $this->ultimoPedido()->totales->first()->total);
        $this->assertSame('-300.00', $this->ultimoPedido()->totales->first()->ajuste);

        // Un producto agregado desde el panel usa la regla con la que se hizo el pedido (10%).
        $this->post($this->urlTenant('admin/pedidos/' . $pedido->id . '/productos'), ['producto_id' => $this->ids['cigarrillos'], 'cantidad' => 1])->assertRedirect();
        $pedido = $this->ultimoPedido();
        $this->assertSame('-300.00', $pedido->items->firstWhere('producto_id', $this->ids['cigarrillos'])->ajuste_unitario);
        $this->assertSame('5400.00', $pedido->totales->first()->total);   // 2.700 + 2.700

        // Confirmar no cambia los montos.
        $this->post($this->urlTenant('admin/pedidos/' . $pedido->id . '/confirmar'))->assertRedirect();
        $this->assertSame('5400.00', $this->ultimoPedido()->totales->first()->total);
    }

    /** @test */
    public function una_plantilla_con_la_variable_medio_pago_la_usa_en_su_lugar()
    {
        $this->configurar($this->ids['efectivo'], ['activo' => true]);
        $this->enTenant(function () {
            \App\Models\Configuracion::establecer('template_whatsapp', "Pedido #{pedido_id}\nPaga con: {medio_pago}\n{productos}\n{total}", 'Plantilla');
        });
        $this->alCarrito($this->ids['aceite'], 1);
        $mensaje = $this->mensajeDe($this->post($this->urlTenant('carrito/enviar'), $this->datosDelCliente(['medio_pago_id' => $this->ids['efectivo']])));

        $this->assertStringContainsString('Paga con: Efectivo', $mensaje);
        $this->assertStringNotContainsString('Forma de pago', $mensaje);
    }
}
