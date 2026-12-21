<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Achica fotos subidas desde el panel (PNG/JPG de celular de varios MB) a un
 * WebP liviano con GD. Misma lógica que App\Support\OptimizadorImagen de camaleón.
 */
final class OptimizadorImagen
{
    /** Por encima de esto (≈ 50 MP) no se intenta: GD necesitaría demasiada memoria. */
    const MAX_PIXELES = 50000000;

    /**
     * Guarda una imagen subida en el disk public como WebP reescalado.
     * Si no se puede convertir (sin soporte WebP, GIF, archivo raro) o la WebP
     * pesa más que la original, guarda la original con su extensión.
     *
     * @param  UploadedFile $file
     * @param  string       $dir         carpeta relativa al disk public
     * @param  string       $nombreBase  nombre sin extensión
     * @param  int          $maxAncho
     * @return string  ruta guardada, relativa al disk public (como la que devuelve store())
     */
    public static function guardarSubida(UploadedFile $file, $dir, $nombreBase, $maxAncho = 1600)
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory($dir);

        $ruta = $dir . '/' . $nombreBase . '.webp';
        if (self::aWebp($file->getRealPath(), $disk->path($ruta), $maxAncho)) {
            // Una imagen que ya venía optimizada puede crecer al recomprimirla
            if ($disk->size($ruta) < $file->getSize()) {
                return $ruta;
            }
            $disk->delete($ruta);
        }

        $nombre = $nombreBase . '.' . strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        return $file->storeAs($dir, $nombre, 'public');
    }

    /**
     * Reescala a $maxAncho como máximo (nunca agranda) y guarda como WebP en $destino.
     * Devuelve false si GD no puede leer el archivo, para que el llamador guarde
     * el original tal cual.
     *
     * @param  string $origen
     * @param  string $destino
     * @param  int    $maxAncho
     * @param  int    $calidad  0-100
     * @return bool
     */
    public static function aWebp($origen, $destino, $maxAncho = 800, $calidad = 80)
    {
        if (!function_exists('imagewebp')) {
            return false;
        }

        $info = @getimagesize($origen);
        if (!$info || $info[0] * $info[1] > self::MAX_PIXELES) {
            return false;
        }

        // Una foto de 12 MP descomprimida ocupa ~50 MB; el default de 128M no alcanza
        if (self::bytes(ini_get('memory_limit')) < 512 * 1048576) {
            @ini_set('memory_limit', '512M');
        }

        // Quedarse sin memoria es un fatal que no se puede atrapar: si el hosting no
        // dejó subir el límite, mejor guardar el original que cortar la subida con un 500
        $necesaria = ($info[0] * $info[1] + $maxAncho * $maxAncho * 2) * 5;
        if (self::bytes(ini_get('memory_limit')) - memory_get_usage() < $necesaria) {
            return false;
        }

        switch ($info[2]) {
            case IMAGETYPE_JPEG:
                $img = @imagecreatefromjpeg($origen);
                break;
            case IMAGETYPE_PNG:
                $img = @imagecreatefrompng($origen);
                break;
            case IMAGETYPE_WEBP:
                $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($origen) : false;
                break;
            default:
                $img = false;
        }

        if (!$img) {
            return false;
        }

        // Las fotos de celular guardan la rotación en EXIF; GD la ignora
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif        = @exif_read_data($origen);
            $angulos     = [3 => 180, 6 => -90, 8 => 90];
            $orientacion = isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
            if (isset($angulos[$orientacion])) {
                $rotada = imagerotate($img, $angulos[$orientacion], 0);
                imagedestroy($img);
                $img = $rotada;
            }
        }

        $ancho = imagesx($img);
        $alto  = imagesy($img);

        if ($ancho > $maxAncho) {
            $nuevoAncho = $maxAncho;
            $nuevoAlto  = (int) round($alto * $maxAncho / $ancho);
            $reescalada = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
            imagealphablending($reescalada, false);
            imagesavealpha($reescalada, true);
            imagecopyresampled($reescalada, $img, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
            imagedestroy($img);
            $img = $reescalada;
        } elseif (!imageistruecolor($img)) {
            // imagewebp no acepta imágenes de paleta (PNG de 8 bits)
            imagepalettetotruecolor($img);
        }

        imagesavealpha($img, true);
        $ok = @imagewebp($img, $destino, $calidad);
        imagedestroy($img);

        if (!$ok) {
            @unlink($destino);
        }

        return $ok;
    }

    /**
     * @param  string $valor  formato php.ini (128M, 1G, -1)
     * @return int|float
     */
    private static function bytes($valor)
    {
        $valor = trim((string) $valor);
        if ($valor === '-1') {
            return INF;
        }
        $numero = (int) $valor;
        switch (strtoupper(substr($valor, -1))) {
            case 'G': return $numero * 1073741824;
            case 'M': return $numero * 1048576;
            case 'K': return $numero * 1024;
        }
        return $numero;
    }
}
