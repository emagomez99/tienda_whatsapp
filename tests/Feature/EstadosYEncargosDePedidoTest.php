<?php

namespace Tests\Feature;

use App\Models\Moneda;
use App\Models\Pedido;
use App\Models\PedidoEstado;
use App\Models\PedidoProducto;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\StockMovimiento;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\PermisoSeeder;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * Los estados de los pedidos (una lista que la tienda cambia, atada a la etapa del
 * stock), "pagado", y lo que queda "por encargar" de un producto que se pide sin stock.
 */
class EstadosYEncargosDePedidoTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testestadosped';
    const TENANT_DOMAIN = 'testestadosped.test';

    /** @var array */
    private $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            (new PermisoSeeder())->run();
            $this->ids['proveedor'] = Proveedor::create(['nombre' => 'Perfumes SA'])->id;
            $this->ids['moneda'] = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id;
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function admin()
    {
        $usuario = $this->enTenant(function () {
            return User::firstOrCreate(['email' => 'duenio@' . self::TENANT_DOMAIN], ['name' => 'Dueño', 'password' => bcrypt('secreto'), 'is_admin' => true, 'activo' => true]);
        });

        return $this->actingAs($usuario);
    }

    /** Un producto suelto; con $porEncargue se puede pedir sin stock. */
    private function producto(string $nombre, int $stock, bool $porEncargue = false): Producto
    {
        return Producto::create([
            'proveedor_id' => $this->ids['proveedor'], 'descripcion' => $nombre, 'precio' => 1000,
            'moneda_id' => $this->ids['moneda'], 'disponible' => true, 'stock' => $stock, 'por_encargue' => $porEncargue,
        ]);
    }

    /** Un pedido pendiente que lleva $cantidad del producto: [id del pedido, id del producto]. */
    private function pedidoDe(string $producto, int $stock, int $cantidad, bool $porEncargue = false): array
    {
        return $this->enTenant(function () use ($producto, $stock, $cantidad, $porEncargue) {
            $producto = $this->producto($producto, $stock, $porEncargue);
            $pedido = Pedido::create(['nombre' => 'Juan', 'apellido' => '', 'email' => '', 'celular' => '', 'estado' => 'pendiente']);
            $pedido->agregarProducto($producto, $cantidad);

            return [$pedido->id, $producto->id];
        });
    }

    private function url(int $pedidoId, string $resto = ''): string
    {
        return $this->urlTenant('admin/pedidos/' . $pedidoId . $resto);
    }

    private function stock(int $productoId): int
    {
        return $this->enTenant(function () use ($productoId) { return (int) Producto::find($productoId)->stock; });
    }

    private function item(int $pedidoId): PedidoProducto
    {
        return $this->enTenant(function () use ($pedidoId) { return PedidoProducto::where('pedido_id', $pedidoId)->first(); });
    }

    private function estado(string $nombre): PedidoEstado
    {
        return $this->enTenant(function () use ($nombre) { return PedidoEstado::where('nombre', $nombre)->firstOrFail(); });
    }

    private function estadoDe(int $pedidoId): string
    {
        return $this->enTenant(function () use ($pedidoId) { return Pedido::find($pedidoId)->pedidoEstado->nombre; });
    }

    private function sumarStock(int $productoId, int $cuanto): void
    {
        $this->enTenant(function () use ($productoId, $cuanto) {
            Producto::find($productoId)->registrarMovimiento($cuanto, StockMovimiento::TIPO_AJUSTE_MANUAL, 'Llegó del proveedor');
        });
    }

    /** @test */
    public function el_estado_sigue_a_la_etapa_al_confirmar_y_al_cancelar()
    {
        [$pedidoId, $productoId] = $this->pedidoDe('Gorra', 10, 3);
        $this->assertSame('Pendiente', $this->estadoDe($pedidoId));

        $this->admin()->post($this->url($pedidoId, '/confirmar'))->assertSessionHas('success');
        $this->assertSame('Confirmado', $this->estadoDe($pedidoId));

        $this->patch($this->url($pedidoId, '/estado'), ['pedido_estado_id' => $this->estado('Entregado')->id])
            ->assertSessionHas('success', 'El pedido #' . $pedidoId . ' ahora está «Entregado».');
        $this->assertSame('Entregado', $this->estadoDe($pedidoId));
        $this->assertSame(7, $this->stock($productoId), 'Cambiar de estado no toca el stock.');

        $this->post($this->url($pedidoId, '/cancelar'))->assertSessionHas('success');
        $this->assertSame('Cancelado', $this->estadoDe($pedidoId));
        $this->assertSame(10, $this->stock($productoId));
    }

    /** @test */
    public function el_estado_solo_cambia_dentro_de_su_etapa()
    {
        [$pedidoId] = $this->pedidoDe('Gorra', 10, 1);

        $this->admin()->patch($this->url($pedidoId, '/estado'), ['pedido_estado_id' => $this->estado('Entregado')->id])
            ->assertSessionHas('error', function ($m) { return strpos($m, 'Primero confirmalo') === 0; });
        $this->assertSame('Pendiente', $this->estadoDe($pedidoId));

        $this->post($this->url($pedidoId, '/confirmar'));
        $this->patch($this->url($pedidoId, '/estado'), ['pedido_estado_id' => $this->estado('Entregado')->id])->assertSessionHas('success');
        $this->patch($this->url($pedidoId, '/estado'), ['pedido_estado_id' => $this->estado('Pendiente')->id])->assertSessionHas('error');
        $this->patch($this->url($pedidoId, '/estado'), ['pedido_estado_id' => $this->estado('Cancelado')->id])
            ->assertSessionHas('error', 'Para cancelarlo usá el botón «Cancelar»: así el stock vuelve.');
        $this->assertSame('Entregado', $this->estadoDe($pedidoId));

        // Y el modelo tampoco lo deja, por si algo lo cambia por otro lado.
        $this->enTenant(function () use ($pedidoId) {
            $this->expectException(\LogicException::class);
            Pedido::find($pedidoId)->update(['pedido_estado_id' => PedidoEstado::deBase('pendiente')->id]);
        });
    }

    /** @test */
    public function marcar_pagado_guarda_cuando_y_se_puede_filtrar()
    {
        [$pagaId] = $this->pedidoDe('Gorra', 10, 1);
        [$debeId] = $this->pedidoDe('Remera', 10, 1);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10));
        $this->admin()->patch($this->url($pagaId, '/pagado'), ['pagado' => 1])->assertSessionHas('success', 'Pedido #' . $pagaId . ' marcado como pagado.');
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10));
        $this->patch($this->url($pagaId, '/pagado'), ['pagado' => 1]);
        $this->assertSame('2026-12-01', $this->enTenant(function () use ($pagaId) { return Pedido::find($pagaId)->pagado_at->toDateString(); }),
            'Volver a marcarlo no cambia cuándo pagó.');

        $sinPagar = $this->get($this->urlTenant('admin/pedidos?pago=no&desde=&hasta='))->assertOk()->viewData('pedidos');
        $this->assertSame([$debeId], $sinPagar->pluck('id')->all());

        $this->patch($this->url($pagaId, '/pagado'), ['pagado' => 0])->assertSessionHas('success', 'Se quitó la marca de pagado del pedido #' . $pagaId . '.');
        $this->assertFalse($this->enTenant(function () use ($pagaId) { return Pedido::find($pagaId)->estaPagado(); }));
    }

    /** @test */
    public function lo_que_no_hay_queda_por_encargar_y_se_toma_cuando_llega()
    {
        [$pedidoId, $productoId] = $this->pedidoDe('Perfume', 2, 5, true);

        $this->admin()->post($this->url($pedidoId, '/confirmar'))->assertSessionHas('success');
        $this->assertSame(0, $this->stock($productoId));
        $item = $this->item($pedidoId);
        $this->assertSame(3, $item->por_encargar);
        $this->get($this->url($pedidoId))->assertOk()->assertSee('Faltan 3: por encargar')->assertDontSee('del stock</button>', false);

        $this->post($this->url($pedidoId, '/productos/' . $item->id . '/tomar-stock'))
            ->assertSessionHas('error', function ($m) { return strpos($m, 'Todavía no hay stock') === 0; });

        // Llegan 2: se toman, falta 1.
        $this->sumarStock($productoId, 2);
        $this->get($this->url($pedidoId))->assertSee('Tomar 2 del stock');
        $this->post($this->url($pedidoId, '/productos/' . $item->id . '/tomar-stock'))
            ->assertSessionHas('success', 'Se tomaron 2 del stock. Todavía faltan 1.');
        $this->assertSame(0, $this->stock($productoId));
        $this->assertSame(1, $this->item($pedidoId)->por_encargar);

        // Llegan 5: se toma el que faltaba y quedan 4.
        $this->sumarStock($productoId, 5);
        $this->post($this->url($pedidoId, '/productos/' . $item->id . '/tomar-stock'))
            ->assertSessionHas('success', 'Se tomaron 1 del stock. Ya no falta nada.');
        $this->assertSame(4, $this->stock($productoId));
        $this->assertSame(0, $this->item($pedidoId)->por_encargar);
    }

    /** @test */
    public function cambiar_la_cantidad_reparte_entre_el_stock_y_lo_encargado()
    {
        [$pedidoId, $productoId] = $this->pedidoDe('Perfume', 2, 5, true);
        $this->admin()->post($this->url($pedidoId, '/confirmar'));
        $itemId = $this->item($pedidoId)->id;

        // De 5 a 4: primero se deja de encargar uno; el stock no cambia.
        $this->put($this->url($pedidoId, '/productos/' . $itemId), ['cantidad' => 4])->assertSessionHas('success');
        $this->assertSame([0, 2], [$this->stock($productoId), $this->item($pedidoId)->por_encargar]);

        // De 4 a 1: se dejan de encargar 2 y vuelve 1 al stock (se habían descontado 2).
        $this->put($this->url($pedidoId, '/productos/' . $itemId), ['cantidad' => 1]);
        $this->assertSame([1, 0], [$this->stock($productoId), $this->item($pedidoId)->por_encargar]);

        // De 1 a 3: sale el que hay y falta 1.
        $this->put($this->url($pedidoId, '/productos/' . $itemId), ['cantidad' => 3]);
        $this->assertSame([0, 1], [$this->stock($productoId), $this->item($pedidoId)->por_encargar]);
    }

    /** @test */
    public function cancelar_o_quitar_devuelve_solo_lo_que_se_desconto()
    {
        [$pedidoId, $productoId] = $this->pedidoDe('Perfume', 2, 5, true);
        $this->admin()->post($this->url($pedidoId, '/confirmar'));
        $this->post($this->url($pedidoId, '/cancelar'))->assertSessionHas('success')->assertSessionMissing('warning');
        $this->assertSame(2, $this->stock($productoId), 'Antes no volvía nada; tampoco tienen que volver 5.');

        [$otroId, $otroProductoId] = $this->pedidoDe('Crema', 1, 4, true);
        $this->post($this->url($otroId, '/confirmar'));
        $this->delete($this->url($otroId, '/productos/' . $this->item($otroId)->id))->assertSessionHas('success', 'Ítem eliminado y stock restaurado.');
        $this->assertSame(1, $this->stock($otroProductoId));
    }

    /** @test */
    public function la_lista_de_estados_se_cambia_y_los_fijos_no_se_borran()
    {
        // De fábrica, los justos, cada uno con su ícono.
        $this->assertSame(
            ['Pendiente' => 'bi-hourglass-split', 'Confirmado' => 'bi-check-circle', 'Entregado' => 'bi-check2-all', 'Cancelado' => 'bi-x-circle'],
            $this->enTenant(function () { return PedidoEstado::enOrden()->pluck('icono', 'nombre')->all(); })
        );
        $this->admin()->get($this->urlTenant('admin/estados-de-pedidos'))->assertOk()->assertSee('Entregado');

        // Uno nuevo de "después de confirmar" queda antes de Cancelado.
        $this->post($this->urlTenant('admin/estados-de-pedidos'), ['nombre' => 'En preparación', 'etapa' => 'confirmado', 'color' => 'naranja', 'icono' => 'bi-box-seam'])
            ->assertSessionHas('success');
        $this->assertSame('bi-box-seam', $this->estado('En preparación')->icono);
        $this->assertSame(
            ['Pendiente', 'Confirmado', 'Entregado', 'En preparación', 'Cancelado'],
            $this->enTenant(function () { return PedidoEstado::enOrden()->pluck('nombre')->all(); })
        );
        $this->post($this->urlTenant('admin/estados-de-pedidos'), ['nombre' => 'en preparación ', 'etapa' => 'confirmado', 'color' => 'gris'])
            ->assertSessionHasErrors('nombre');

        [$pedidoId] = $this->pedidoDe('Gorra', 10, 1);
        $this->post($this->url($pedidoId, '/confirmar'));
        $this->patch($this->url($pedidoId, '/estado'), ['pedido_estado_id' => $this->estado('En preparación')->id]);

        // Nombre y color de todos juntos.
        $pendiente = $this->estado('Pendiente');
        $todos = $this->enTenant(function () { return PedidoEstado::enOrden(); });
        $filas = [];
        foreach ($todos as $e) {
            $filas[$e->id] = ['nombre' => $e->id === $pendiente->id ? 'Nuevo' : $e->nombre, 'color' => $e->id === $pendiente->id ? 'verde' : $e->color];
        }
        $this->put($this->urlTenant('admin/estados-de-pedidos'), ['estados' => $filas])->assertSessionHas('success');
        $this->assertSame(['Nuevo', 'verde'], $this->enTenant(function () use ($pendiente) { $e = $pendiente->fresh(); return [$e->nombre, $e->color]; }));

        // Uno fijo no se borra.
        $this->delete($this->urlTenant('admin/estados-de-pedidos/' . $pendiente->id))->assertSessionHas('error');
        $this->assertTrue($this->enTenant(function () use ($pendiente) { return PedidoEstado::whereKey($pendiente->id)->exists(); }));

        // Otro sí: su pedido vuelve a Confirmado.
        $this->delete($this->urlTenant('admin/estados-de-pedidos/' . $this->estado('En preparación')->id))
            ->assertSessionHas('success', 'Se borró «En preparación». Su pedido pasó a «Confirmado».');
        $this->assertSame('Confirmado', $this->estadoDe($pedidoId));
    }

    /** @test */
    public function volver_lleva_a_la_lista_con_sus_filtros_aunque_se_haya_hecho_algo_en_el_pedido()
    {
        [$pedidoId] = $this->pedidoDe('Gorra', 10, 1);
        // En orden alfabético: así la guarda Laravel (fullUrl ordena los parámetros).
        $lista = $this->urlTenant('admin/pedidos?' . http_build_query(['buscar' => 'juan', 'desde' => '', 'hasta' => '', 'pago' => 'no']));

        $this->admin()->get($lista)->assertOk();
        $this->patch($this->url($pedidoId, '/pagado'), ['pagado' => 1]);
        $this->get($this->url($pedidoId))->assertOk()
            ->assertSee('href="' . e($lista) . '"', false);

        // Sin haber pasado por la lista, la de siempre.
        $this->flushSession();
        $this->admin()->get($this->url($pedidoId))->assertOk()
            ->assertSee('href="' . $this->urlTenant('admin/pedidos') . '" class="btn btn-outline-secondary" title="Volver a la lista"', false);
    }

    /** @test */
    public function el_menu_de_la_lista_ofrece_lo_que_corresponde_y_vuelve_a_la_lista()
    {
        [$pendienteId] = $this->pedidoDe('Gorra', 10, 1);
        [$sinStockId] = $this->pedidoDe('Remera', 1, 1);
        $lista = $this->urlTenant('admin/pedidos?' . http_build_query(['buscar' => 'juan', 'desde' => '', 'hasta' => '']));

        // Pendiente: confirmar; todavía no "Marcar como entregado" (eso es después de confirmar).
        $html = $this->admin()->get($lista)->assertOk()->getContent();
        $this->assertStringContainsString('Marcar pago como recibido', $html);
        $this->assertStringContainsString('Confirmar pedido', $html);
        $this->assertStringNotContainsString('Marcar como entregado', $html);

        // Confirmar desde la lista vuelve a la lista, con sus filtros.
        $this->post($this->url($pendienteId, '/confirmar'), ['volver' => 'lista'])->assertRedirect($lista);
        $this->get($lista)->assertSee('Marcar como entregado');
        $this->patch($this->url($pendienteId, '/estado'), ['volver' => 'lista', 'pedido_estado_id' => $this->estado('Entregado')->id])
            ->assertRedirect($lista);
        $this->assertSame('Entregado', $this->estadoDe($pendienteId));
        // Entregado: no ofrece volver atrás (eso se corrige desde el pedido).
        $this->get($lista)->assertDontSee('Marcar como confirmado');

        // Si falta stock, al pedido: ahí se ve qué falta.
        $this->enTenant(function () { Producto::where('descripcion', 'Remera')->update(['stock' => 0]); });
        $this->post($this->url($sinStockId, '/confirmar'), ['volver' => 'lista'])->assertRedirect($this->url($sinStockId));

        // Sin volver=lista (desde el pedido), al pedido, como siempre.
        $this->patch($this->url($pendienteId, '/pagado'), ['pagado' => 1])->assertRedirect($this->url($pendienteId));
    }

    /** @test */
    public function la_pestana_por_cobrar_muestra_los_confirmados_sin_pagar()
    {
        [$pendienteId] = $this->pedidoDe('Gorra', 10, 1);
        [$debeId] = $this->pedidoDe('Remera', 10, 1);
        [$pagoId] = $this->pedidoDe('Buzo', 10, 1);
        [$canceladoId] = $this->pedidoDe('Media', 10, 1);
        $this->admin()->post($this->url($debeId, '/confirmar'));
        $this->post($this->url($pagoId, '/confirmar'));
        $this->patch($this->url($pagoId, '/pagado'), ['pagado' => 1]);
        $this->post($this->url($canceladoId, '/cancelar'));

        $respuesta = $this->get($this->urlTenant('admin/pedidos?vista=por-cobrar&desde=&hasta='))->assertOk()
            ->assertSee('Por cobrar');
        // Ni el pendiente (todavía no es una venta), ni el pagado, ni el cancelado.
        $this->assertSame([$debeId], $respuesta->viewData('pedidos')->pluck('id')->all());
        $this->assertSame(1, $respuesta->viewData('porCobrar'));
        $this->assertTrue($respuesta->viewData('verPorCobrar'));

        // La tarjeta de Inicio cuenta lo mismo y lleva a esta pestaña.
        $this->get($this->urlTenant('admin'))->assertOk()
            ->assertViewHas('pedidosStats', function ($stats) { return $stats['por_cobrar_pedidos'] === 1; })
            ->assertSee('vista=por-cobrar', false);
    }

    /** @test */
    public function las_pestanas_filtran_por_estado_y_el_tablero_por_etapa()
    {
        [$pendienteId] = $this->pedidoDe('Gorra', 10, 1);
        [$entregadoId] = $this->pedidoDe('Remera', 10, 1);
        [$confirmadoId] = $this->pedidoDe('Buzo', 10, 1);
        $this->admin()->post($this->url($entregadoId, '/confirmar'));
        $this->post($this->url($confirmadoId, '/confirmar'));
        $this->patch($this->url($entregadoId, '/estado'), ['pedido_estado_id' => $this->estado('Entregado')->id]);

        $ids = function ($parametros) {
            return $this->get($this->urlTenant('admin/pedidos?' . http_build_query($parametros + ['desde' => '', 'hasta' => ''])))
                ->assertOk()->viewData('pedidos')->pluck('id')->sort()->values()->all();
        };

        $this->assertSame([$entregadoId], $ids(['estado' => $this->estado('Entregado')->id]));
        // El tablero manda "confirmado": todos los confirmados, en cualquier paso.
        $this->assertSame([$entregadoId, $confirmadoId], $ids(['estado' => 'confirmado']));
        $this->get($this->urlTenant('admin/pedidos?estado=confirmado'))->assertSee('Todos los confirmados');
        // "pendiente" tiene un solo estado: es su pestaña.
        $respuesta = $this->get($this->urlTenant('admin/pedidos?estado=pendiente&desde=&hasta='));
        $this->assertSame([$pendienteId], $respuesta->viewData('pedidos')->pluck('id')->all());
        $this->assertSame('Pendiente', $respuesta->viewData('estadoElegido')->nombre);
    }
}
