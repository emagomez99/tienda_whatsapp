<?php

namespace App\Support;

use App\Models\User;

/**
 * Las opciones del menú lateral del panel, como en Tiendanube: un menú principal
 * con lo del día a día (vender, armar el catálogo) y, aparte, "Configuración", que
 * al tocarlo reemplaza al principal con todo lo que se ajusta una vez (cómo se ve
 * la tienda, cómo se cobra, el equipo). Dentro de una pantalla de configuración el
 * menú ya abre en esa vista.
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
        ],
    ];

    /**
     * El menú de Configuración. Las pestañas de Ajustes son opciones propias (como en
     * Tiendanube cada una es una pantalla): llevan a Ajustes con su #pestaña, y la que
     * está abierta se marca en el navegador (la dirección con # no llega al servidor).
     */
    private const CONFIGURACION = [
        'Tu tienda' => [
            ['Apariencia', 'bi-palette', 'admin.configuraciones.index', 'admin.configuraciones.*', 'configuraciones.ver', null, 'pane-apariencia'],
            ['Datos de la tienda', 'bi-shop', 'admin.configuraciones.index', 'admin.configuraciones.*', 'configuraciones.ver', null, 'pane-tienda'],
            ['Redes sociales', 'bi-share', 'admin.configuraciones.index', 'admin.configuraciones.*', 'configuraciones.ver', null, 'pane-redes'],
            ['Google (SEO)', 'bi-search', 'admin.configuraciones.index', 'admin.configuraciones.*', 'configuraciones.ver', null, 'pane-seo'],
            ['Pedidos y WhatsApp', 'bi-whatsapp', 'admin.configuraciones.index', 'admin.configuraciones.*', 'configuraciones.ver', null, 'pane-whatsapp'],
            ['Avanzada', 'bi-star', 'admin.configuraciones.index', 'admin.configuraciones.*', 'configuraciones.ver', null, 'pane-avanzada', 'superadmin'],
        ],
        'Pedidos' => [
            ['Estados de los pedidos', 'bi-flag', 'admin.estados-pedido.index', 'admin.estados-pedido.*', 'pedidos.estados'],
        ],
        'Cobros' => [
            ['Medios de pago', 'bi-credit-card', 'admin.medios-pago.index', 'admin.medios-pago.*', 'medios_pago.ver'],
            ['Monedas', 'bi-currency-exchange', 'admin.monedas.index', 'admin.monedas.*', 'monedas.ver'],
        ],
        'Equipo' => [
            ['Usuarios', 'bi-people', 'admin.usuarios.index', 'admin.usuarios.*', 'usuarios.ver'],
            ['Perfiles', 'bi-shield-check', 'admin.perfiles.index', 'admin.perfiles.*', 'perfiles.ver'],
        ],
    ];

    /**
     * El menú principal: los grupos con las opciones que el usuario puede ver; los
     * grupos vacíos no aparecen.
     *
     * @return array<string, array<int, array{texto: string, icono: string, url: string, activa: bool, ancla: ?string, aviso: ?string}>>
     *         clave '' = sin título (Inicio)
     */
    public static function para(User $usuario): array
    {
        return self::armar(self::GRUPOS, $usuario);
    }

    /** El menú de Configuración, con lo que el usuario puede ver (vacío: no hay botón). */
    public static function configuracion(User $usuario): array
    {
        return self::armar(self::CONFIGURACION, $usuario);
    }

    /** Si la pantalla actual es de configuración: el menú abre directamente en esa vista. */
    public static function estaEnConfiguracion(): bool
    {
        foreach (self::CONFIGURACION as $opciones) {
            foreach ($opciones as $opcion) {
                if (request()->routeIs(...(array) $opcion[3])) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function armar(array $definicion, User $usuario): array
    {
        $grupos = [];
        foreach ($definicion as $titulo => $opciones) {
            foreach ($opciones as $opcion) {
                [$texto, $icono, $ruta, $patron, $permiso] = $opcion;
                $sobraSiPuede = $opcion[5] ?? null;
                $ancla = $opcion[6] ?? null;
                $soloSuperadmin = ($opcion[7] ?? null) === 'superadmin';
                if (!$usuario->puede($permiso) || ($sobraSiPuede !== null && $usuario->puede($sobraSiPuede))
                    || ($soloSuperadmin && !$usuario->esSuperAdmin())) {
                    continue;
                }
                $grupos[(string) $titulo][] = [
                    'texto'  => $texto,
                    'icono'  => $icono,
                    'url'    => route($ruta) . ($ancla ? '#' . $ancla : ''),
                    // Con ancla, cuál está abierta lo sabe el navegador (ver layouts/admin).
                    'activa' => $ancla === null && request()->routeIs(...(array) $patron),
                    'ancla'  => $ancla,
                    // Su globito, si tiene (ver AvisosDelPanel).
                    'aviso'  => AvisosDelPanel::DEL_MENU[$ruta] ?? null,
                ];
            }
        }

        return $grupos;
    }
}
