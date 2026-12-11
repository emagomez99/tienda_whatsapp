<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedidoTotal extends Model
{
    protected $table = 'pedido_totales';

    protected $fillable = ['pedido_id', 'moneda_id', 'total', 'ajuste'];

    protected $casts = ['total' => 'decimal:2', 'ajuste' => 'decimal:2'];

    /** Antes del descuento o recargo por el medio de pago. */
    public function subtotal(): float
    {
        return round((float) $this->total - (float) $this->ajuste, 2);
    }

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function moneda()
    {
        return $this->belongsTo(Moneda::class);
    }
}
