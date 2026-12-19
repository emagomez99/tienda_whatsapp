<?php

namespace Tests\Feature;

use App\Models\MedioDePago;
use App\Models\Moneda;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\VariantesDeProducto;
use Illuminate\Support\Facades\DB;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * La tarjeta de la lista muestra el mejor precio según cómo pague ("$900,00 con
 * Transferencia"), como en Tiendanube: antes sólo se veía al entrar al producto.
 */
class MejorPrecioEnLaListaTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testmejorprecio';
    const TENANT_DOMAIN = 'testmejorprecio.test';

    /** @var array */
    private $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            // La migración crea los medios de siempre apagados: se arranca sin ninguno.
            MedioDePago::query()->delete();
            $this->ids['proveedor'] = Proveedor::create(['nombre' => 'Padel SA'])->id;
            $this->ids['moneda'] = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id;
        });
    }

    protected function tearDown(): void
    {
        $this->destruirTenantDePrueba();

        parent::tearDown();
    }

    private function producto(string $nombre, float $precio = 1000): Producto
    {
        return $this->enTenant(function () use ($nombre, $precio) {
            return Producto::create([
                'proveedor_id' => $this->ids['proveedor'], 'descripcion' => $nombre, 'precio' => $precio,
                'moneda_id' => $this->ids['moneda'], 'disponible' => true, 'stock' => 5,
            ]);
        });
    }

    private function medio(string $nombre, string $ajuste, float $valor, string $modo = 'porcentaje', int $orden = 1): MedioDePago
    {
        return $this->enTenant(function () use ($nombre, $ajuste, $valor, $modo, $orden) {
            return MedioDePago::create(['nombre' => $nombre, 'icono' => 'bi-bank', 'activo' => true,
                'ajuste' => $ajuste, 'modo' => $modo, 'valor' => $valor, 'orden' => $orden]);
        });
    }

    private function lista(): string
    {
        return $this->get($this->urlTenant('/'))->assertOk()->getContent();
    }

    /** @test */
    public function sin_un_medio_que_baje_el_precio_no_se_muestra_nada()
    {
        $this->producto('Paleta');
        $this->assertStringNotContainsString('producto-mejor-precio', $this->lista());

        // Un recargo no es un mejor precio, y un descuento fijo por compra no es el precio de un producto.
        $this->medio('Tarjeta de crédito', 'recargo', 10);
        $this->medio('Efectivo', 'descuento', 500, 'monto', 2);
        $this->assertStringNotContainsString('producto-mejor-precio', $this->lista());
    }

    /** @test */
    public function muestra_el_medio_que_mas_baja_el_precio()
    {
        $this->producto('Paleta');
        $this->medio('Transferencia', 'descuento', 10);
        $this->medio('Efectivo', 'descuento', 15, 'porcentaje', 2);
        $this->medio('Tarjeta de crédito', 'recargo', 10, 'porcentaje', 3);

        $html = $this->lista();
        $this->assertStringContainsString('$850,00', $html);
        $this->assertStringContainsString('con Efectivo', $html);
        $this->assertStringNotContainsString('con Transferencia', $html);
    }

    /** @test */
    public function respeta_el_ajuste_propio_del_producto_y_las_variantes()
    {
        $sinDescuento = $this->producto('Paleta sin descuento');
        $transferencia = $this->medio('Transferencia', 'descuento', 10);
        $this->enTenant(function () use ($sinDescuento, $transferencia) {
            DB::table('producto_medio_pago')->insert(['producto_id' => $sinDescuento->id, 'medio_pago_id' => $transferencia->id,
                'ajuste' => 'ninguno', 'modo' => 'porcentaje', 'valor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        });

        // Con variantes de precios distintos, sobre el "Desde": 900 - 10% = 810.
        $conTalles = $this->producto('Remera con talles', 0);
        $this->enTenant(function () use ($conTalles) {
            $conTalles->update(['precio' => 1000]);
            (new VariantesDeProducto())->sincronizar($conTalles, [
                ['valores' => ['Talle' => 'S'], 'stock' => 2, 'precio' => 900],
                ['valores' => ['Talle' => 'M'], 'stock' => 3],
            ]);
        });

        $html = $this->lista();
        $this->assertStringContainsString('Desde $810,00', $html);
        // Uno sólo tiene descuento (la remera): una sola cajita.
        $this->assertSame(1, substr_count($html, 'class="producto-mejor-precio"'));
    }

    /** @test */
    public function no_hace_una_consulta_por_tarjeta()
    {
        $this->medio('Transferencia', 'descuento', 10);
        $this->producto('Paleta 1');
        $this->producto('Paleta 2');
        $this->lista();
        $consultas = 0;
        DB::listen(function () use (&$consultas) { $consultas++; });
        $this->lista();
        $conDos = $consultas;

        foreach (range(3, 8) as $n) {
            $this->producto('Paleta ' . $n);
        }
        $consultas = 0;
        $html = $this->lista();

        $this->assertSame(8, substr_count($html, 'class="producto-mejor-precio"'));
        $this->assertSame($conDos, $consultas, 'Cada tarjeta sumaba consultas para el mejor precio.');
    }
}
