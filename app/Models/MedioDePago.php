<?php

namespace App\Models;

use App\Support\AjusteDePago;
use App\Support\CuentaConMedioDePago;
use App\Support\LineaDeCarrito;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Un medio de pago que ofrece la tienda (Efectivo, Transferencia, Mercado Pago…),
 * con un descuento o recargo general opcional.
 *
 * El cliente elige uno al finalizar el pedido; el ajuste se calcula con
 * App\Support\CuentaConMedioDePago. Un producto puede tener su propio ajuste con un
 * medio (Producto::mediosDePago), que manda sobre el general.
 *
 * Si la tienda no tiene ninguno activo, el checkout es el de siempre: no se pide
 * cómo pagar.
 */
class MedioDePago extends Model
{
    protected $table = 'medios_pago';

    protected $fillable = ['nombre', 'icono', 'logos', 'detalle', 'activo', 'ajuste', 'modo', 'valor', 'orden'];

    protected $casts = [
        'activo' => 'boolean',
        'logos'  => 'array',
        'valor'  => 'decimal:2',
        'orden'  => 'integer',
    ];

    /**
     * Los logos que se pueden mostrar, en el orden en que se ofrecen. Cada uno es
     * public/img/medios-pago/{clave}.svg (origen y licencias en el LEEME.txt de esa
     * carpeta). Con logos, el medio muestra sus logos; sin, su dibujo (ICONOS).
     */
    const LOGOS = [
        'visa'        => 'Visa',
        'mastercard'  => 'Mastercard',
        'amex'        => 'American Express',
        'maestro'     => 'Maestro',
        'diners'      => 'Diners Club',
        'mercadopago' => 'Mercado Pago',
        'paypal'      => 'PayPal',
    ];

    /**
     * Sólo claves conocidas, sin repetir y en el orden en que se eligieron: lo que
     * venga de un formulario se limpia acá y no se rechaza.
     *
     * @param mixed $logos
     * @return string[]
     */
    public static function logosValidos($logos): array
    {
        if (!is_array($logos)) {
            return [];
        }

        return array_values(array_unique(array_filter($logos, function ($clave) {
            return is_string($clave) && isset(self::LOGOS[$clave]);
        })));
    }

    /** Con ?v= que cambia con el archivo: si se retoca un logo, nadie se queda con el viejo. */
    public static function urlDelLogo(string $clave): string
    {
        $ruta = 'img/medios-pago/' . $clave . '.svg';

        return asset($ruta) . '?v=' . @filemtime(public_path($ruta));
    }

    /** Los logos de este medio, ya limpios: [clave => nombre]. */
    public function listaDeLogos(): array
    {
        $lista = [];
        foreach (self::logosValidos($this->logos) as $clave) {
            $lista[$clave] = self::LOGOS[$clave];
        }

        return $lista;
    }

    /** Los íconos que se pueden elegir (Bootstrap Icons), con un nombre para el selector. */
    const ICONOS = [
        'bi-cash-coin'           => 'Billetes',
        'bi-bank'                => 'Banco',
        'bi-wallet2'             => 'Billetera',
        'bi-credit-card'         => 'Tarjeta',
        'bi-credit-card-2-front' => 'Tarjeta de débito',
        'bi-qr-code'             => 'Código QR',
        'bi-phone'               => 'Celular',
        'bi-shop'                => 'En el local',
        'bi-truck'               => 'Al recibir',
        'bi-piggy-bank'          => 'Alcancía',
    ];

    public static function iconoValido($icono): string
    {
        return is_string($icono) && isset(self::ICONOS[$icono]) ? $icono : 'bi-wallet2';
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true)->orderBy('orden')->orderBy('id');
    }

    public function pedidos()
    {
        return $this->hasMany(Pedido::class, 'medio_pago_id');
    }

    /** Productos con un ajuste propio para este medio. */
    public function productos()
    {
        return $this->belongsToMany(Producto::class, 'producto_medio_pago', 'medio_pago_id', 'producto_id')
            ->withPivot(['ajuste', 'modo', 'valor']);
    }

    /** El descuento o recargo general: el que vale para los productos sin uno propio. */
    public function ajusteGeneral(): AjusteDePago
    {
        return AjusteDePago::de($this->ajuste, $this->modo, $this->valor);
    }

    /**
     * Los ajustes propios de estos productos con este medio: producto_id => ajuste.
     * Un producto sin fila usa el general (no está en el resultado).
     *
     * @return array<int, AjusteDePago>
     */
    public function ajustesPropiosDe(array $productoIds): array
    {
        if (empty($productoIds) || !$this->exists) {
            return [];
        }

        $propios = [];
        foreach (DB::table('producto_medio_pago')->where('medio_pago_id', $this->id)
                     ->whereIn('producto_id', array_unique($productoIds))->get() as $fila) {
            $propios[(int) $fila->producto_id] = AjusteDePago::de($fila->ajuste, $fila->modo, $fila->valor);
        }

        return $propios;
    }

    /**
     * La cuenta del carrito pagando con este medio.
     *
     * @param LineaDeCarrito[] $lineas
     */
    public function cuentaPara(array $lineas): CuentaConMedioDePago
    {
        $propios = $this->ajustesPropiosDe(array_map(function (LineaDeCarrito $l) { return (int) $l->producto->id; }, $lineas));

        $datos = [];
        foreach ($lineas as $i => $linea) {
            $datos[$i] = [
                'moneda_id' => $linea->producto->moneda_id,
                'precio'    => $linea->precio(),
                'cantidad'  => $linea->cantidad,
                'ajuste'    => $propios[(int) $linea->producto->id] ?? null,
            ];
        }

        return CuentaConMedioDePago::calcular($datos, $this->ajusteGeneral(), self::idMonedaDelFijo(), self::cotizaciones());
    }

    /**
     * Lo que guarda el pedido de este medio: la regla general de ese momento (si
     * después cambia el descuento, el pedido no se recalcula distinto), en qué moneda
     * está el monto fijo y si entró en la cuenta.
     */
    public function reglaParaElPedido(CuentaConMedioDePago $cuenta): array
    {
        return $this->ajusteGeneral()->aArray() + [
            'moneda_id'   => self::idMonedaDelFijo(),
            'fijo_aplica' => $cuenta->fijoAplica,
        ];
    }

    /** El monto fijo general está en la moneda de la tienda. */
    public static function idMonedaDelFijo(): ?int
    {
        $base = Moneda::base();

        return $base ? (int) $base->id : null;
    }

    /** @return array<int, float> moneda_id => cotización */
    public static function cotizaciones(): array
    {
        return Moneda::pluck('cotizacion', 'id')->map(function ($c) { return (float) $c; })->all();
    }

    /** "10% de descuento" / "$500 de recargo por compra" / "" : para el cliente. */
    public function textoDelAjuste(?string $simbolo = null): string
    {
        $ajuste = $this->ajusteGeneral();
        if ($ajuste->esNinguno()) {
            return '';
        }
        if ($simbolo === null) {
            $base = Moneda::base();
            $simbolo = $base ? $base->simbolo : '$';
        }

        return $ajuste->texto($simbolo) . ($ajuste->esMonto() ? ' por compra' : '');
    }
}
