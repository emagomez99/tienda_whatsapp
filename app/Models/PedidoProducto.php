<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedidoProducto extends Model
{
    protected $fillable = [
        'pedido_id', 'producto_id', 'descripcion',
        'precio_unitario', 'cantidad', 'subtotal', 'moneda_id', 'variante_id', 'ajuste_unitario',
        'por_encargar',
    ];

    protected $casts = [
        'precio_unitario' => 'decimal:2',
        'subtotal'        => 'decimal:2',
        'ajuste_unitario' => 'decimal:2',
        'cantidad'        => 'integer',
        'por_encargar'    => 'integer',
    ];

    /**
     * Lo que se sacó del stock para este ítem, con el pedido confirmado: lo que
     * lleva menos lo que falta encargar. Es lo que vuelve al stock si se cancela.
     */
    public function descontado(): int
    {
        return max(0, $this->cantidad - (int) $this->por_encargar);
    }

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class);
    }

    public function moneda()
    {
        return $this->belongsTo(Moneda::class);
    }

    public function variante()
    {
        return $this->belongsTo(Variante::class);
    }

    /**
     * De dónde sale el stock de este ítem: su variante (Talle M) o el producto.
     * null si el producto ya no existe. Las dos tienen evaluarCantidad,
     * registrarMovimiento y stockMaximo.
     *
     * @return Variante|Producto|null
     */
    public function origenDeStock()
    {
        if ($this->variante_id && $this->variante) {
            return $this->variante;
        }

        return $this->producto;
    }
}
