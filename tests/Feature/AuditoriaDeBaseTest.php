<?php

namespace Tests\Feature;

use App\Models\Moneda;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Models\Proveedor;
use App\Models\StockMovimiento;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\CreaTenantDePrueba;
use Tests\TestCase;

/**
 * Lo que salió de la auditoría de la base (dic-2026): índices que faltaban o que no
 * se usaban, el borrado en cascada de los productos de un proveedor, el orden en que
 * se bloquea el stock y las sugerencias de clientes.
 */
class AuditoriaDeBaseTest extends TestCase
{
    use CreaTenantDePrueba;

    const TENANT_ID     = 'testauditoria';
    const TENANT_DOMAIN = 'testauditoria.test';

    const MIGRACION = 'migrations/tenant/2026_12_24_000001_indices_y_proveedor_restrict.php';

    const INDICES = [
        'producto_etiqueta_etiqueta_id_producto_id_index',
        'producto_imagenes_producto_id_orden_index',
        'productos_descripcion_normalizada_index',
        'productos_moneda_id_index',
        'productos_proveedor_id_index',
    ];

    /** @var array */
    private $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearTenantDePrueba();
        $this->enTenant(function () {
            $this->ids['proveedor'] = Proveedor::create(['nombre' => 'Textil'])->id;
            $this->ids['moneda'] = Moneda::create(['nombre' => 'Peso', 'codigo' => 'ARS', 'simbolo' => '$', 'es_base' => true])->id;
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

    private function producto(string $nombre, string $codigo = null): Producto
    {
        $producto = Producto::create([
            'proveedor_id' => $this->ids['proveedor'], 'moneda_id' => $this->ids['moneda'], 'descripcion' => $nombre,
            'id_proveedor' => $codigo, 'precio' => 100, 'disponible' => true, 'stock' => 0,
        ]);
        $producto->registrarMovimiento(10, StockMovimiento::TIPO_AJUSTE_INICIAL);

        return $producto;
    }

    /** Un pedido con una unidad de cada producto, en ese orden. */
    private function pedidoDe(array $productos): Pedido
    {
        $pedido = Pedido::create(['nombre' => 'Ana', 'apellido' => 'Pérez', 'email' => '', 'celular' => '11', 'estado' => 'pendiente']);
        foreach ($productos as $producto) {
            $pedido->items()->create([
                'producto_id' => $producto->id, 'descripcion' => $producto->descripcion, 'precio_unitario' => 100,
                'cantidad' => 1, 'subtotal' => 100, 'moneda_id' => $this->ids['moneda'],
            ]);
        }

        return $pedido;
    }

    /** El plan que elige Postgres cuando recorrer la tabla entera no le conviene, como en una tienda grande. */
    private function plan($consulta): string
    {
        return DB::transaction(function () use ($consulta) {
            DB::statement('SET LOCAL enable_seqscan = off');

            return collect(DB::select('EXPLAIN ' . $consulta->toSql(), $consulta->getBindings()))->pluck('QUERY PLAN')->implode("\n");
        });
    }

    /** @return string[] cuáles de los índices de la migración existen */
    private function indices(): array
    {
        return DB::table('pg_indexes')->whereRaw('schemaname = current_schema()')->whereIn('indexname', self::INDICES)
            ->orderBy('indexname')->pluck('indexname')->all();
    }

    /** @test */
    public function borrar_un_proveedor_por_fuera_del_panel_no_se_lleva_sus_productos()
    {
        $this->enTenant(function () {
            $id = $this->producto('Remera')->id;

            try {
                DB::table('proveedores')->where('id', $this->ids['proveedor'])->delete();
                $this->fail('La base dejó borrar un proveedor con productos.');
            } catch (QueryException $e) {
                $this->assertSame('23503', (string) $e->getCode(), $e->getMessage());
            }
            $this->assertTrue(Producto::whereKey($id)->exists());

            // Uno sin productos se borra como siempre.
            $vacio = Proveedor::create(['nombre' => 'Sin productos']);
            $vacio->delete();
            $this->assertFalse(Proveedor::whereKey($vacio->id)->exists());
        });
    }

    /** @test */
    public function buscar_por_codigo_usa_el_indice_del_codigo()
    {
        $this->enTenant(function () {
            $id = $this->producto('Remera', 'REM-1')->id;
            $this->producto('Sin código');

            $this->assertStringContainsString('productos_codigo_unico', $this->plan(Producto::conCodigo('rem-1')->select('id', 'descripcion')));
            $this->assertSame([$id], Producto::conCodigo('  rem-1 ')->pluck('id')->all());
            $this->assertSame(0, Producto::conCodigo('')->count(), 'Un código vacío no es el de los que no tienen.');
        });
    }

    /** @test */
    public function las_fotos_y_el_nombre_repetido_se_buscan_por_indice()
    {
        $this->enTenant(function () {
            $producto = $this->producto('Remera');

            $this->assertStringContainsString('producto_imagenes_producto_id_orden_index',
                $this->plan(ProductoImagen::whereIn('producto_id', [$producto->id])));

            DB::enableQueryLog();
            $this->assertFalse($producto->fresh()->tieneDescripcionRepetida());
            $consulta = collect(DB::getQueryLog())->last();
            DB::disableQueryLog();
            $plan = DB::transaction(function () use ($consulta) {
                DB::statement('SET LOCAL enable_seqscan = off');
                // Sin el índice por id, que en una tabla de una fila cuesta lo mismo.
                return collect(DB::select('EXPLAIN ' . str_replace('"id" <> ?', '"id" + 0 <> ?', $consulta['query']), $consulta['bindings']))
                    ->pluck('QUERY PLAN')->implode("\n");
            });
            $this->assertStringContainsString('productos_descripcion_normalizada_index', $plan);

            $this->producto(' REMERA ');
            $this->assertTrue($producto->fresh()->tieneDescripcionRepetida());
        });
    }

    /** @test */
    public function la_migracion_se_puede_volver_atras_y_aplicar_de_nuevo()
    {
        $this->enTenant(function () {
            $migracion = require database_path(self::MIGRACION);
            $alBorrar = function () {
                return DB::selectOne("SELECT confdeltype AS t FROM pg_constraint
                    WHERE conname = 'productos_proveedor_id_foreign' AND connamespace = current_schema()::regnamespace")->t;
            };
            $this->assertSame(self::INDICES, $this->indices());
            $this->assertSame('r', $alBorrar());

            DB::transaction(function () use ($migracion) { $migracion->down(); });
            $this->assertSame([], $this->indices());
            $this->assertSame('c', $alBorrar());

            DB::transaction(function () use ($migracion) { $migracion->up(); });
            $this->assertSame(self::INDICES, $this->indices());
            $this->assertSame('r', $alBorrar());
        });
    }

    /**
     * Dos pedidos con los mismos productos en distinto orden se trababan entre sí: uno
     * tenía A y esperaba B, el otro al revés. Siempre en el mismo orden no puede pasar.
     *
     * @test
     */
    public function confirmar_y_cancelar_toman_el_stock_siempre_en_el_mismo_orden()
    {
        [$pedido, $a, $b, $c] = $this->enTenant(function () {
            $a = $this->producto('A');
            $b = $this->producto('B');
            $c = $this->producto('C');

            return [$this->pedidoDe([$c, $a, $b]), $a->id, $b->id, $c->id];
        });
        $orden = function (string $tipo) use ($pedido) {
            return $this->enTenant(function () use ($pedido, $tipo) {
                return StockMovimiento::where('pedido_id', $pedido->id)->where('tipo', $tipo)->orderBy('id')->pluck('producto_id')->all();
            });
        };

        $this->admin()->post($this->urlTenant("admin/pedidos/{$pedido->id}/confirmar"))->assertSessionHas('success');
        $this->assertSame([$a, $b, $c], $orden(StockMovimiento::TIPO_SALIDA_PEDIDO));

        $this->admin()->post($this->urlTenant("admin/pedidos/{$pedido->id}/cancelar"))->assertSessionHas('success');
        $this->assertSame([$a, $b, $c], $orden(StockMovimiento::TIPO_DEVOLUCION_PEDIDO));

        $this->enTenant(function () {
            $this->assertSame([10, 10, 10], Producto::orderBy('id')->pluck('stock')->all());
        });
    }

    /** @test */
    public function sugerir_clientes_no_carga_todos_los_pedidos_y_encuentra_a_los_viejos()
    {
        $this->enTenant(function () {
            $estado = DB::table('pedido_estados')->where('etapa', 'pendiente')->value('id');
            $fila = function ($nombre, $email, $dias) use ($estado) {
                return ['nombre' => $nombre, 'apellido' => 'Pérez', 'email' => $email, 'celular' => '1155', 'estado' => 'pendiente',
                    'pedido_estado_id' => $estado, 'created_at' => now()->subDays($dias), 'updated_at' => now()];
            };
            // La clienta vieja y, después, 300 pedidos de otra que también coincide.
            $filas = [$fila('Mariana', 'mariana@x.com', 400)];
            for ($i = 300; $i >= 1; $i--) {
                $filas[] = $fila($i % 2 ? 'María' : 'MARÍA', "maria{$i}@x.com", $i);
            }
            DB::table('pedidos')->insert($filas);
        });

        $cargados = 0;
        Pedido::retrieved(function () use (&$cargados) { $cargados++; });
        $clientes = $this->admin()->getJson($this->urlTenant('admin/pedidos/sugerir-clientes?q=mar'))->assertOk()->json();

        // Cada una una vez, la más reciente primero y con los datos de su último pedido.
        $this->assertSame(['maria1@x.com', 'mariana@x.com'], array_column($clientes, 'email'));
        $this->assertArrayNotHasKey('id', $clientes[0]);
        $this->assertLessThanOrEqual(8, $cargados);
    }
}
