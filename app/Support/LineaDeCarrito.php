<?php

namespace App\Support;

use App\Models\Producto;
use App\Models\Variante;

/**
 * Una línea del carrito: un producto, o una variante de un producto (Remera, Talle M).
 *
 * En la sesión el carrito es clave => cantidad. La clave es el id del producto
 * ("12") o el del producto y su variante ("12-5"): la remera M y la remera L son dos
 * líneas. Un carrito guardado antes de las variantes ("12" => 2) se sigue leyendo.
 */
final class LineaDeCarrito
{
    /** @var Producto */
    public $producto;

    /** @var Variante|null */
    public $variante;

    /** @var int */
    public $cantidad;

    public function __construct(Producto $producto, ?Variante $variante, int $cantidad)
    {
        $this->producto = $producto;
        $this->variante = $variante;
        $this->cantidad = $cantidad;
    }

    public static function clave(int $productoId, ?int $varianteId = null): string
    {
        return $varianteId ? $productoId . '-' . $varianteId : (string) $productoId;
    }

    /** @return array{0: int, 1: int|null} producto_id, variante_id */
    public static function leerClave($clave): array
    {
        $partes = explode('-', (string) $clave, 2);

        return [(int) $partes[0], isset($partes[1]) ? (int) $partes[1] : null];
    }

    public function claveDeLinea(): string
    {
        return self::clave($this->producto->id, $this->variante ? $this->variante->id : null);
    }

    /** De dónde sale el stock: la variante o el producto. */
    public function origen()
    {
        return $this->variante ?: $this->producto;
    }

    public function precio()
    {
        return (float) ($this->variante ? $this->variante->precioFinal() : $this->producto->precioCobrado());
    }

    /** El precio de lista tachado, si se cobra con oferta; null si no. */
    public function precioAnterior(): ?float
    {
        return $this->variante ? $this->variante->precioAnterior() : $this->producto->precioAnterior();
    }

    /** El producto no tiene precio y la tienda los muestra: "A consultar", no $0,00. */
    public function precioAConsultar(): bool
    {
        return PrecioAConsultar::aplica($this->precio());
    }

    public function subtotal()
    {
        return $this->precio() * $this->cantidad;
    }

    /** "Remera lisa (M · Rojo)" o el nombre del producto. */
    public function descripcion(): string
    {
        return $this->variante ? $this->variante->descripcionCompleta() : $this->producto->descripcion;
    }

    /** El código de la variante si tiene, si no el del producto. */
    public function codigo(): ?string
    {
        return ($this->variante && $this->variante->codigo) ? $this->variante->codigo : $this->producto->id_proveedor;
    }

    /**
     * Cuántas de esta línea no hay en stock y se encargan: sólo si el producto se puede
     * pedir sin stock ("Se puede pedir sin stock"); si no, la cantidad nunca pasa el stock.
     */
    public function porEncargue(): int
    {
        if (!$this->producto->por_encargue) {
            return 0;
        }

        return max(0, $this->cantidad - max(0, (int) $this->origen()->stock));
    }

    /**
     * Para que el cliente (y la tienda, en el WhatsApp) sepa qué sale ya y qué hay que
     * esperar: "2 en stock · 1 por encargue", "Por encargue" si no hay ninguna, o null
     * si sale todo del stock.
     */
    public function avisoDeEncargue(): ?string
    {
        $porEncargue = $this->porEncargue();
        if ($porEncargue === 0) {
            return null;
        }
        $enStock = $this->cantidad - $porEncargue;

        return $enStock > 0 ? "{$enStock} en stock · {$porEncargue} por encargue" : 'Por encargue';
    }

    /** Para las URLs de actualizar, quitar y consultar stock de esta línea. */
    public function parametros(): array
    {
        return $this->variante ? ['variante' => $this->variante->id] : [];
    }
}
