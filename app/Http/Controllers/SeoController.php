<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Models\Categoria;
use App\Models\Menu;
use App\Models\Producto;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    // Por debajo del límite de Google (50.000 URLs / 50MB por archivo), para que
    // cada sitemap individual sea liviano de generar, cachear y regenerar.
    const PRODUCTOS_POR_PAGINA_SITEMAP = 20000;

    /**
     * Índice de sitemaps: uno de páginas (home + menús) y uno o más de productos,
     * paginados para no crecer sin límite en un solo archivo.
     */
    public function sitemapIndex()
    {
        $xml = Cache::remember(self::cacheKey('sitemap_index'), 3600, function () {
            return $this->generarIndice();
        });

        return response($xml, 200)->header('Content-Type', 'application/xml');
    }

    public function sitemapPaginas()
    {
        $xml = Cache::remember(self::cacheKey('sitemap_paginas'), 3600, function () {
            return $this->generarSitemapPaginas();
        });

        return response($xml, 200)->header('Content-Type', 'application/xml');
    }

    public function sitemapProductos($pagina)
    {
        $pagina = max(1, (int) $pagina);

        // Sin este corte, cualquiera puede pedir un número de página arbitrario
        // (ej. /sitemap-productos-999999999.xml): cada uno generaría una consulta
        // real a la base y una entrada de caché nueva y permanente, sin límite.
        if ($pagina > $this->totalPaginasProductos()) {
            abort(404);
        }

        $xml = Cache::remember(self::cacheKey('sitemap_productos_' . $pagina), 3600, function () use ($pagina) {
            return $this->generarSitemapProductos($pagina);
        });

        return response($xml, 200)->header('Content-Type', 'application/xml');
    }

    public function robots()
    {
        $lineas = ['User-agent: *'];

        if (Configuracion::robotsIndex()) {
            $lineas[] = 'Disallow: /admin';
            $lineas[] = 'Disallow: /login';
            $lineas[] = 'Disallow: /carrito';
            $lineas[] = '';
            $lineas[] = 'Sitemap: ' . route('tienda.sitemap');
        } else {
            // La tienda está marcada como "no indexar" (ej. en construcción)
            $lineas[] = 'Disallow: /';
        }

        return response(implode("\n", $lineas), 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Cuántas páginas de productos existen hoy, cacheado para no repetir el
     * count() en cada request (incluidos los que intentan pedir páginas fuera
     * de rango).
     */
    private function totalPaginasProductos()
    {
        return Cache::remember(self::cacheKey('sitemap_total_paginas'), 3600, function () {
            $totalProductos = Producto::visiblesEnTienda()->count();
            return max(1, (int) ceil($totalProductos / self::PRODUCTOS_POR_PAGINA_SITEMAP));
        });
    }

    private function generarIndice()
    {
        $totalPaginas = $this->totalPaginasProductos();

        $sitemaps = [
            ['loc' => route('tienda.sitemap.paginas'), 'lastmod' => now()->toAtomString()],
        ];

        for ($pagina = 1; $pagina <= $totalPaginas; $pagina++) {
            $sitemaps[] = [
                'loc' => route('tienda.sitemap.productos', $pagina),
                'lastmod' => now()->toAtomString(),
            ];
        }

        return view('sitemap.index', compact('sitemaps'))->render();
    }

    private function generarSitemapPaginas()
    {
        $urls = [];

        $urls[] = [
            'loc' => route('tienda.index'),
            'lastmod' => now()->toAtomString(),
            'priority' => '1.0',
        ];

        Menu::where('activo', true)->whereNotNull('slug')->orderBy('id')
            ->get(['id', 'slug', 'updated_at'])
            ->each(function ($menu) use (&$urls) {
                $urls[] = [
                    'loc' => route('tienda.catalogo', $menu->slug),
                    'lastmod' => $menu->updated_at ? $menu->updated_at->toAtomString() : now()->toAtomString(),
                    'priority' => '0.8',
                ];
            });

        // Las ocultas no (su página da 404), ni las vacías (no hay nada que indexar).
        $arbol = Categoria::enOrdenDeArbol();
        $conProductos = Categoria::idsConProductos($arbol);
        $arbol
            ->filter(function (Categoria $categoria) use ($conProductos) {
                return $categoria->esVisibleEnTienda() && isset($conProductos[$categoria->id]);
            })
            ->each(function (Categoria $categoria) use (&$urls) {
                $urls[] = [
                    'loc' => $categoria->url(),
                    'lastmod' => $categoria->updated_at ? $categoria->updated_at->toAtomString() : now()->toAtomString(),
                    'priority' => '0.8',
                ];
            });

        return view('sitemap.xml', compact('urls'))->render();
    }

    /**
     * Genera un solo "lote" de productos (self::PRODUCTOS_POR_PAGINA_SITEMAP como máximo),
     * consultando únicamente las columnas necesarias para no cargar el catálogo completo en memoria.
     */
    private function generarSitemapProductos($pagina)
    {
        $offset = ($pagina - 1) * self::PRODUCTOS_POR_PAGINA_SITEMAP;

        $urls = Producto::visiblesEnTienda()
            ->orderBy('id')
            ->skip($offset)
            ->take(self::PRODUCTOS_POR_PAGINA_SITEMAP)
            ->get(['id', 'slug', 'updated_at'])
            ->map(function ($producto) {
                return [
                    'loc' => $producto->url(),
                    'lastmod' => $producto->updated_at ? $producto->updated_at->toAtomString() : now()->toAtomString(),
                    'priority' => '0.6',
                ];
            })
            ->all();

        return view('sitemap.xml', compact('urls'))->render();
    }

    /**
     * Borra los sitemaps guardados de la tienda actual. Se usa al eliminarla: si
     * después se crea otra con el mismo identificador, no hereda los productos viejos.
     */
    public static function olvidarCache(): void
    {
        $paginas = (int) Cache::get(self::cacheKey('sitemap_total_paginas'), 0);
        for ($pagina = 1; $pagina <= $paginas; $pagina++) {
            Cache::forget(self::cacheKey('sitemap_productos_' . $pagina));
        }
        foreach (['sitemap_index', 'sitemap_paginas', 'sitemap_total_paginas'] as $nombre) {
            Cache::forget(self::cacheKey($nombre));
        }
    }

    private static function cacheKey($nombre)
    {
        $tenantId = (function_exists('tenancy') && tenancy()->initialized) ? tenant('id') : 'central';
        return $nombre . '_' . $tenantId;
    }
}
