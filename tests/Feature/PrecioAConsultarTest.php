<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\Etiqueta;
use App\Models\MedioDePago;
use App\Models\Moneda;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\VariantesDeProducto;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * Un producto en 0 dice "Consultar precio" y se pregunta por WhatsApp en vez de ir al
 * carrito. Con los precios ocultos no aparece nada de eso y se pide como siempre.
 */
class PrecioAConsultarTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testconsultar';
    const TENANT_DOMAIN = 'testconsultar.test';

    /** @var Producto */
    private $pc;

    /** @var Producto */
    private $mouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            $proveedor = Proveedor::create(['nombre' => 'Mayorista'])->id;
            $moneda = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true, 'activa' => true, 'cotizacion' => 1])->id;
            $base = ['proveedor_id' => $proveedor, 'moneda_id' => $moneda, 'disponible' => true, 'stock' => 5];
            $this->pc = Producto::create($base + ['descripcion' => 'PC a medida', 'precio' => 0]);
            $this->mouse = Producto::create($base + ['descripcion' => 'Mouse', 'precio' => 1500]);
        });
        $this->ajuste('mostrar_precios', 'true');
        $this->ajuste('whatsapp_admin', '+54 9 291 555-1234');
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function ajuste(string $clave, string $valor): void
    {
        $this->enTenant(function () use ($clave, $valor) { Configuracion::establecer($clave, $valor, $clave); });
    }

    private function url(string $ruta): string
    {
        return 'http://' . self::TENANT_DOMAIN . $ruta;
    }

    private function ficha(Producto $producto): string
    {
        return $this->url('/producto/' . $producto->slug . '/' . $producto->id);
    }

    private function agregar(Producto $producto, array $datos = [])
    {
        return $this->post($this->url('/carrito/agregar/' . $producto->id), $datos + ['cantidad' => 1], ['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function pedir()
    {
        return $this->post($this->url('/carrito/enviar'), ['nombre' => 'Ana', 'apellido' => 'Paz', 'email' => 'ana@test.com', 'celular' => '291', 'direccion' => 'x', 'localidad' => 'x', 'provincia' => 'x', 'cp' => '8000']);
    }

    public function test_sin_precio_dice_consultar_y_lleva_a_whatsapp()
    {
        foreach ([$this->url('/'), $this->ficha($this->pc)] as $pagina) {
            $this->get($pagina)->assertOk()
                ->assertSee('Consultar precio')
                ->assertSee('Consultar por WhatsApp')
                ->assertSee('phone=5492915551234', false)
                ->assertDontSee('$0,00');
        }

        $this->get($this->ficha($this->mouse))->assertOk()->assertSee('$1.500,00')->assertDontSee('Consultar por WhatsApp');
    }

    public function test_sin_precio_no_entra_al_carrito()
    {
        $this->agregar($this->pc)->assertJson(['success' => false]);
        $this->agregar($this->mouse)->assertJson(['success' => true]);

        $this->get($this->url('/carrito'))->assertOk()->assertSee('Mouse')->assertDontSee('PC a medida');
    }

    public function test_uno_que_se_quedo_sin_precio_sale_del_carrito()
    {
        $this->agregar($this->mouse)->assertJson(['success' => true]);
        $this->enTenant(function () { $this->mouse->update(['precio' => 0]); });

        $this->get($this->url('/carrito'))->assertOk()->assertSee('ahora su precio se consulta por WhatsApp')->assertSee('Tu carrito está vacío');
    }

    public function test_con_los_precios_ocultos_no_cambia_nada()
    {
        $this->ajuste('mostrar_precios', 'false');

        foreach ([$this->url('/'), $this->ficha($this->pc)] as $pagina) {
            $this->get($pagina)->assertOk()
                ->assertDontSee('Consultar precio')
                ->assertDontSee('Consultar por WhatsApp')
                ->assertDontSee('A consultar</');
        }
        $this->agregar($this->pc)->assertJson(['success' => true]);
        $this->get($this->url('/carrito'))->assertOk()->assertSee('PC a medida')->assertDontSee('productos con precio a consultar');
    }

    public function test_sin_whatsapp_se_agrega_y_el_pedido_no_dice_cero()
    {
        $this->ajuste('whatsapp_admin', '');

        $this->get($this->ficha($this->pc))->assertOk()->assertSee('Consultar precio')->assertDontSee('Consultar por WhatsApp');
        $this->agregar($this->pc)->assertJson(['success' => true]);
        $this->agregar($this->mouse)->assertJson(['success' => true]);

        $this->get($this->url('/carrito'))->assertOk()->assertSee('A consultar')->assertSee('Sin contar los productos con precio a consultar')->assertDontSee('$0,00');

        $mensaje = rawurldecode($this->pedir()->assertRedirect()->headers->get('Location'));
        $this->assertStringContainsString('PC a medida x1 - A consultar', $mensaje);
        $this->assertStringContainsString('*Total $: 1.500,00*', $mensaje);
        $this->assertStringContainsString('sin contar los productos a consultar', $mensaje);
        $this->enTenant(function () { $this->assertSame(1, Pedido::count()); });
    }

    public function test_en_el_panel_se_elige_consultar()
    {
        $usuario = $this->enTenant(function () {
            (new PermisoSeeder())->run();
            return User::create(['email' => 'duenio@' . self::TENANT_DOMAIN, 'name' => 'Dueño', 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true]);
        });
        $this->actingAs($usuario);
        $marcado = 'value="' . Producto::MODO_PRECIO_CONSULTAR . '" checked';
        $datos = ['proveedor_id' => $this->mouse->proveedor_id, 'descripcion' => 'Mouse', 'moneda_id' => $this->mouse->moneda_id, 'disponible' => 1];

        // Uno en 0 se abre en "Consultar"; uno con precio o nuevo, no.
        $this->get($this->url('/admin/productos/' . $this->pc->id . '/edit'))->assertOk()->assertSee($marcado, false);
        $this->get($this->url('/admin/productos/' . $this->mouse->id . '/edit'))->assertOk()->assertDontSee($marcado, false);
        $this->get($this->url('/admin/productos/create'))->assertOk()->assertDontSee($marcado, false);

        // Elegirlo guarda el precio y la oferta, y se queda en el producto.
        $this->enTenant(function () { $this->mouse->update(['precio_oferta' => 1200]); });
        $this->put($this->url('/admin/productos/' . $this->mouse->id), $datos + ['modo_precio_venta' => Producto::MODO_PRECIO_CONSULTAR, '_back' => 'page=2'])
            ->assertSessionHasNoErrors()->assertRedirect($this->url('/admin/productos/' . $this->mouse->id . '/edit?_back=page%3D2'));
        $this->enTenant(function () {
            $mouse = $this->mouse->fresh();
            $this->assertTrue($mouse->sinPrecio());
            $this->assertSame(['1500.00', '1200.00', Producto::MODO_PRECIO_MANUAL], [$mouse->precio, $mouse->precio_oferta, $mouse->modo_precio_venta]);
        });
        $this->get($this->url('/admin/productos/' . $this->mouse->id . '/edit'))->assertOk()->assertSee($marcado, false)
            ->assertSee('Tu precio ($1.200,00) queda guardado')->assertSee('value="1500.00"', false);
        $this->get($this->url('/admin/productos'))->assertOk()->assertSee('Consultar');

        // En la tienda no se filtra por ningún lado.
        foreach ([$this->ficha($this->mouse), $this->url('/?buscar=mouse')] as $pagina) {
            $this->get($pagina)->assertOk()->assertSee('Consultar precio')
                ->assertDontSee('1.500')->assertDontSee('1.200')->assertDontSee('1500')->assertDontSee('1200.00');
        }
        $this->get($this->url('/?precio_desde=1&precio_hasta=5000'))->assertOk()->assertDontSee('Mouse');

        // Vuelve a "Precio fijo" y está publicado otra vez.
        $this->put($this->url('/admin/productos/' . $this->mouse->id), $datos + ['modo_precio_venta' => Producto::MODO_PRECIO_MANUAL, 'precio' => 1500, 'precio_oferta' => 1200])
            ->assertSessionHasNoErrors();
        $this->get($this->ficha($this->mouse))->assertOk()->assertSee('$1.200,00');

        // "Precio fijo" sin precio avisa y nombra la salida.
        $this->put($this->url('/admin/productos/' . $this->mouse->id), $datos + ['modo_precio_venta' => Producto::MODO_PRECIO_MANUAL, 'precio' => ''])
            ->assertSessionHasErrors('precio');
    }

    public function test_variantes_sin_precio_no_dicen_desde_cero()
    {
        $this->variantes(['256 GB' => 2000, '512 GB' => 3000, '1 TB' => null]);

        $html = $this->get($this->ficha($this->pc))->assertOk()->assertSee('Desde $2.000,00')->assertDontSee('$0,00')->getContent();
        $this->assertStringContainsString('btn-consultar-precio', $html);   // para cuando elija la de 1 TB

        [$conPrecio, $sinPrecio] = $this->enTenant(function () {
            $v = $this->pc->variantes()->get();
            return [$v[0]->id, $v[2]->id];
        });
        $this->agregar($this->pc, ['variante_id' => $sinPrecio])->assertJson(['success' => false]);
        $this->agregar($this->pc, ['variante_id' => $conPrecio])->assertJson(['success' => true]);
    }

    public function test_los_precios_ocultos_no_viajan_con_las_variantes()
    {
        $this->variantes(['256 GB' => 2000, '512 GB' => 3000]);
        $this->ajuste('mostrar_precios', 'false');

        $this->get($this->ficha($this->pc))->assertOk()->assertDontSee('2.000,00')->assertDontSee('3.000,00');
    }

    public function test_ordenar_y_filtrar_por_precio_no_lo_toma_como_gratis()
    {
        $this->get($this->url('/?orden=precio_menor'))->assertOk()->assertSeeInOrder(['Mouse', 'PC a medida']);
        $this->get($this->url('/?precio_hasta=5000'))->assertOk()->assertSee('Mouse')->assertDontSee('PC a medida');
    }

    public function test_por_margen_a_consultar_sigue_por_margen()
    {
        $usuario = $this->enTenant(function () {
            (new PermisoSeeder())->run();
            $this->mouse->update(['modo_precio_venta' => Producto::MODO_PRECIO_MARGEN, 'precio_compra' => 1000, 'margen_ganancia' => 50, 'moneda_compra_id' => $this->mouse->moneda_id]);
            return User::create(['email' => 'duenio@' . self::TENANT_DOMAIN, 'name' => 'Dueño', 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true]);
        });
        $this->actingAs($usuario)->put($this->url('/admin/productos/' . $this->mouse->id), [
            'proveedor_id' => $this->mouse->proveedor_id, 'descripcion' => 'Mouse', 'moneda_id' => $this->mouse->moneda_id, 'disponible' => 1,
            'moneda_compra_id' => $this->mouse->moneda_id, 'precio_compra' => 2000, 'margen_ganancia' => 50, 'modo_precio_venta' => Producto::MODO_PRECIO_CONSULTAR,
        ])->assertSessionHasNoErrors();

        $this->enTenant(function () {
            $mouse = $this->mouse->fresh();
            $this->assertTrue($mouse->esPrecioPorMargen() && $mouse->sinPrecio());
            $this->assertSame('3000.00', $mouse->precio);   // sigue al costo, sin publicarse
        });
    }

    public function test_a_consultar_no_muestra_descuentos_por_medio_de_pago()
    {
        $this->enTenant(function () {
            $efectivo = MedioDePago::firstOrCreate(['nombre' => 'Efectivo'], ['activo' => true]);
            $efectivo->update(['activo' => true]);
            foreach ([$this->pc, $this->mouse] as $producto) {
                $producto->mediosDePago()->syncWithoutDetaching([$efectivo->id => ['ajuste' => 'descuento', 'modo' => 'monto', 'valor' => 800]]);
            }
        });

        $this->get($this->ficha($this->mouse))->assertOk()->assertSee('de descuento por unidad');
        $this->get($this->ficha($this->pc))->assertOk()->assertSee('Consultar precio')->assertSee('Efectivo')
            ->assertDontSee('de descuento');
    }

    public function test_mayor_precio_tambien_los_deja_al_final()
    {
        $this->get($this->url('/?orden=precio_mayor'))->assertOk()->assertSeeInOrder(['Mouse', 'PC a medida']);
    }

    public function test_con_el_precio_en_las_variantes_ordena_y_filtra_por_el_desde()
    {
        $this->variantes(['256 GB' => 2000, '512 GB' => 3000]);   // el Mouse sale 1500

        $this->get($this->url('/?orden=precio_mayor'))->assertOk()->assertSeeInOrder(['PC a medida', 'Mouse']);
        $this->get($this->url('/?orden=precio_menor'))->assertOk()->assertSeeInOrder(['Mouse', 'PC a medida']);
        $this->get($this->url('/?precio_desde=1800&precio_hasta=2500'))->assertOk()->assertSee('PC a medida')->assertDontSee('Mouse');
        $this->get($this->url('/?precio_desde=2500'))->assertOk()->assertDontSee('PC a medida');
    }

    public function test_con_los_precios_ocultos_no_se_ordena_ni_filtra_por_precio()
    {
        $this->get($this->url('/'))->assertOk()->assertSee('Menor precio')->assertSee('aria-label="Precio desde"', false);

        $this->ajuste('mostrar_precios', 'false');
        $this->get($this->url('/'))->assertOk()
            ->assertDontSee('Menor precio')->assertDontSee('Mayor precio')
            ->assertDontSee('aria-label="Precio desde"', false)
            ->assertSee('Más nuevos');

        // Ni escribiéndolo en la dirección.
        $this->get($this->url('/?precio_hasta=1000&orden=precio_mayor'))->assertOk()
            ->assertSee('PC a medida')->assertSeeInOrder(['Mouse', 'PC a medida'])->assertDontSee('Hasta $1.000');
    }

    private function variantes(array $precios): void
    {
        $this->enTenant(function () use ($precios) {
            $id = Etiqueta::paraVariantes('Almacenamiento')->id;
            $lista = [];
            foreach ($precios as $valor => $precio) {
                $lista[] = ['valores' => [$id => $valor], 'codigo' => null, 'precio' => $precio, 'stock' => 2, 'activa' => true];
            }
            (new VariantesDeProducto())->sincronizar($this->pc, $lista);
        });
    }
}
