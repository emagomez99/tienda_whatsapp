<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los números de cada tienda para el panel de la plataforma: cuántos productos
 * tiene, cuántos pedidos recibió en los últimos 30 días y cuándo fue el último.
 *
 * Cada tienda es un esquema de PostgreSQL (tenant_{id}). En vez de entrar a cada
 * una (inicializar la tienda y consultar, una por una), son dos consultas en total:
 *  1. qué esquemas tienen su base armada (una tienda sin esquema, o a medio migrar,
 *     no rompe la lista: queda sin números);
 *  2. un UNION ALL con los números de todas.
 */
class ResumenDeTiendas
{
    const DIAS = 30;

    /**
     * @param Collection<\App\Models\Tenant> $tiendas
     * @return array<string, array{productos: int, pedidos: int, ultimoPedido: ?Carbon}> por id de tienda
     */
    public static function de(Collection $tiendas): array
    {
        $esquemas = [];
        foreach ($tiendas as $tienda) {
            $esquemas[$tienda->id] = config('tenancy.database.prefix') . $tienda->id . config('tenancy.database.suffix');
        }
        if (!$esquemas) {
            return [];
        }

        $conexion = DB::connection(config('tenancy.database.central_connection'));

        $armados = $conexion->table('information_schema.tables')
            ->whereIn('table_schema', array_values($esquemas))
            ->whereIn('table_name', ['productos', 'pedidos'])
            ->groupBy('table_schema')
            ->havingRaw('count(distinct table_name) = 2')
            ->pluck('table_schema')
            ->all();

        $partes = [];
        $valores = [];
        $desde = Carbon::now()->subDays(self::DIAS);
        foreach ($esquemas as $id => $esquema) {
            if (!in_array($esquema, $armados, true)) {
                continue;
            }
            // El nombre del esquema va entre comillas dobles (no puede ir como parámetro).
            $e = '"' . str_replace('"', '""', $esquema) . '"';
            $partes[] = "select ? as tienda,"
                . " (select count(*) from {$e}.productos) as productos,"
                . " (select count(*) from {$e}.pedidos where created_at >= ?) as pedidos,"
                . " (select max(created_at) from {$e}.pedidos) as ultimo_pedido";
            array_push($valores, (string) $id, $desde);
        }
        if (!$partes) {
            return [];
        }

        $resumen = [];
        foreach ($conexion->select(implode(' union all ', $partes), $valores) as $fila) {
            $resumen[$fila->tienda] = [
                'productos'    => (int) $fila->productos,
                'pedidos'      => (int) $fila->pedidos,
                'ultimoPedido' => $fila->ultimo_pedido ? Carbon::parse($fila->ultimo_pedido) : null,
            ];
        }

        return $resumen;
    }
}
