<?php

namespace App\Support;

/**
 * La cuenta de un pedido pagado con un medio de pago: cuánto se descuenta o se
 * recarga en cada línea y cómo quedan los totales de cada moneda.
 *
 * Las reglas, en orden:
 * 1. Cada línea usa el ajuste de su producto con ese medio, si lo tiene (manda);
 *    si no, el general del medio.
 * 2. Un porcentaje (general o del producto) y un monto del producto se aplican por
 *    unidad: así el pedido guarda cuánto se ajustó cada unidad y, si después se
 *    cambia la cantidad en el panel, la cuenta sigue siendo la misma.
 * 3. El monto fijo general es uno por compra, en la moneda de la tienda; se aplica
 *    si al menos una línea usa el ajuste general. Va al total de esa moneda o, si
 *    el pedido no tiene nada en esa moneda, al primero, convertido.
 * 4. Ningún total queda por debajo de cero.
 *
 * No toca la base: recibe números y devuelve números (fácil de probar y de usar
 * igual en el checkout, al guardar el pedido y al recalcularlo en el panel).
 */
final class CuentaConMedioDePago
{
    /** @var float[] índice de la línea => ajuste por unidad (negativo = descuento) */
    public $ajustesUnitarios = [];

    /** @var array<int, array{subtotal: float, ajuste: float, total: float}> moneda_id (0 = sin moneda) => montos */
    public $totales = [];

    /** @var bool Si el monto fijo general entró en la cuenta (lo guarda el pedido). */
    public $fijoAplica = false;

    /**
     * @param array $lineas lista de ['moneda_id' => ?int, 'precio' => float, 'cantidad' => int,
     *                      'ajuste' => ?AjusteDePago (el del producto; null = usa el general)]
     * @param array $cotizaciones moneda_id => cotización, para convertir el monto fijo
     */
    public static function calcular(array $lineas, AjusteDePago $general, ?int $monedaDelFijo, array $cotizaciones): self
    {
        $cuenta = new self();
        $porMoneda = [];
        $algunaUsaElGeneral = false;

        foreach ($lineas as $i => $linea) {
            $precio = max(0.0, (float) $linea['precio']);
            $cantidad = (int) $linea['cantidad'];
            $propio = $linea['ajuste'] ?? null;

            if ($propio instanceof AjusteDePago) {
                $unitario = $propio->porUnidad($precio);
            } else {
                $algunaUsaElGeneral = true;
                // El monto fijo general es por compra, no por unidad.
                $unitario = $general->esMonto() ? 0.0 : $general->porUnidad($precio);
            }

            $cuenta->ajustesUnitarios[$i] = $unitario;
            $moneda = (int) ($linea['moneda_id'] ?? 0);
            if (!isset($porMoneda[$moneda])) {
                $porMoneda[$moneda] = ['subtotal' => 0.0, 'ajuste' => 0.0];
            }
            $porMoneda[$moneda]['subtotal'] += $precio * $cantidad;
            $porMoneda[$moneda]['ajuste'] += $unitario * $cantidad;
        }

        $cuenta->fijoAplica = $algunaUsaElGeneral && $general->esMonto();
        $cuenta->totales = self::cerrar($porMoneda, $cuenta->fijoAplica ? $general->fijoConSigno() : 0.0, $monedaDelFijo, $cotizaciones);

        return $cuenta;
    }

    /**
     * Suma el monto fijo (si hay) a la moneda que corresponde y deja cada total
     * redondeado y nunca negativo. La usa también Pedido::recalcularTotal.
     *
     * @param array<int, array{subtotal: float, ajuste: float}> $porMoneda
     * @return array<int, array{subtotal: float, ajuste: float, total: float}>
     */
    public static function cerrar(array $porMoneda, float $fijo, ?int $monedaDelFijo, array $cotizaciones): array
    {
        if ($fijo != 0.0 && !empty($porMoneda)) {
            $destino = ($monedaDelFijo !== null && isset($porMoneda[$monedaDelFijo])) ? $monedaDelFijo : array_key_first($porMoneda);
            $monto = $fijo;
            if ($destino !== $monedaDelFijo && $monedaDelFijo !== null
                && !empty($cotizaciones[$monedaDelFijo]) && !empty($cotizaciones[$destino])) {
                $monto = (float) PrecioVenta::convertir($fijo, $cotizaciones[$monedaDelFijo], $cotizaciones[$destino]);
            }
            $porMoneda[$destino]['ajuste'] += $monto;
        }

        $totales = [];
        foreach ($porMoneda as $moneda => $montos) {
            $subtotal = round($montos['subtotal'], PrecioVenta::ESCALA_MONTO);
            $ajuste = round(max($montos['ajuste'], -$subtotal), PrecioVenta::ESCALA_MONTO);
            $totales[$moneda] = [
                'subtotal' => $subtotal,
                'ajuste'   => $ajuste,
                'total'    => round($subtotal + $ajuste, PrecioVenta::ESCALA_MONTO),
            ];
        }

        return $totales;
    }

    /** Si la cuenta cambia algo (algún total con descuento o recargo). */
    public function tieneAjuste(): bool
    {
        foreach ($this->totales as $total) {
            if ($total['ajuste'] != 0.0) {
                return true;
            }
        }

        return false;
    }
}
