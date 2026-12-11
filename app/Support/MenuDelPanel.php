<?php

namespace App\Support;

use App\Models\User;

/**
 * Las opciones del menú lateral del panel, agrupadas como las piensa el dueño de la
 * tienda: vender, armar el catálogo, ajustar la tienda y su equipo.
 *
 * Es una lista de datos y no una cadena de @if en el layout: así se ve de un vistazo
 * qué hay, en qué grupo y con qué permiso, y el layout sólo la dibuja (ver
 * docs/plan-diseno-panel.md). Cada opción: [texto, ícono, ruta, rutas que la marcan
 * activa (una o varias), permiso, y opcional: permiso con el que la opción sobra].
 */
class MenuDelPanel
{
    private const GRUPOS = [
        null => [
            ['Inicio', 'bi-house', 'admin.dashboard', 'admin.dashboard', 'dashboard.ver'],
        ],
        'Ventas' => [
            ['Pedidos', 'bi-bag-check', 'admin.pedidos.index', 'admin.pedidos.*', 'pedidos.ver'],
        ],
        'Catálogo' => [
            ['Productos', 'bi-box-seam', 'admin.productos.index', 'admin.productos.*', 'productos.ver'],
            // Una sola opción para las dos: cada estante dice qué datos pide, y a
            // Características (corregir valores, ocultar) se entra desde Categorías.
            // Por eso Categorías también queda marcada estando en Características.
            ['Categorías', 'bi-diagram-3', 'admin.categorias.index', ['admin.categorias.*', 'admin.etiquetas.*'], 'categorias.ver'],
            // Sólo para quien no puede entrar a Categorías: sin esto no tendría cómo llegar.
            ['Características', 'bi-ui-checks', 'admin.etiquetas.index', 'admin.etiquetas.*', 'etiquetas.ver', 'categorias.ver'],
            ['Proveedores', 'bi-truck', 'admin.proveedores.index', 'admin.proveedores.*', 'proveedores.ver'],
        ],
        'Tienda' => [
            ['Menú de la tienda', 'bi-menu-button-wide', 'admin.menus.index', 'admin.menus.*', 'menus.ver'],
            ['Ajustes', 'bi-sliders', 'admin.configuraciones.index', 'admin.configuraciones.*', 'configuraciones.ver'],
            ['Medios de pago', 'bi-credit-card', 'admin.medios-pago.index', 'admin.medios-pago.*', 'medios_pago.ver'],
            ['Monedas', 'bi-currency-exchange', 'admin.monedas.index', 'admin.monedas.*', 'monedas.ver'],
        ],
        'Equipo' => [
            ['Usuarios', 'bi-people', 'admin.usuarios.index', 'admin.usuarios.*', 'usuarios.ver'],
            ['Perfiles', 'bi-shield-check', 'admin.perfiles.index', 'admin.perfiles.*', 'perfiles.ver'],
        ],
    ];

    /**
     * Los grupos con las opciones que el usuario puede ver; los grupos vacíos no
     * aparecen.
     *
     * @return array<string, array<int, array{texto: string, icono: string, url: string, activa: bool}>>
     *         clave '' = sin título (Inicio)
     */
    public static function para(User $usuario): array
    {
        $grupos = [];
        foreach (self::GRUPOS as $titulo => $opciones) {
            foreach ($opciones as $opcion) {
                [$texto, $icono, $ruta, $patron, $permiso] = $opcion;
                $sobraSiPuede = $opcion[5] ?? null;
                if (!$usuario->puede($permiso) || ($sobraSiPuede !== null && $usuario->puede($sobraSiPuede))) {
                    continue;
                }
                $grupos[(string) $titulo][] = [
                    'texto'  => $texto,
                    'icono'  => $icono,
                    'url'    => route($ruta),
                    'activa' => request()->routeIs(...(array) $patron),
                ];
            }
        }

        return $grupos;
    }
}
