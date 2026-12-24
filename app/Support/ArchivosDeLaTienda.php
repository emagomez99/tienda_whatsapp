<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Borrar archivos subidos, sólo los de la tienda actual.
 *
 * Todas las tiendas guardan en el mismo disco, cada una en su carpeta
 * ({tienda}/productos, {tienda}/config). La ruta sale de la base, y un dato mal
 * cargado (una planilla con "otra-tienda/config/logo.png" como foto) no puede
 * terminar borrando un archivo ajeno.
 */
final class ArchivosDeLaTienda
{
    /** Lo que no es de la carpeta de la tienda (una dirección externa, otra tienda) se deja como está. */
    public static function borrar(?string $ruta): void
    {
        if (self::esPropia((string) $ruta)) {
            Storage::disk('public')->delete($ruta);
        }
    }

    private static function esPropia(string $ruta): bool
    {
        $tienda = (string) tenant('id');

        return $tienda !== ''
            && strpos($ruta, $tienda . '/') === 0
            && !preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $ruta);
    }
}
