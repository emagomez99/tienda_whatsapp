<?php

namespace App\Support;

/**
 * El dominio de la plataforma (en producción, tiendawa.com.ar): el de la landing y la
 * consola, y del que cuelgan los subdominios de las tiendas (farmaciasol.tiendawa.com.ar).
 *
 * Sale del .env, por los dominios centrales (config/tenancy.php: APP_URL y
 * CENTRAL_DOMAIN): el primero que sirve de dominio. No sirven localhost, una IP ni
 * tienda_mc.test (tiene guion bajo); sin ninguno, no hay subdominios.
 */
final class DominioDeLaPlataforma
{
    /** Un dominio: letras, números y guiones, con al menos un punto (mitienda.com). */
    const PATRON = '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i';

    public static function actual(): ?string
    {
        foreach (config('tenancy.central_domains', []) as $dominio) {
            if (!filter_var($dominio, FILTER_VALIDATE_IP) && preg_match(self::PATRON, $dominio)) {
                return $dominio;
            }
        }

        return null;
    }

    /**
     * Las direcciones de la plataforma, que no pueden ser de una tienda: sus dominios
     * (con y sin www) y los de las otras consolas (pruebas.tiendawa.com.ar), que van a
     * otra instancia y nunca mostrarían la tienda.
     *
     * @return string[]
     */
    public static function reservados(): array
    {
        $reservados = [];
        foreach (config('tenancy.central_domains', []) as $dominio) {
            $dominio = mb_strtolower($dominio);
            $reservados[] = $dominio;
            $reservados[] = 'www.' . $dominio;
        }

        return array_values(array_unique(array_merge($reservados, ConsolasDeLaPlataforma::dominios())));
    }
}
