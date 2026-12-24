<?php

namespace App\Models;

use App\Support\AjusteDePago;
use App\Support\CuentaConMedioDePago;
use App\Support\Mes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class Pedido extends Model
{
    protected $fillable = [
        'nombre', 'apellido', 'email', 'celular',
        'direccion', 'localidad', 'provincia', 'cp',
        'estado', 'pedido_estado_id', 'pagado_at',
        'medio_pago_id', 'medio_pago_nombre', 'medio_pago_regla',
    ];

    protected $casts = [
        // La regla del medio de pago al momento del pedido (ver MedioDePago::reglaParaElPedido).
        'medio_pago_regla' => 'array',
        'pagado_at'        => 'datetime',
    ];

    /**
     * `estado` es la etapa del stock (pendiente, confirmado, cancelado) y
     * `pedido_estado_id` el estado de la lista que ve la tienda (En preparación…).
     * Siempre coinciden: al crear, confirmar o cancelar, el pedido toma el de base
     * de su etapa, y un estado de otra etapa no se acepta (el stock diría una cosa
     * y la lista otra). Ver PedidoEstado.
     */
    protected static function booted()
    {
        static::saving(function (Pedido $pedido) {
            if ($pedido->estado === null) {
                $pedido->estado = PedidoEstado::PENDIENTE;
            }

            if ($pedido->pedido_estado_id === null || ($pedido->isDirty('estado') && !$pedido->isDirty('pedido_estado_id'))) {
                $pedido->pedido_estado_id = PedidoEstado::deBase($pedido->estado)->id;
                $pedido->unsetRelation('pedidoEstado');
            } elseif ($pedido->isDirty('pedido_estado_id')
                && PedidoEstado::whereKey($pedido->pedido_estado_id)->value('etapa') !== $pedido->estado) {
                throw new \LogicException("El estado {$pedido->pedido_estado_id} no es de la etapa «{$pedido->estado}».");
            }
        });
    }

    /** El estado de la lista: Pendiente, En preparación, Entregado… */
    public function pedidoEstado()
    {
        return $this->belongsTo(PedidoEstado::class, 'pedido_estado_id');
    }

    /**
     * Lo pasa a otro estado de la misma etapa (de Confirmado a En preparación). No
     * mueve el stock: para eso están Confirmar y Cancelar.
     *
     * @return string|null el motivo si no se pudo
     */
    public function cambiarEstado(PedidoEstado $nuevo): ?string
    {
        return DB::transaction(function () use ($nuevo) {
            $this->bloquear();
            if ($this->esCancelado()) {
                return 'El pedido está cancelado: ya no cambia de estado.';
            }
            if ($nuevo->etapa !== $this->estado) {
                if ($nuevo->etapa === PedidoEstado::CANCELADO) {
                    return 'Para cancelarlo usá el botón «Cancelar»: así el stock vuelve.';
                }

                return $this->esPendiente()
                    ? "Primero confirmalo: «{$nuevo->nombre}» es para pedidos con el stock ya descontado."
                    : "«{$nuevo->nombre}» es para pedidos sin confirmar, y este ya descontó el stock.";
            }

            $this->update(['pedido_estado_id' => $nuevo->id]);

            return null;
        });
    }

    public function estaPagado(): bool
    {
        return $this->pagado_at !== null;
    }

    /**
     * Los que hay que cobrar: confirmados y sin marcar como pagados. Un pendiente
     * todavía no es una venta, y un cancelado ya no se cobra. Es la única definición:
     * la usan la pestaña "Por cobrar" de Pedidos y la tarjeta de Inicio.
     */
    public function scopePorCobrar($query)
    {
        return $query->where('pedidos.estado', PedidoEstado::CONFIRMADO)->whereNull('pedidos.pagado_at');
    }

    /** Marca si ya pagó. Si ya estaba pagado, conserva cuándo. */
    public function marcarPagado(bool $pagado): void
    {
        if ($pagado && !$this->estaPagado()) {
            $this->update(['pagado_at' => now()]);
        } elseif (!$pagado && $this->estaPagado()) {
            $this->update(['pagado_at' => null]);
        }
    }

    /** Las unidades que faltan encargar (sólo en un pedido confirmado: antes no se descontó nada). */
    public function unidadesPorEncargar(): int
    {
        return $this->esConfirmado() ? (int) $this->items->sum('por_encargar') : 0;
    }

    /**
     * Llegó lo que se había encargado de un ítem: descuenta del stock lo que falta
     * (o lo que haya) y lo saca de "por encargar". Antes, la tienda lo suma al stock
     * con Ajustar stock › Ingreso. Nunca deja el stock en negativo.
     *
     * @return array{ok: bool, error: ?string, mensaje?: string}
     */
    public function tomarDelStock(PedidoProducto $item): array
    {
        return $this->enTransaccion(function () use ($item) {
            if (!$this->esConfirmado()) {
                return ['ok' => false, 'error' => 'Sólo en pedidos confirmados: uno pendiente todavía no descuenta stock.'];
            }
            $item = $item->fresh();
            if (!$item || $item->por_encargar <= 0) {
                return ['ok' => false, 'error' => 'A ese producto ya no le falta nada.'];
            }
            $origen = $item->origenDeStock();
            if (!$origen || (!$item->variante_id && $item->producto->tieneVariantes())) {
                return ['ok' => false, 'error' => '"' . $item->descripcion . '" ya no existe o cambió sus opciones: no se sabe de dónde descontarlo.'];
            }

            $tomar = min($item->por_encargar, max(0, (int) $origen->fresh()->stock));
            if ($tomar === 0) {
                return ['ok' => false, 'error' => 'Todavía no hay stock de "' . $item->descripcion . '". Cuando te llegue, sumalo en el producto (Ajustar stock › Ingreso) y volvé a tocar «Tomar del stock».'];
            }

            $origen->registrarMovimiento(-$tomar, StockMovimiento::TIPO_SALIDA_PEDIDO, 'Pedido #' . $this->id . ': llegó lo encargado', $this->id, Auth::id());
            $item->update(['por_encargar' => $item->por_encargar - $tomar]);

            return ['ok' => true, 'error' => null, 'mensaje' => 'Se tomaron ' . $tomar . ' del stock.'
                . ($item->por_encargar > 0 ? ' Todavía faltan ' . $item->por_encargar . '.' : ' Ya no falta nada.')];
        });
    }

    public function medioDePago()
    {
        return $this->belongsTo(MedioDePago::class, 'medio_pago_id');
    }

    /** El descuento o recargo general con el que se hizo el pedido (ninguno si no eligió medio). */
    public function ajusteDelMedioDePago(): AjusteDePago
    {
        return AjusteDePago::desdeArray($this->medio_pago_regla);
    }

    /** Si algún total tiene descuento o recargo por el medio de pago. */
    public function tieneAjustePorMedioDePago(): bool
    {
        return $this->totales->contains(function ($total) {
            return (float) $total->ajuste != 0.0;
        });
    }

    public function items()
    {
        return $this->hasMany(PedidoProducto::class);
    }

    /**
     * Los ítems en el orden en que se mueve su stock: siempre por producto y variante.
     * Dos pedidos con los mismos productos en distinto orden se trababan entre sí (uno
     * tenía A y esperaba B, el otro al revés) y la base cortaba uno con un error.
     */
    public function itemsParaMoverStock()
    {
        return $this->items->sort(function (PedidoProducto $a, PedidoProducto $b) {
            return [(int) $a->producto_id, (int) $a->variante_id, $a->id] <=> [(int) $b->producto_id, (int) $b->variante_id, $b->id];
        });
    }

    public function totales()
    {
        return $this->hasMany(PedidoTotal::class);
    }

    /**
     * Los totales para mostrar: sin los que dan cero (productos sin precio en esa
     * moneda), que sólo confunden al lado del total de verdad. Si todos dan cero,
     * se muestran igual.
     */
    public function totalesVisibles()
    {
        $conPlata = $this->totales->filter(function ($total) {
            return (float) $total->total != 0.0;
        });

        return $conPlata->isNotEmpty() ? $conPlata->values() : $this->totales;
    }

    /**
     * Meses que se ofrecen para consultar pedidos, del más reciente al más viejo: al
     * menos los últimos 12, o desde el mes del primer pedido si es anterior.
     *
     * @return \App\Support\Mes[]
     */
    public static function mesesConsultables()
    {
        $masViejo     = Mes::de(Carbon::now()->subMonths(11));
        $primerPedido = self::min('created_at');

        if ($primerPedido && Mes::de(Carbon::parse($primerPedido))->esAnteriorA($masViejo)) {
            $masViejo = Mes::de(Carbon::parse($primerPedido));
        }

        return Mes::hastaHoyDesde($masViejo);
    }

    public function esPendiente()
    {
        return $this->estado === 'pendiente';
    }

    public function esConfirmado()
    {
        return $this->estado === 'confirmado';
    }

    public function esCancelado()
    {
        return $this->estado === 'cancelado';
    }

    /**
     * Bloquea el pedido hasta que termine la transacción y trae su estado de ahora.
     *
     * Confirmar, cancelar y cambiar ítems mueven stock: dos a la vez sobre el mismo
     * pedido (un doble clic, dos personas en el panel) descontaban o devolvían el
     * stock dos veces. Con el bloqueo, el segundo espera y ve el estado que dejó el
     * primero. Sólo tiene sentido dentro de DB::transaction.
     */
    public function bloquear(): self
    {
        $this->estado = static::whereKey($this->id)->lockForUpdate()->value('estado');
        $this->syncOriginalAttribute('estado');

        return $this;
    }

    /**
     * Rehace los totales desde los ítems. Con medio de pago, cada ítem trae su
     * ajuste por unidad y el monto fijo (si lo hubo) sale de la regla guardada en el
     * pedido: cambiar una cantidad en el panel respeta el descuento con que se pidió.
     */
    public function recalcularTotal()
    {
        $porMoneda = [];
        DB::table('pedido_productos')
            ->select('moneda_id', DB::raw('SUM(subtotal) as subtotal'), DB::raw('SUM(ajuste_unitario * cantidad) as ajuste'))
            ->where('pedido_id', $this->id)
            ->groupBy('moneda_id')
            ->orderByRaw('MIN(id)')
            ->get()
            ->each(function ($fila) use (&$porMoneda) {
                $porMoneda[(int) $fila->moneda_id] = ['subtotal' => (float) $fila->subtotal, 'ajuste' => (float) $fila->ajuste];
            });

        $regla = $this->medio_pago_regla ?: [];
        $fijo = !empty($regla['fijo_aplica']) ? AjusteDePago::desdeArray($regla)->fijoConSigno() : 0.0;
        $monedaDelFijo = isset($regla['moneda_id']) ? (int) $regla['moneda_id'] : null;
        $totales = CuentaConMedioDePago::cerrar($porMoneda, $fijo, $monedaDelFijo, $fijo != 0.0 ? MedioDePago::cotizaciones() : []);

        $this->totales()->delete();
        foreach ($totales as $monedaId => $montos) {
            $this->totales()->create([
                'moneda_id' => $monedaId ?: null,
                'total'     => $montos['total'],
                'ajuste'    => $montos['ajuste'],
            ]);
        }
        $this->unsetRelation('totales');
    }

    /**
     * Cuánto se ajusta cada unidad de un ítem que se agrega después (desde el panel):
     * con el ajuste propio del producto si tiene, si no con la regla general guardada.
     */
    private function ajusteUnitarioPara(Producto $producto, float $precio): float
    {
        if (empty($this->medio_pago_regla)) {
            return 0.0;
        }

        $propio = $this->medio_pago_id
            ? DB::table('producto_medio_pago')->where('medio_pago_id', $this->medio_pago_id)->where('producto_id', $producto->id)->first()
            : null;
        if ($propio) {
            return AjusteDePago::de($propio->ajuste, $propio->modo, $propio->valor)->porUnidad($precio);
        }

        $general = $this->ajusteDelMedioDePago();

        return $general->esMonto() ? 0.0 : $general->porUnidad($precio);
    }

    /**
     * Agrega unidades de un producto (o de una de sus variantes: Talle M) al pedido.
     * Si ya está, acumula la cantidad en el ítem existente.
     */
    public function agregarProducto(Producto $producto, $cantidad, Variante $variante = null)
    {
        return $this->enTransaccion(function () use ($producto, $cantidad, $variante) {
            $item = $this->items()->where('producto_id', $producto->id)
                ->where('variante_id', $variante ? $variante->id : null)->first();
            $cantAnterior = $item ? $item->cantidad : 0;

            return $this->aplicarCantidad($producto, $cantAnterior + $cantidad, $item, $variante);
        });
    }

    /**
     * Modifica la cantidad de un ítem existente del pedido.
     */
    public function actualizarItem(Producto $producto, $nuevaCantidad, PedidoProducto $item)
    {
        return $this->enTransaccion(function () use ($producto, $nuevaCantidad, $item) {
            // La cantidad de ahora, no la de cuando se abrió la pantalla.
            $item = $item->fresh();
            if (!$item) {
                return ['ok' => false, 'error' => 'Ese ítem ya no está en el pedido.'];
            }

            return $this->aplicarCantidad($producto, $nuevaCantidad, $item, $item->variante_id ? $item->variante : null);
        });
    }

    /**
     * Todo o nada, con el pedido bloqueado: si el stock cambió entre que se miró y
     * se movió (otra venta al mismo tiempo), no queda un movimiento sin su ítem ni
     * un error 500.
     */
    private function enTransaccion(callable $cambio): array
    {
        try {
            return DB::transaction(function () use ($cambio) {
                $this->bloquear();
                if ($this->esCancelado()) {
                    return ['ok' => false, 'error' => 'No se puede editar un pedido cancelado.'];
                }

                return $cambio();
            });
        } catch (\UnderflowException $e) {
            return ['ok' => false, 'error' => 'El stock cambió mientras se guardaba (¿otra venta al mismo tiempo?). No se cambió nada. ' . $e->getMessage()];
        }
    }

    /**
     * Núcleo compartido: valida stock, ajusta si está confirmado, persiste el ítem.
     * El stock es el de la variante si la hay (Talle M), o el del producto.
     */
    private function aplicarCantidad(Producto $producto, $nuevaCantidad, $item = null, Variante $variante = null)
    {
        $cantAnterior = $item ? $item->cantidad : 0;
        $diferencia   = $nuevaCantidad - $cantAnterior;
        $origen       = $variante ?: $producto;

        if ($variante === null && $producto->tieneVariantes()) {
            return ['ok' => false, 'error' => '"' . $producto->descripcion . '" tiene variantes: elegí cuál (por ejemplo, el talle).'];
        }

        if ($this->esConfirmado() && $diferencia > 0) {
            $result = $origen->evaluarCantidad($diferencia);
            if (! $result->esSuficiente()) {
                return ['ok' => false, 'error' => $result->error];
            }
        } elseif ($this->esPendiente()) {
            $result = $origen->evaluarCantidad($nuevaCantidad);
            if (! $result->esSuficiente()) {
                return ['ok' => false, 'error' => $result->error];
            }
        }

        $porEncargar = $item ? (int) $item->por_encargar : 0;
        if ($this->esConfirmado() && $diferencia !== 0) {
            [$variacion, $porEncargar] = $this->repartirCambio($origen, $producto, $diferencia, $porEncargar);
            if ($variacion !== 0) {
                $origen->registrarMovimiento(
                    $variacion,
                    $variacion < 0 ? StockMovimiento::TIPO_SALIDA_PEDIDO : StockMovimiento::TIPO_DEVOLUCION_PEDIDO,
                    'Pedido #' . $this->id . ': ajuste de ítem',
                    $this->id,
                    Auth::id()
                );
            }
        }

        if ($item === null) {
            $precio = (float) ($variante ? $variante->precioFinal() : $producto->precioCobrado());
            $this->items()->create([
                'producto_id'     => $producto->id,
                'variante_id'     => $variante ? $variante->id : null,
                'descripcion'     => $variante ? $variante->descripcionCompleta() : $producto->descripcion,
                'precio_unitario' => $precio,
                'cantidad'        => $nuevaCantidad,
                'subtotal'        => $precio * $nuevaCantidad,
                'moneda_id'       => $producto->moneda_id,
                'ajuste_unitario' => $this->ajusteUnitarioPara($producto, $precio),
                'por_encargar'    => $porEncargar,
            ]);
        } else {
            $item->cantidad = $nuevaCantidad;
            $item->subtotal = $item->precio_unitario * $nuevaCantidad;
            $item->por_encargar = $porEncargar;
            $item->save();
        }

        $this->recalcularTotal();

        return ['ok' => true, 'error' => null];
    }

    /**
     * Cómo se reparte un cambio de cantidad en un pedido confirmado, entre el stock
     * y lo que falta encargar:
     * - Más unidades: salen del stock. De un producto que se pide sin stock sale lo
     *   que haya y el resto queda por encargar.
     * - Menos unidades: primero se dejan de encargar y, si no alcanza, vuelven al stock.
     *
     * @param  Producto|Variante  $origen
     * @return int[] [variación del stock, cuántas quedan por encargar]
     */
    private function repartirCambio($origen, Producto $producto, int $diferencia, int $porEncargar): array
    {
        if ($diferencia > 0) {
            $sale = $producto->por_encargue ? min($diferencia, max(0, (int) $origen->fresh()->stock)) : $diferencia;

            return [-$sale, $porEncargar + $diferencia - $sale];
        }

        $menos = -$diferencia;
        $dejaDeEncargar = min($menos, $porEncargar);

        return [$menos - $dejaDeEncargar, $porEncargar - $dejaDeEncargar];
    }
}
