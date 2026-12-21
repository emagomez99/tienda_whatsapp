<?php

namespace App\Support;

/**
 * Las consolas de la plataforma, una por instancia (producción y pruebas), para saltar
 * de una a otra desde la barra de arriba.
 *
 * Cada instancia administra solo sus tiendas, con su código y sus archivos. Crear o
 * borrar desde acá una tienda de otra base correría las migraciones de esta versión y
 * limpiaría las carpetas de esta instancia, no las de aquella.
 *
 * Sale de PLATAFORMA_CONSOLAS, igual en el .env de todas las instancias:
 *
 *   PLATAFORMA_CONSOLAS="Producción=https://tiendawa.com.ar,Pruebas=https://pruebas.tiendawa.com.ar"
 *
 * La primera es la de producción; la actual se reconoce por el dominio.
 */
final class ConsolasDeLaPlataforma
{
    /**
     * @param string|null $dominioActual el de la consola que se está viendo
     * @return array<int, array{nombre: string, dominio: string, url: string, actual: bool, produccion: bool}>
     */
    public static function todas(?string $dominioActual = null): array
    {
        $dominioActual = mb_strtolower((string) $dominioActual);
        $consolas = [];

        foreach (explode(',', (string) config('plataforma.consolas')) as $definicion) {
            $partes  = array_map('trim', explode('=', $definicion, 2));
            $nombre  = $partes[0];
            $url     = rtrim($partes[1] ?? '', '/');
            $dominio = mb_strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($nombre === '' || $dominio === '') {
                continue;
            }

            $consolas[] = [
                'nombre'     => $nombre,
                'dominio'    => $dominio,
                // Al ingreso: si ya se entró ahí, lleva solo a la lista de tiendas.
                'url'        => $url . '/' . config('plataforma.ruta') . '/login',
                'actual'     => $dominio === $dominioActual,
                'produccion' => $consolas === [],
            ];
        }

        return $consolas;
    }

    /**
     * Las consolas para el selector: solo si hay más de una y la actual es una de ellas.
     *
     * @return array<int, array{nombre: string, dominio: string, url: string, actual: bool, produccion: bool}>
     */
    public static function paraElegir(string $dominioActual): array
    {
        $consolas = static::todas($dominioActual);
        $hayActual = in_array(true, array_column($consolas, 'actual'), true);

        return count($consolas) > 1 && $hayActual ? $consolas : [];
    }

    /** @return string[] los dominios de todas las consolas */
    public static function dominios(): array
    {
        return array_column(static::todas(), 'dominio');
    }
}
