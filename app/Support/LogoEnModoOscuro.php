<?php

namespace App\Support;

/**
 * Si el logo de la tienda necesita una base blanca para verse en el panel con modo
 * oscuro.
 *
 * Muchos logos son negros o azul marino sobre transparente: sobre el fondo oscuro
 * desaparecían, y por eso se les ponía siempre una base blanca. Pero a un logo
 * dorado o de colores claros esa base le queda como una calcomanía pegada. Se decide
 * mirando la imagen: si una parte importante de lo que se ve no contrasta con el
 * fondo del menú (3:1, el mínimo de WCAG para gráficos), lleva base; si no, va directo.
 *
 * Lleva base también, como hasta ahora:
 *  - una imagen sin transparencia (JPG, o PNG con fondo): ya trae su recuadro;
 *  - una que no se puede leer.
 */
class LogoEnModoOscuro
{
    /** Luminancia relativa del menú en modo oscuro (#171c23, --panel-superficie en admin.css). */
    const LUMINANCIA_FONDO = 0.0114;

    const CONTRASTE_MINIMO = 3.0;

    /** Más de esta parte de lo visible sin contraste y lleva base (letras negras, un isotipo oscuro). */
    const PARTE_SIN_CONTRASTE = 0.35;

    /** Puntos por lado que se miran: alcanza para decidir sin recorrer un logo de 2000 px. */
    const MUESTRAS_POR_LADO = 80;

    /** Alfa de GD: 0 opaco, 127 transparente. */
    const ALFA_TRANSPARENTE = 120;
    const ALFA_OPACO = 64;

    public static function necesitaFondoClaro(string $rutaAbsoluta): bool
    {
        $imagen = self::abrir($rutaAbsoluta);
        if (!$imagen) {
            return true;
        }
        if (!imageistruecolor($imagen)) {
            imagepalettetotruecolor($imagen);
        }

        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $pasoX = max(1, intdiv($ancho, self::MUESTRAS_POR_LADO));
        $pasoY = max(1, intdiv($alto, self::MUESTRAS_POR_LADO));

        $total = $transparentes = $visibles = $sinContraste = 0;
        for ($y = 0; $y < $alto; $y += $pasoY) {
            for ($x = 0; $x < $ancho; $x += $pasoX) {
                $color = imagecolorat($imagen, $x, $y);
                $alfa = ($color >> 24) & 0x7F;
                $total++;
                if ($alfa >= self::ALFA_TRANSPARENTE) {
                    $transparentes++;
                    continue;
                }
                if ($alfa > self::ALFA_OPACO) {
                    continue;   // borde suavizado: no decide
                }
                $visibles++;
                if (self::contrasteConElFondo(($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF) < self::CONTRASTE_MINIMO) {
                    $sinContraste++;
                }
            }
        }
        imagedestroy($imagen);

        // Casi sin transparencia: la imagen trae su propio fondo.
        if ($visibles === 0 || $transparentes / $total < 0.05) {
            return true;
        }

        return $sinContraste / $visibles > self::PARTE_SIN_CONTRASTE;
    }

    private static function abrir(string $ruta)
    {
        $info = @getimagesize($ruta);
        $abrir = [IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_GIF => 'imagecreatefromgif', IMAGETYPE_JPEG => 'imagecreatefromjpeg'];
        if (defined('IMAGETYPE_WEBP') && function_exists('imagecreatefromwebp')) {
            $abrir[IMAGETYPE_WEBP] = 'imagecreatefromwebp';
        }
        if (!$info || !isset($abrir[$info[2]])) {
            return null;
        }

        return @$abrir[$info[2]]($ruta) ?: null;
    }

    private static function contrasteConElFondo(int $r, int $g, int $b): float
    {
        $lineal = array_map(function ($canal) {
            $c = $canal / 255;
            return $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
        }, [$r, $g, $b]);
        $luminancia = 0.2126 * $lineal[0] + 0.7152 * $lineal[1] + 0.0722 * $lineal[2];

        return ($luminancia + 0.05) / (self::LUMINANCIA_FONDO + 0.05);
    }
}
