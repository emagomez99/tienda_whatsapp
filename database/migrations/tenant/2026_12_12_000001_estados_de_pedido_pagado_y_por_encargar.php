<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estados de los pedidos, "pagado" y "por encargar". Ver App\Models\PedidoEstado.
 *
 * - pedido_estados: la lista que ve la tienda (Pendiente, Confirmado, Entregado,
 *   Cancelado, y los que sume), con el nombre y el color que quiera. Cada estado es de una etapa
 *   del stock: pendiente (todavía no lo tocó), confirmado (ya lo descontó) o
 *   cancelado (lo devolvió). Los tres de base no se borran: son los que toma el
 *   pedido al crearse, al confirmarlo y al cancelarlo.
 * - pedidos.estado sigue siendo la etapa: el stock, el tablero y el bloqueo del
 *   pedido no cambian. pedidos.pedido_estado_id dice cuál de la lista es.
 * - pedidos.pagado_at: cuándo se marcó como pagado (null: sin pagar).
 * - pedido_productos.por_encargar: lo que no había en stock de un producto que se
 *   pide sin stock. En los pedidos confirmados de antes sale de lo que de verdad
 *   se descontó (el historial de stock del pedido).
 */
return new class extends Migration
{
    private $permisos = [
        'pedidos.estados' => 'Cambiar la lista de estados de los pedidos',
    ];

    public function up(): void
    {
        Schema::create('pedido_estados', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 40);
            $table->string('color', 20)->default('gris');
            $table->string('etapa', 12);
            $table->boolean('base')->default(false);
            $table->unsignedInteger('orden')->default(0);
            $table->timestamps();

            $table->index('orden');
        });
        // Uno solo de base por etapa: el que toma el pedido al confirmarlo o cancelarlo.
        DB::statement('CREATE UNIQUE INDEX pedido_estados_base_por_etapa ON pedido_estados (etapa) WHERE base');

        $ahora = now();
        // Los justos: la tienda suma los suyos (En preparación, Enviado…) si los necesita.
        $estados = [
            ['Pendiente', 'amarillo', 'pendiente', true],
            ['Confirmado', 'azul', 'confirmado', true],
            ['Entregado', 'verde', 'confirmado', false],
            ['Cancelado', 'rojo', 'cancelado', true],
        ];
        foreach ($estados as $i => [$nombre, $color, $etapa, $base]) {
            DB::table('pedido_estados')->insert([
                'nombre' => $nombre, 'color' => $color, 'etapa' => $etapa, 'base' => $base,
                'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }

        Schema::table('pedidos', function (Blueprint $table) {
            $table->foreignId('pedido_estado_id')->nullable()->constrained('pedido_estados');
            $table->timestamp('pagado_at')->nullable();

            $table->index('pedido_estado_id');
        });
        foreach (DB::table('pedido_estados')->where('base', true)->pluck('id', 'etapa') as $etapa => $id) {
            DB::table('pedidos')->where('estado', $etapa)->update(['pedido_estado_id' => $id]);
        }
        DB::statement('ALTER TABLE pedidos ALTER COLUMN pedido_estado_id SET NOT NULL');

        Schema::table('pedido_productos', function (Blueprint $table) {
            $table->unsignedInteger('por_encargar')->default(0);
        });
        // Los que se piden sin stock, en pedidos ya confirmados: lo que no se
        // descontó quedó sin anotar. Los demás productos se descuentan enteros.
        DB::statement("
            UPDATE pedido_productos AS pp
            SET por_encargar = LEAST(pp.cantidad, GREATEST(0, pp.cantidad - COALESCE((
                SELECT -SUM(m.variacion) FROM stock_movimientos m
                WHERE m.pedido_id = pp.pedido_id
                  AND m.producto_id = pp.producto_id
                  AND m.variante_id IS NOT DISTINCT FROM pp.variante_id
            ), 0)))
            FROM pedidos p, productos pr
            WHERE p.id = pp.pedido_id AND p.estado = 'confirmado'
              AND pr.id = pp.producto_id AND pr.por_encargue
        ");

        // Permisos, como en las demás migraciones de permisos: escritos acá, no leídos
        // del catálogo. Superadministrador y Administrador; el Operador no.
        $ids = [];
        foreach ($this->permisos as $nombre => $descripcion) {
            $ids[] = DB::table('permisos')->where('nombre', $nombre)->value('id')
                ?: DB::table('permisos')->insertGetId([
                    'nombre' => $nombre, 'descripcion' => $descripcion, 'grupo' => 'Pedidos',
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
        }
        foreach (DB::table('perfiles')->whereIn('nombre', ['Superadministrador', 'Administrador'])->pluck('id') as $perfilId) {
            foreach ($ids as $permisoId) {
                DB::table('perfil_permiso')->updateOrInsert(['perfil_id' => $perfilId, 'permiso_id' => $permisoId], []);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permisos')->whereIn('nombre', array_keys($this->permisos))->pluck('id');
        DB::table('perfil_permiso')->whereIn('permiso_id', $ids)->delete();
        DB::table('permisos')->whereIn('id', $ids)->delete();

        Schema::table('pedido_productos', function (Blueprint $table) {
            $table->dropColumn('por_encargar');
        });
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pedido_estado_id');
            $table->dropColumn('pagado_at');
        });
        Schema::dropIfExists('pedido_estados');
    }
};
