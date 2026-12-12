<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un estado de la lista de los pedidos (Pendiente, En preparación, Entregado…). La
 * tienda les cambia el nombre y el color, y puede sumar los suyos.
 *
 * Cada estado es de una etapa del stock, que es lo que mueve el stock:
 * - pendiente: el pedido todavía no lo tocó;
 * - confirmado: ya se descontó (En preparación, Entregado… también son de esta);
 * - cancelado: se devolvió.
 * Se pasa de una etapa a otra sólo con Confirmar o Cancelar, que mueven el stock.
 * Dentro de una etapa, el estado se cambia libremente. El de base de cada etapa no
 * se borra: es el que toma el pedido al crearse, al confirmarlo o al cancelarlo.
 */
class PedidoEstado extends Model
{
    const PENDIENTE  = 'pendiente';
    const CONFIRMADO = 'confirmado';
    const CANCELADO  = 'cancelado';

    /** color => [nombre, fondo, letra] */
    const COLORES = [
        'amarillo' => ['Amarillo', '#ffc107', '#212529'],
        'naranja'  => ['Naranja', '#fd7e14', '#212529'],
        'celeste'  => ['Celeste', '#0dcaf0', '#212529'],
        'azul'     => ['Azul', '#0d6efd', '#ffffff'],
        'violeta'  => ['Violeta', '#6f42c1', '#ffffff'],
        'verde'    => ['Verde', '#198754', '#ffffff'],
        'rojo'     => ['Rojo', '#dc3545', '#ffffff'],
        'gris'     => ['Gris', '#6c757d', '#ffffff'],
    ];

    /** Los íconos para elegir: clase de Bootstrap Icons => nombre en palabras. */
    const ICONOS = [
        'bi-hourglass-split' => 'Reloj de arena',
        'bi-clock'           => 'Reloj',
        'bi-check-circle'    => 'Tilde',
        'bi-check2-all'      => 'Doble tilde',
        'bi-box-seam'        => 'Caja',
        'bi-bag-check'       => 'Bolsa lista',
        'bi-truck'           => 'Camión',
        'bi-shop'            => 'Local',
        'bi-house-check'     => 'Casa',
        'bi-cash-coin'       => 'Plata',
        'bi-chat-dots'       => 'Mensaje',
        'bi-flag'            => 'Bandera',
        'bi-x-circle'        => 'Cruz',
    ];

    protected $table = 'pedido_estados';

    protected $fillable = ['nombre', 'color', 'icono', 'etapa', 'base', 'orden'];

    protected $casts = [
        'base'  => 'boolean',
        'orden' => 'integer',
    ];

    public function pedidos()
    {
        return $this->hasMany(Pedido::class, 'pedido_estado_id');
    }

    /** Todos, en el orden de la lista. */
    public static function enOrden()
    {
        return static::orderBy('orden')->orderBy('id')->get();
    }

    /** El de base de la etapa: el que toma el pedido al crearse, confirmarlo o cancelarlo. */
    public static function deBase(string $etapa): self
    {
        $estado = static::where('etapa', $etapa)->where('base', true)->first();
        if (!$estado) {
            throw new \LogicException("Falta el estado de base de la etapa «{$etapa}».");
        }

        return $estado;
    }

    /**
     * Las etapas en las que se puede sumar un estado, en palabras simples. Cancelado
     * no: un pedido cancelado ya no sigue.
     */
    public static function etapasParaSumar(): array
    {
        return [
            self::PENDIENTE  => 'Antes de confirmar (todavía no descuenta stock)',
            self::CONFIRMADO => 'Después de confirmar (el stock ya se descontó)',
        ];
    }

    public static function colorValido($color): string
    {
        return is_string($color) && isset(self::COLORES[$color]) ? $color : 'gris';
    }

    public static function iconoValido($icono): string
    {
        return is_string($icono) && isset(self::ICONOS[$icono]) ? $icono : 'bi-flag';
    }

    /** Para el style="" del cartelito. */
    public function estilo(): string
    {
        [, $fondo, $letra] = self::COLORES[self::colorValido($this->color)];

        return "background-color: {$fondo}; color: {$letra};";
    }

    /** Cuándo se usa, para la lista de estados. */
    public function etapaEnPalabras(): string
    {
        if ($this->etapa === self::CANCELADO) {
            return 'Cancelado: el stock se devolvió';
        }

        return self::etapasParaSumar()[$this->etapa] ?? $this->etapa;
    }

    /** Por qué no se borra uno de base. */
    public function motivoParaNoBorrar(): ?string
    {
        if (!$this->base) {
            return null;
        }
        $cuando = [
            self::PENDIENTE  => 'el que toma un pedido nuevo',
            self::CONFIRMADO => 'el que toma un pedido al confirmarlo',
            self::CANCELADO  => 'el que toma un pedido al cancelarlo',
        ][$this->etapa] ?? 'uno de los fijos';

        return "«{$this->nombre}» no se puede borrar: es {$cuando}. Podés cambiarle el nombre o el color.";
    }
}
