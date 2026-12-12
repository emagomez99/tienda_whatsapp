<?php

namespace App\Support;

use App\Models\Pedido;
use App\Models\PedidoEstado;
use App\Models\User;

/**
 * Los globitos del menú del panel: cuántas cosas esperan que alguien las mire.
 * Hoy, los pedidos sin confirmar (el mismo número que la tarjeta "Pendientes" de
 * Inicio). Cada uno se ve sólo si el usuario puede entrar a esa pantalla.
 *
 * El layout los dibuja al cargar y los actualiza cada minuto con la ruta
 * admin.avisos: una venta nueva se ve sin recargar.
 */
final class AvisosDelPanel
{
    /** Qué opción del menú (por su ruta) lleva qué globito. */
    public const DEL_MENU = [
        'admin.pedidos.index' => 'pedidos',
    ];

    /** @return array<string, int> globito => cuántos */
    public static function para(User $usuario): array
    {
        $avisos = [];
        if ($usuario->puede('pedidos.ver')) {
            $avisos['pedidos'] = Pedido::where('estado', PedidoEstado::PENDIENTE)->count();
        }

        return $avisos;
    }
}
