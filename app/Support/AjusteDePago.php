<?php

namespace App\Support;

/**
 * Un descuento o un recargo por pagar de una forma: "10% de descuento", "$500 de
 * recargo", o nada.
 *
 * Lo tienen los medios de pago (el general) y, si se quiere, cada producto con un
 * medio de pago (el que manda para ese producto). Es inmutable y no sabe de la base:
 * la cuenta de un pedido entero la hace CuentaConMedioDePago.
 *
 * Qué significa "monto fijo" depende de dónde está:
 * - en el medio de pago (general): una vez por compra, en la moneda de la tienda.
 * - en un producto: por cada unidad, en la moneda del producto.
 */
final class AjusteDePago
{
    const NINGUNO   = 'ninguno';
    const DESCUENTO = 'descuento';
    const RECARGO   = 'recargo';

    const PORCENTAJE = 'porcentaje';
    const MONTO      = 'monto';

    /** Topes de lo que se puede cargar: un descuento no puede pasar del 100%. */
    const MAX_DESCUENTO_PORCENTAJE = 100;
    const MAX_RECARGO_PORCENTAJE   = 1000;
    const MAX_MONTO                = 999999999999;

    /** @var string */
    public $ajuste;

    /** @var string */
    public $modo;

    /** @var float Siempre positivo; el signo lo pone $ajuste. */
    public $valor;

    private function __construct(string $ajuste, string $modo, float $valor)
    {
        $this->ajuste = $ajuste;
        $this->modo   = $modo;
        $this->valor  = $valor;
    }

    /**
     * Tolera lo que venga (de la base, de un formulario, de un pedido viejo): un tipo
     * desconocido o un valor en cero o negativo es "sin ajuste", nunca un error.
     */
    public static function de($ajuste, $modo, $valor): self
    {
        $ajuste = in_array($ajuste, [self::DESCUENTO, self::RECARGO], true) ? $ajuste : self::NINGUNO;
        $modo   = $modo === self::MONTO ? self::MONTO : self::PORCENTAJE;
        $valor  = is_numeric($valor) ? round((float) $valor, 2) : 0.0;

        if ($ajuste === self::NINGUNO || $valor <= 0) {
            return self::ninguno();
        }
        if ($modo === self::PORCENTAJE) {
            $valor = min($valor, $ajuste === self::DESCUENTO ? self::MAX_DESCUENTO_PORCENTAJE : self::MAX_RECARGO_PORCENTAJE);
        }

        return new self($ajuste, $modo, $valor);
    }

    public static function ninguno(): self
    {
        return new self(self::NINGUNO, self::PORCENTAJE, 0.0);
    }

    /** Desde lo guardado en un pedido (medio_pago_regla) o en un modelo. */
    public static function desdeArray(?array $datos): self
    {
        if (!$datos) {
            return self::ninguno();
        }

        return self::de($datos['ajuste'] ?? null, $datos['modo'] ?? null, $datos['valor'] ?? 0);
    }

    public function aArray(): array
    {
        return ['ajuste' => $this->ajuste, 'modo' => $this->modo, 'valor' => $this->valor];
    }

    public function esNinguno(): bool
    {
        return $this->ajuste === self::NINGUNO;
    }

    public function esDescuento(): bool
    {
        return $this->ajuste === self::DESCUENTO;
    }

    public function esPorcentaje(): bool
    {
        return !$this->esNinguno() && $this->modo === self::PORCENTAJE;
    }

    public function esMonto(): bool
    {
        return !$this->esNinguno() && $this->modo === self::MONTO;
    }

    /** +1 recargo, -1 descuento, 0 nada. */
    private function signo(): int
    {
        return $this->esNinguno() ? 0 : ($this->esDescuento() ? -1 : 1);
    }

    /**
     * Cuánto cambia el precio de UNA unidad: negativo si es descuento. En porcentaje
     * se calcula sobre el precio; en monto es el monto. Un descuento nunca deja la
     * unidad por debajo de cero.
     */
    public function porUnidad($precio): float
    {
        $precio = max(0.0, (float) $precio);
        if ($this->esNinguno() || $precio <= 0) {
            return 0.0;
        }

        $cambio = $this->esPorcentaje()
            ? round($precio * $this->valor / 100, PrecioVenta::ESCALA_MONTO)
            : $this->valor;
        if ($this->esDescuento()) {
            $cambio = min($cambio, $precio);
        }

        return $this->signo() * $cambio;
    }

    /** El monto fijo con su signo (0 si no es de monto fijo): el del medio de pago, una vez por compra. */
    public function fijoConSigno(): float
    {
        return $this->esMonto() ? $this->signo() * $this->valor : 0.0;
    }

    /** El precio de una unidad con el ajuste aplicado. */
    public function aplicarA($precio): float
    {
        return round(max(0.0, (float) $precio) + $this->porUnidad($precio), PrecioVenta::ESCALA_MONTO);
    }

    /**
     * Para el cliente y el panel: "10% de descuento", "$500 de recargo". Vacío si no
     * hay ajuste. El monto lleva el símbolo que corresponda (lo pasa quien sabe en
     * qué moneda está).
     */
    public function texto(string $simbolo = '$'): string
    {
        if ($this->esNinguno()) {
            return '';
        }
        $cuanto = $this->esPorcentaje()
            ? self::numero($this->valor) . '%'
            : $simbolo . number_format($this->valor, 2, ',', '.');

        return $cuanto . ($this->esDescuento() ? ' de descuento' : ' de recargo');
    }

    /** 10 -> "10", 12.5 -> "12,5". */
    public static function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, ',', ''), '0'), ',');
    }

    public function esIgualA(self $otro): bool
    {
        return $this->aArray() == $otro->aArray();
    }
}
