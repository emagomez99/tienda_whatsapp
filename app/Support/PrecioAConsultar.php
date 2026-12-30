<?php

namespace App\Support;

use App\Models\Configuracion;

/**
 * Un producto sin precio (vacío o en 0) no es gratis: la tienda dice "Consultar
 * precio" y, en vez de agregarlo al carrito, el cliente pregunta por WhatsApp.
 *
 *  - Con "Mostrar los precios" apagado no aplica: ahí ningún producto muestra precio
 *    y todos se piden por el carrito.
 *  - Sin WhatsApp cargado no hay por dónde consultar: el producto se sigue agregando
 *    al carrito, que dice "A consultar" en lugar de $0,00.
 */
final class PrecioAConsultar
{
    const TEXTO = 'Consultar precio';

    /** En el carrito y el pedido, donde va un importe. */
    const TEXTO_CORTO = 'A consultar';

    public static function aplica($precio): bool
    {
        return (float) $precio <= 0 && Configuracion::mostrarPrecios();
    }

    /** WhatsApp con la pregunta ya escrita, o null si la tienda no cargó su número. */
    public static function enlace(string $descripcion, string $url): ?string
    {
        $telefono = preg_replace('/\D/', '', (string) Configuracion::whatsappAdmin());
        if ($telefono === '') {
            return null;
        }

        return "https://api.whatsapp.com/send?phone={$telefono}&text="
            . rawurlencode("¡Hola! Quiero consultar el precio de {$descripcion}.\n{$url}");
    }

    /** Si se consulta por WhatsApp en vez de ir al carrito. */
    public static function reemplazaAlCarrito($precio): bool
    {
        return self::aplica($precio) && preg_replace('/\D/', '', (string) Configuracion::whatsappAdmin()) !== '';
    }

    /** "$1.500,00" o, sin precio, "A consultar". */
    public static function importe(string $simbolo, $monto): string
    {
        return (float) $monto > 0 ? $simbolo . number_format((float) $monto, 2, ',', '.') : self::TEXTO_CORTO;
    }
}
