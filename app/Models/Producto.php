<?php

namespace App\Models;

use App\Support\OrdenDeCaracteristicas;
use App\Support\PrecioVenta;
use App\Support\StockResult;
use App\Support\PrecioAConsultar;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Producto extends Model
{
    use HasFactory;

    /**
     * TODO(public_id): la columna public_id quedó sin uso funcional.
     *
     * Era la route key (UUID, para que un bot no pudiera enumerar el catálogo con
     * ids secuenciales), pero hoy la URL es /producto/{slug}/{id} y el sitemap
     * publica 30.000+ URLs con sus ids, así que ya no oculta nada. Sobrevive sólo
     * para que sigan resolviendo los links viejos /producto/{uuid}.
     *
     * Para eliminarla: `grep -rn "TODO(public_id)"` lista los puntos a tocar
     * (este boot, $fillable, la ruta legacy + su controlador y su test, y los ids
     * del DOM en carrito/index.blade.php), y después una migración que dropee la
     * columna. Los tres primeros van juntos o el carrito se rompe en silencio.
     */
    protected static function boot()
    {
        parent::boot();
        static::creating(function ($modelo) {
            if (empty($modelo->public_id)) {
                $modelo->public_id = Str::uuid()->toString();
            }
            if (empty($modelo->slug)) {
                $modelo->slug = static::generarSlug($modelo->descripcion);
            }
        });
    }

    protected $fillable = [
        'public_id',
        'proveedor_id',
        'id_proveedor',
        'descripcion',
        'slug',
        'detalle',
        'meta_title',
        'meta_description',
        'precio',
        'precio_oferta',
        'moneda_id',
        'precio_compra',
        'moneda_compra_id',
        'margen_ganancia',
        'modo_precio_venta',
        'precio_consultar',
        'disponible',
        'stock',
        'por_encargue',
        'url_imagen',
    ];

    protected $casts = [
        'precio' => 'decimal:2',
        'precio_oferta' => 'decimal:2',
        'precio_compra' => 'decimal:2',
        'margen_ganancia' => 'decimal:2',
        'precio_consultar' => 'boolean',
        'disponible' => 'boolean',
        'por_encargue' => 'boolean',
        'stock' => 'integer',
    ];

    /**
     * Cuánto cuesta el producto y cuánto se le gana es información interna: no tiene
     * por qué salir de la administración. Ocultarlos acá cubre de una sola vez
     * cualquier serialización del modelo (toJson, response()->json, @json) presente
     * o futura, en vez de depender de que cada call site se acuerde de sacarlos.
     */
    protected $hidden = [
        'precio_compra',
        'moneda_compra_id',
        'margen_ganancia',
        'modo_precio_venta',
    ];

    // ─── Precio de venta ─────────────────────────────────────────────────────
    //
    // El precio de venta se PERSISTE siempre en la columna `precio`, incluso en modo
    // margen, donde es un valor derivado. No es un accessor calculado a propósito:
    // el carrito, los pedidos, la grilla de la tienda, el orderBy('precio'), los
    // filtros por precio, el schema.org y el sitemap leen la columna, y un accessor
    // los dejaría a todos afuera del cálculo o los obligaría a cargar dos monedas por
    // producto para poder ordenar 30.000 filas.
    //
    // El costo de eso es que el valor derivado hay que mantenerlo al día: lo hacen
    // ajustarPrecioSegunModo() al guardar un producto y recalcularPreciosEnMargen()
    // al cambiar una cotización.

    // ─── Precio con descuento (oferta) ───────────────────────────────────────
    //
    // `precio_oferta` es opcional y NO reemplaza a `precio`: `precio` sigue siendo el
    // de lista (el que calcula el margen). La oferta vale sólo si es mayor que cero y
    // menor que el precio; si no (por ejemplo, el margen bajó el precio por debajo de
    // la oferta), se cobra el precio y no se tacha nada. Lo que cobra y muestra la
    // tienda sale de precioCobrado() o, en SQL, de sqlPrecioCobrado().

    //
    // Con `precio_consultar` la tienda dice "Consultar precio" (PrecioAConsultar): los
    // dos quedan guardados para el panel, pero hacia afuera el producto vale 0.

    public function tieneOferta(): bool
    {
        return !$this->precio_consultar && $this->ofertaVale();
    }

    private function ofertaVale(): bool
    {
        return $this->precio_oferta !== null
            && (float) $this->precio_oferta > 0
            && (float) $this->precio_oferta < (float) $this->precio;
    }

    /** Lo que se cobra: la oferta si vale, si no el precio. */
    public function precioCobrado(): float
    {
        return $this->precio_consultar ? 0.0 : $this->precioGuardado();
    }

    /** Lo mismo aunque esté "a consultar": para el panel (la lista, armar un pedido). */
    public function precioGuardado(?Variante $variante = null): float
    {
        if ($variante && $variante->precio !== null) {
            return (float) $variante->precio;
        }

        return $this->ofertaVale() ? (float) $this->precio_oferta : (float) $this->precio;
    }

    /** El precio tachado: el de lista cuando hay oferta; null si no hay. */
    public function precioAnterior(): ?float
    {
        return $this->tieneOferta() ? (float) $this->precio : null;
    }

    /** "-20%": cuánto se ahorra con la oferta, redondeado; null sin oferta. */
    public function porcentajeDeOferta(): ?int
    {
        if (!$this->tieneOferta()) {
            return null;
        }
        $porcentaje = (int) round((1 - (float) $this->precio_oferta / (float) $this->precio) * 100);

        return $porcentaje > 0 ? $porcentaje : null;
    }

    /** precioCobrado() en SQL, para ordenar y filtrar por precio en la tienda. */
    public static function sqlPrecioCobrado(string $tabla = 'productos'): string
    {
        return "(CASE WHEN {$tabla}.precio_consultar THEN 0 WHEN {$tabla}.precio_oferta > 0 AND {$tabla}.precio_oferta < {$tabla}.precio"
             . " THEN {$tabla}.precio_oferta ELSE {$tabla}.precio END)";
    }

    /**
     * El precio que se ve en la lista, en SQL, para ordenar y filtrar: con variantes de
     * precio propio, el del "Desde $…"; NULL si es a consultar.
     *
     * Las variantes se miran sólo si la tienda tiene alguna con precio propio: es una
     * subconsulta por fila, y en oleomc (30.000 productos, ninguna) no hace falta.
     */
    public static function sqlPrecioDeLista(): string
    {
        $cobrado = self::sqlPrecioCobrado();
        if (!Variante::where('activa', true)->whereNotNull('precio')->exists()) {
            return "NULLIF({$cobrado}, 0)";
        }

        // Con variantes activas manda el mínimo de ellas, igual que en resumenDeVariantes().
        $activas = 'FROM producto_variantes v WHERE v.producto_id = productos.id AND v.activa';

        return "(CASE WHEN EXISTS (SELECT 1 {$activas})"
             . " THEN (SELECT min(NULLIF(COALESCE(v.precio, {$cobrado}), 0)) {$activas})"
             . " ELSE NULLIF({$cobrado}, 0) END)";
    }

    /** "$1.200,00" tachado, con el símbolo de la moneda; null sin oferta. */
    public function precioAnteriorConMoneda(): ?string
    {
        $anterior = $this->precioAnterior();

        return $anterior === null ? null : $this->formatearPrecio($anterior);
    }

    public function formatearPrecio($monto): string
    {
        $simbolo = $this->moneda ? $this->moneda->simbolo : '$';

        return $simbolo . number_format((float) $monto, 2, ',', '.');
    }

    /**
     * Si la tarjeta y la ficha muestran el precio tachado: hay oferta y lo que se
     * muestra es el precio del producto (no un "Desde" de variantes con precios
     * propios distintos).
     */
    public function muestraOferta(): bool
    {
        return $this->tieneOferta() && $this->rangoDePrecios() === null;
    }

    /**
     * Cuánto sale con cada medio de pago que acepta la tienda, para la ficha: "$9.000
     * con Efectivo (10% de descuento)", y también los que no lo cambian ("$10.000 con
     * Tarjeta de crédito"): el cliente ve todo lo que puede usar, no sólo lo que tiene
     * descuento. Con un monto fijo por compra no hay precio por producto: va sólo el texto.
     * A consultar, van los medios solos: "$80.000 de descuento" sin decir de cuánto confunde.
     *
     * @param iterable<MedioDePago> $medios los activos, en orden
     * @return array<int, array{medio: MedioDePago, texto: string, precio: ?string, descuento: bool, cambia: bool}>
     *         cambia: si ese medio tiene descuento o recargo para este producto
     */
    public function preciosSegunMedioDePago($medios): array
    {
        $medios = collect($medios);
        if ($medios->isEmpty()) {
            return [];
        }

        $propios = [];
        foreach (DB::table('producto_medio_pago')->where('producto_id', $this->id)->whereIn('medio_pago_id', $medios->pluck('id'))->get() as $fila) {
            $propios[(int) $fila->medio_pago_id] = \App\Support\AjusteDePago::de($fila->ajuste, $fila->modo, $fila->valor);
        }

        $simbolo = $this->moneda ? $this->moneda->simbolo : '$';
        $precio = $this->precioCobrado();
        $sinPrecio = $this->sinPrecio();
        $lista = [];
        foreach ($medios as $medio) {
            $propio = $propios[(int) $medio->id] ?? null;
            $ajuste = $propio ?: $medio->ajusteGeneral();
            if ($sinPrecio || $ajuste->esNinguno()) {
                $lista[] = [
                    'medio'     => $medio,
                    'texto'     => '',
                    'precio'    => $precio > 0 ? $this->formatearPrecio($precio) : null,
                    'descuento' => false,
                    'cambia'    => false,
                ];
                continue;
            }
            $porCompra = $propio === null && $ajuste->esMonto();
            $lista[] = [
                'medio'     => $medio,
                'texto'     => $porCompra ? $medio->textoDelAjuste() : $ajuste->texto($simbolo) . ($ajuste->esMonto() ? ' por unidad' : ''),
                'precio'    => ($porCompra || $precio <= 0) ? null : $this->formatearPrecio($ajuste->aplicarA($precio)),
                'descuento' => $ajuste->esDescuento(),
                'cambia'    => true,
            ];
        }

        return $lista;
    }

    /**
     * El mejor precio según cómo pague, para la tarjeta de la lista: "$593.100,00 con
     * Transferencia" (como en Tiendanube). Lo carga cargarParaLaGrilla para toda la
     * página; false = ya se miró y ningún medio lo baja.
     *
     * @var array{texto: string, medio: string}|false|null
     */
    private $mejorPrecioSegunComoPague = null;

    /**
     * El medio de pago activo que más baja el precio, con el ajuste propio del producto
     * si tiene (el mismo cálculo que preciosSegunMedioDePago, el de la ficha). Sólo
     * descuentos por unidad: uno de monto fijo por compra no es el precio de un
     * producto. Con variantes de precios distintos, sobre el "Desde".
     *
     * @return array{texto: string, medio: string}|null  texto: "$593.100,00" o "Desde $…"
     */
    public function mejorPrecioSegunComoPague(): ?array
    {
        if ($this->mejorPrecioSegunComoPague === null) {
            static::cargarMejoresPrecios([$this]);
        }

        return $this->mejorPrecioSegunComoPague ?: null;
    }

    /**
     * Todo lo que la tarjeta de la tienda necesita de cada producto, para toda la
     * página de una vez: el resumen de variantes ("Desde $…") y el mejor precio
     * según cómo pague. Después de paginar.
     *
     * @param iterable<Producto> $productos
     */
    public static function cargarParaLaGrilla($productos): void
    {
        static::cargarResumenDeVariantes($productos);
        static::cargarMejoresPrecios($productos);
    }

    /**
     * El mejor precio de cada producto con dos consultas para toda la página (los
     * medios activos y los ajustes propios de estos productos), no unas por tarjeta.
     *
     * @param iterable<Producto> $productos
     */
    private static function cargarMejoresPrecios($productos): void
    {
        $porId = collect($productos)->filter(function ($p) { return $p instanceof self && $p->exists; })->keyBy('id');
        if ($porId->isEmpty()) {
            return;
        }

        $medios = MedioDePago::activos()->get();
        $propios = [];
        if ($medios->isNotEmpty()) {
            $filas = DB::table('producto_medio_pago')->whereIn('producto_id', $porId->keys()->all())
                ->whereIn('medio_pago_id', $medios->pluck('id'))->get();
            foreach ($filas as $fila) {
                $propios[(int) $fila->producto_id][(int) $fila->medio_pago_id] = \App\Support\AjusteDePago::de($fila->ajuste, $fila->modo, $fila->valor);
            }
        }

        foreach ($porId as $id => $producto) {
            $producto->mejorPrecioSegunComoPague = $producto->calcularMejorPrecio($medios, $propios[$id] ?? []) ?: false;
        }
    }

    /** @param array<int, \App\Support\AjusteDePago> $propios por medio_pago_id */
    private function calcularMejorPrecio($medios, array $propios): ?array
    {
        $rango = $this->rangoDePrecios();
        $base = $rango ? (float) $rango[0] : $this->precioCobrado();
        if ($base <= 0) {
            return null;
        }

        $mejor = null;
        foreach ($medios as $medio) {
            $propio = $propios[(int) $medio->id] ?? null;
            $ajuste = $propio ?: $medio->ajusteGeneral();
            // El general en monto es por compra, no por producto: no es un precio de tarjeta.
            if (!$ajuste->esDescuento() || ($propio === null && $ajuste->esMonto())) {
                continue;
            }
            $precio = $ajuste->aplicarA($base);
            if ($precio < $base && ($mejor === null || $precio < $mejor['precio'])) {
                $mejor = ['precio' => $precio, 'medio' => $medio->nombre];
            }
        }

        return $mejor === null ? null : [
            'texto' => ($rango ? 'Desde ' : '') . $this->formatearPrecio($mejor['precio']),
            'medio' => $mejor['medio'],
        ];
    }

    /** Ajuste propio de este producto con cada medio de pago (manda sobre el general). */
    public function mediosDePago()
    {
        return $this->belongsToMany(MedioDePago::class, 'producto_medio_pago', 'producto_id', 'medio_pago_id')
            ->withPivot(['ajuste', 'modo', 'valor'])
            ->withTimestamps();
    }

    /** Precio fijo: el valor lo carga el usuario y no se deriva de nada. */
    const MODO_PRECIO_MANUAL = 'manual';

    /** El precio de venta sale del costo de compra más un margen. */
    const MODO_PRECIO_MARGEN = 'margen';

    /**
     * Sólo del formulario: "Consultar" se guarda en `precio_consultar`, sin tocar el
     * modo ni el precio que tenía. Un precio en 0 también se consulta. Ver PrecioAConsultar.
     */
    const MODO_PRECIO_CONSULTAR = 'consultar';

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** Moneda de VENTA: la del precio que ve el cliente. */
    public function moneda()
    {
        return $this->belongsTo(Moneda::class);
    }

    /** Moneda de COMPRA: la del costo declarado por el proveedor. */
    public function monedaCompra()
    {
        return $this->belongsTo(Moneda::class, 'moneda_compra_id');
    }

    public function esPrecioPorMargen()
    {
        return $this->modo_precio_venta === self::MODO_PRECIO_MARGEN;
    }

    /**
     * Precio de venta que le corresponde al producto según su modo.
     * Indeterminado si está en modo manual o si le falta algún dato de la compra.
     */
    public function precioVentaCalculado()
    {
        if (!$this->esPrecioPorMargen()) {
            return PrecioVenta::indeterminado();
        }

        $compra = $this->monedaCompra;
        $venta  = $this->moneda;

        if (!$compra || !$venta) {
            return PrecioVenta::indeterminado();
        }

        return PrecioVenta::calcular(
            $this->precio_compra,
            $compra->cotizacion,
            $venta->cotizacion,
            $this->margen_ganancia
        );
    }

    /**
     * Deja `precio` consistente con el modo de venta, antes de guardar.
     *
     * En modo margen el precio es derivado y se calcula SIEMPRE en el servidor: la
     * vista previa del formulario es sólo una ayuda visual y el valor que mande el
     * navegador no se usa.
     */
    public function ajustarPrecioSegunModo()
    {
        if (!$this->esPrecioPorMargen()) {
            return $this;
        }

        $calculo = $this->precioVentaCalculado();

        if ($calculo->esCalculable()) {
            $this->precio = $calculo->monto;
        }

        return $this;
    }

    /**
     * Reescribe el precio de todos los productos en modo margen, en un solo UPDATE.
     *
     * Un cambio de cotización afecta a todo el catálogo a la vez; hacerlo producto
     * por producto serían 30.000 SELECT + 30.000 UPDATE por cada vez que se actualiza
     * el dólar. La fórmula la aporta PrecioVenta para que no exista una segunda copia
     * de la cuenta dando vueltas.
     *
     * El `IS DISTINCT FROM` acota el UPDATE a las filas que realmente cambian, así el
     * número que se le informa al usuario es "cuántos precios cambiaron" y no "cuántos
     * productos miré".
     *
     * @param  int|null $monedaId Limita el recálculo a los productos que usan esa
     *                            moneda (de compra o de venta). null = todos.
     * @return int Cantidad de productos cuyo precio cambió.
     */
    public static function recalcularPreciosEnMargen($monedaId = null)
    {
        $precio = PrecioVenta::expresionSql('productos', 'mc', 'mv');

        $sql = 'UPDATE productos SET precio = ' . $precio . ', updated_at = now()'
             . ' FROM monedas mc, monedas mv'
             . ' WHERE productos.modo_precio_venta = ?'
             . '   AND productos.moneda_compra_id = mc.id'
             . '   AND productos.moneda_id = mv.id'
             . '   AND productos.precio_compra IS NOT NULL'
             . '   AND productos.margen_ganancia IS NOT NULL'
             . '   AND productos.precio IS DISTINCT FROM ' . $precio;

        $bindings = [self::MODO_PRECIO_MARGEN];

        if ($monedaId !== null) {
            $sql .= ' AND (productos.moneda_compra_id = ? OR productos.moneda_id = ?)';
            $bindings[] = $monedaId;
            $bindings[] = $monedaId;
        }

        return DB::affectingStatement($sql, $bindings);
    }

    /**
     * Cuántos productos entran en el recálculo de esa moneda.
     *
     * Es el mismo universo que recorre recalcularPreciosEnMargen(), sin el
     * `IS DISTINCT FROM` -- ése sólo se puede evaluar comparando contra el precio
     * nuevo, que todavía no existe. Sirve para avisarle al usuario cuánto se va a
     * mover ANTES de moverlo; si las dos consultas se separan, el aviso miente.
     */
    public static function contarEnMargenPorMoneda($monedaId)
    {
        return static::where('modo_precio_venta', self::MODO_PRECIO_MARGEN)
            ->whereNotNull('precio_compra')
            ->whereNotNull('margen_ganancia')
            ->whereNotNull('moneda_compra_id')
            ->whereNotNull('moneda_id')
            ->where(function ($q) use ($monedaId) {
                $q->where('moneda_compra_id', $monedaId)
                  ->orWhere('moneda_id', $monedaId);
            })
            ->count();
    }

    public function etiquetas()
    {
        return $this->belongsToMany(Etiqueta::class, 'producto_etiqueta')
                    ->using(ProductoEtiqueta::class)
                    ->withPivot('valor', 'etiqueta_valor_id')
                    ->withTimestamps();
    }

    /**
     * Las etiquetas que se muestran en la tienda: etiqueta visible y valor visible.
     *
     * Es la única definición de "qué ve el cliente": tarjetas, ficha y meta title la
     * usan, así que ocultar un valor desde el panel lo saca de todos lados a la vez.
     *
     * Vienen siempre en el mismo orden (globales, las de las categorías, el resto
     * por nombre): ver OrdenDeCaracteristicas.
     */
    public function etiquetasPublicas()
    {
        // Subconsulta y no join: un join no sobrevive a whereHas, y el buscador de la
        // tienda filtra con whereHas sobre esta misma relación.
        $relacion = $this->etiquetas()
            ->where('etiquetas.visible_usuarios', true)
            ->whereIn('producto_etiqueta.etiqueta_valor_id', function ($q) {
                $q->select('id')->from('etiqueta_valores')->where('visible', true);
            });

        $orden = OrdenDeCaracteristicas::ordenSql();
        if ($orden) {
            $relacion->orderByRaw($orden);
        }

        // Con varios valores (Talle: S, M, L), en el orden en que se cargaron.
        return $relacion->orderBy('etiquetas.nombre')->orderBy('producto_etiqueta.id');
    }

    /**
     * Los valores cargados, por característica: etiqueta_id => [valores], en el orden
     * en que se cargaron. Una característica puede tener varios (ver Etiqueta::varios_valores).
     *
     * @return array<int, string[]>
     */
    public function valoresDeCaracteristicas(): array
    {
        $valores = [];
        $filas = DB::table('producto_etiqueta')->where('producto_id', $this->id)->orderBy('id')->get(['etiqueta_id', 'valor']);
        foreach ($filas as $fila) {
            $valores[(int) $fila->etiqueta_id][] = $fila->valor;
        }

        return $valores;
    }

    /**
     * Para mostrar: una entrada por característica con todos sus valores juntos, en
     * el orden de la lista recibida (etiquetas o etiquetasPublicas, ya cargadas).
     * "Talle: S, M, L" en vez de tres chips de Talle.
     *
     * @param \Illuminate\Support\Collection $etiquetas con pivot->valor
     * @return array<int, array{etiqueta: Etiqueta, valores: string[], texto: string}>
     */
    public static function agruparCaracteristicas($etiquetas): array
    {
        $grupos = [];
        foreach ($etiquetas as $etiqueta) {
            if (!isset($grupos[$etiqueta->id])) {
                $grupos[$etiqueta->id] = ['etiqueta' => $etiqueta, 'valores' => []];
            }
            $grupos[$etiqueta->id]['valores'][] = (string) $etiqueta->pivot->valor;
        }

        return array_values(array_map(function ($grupo) {
            $grupo['texto'] = implode(', ', $grupo['valores']);
            return $grupo;
        }, $grupos));
    }

    /**
     * Las categorías asignadas a mano. El producto aparece también en las de arriba
     * de cada una (ver scopeEnCategoria), sin que haga falta asignarlas.
     */
    public function categorias()
    {
        return $this->belongsToMany(Categoria::class, 'categoria_producto')->withTimestamps();
    }

    /**
     * El estante donde se muestra el producto en las migas de pan de su ficha:
     * de las categorías visibles en la tienda, la de más niveles (Bebidas ›
     * Gaseosas dice más que Bebidas sola); entre las de igual nivel, la de menor
     * orden. null si no está en ninguna visible.
     *
     * Las madres vienen en la misma carga (hasta NIVEL_MAXIMO), así que linaje()
     * no hace consultas de más.
     */
    public function estanteParaMigas(): ?Categoria
    {
        $elegida = null;

        $categorias = $this->categorias()->with('parent.parent')
            ->orderBy('categorias.orden')->orderBy('categorias.id')->get();

        foreach ($categorias as $categoria) {
            if ($categoria->esVisibleEnTienda() && ($elegida === null || $categoria->nivel() > $elegida->nivel())) {
                $elegida = $categoria;
            }
        }

        return $elegida;
    }

    public function especificaciones()
    {
        return $this->hasMany(ProductoEspecificacion::class);
    }

    // Imágenes adicionales (la principal vive en url_imagen del producto)
    public function imagenes()
    {
        return $this->hasMany(ProductoImagen::class)->orderBy('orden')->orderBy('id');
    }

    // Todas las imágenes para el carrusel: principal primero, luego las adicionales
    public function galeria()
    {
        $imgs = collect();
        if ($this->imagen_url) {
            $imgs->push((object) ['imagen_url' => $this->imagen_url]);
        }
        foreach ($this->imagenes as $img) {
            $imgs->push((object) ['imagen_url' => $img->imagen_url]);
        }
        return $imgs;
    }

    public function movimientos()
    {
        return $this->hasMany(StockMovimiento::class);
    }

    /** Lo que el cliente elige al comprar (Talle M, Color Rojo), cada una con su stock. */
    public function variantes()
    {
        return $this->hasMany(Variante::class)->orderBy('orden')->orderBy('id');
    }

    public function tieneVariantes(): bool
    {
        if ($this->relationLoaded('variantes')) {
            return $this->variantes->isNotEmpty();
        }
        // Una lista (el carrito) lo trae con withCount('variantes'): sin una consulta por producto.
        if (array_key_exists('variantes_count', $this->attributes)) {
            return (int) $this->attributes['variantes_count'] > 0;
        }

        return $this->exists && $this->variantes()->exists();
    }

    /**
     * Cuántas variantes activas tiene y el precio de la más barata y la más cara,
     * para la tarjeta de la tienda. Lo carga cargarResumenDeVariantes para toda la
     * página de una vez; si no, se consulta para este producto.
     *
     * @var array{activas: int, minimo: float|null, maximo: float|null}|null
     */
    private $resumenDeVariantes = null;

    /**
     * Una sola consulta para toda la grilla: antes cada tarjeta con variantes hacía
     * la suya para el "Desde $…", y el conteo de activas se calculaba como subconsulta
     * en las 30.000 filas de una categoría de oleomc antes de ordenarlas y cortar la
     * página (de ~100 ms a ~10 ms al ordenar por precio o por más nuevos).
     *
     * @param iterable<Producto> $productos
     */
    public static function cargarResumenDeVariantes($productos): void
    {
        $porId = collect($productos)->filter(function ($p) { return $p instanceof self && $p->exists; })->keyBy('id');
        if ($porId->isEmpty()) {
            return;
        }

        $resumenes = static::consultarResumenesDeVariantes($porId->keys()->all());
        foreach ($porId as $id => $producto) {
            $producto->resumenDeVariantes = $resumenes[$id];
        }
    }

    /** @return array<int, array{activas: int, minimo: float|null, maximo: float|null}> por producto_id */
    private static function consultarResumenesDeVariantes(array $ids): array
    {
        $filas = DB::table('producto_variantes as v')
            ->join('productos as p', 'p.id', '=', 'v.producto_id')
            ->where('v.activa', true)
            ->whereIn('v.producto_id', $ids)
            ->groupBy('v.producto_id')
            ->selectRaw('v.producto_id, count(*) AS activas, min(NULLIF(COALESCE(v.precio, ' . self::sqlPrecioCobrado('p') . '), 0)) AS minimo, max(NULLIF(COALESCE(v.precio, ' . self::sqlPrecioCobrado('p') . '), 0)) AS maximo')
            ->get()
            ->keyBy('producto_id');

        $resumenes = [];
        foreach ($ids as $id) {
            $fila = $filas->get($id);
            $resumenes[$id] = [
                'activas' => $fila ? (int) $fila->activas : 0,
                'minimo'  => ($fila && $fila->minimo !== null) ? (float) $fila->minimo : null,
                'maximo'  => ($fila && $fila->maximo !== null) ? (float) $fila->maximo : null,
            ];
        }

        return $resumenes;
    }

    /** @return array{activas: int, minimo: float|null, maximo: float|null} */
    private function resumenDeVariantes(): array
    {
        if ($this->resumenDeVariantes !== null) {
            return $this->resumenDeVariantes;
        }
        if (!$this->exists) {
            return ['activas' => 0, 'minimo' => null, 'maximo' => null];
        }

        // Suelto no se guarda: un producto que se edita en el mismo pedido no se
        // tiene que quedar con el resumen de antes.
        return static::consultarResumenesDeVariantes([$this->id])[$this->id];
    }

    /** $producto->variantes_activas: cuántas variantes se venden (la tarjeta lleva a elegir una). */
    public function getVariantesActivasAttribute(): int
    {
        return $this->resumenDeVariantes()['activas'];
    }

    /**
     * Con variantes de precios distintos, el más barato y el más caro de las que se
     * venden ([min, max]); null si no tiene variantes o cuestan todas lo mismo. Las
     * que no tienen precio (0) no cuentan: si no, diría "Desde $0,00".
     */
    public function rangoDePrecios(): ?array
    {
        $resumen = $this->resumenDeVariantes();
        if ($resumen['activas'] === 0 || $resumen['minimo'] === null || $resumen['minimo'] === $resumen['maximo']) {
            return null;
        }

        return [$resumen['minimo'], $resumen['maximo']];
    }

    /** Sin precio que mostrar: vacío o en 0 y, con variantes, ninguna tiene uno propio. */
    public function sinPrecio(): bool
    {
        $resumen = $this->resumenDeVariantes();

        return $resumen['activas'] > 0 ? $resumen['minimo'] === null : $this->precioCobrado() <= 0;
    }

    /**
     * "$19.000,00"; con variantes de precios distintos, "Desde $19.000,00"; y sin
     * precio, "Consultar precio" (ver PrecioAConsultar).
     */
    public function precioParaMostrar(): string
    {
        if ($this->sinPrecio()) {
            return PrecioAConsultar::TEXTO;
        }

        $rango = $this->rangoDePrecios();
        if ($rango === null) {
            // El producto en 0 y el precio puesto en las variantes: vale el de ellas.
            return $this->precioCobrado() > 0
                ? $this->precio_con_moneda
                : $this->formatearPrecio($this->resumenDeVariantes()['minimo']);
        }
        $simbolo = $this->moneda ? $this->moneda->simbolo : '$';

        return 'Desde ' . $simbolo . number_format($rango[0], 2, ',', '.');
    }

    public function recalcularStockDeVariantes(): void
    {
        $total = (int) Variante::where('producto_id', $this->id)->where('activa', true)->sum('stock');
        static::where('id', $this->id)->update(['stock' => $total]);
        $this->stock = $total;
    }

    /**
     * Registra un movimiento de stock y actualiza el campo `stock` atómicamente.
     * Usa lock pesimista para evitar condiciones de carrera concurrentes.
     *
     * @throws \UnderflowException si el movimiento resultaría en stock negativo
     */
    public function registrarMovimiento($variacion, $tipo, $descripcion = null, $pedidoId = null, $userId = null)
    {
        // Con variantes el stock es de cada una (Variante::registrarMovimiento): mover
        // el del producto lo desarmaría de la suma.
        if ($this->tieneVariantes()) {
            throw new \LogicException("\"{$this->descripcion}\" tiene variantes: el stock se mueve en cada una.");
        }

        return DB::transaction(function () use ($variacion, $tipo, $descripcion, $pedidoId, $userId) {
            $stockActual     = static::where('id', $this->id)->lockForUpdate()->value('stock');
            $stockResultante = $stockActual + $variacion;

            if ($stockResultante < 0) {
                throw new \UnderflowException(
                    "El movimiento resultaría en stock negativo para \"{$this->descripcion}\" (actual: {$stockActual}, variación: {$variacion})."
                );
            }

            static::where('id', $this->id)->update(['stock' => $stockResultante]);
            $this->stock = $stockResultante;

            return StockMovimiento::create([
                'producto_id'      => $this->id,
                'tipo'             => $tipo,
                'variacion'        => $variacion,
                'stock_resultante' => $stockResultante,
                'descripcion'      => $descripcion,
                'pedido_id'        => $pedidoId,
                'user_id'          => $userId,
            ]);
        });
    }

    /**
     * El precio para mostrar, con símbolo y en formato argentino: $4.500,00 (el
     * mismo que el carrito y los pedidos). Antes salía $4,500.00, que en Argentina
     * se lee como cuatro pesos con quinientos.
     */
    public function getPrecioConMonedaAttribute()
    {
        // Lo que se cobra: con oferta, la oferta (el de lista va tachado al lado).
        return $this->formatearPrecio($this->precioCobrado());
    }

    public function estaDisponible()
    {
        return $this->disponible && ($this->stock > 0 || $this->por_encargue);
    }

    /**
     * Retorna el límite máximo de unidades que se pueden pedir.
     * null = sin límite (por encargue o sin control de stock).
     */
    public function stockMaximo()
    {
        if ($this->por_encargue || $this->stock === null) {
            return null;
        }
        return (int) $this->stock;
    }

    /**
     * Lo mismo que evaluarCantidad, para el carrito de la tienda: un producto que no
     * se muestra en la tienda tampoco se puede pedir (aunque alguien tenga el enlace).
     */
    public function evaluarParaLaTienda($solicitada)
    {
        if (!$this->disponible) {
            return StockResult::insuficiente(0, '"' . $this->descripcion . '" ya no está a la venta.');
        }

        return $this->evaluarCantidad($solicitada);
    }

    /**
     * Evalúa si la cantidad solicitada es satisfacible con el stock actual.
     * Retorna un StockResult con la cantidad permitida y, si corresponde, el motivo del recorte.
     */
    public function evaluarCantidad($solicitada)
    {
        $maximo = $this->stockMaximo();

        if ($maximo === null) {
            return StockResult::ok($solicitada);
        }

        if ($maximo <= 0) {
            return StockResult::insuficiente(0, 'Sin stock disponible para "' . $this->descripcion . '".');
        }

        if ($solicitada > $maximo) {
            return StockResult::insuficiente($maximo, 'Stock insuficiente para "' . $this->descripcion . '". Disponible: ' . $maximo . '.');
        }

        return StockResult::ok($solicitada);
    }

    /**
     * URL completa de la imagen principal.
     * Usa url() en vez de Storage::url() para respetar el dominio del tenant en multi-tenant.
     */
    public function getImagenUrlAttribute()
    {
        if (!$this->url_imagen) {
            return null;
        }
        if (strpos($this->url_imagen, 'http') === 0) {
            return $this->url_imagen;
        }
        return url('storage/' . $this->url_imagen);
    }

    public function esImagenExterna()
    {
        return $this->url_imagen && strpos($this->url_imagen, 'http') === 0;
    }

    /**
     * Si hay otro producto con la misma descripción. null = todavía no se averiguó.
     *
     * @var bool|null
     */
    private $descripcionRepetida = null;

    /**
     * Meta title SEO. Si no se cargó uno específico, es la descripción; y sólo si
     * otro producto tiene la misma descripción, se le suman los valores de las
     * etiquetas visibles que la descripción no dice ya.
     *
     * Existe porque en catálogos importados la descripción suele ser sólo un código
     * de pieza que se repite: en oleomc hay 185 productos llamados "CTC-1140760".
     * Para Google eso son 185 páginas con el mismo título -- contenido duplicado, e
     * indexa una sola. Sumando fabricante, aplicación y modelo pasan a ser 45 títulos
     * distintos, y encima con los términos que la gente busca de verdad
     * ("Caterpillar 330C" se busca; el código de pieza no).
     *
     * Pero sumarlos siempre ensuciaba los nombres que ya eran únicos: "Protector
     * solar FPS 50 200 ml · 200 ml · 50 · La Roche-Posay" en la pestaña del
     * navegador. Con una descripción única, la descripción alcanza.
     *
     * Sin recorte a propósito: Google recorta la *visualización* alrededor de los 60
     * caracteres pero indexa el título completo, así que limitarlo sólo lograría dejar
     * afuera el dato que distingue un producto de otro.
     */
    public function getMetaTitleAttribute($value)
    {
        if ($value) {
            return $value;
        }

        $descripcion = trim((string) $this->descripcion);
        if (!$this->tieneDescripcionRepetida()) {
            return $descripcion;
        }

        $partes = [$descripcion];
        $yaDicho = $this->paraComparar($descripcion);

        foreach ($this->etiquetasPublicas as $etiqueta) {
            $valor = trim((string) $etiqueta->pivot->valor);
            $comparable = $this->paraComparar($valor);

            // "200 ml" no se repite si la descripción ya lo dice.
            if ($valor !== '' && strpos($yaDicho, $comparable) === false) {
                $partes[] = $valor;
                $yaDicho .= ' ' . $comparable;
            }
        }

        return implode(' · ', $partes);
    }

    /**
     * Para cuando el que arma el producto ya lo sabe (o en memoria, sin base). Si no
     * se avisa, tieneDescripcionRepetida() lo consulta una vez.
     */
    public function marcarDescripcionRepetida(bool $repetida): self
    {
        $this->descripcionRepetida = $repetida;
        return $this;
    }

    public function tieneDescripcionRepetida(): bool
    {
        if ($this->descripcionRepetida === null) {
            $this->descripcionRepetida = static::query()
                ->whereRaw('lower(trim(descripcion)) = ?', [mb_strtolower(trim((string) $this->descripcion))])
                ->when($this->exists, function ($q) { $q->where('id', '<>', $this->id); })
                ->exists();
        }

        return $this->descripcionRepetida;
    }

    private function paraComparar(string $texto): string
    {
        return ' ' . preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($texto))) . ' ';
    }

    /**
     * Meta description SEO. Si no se cargó una específica, se arma a partir del detalle
     * (sin HTML) o, en su defecto, de la descripción.
     */
    public function getMetaDescriptionAttribute($value)
    {
        if ($value) {
            return $value;
        }

        $texto = $this->detalle ? strip_tags(\App\Support\HtmlSeguro::limpiar($this->detalle)) : $this->descripcion;
        $texto = trim(preg_replace('/\s+/', ' ', $texto));

        // Str::limit() agrega "..." DESPUÉS del límite indicado, así que hay que
        // restarle el largo del sufijo para que el total no supere 160 caracteres.
        return Str::limit($texto, 160 - 3);
    }

    /**
     * Productos que tienen la etiqueta indicada y, si se pasa, con ese valor.
     *
     * El valor se compara como lo hace EtiquetaValor: sin distinguir mayúsculas ni
     * espacios de más. El que llega de un menú o de la URL lo tipeó alguien, y para
     * quien arma un menú "Afnan" y "afnan " son la misma marca.
     */
    public function scopeConEtiqueta($query, $etiquetaId, $valor = null)
    {
        $valor = EtiquetaValor::limpiar($valor);

        return $query->whereHas('etiquetas', function ($q) use ($etiquetaId, $valor) {
            $q->where('etiquetas.id', $etiquetaId);

            if ($valor !== '') {
                $q->whereIn('producto_etiqueta.etiqueta_valor_id', function ($sub) use ($etiquetaId, $valor) {
                    $sub->select('id')
                        ->from('etiqueta_valores')
                        ->where('etiqueta_id', $etiquetaId)
                        ->where('normalizado', EtiquetaValor::normalizar($valor));
                });
            }
        });
    }

    /**
     * Los productos que muestra un menú: su filtro sumado al de cada menú de arriba
     * (ver Menu::linaje) y su disponibilidad.
     *
     * Es la única definición: la tienda, el contador de la lista de menús y el del
     * formulario la usan, así lo que dice el panel es lo que ve el cliente.
     */
    public function scopeDelMenu($query, Menu $menu)
    {
        foreach ($menu->linaje() as $nivel) {
            if ($nivel->tipo_enlace === Menu::TIPO_PROVEEDOR) {
                $query->where('proveedor_id', $nivel->enlace_id);
            } elseif ($nivel->tipo_enlace === Menu::TIPO_ETIQUETA) {
                $query->conEtiqueta($nivel->enlace_id, $nivel->enlace_valor);
            } elseif ($nivel->tipo_enlace === Menu::TIPO_ESPECIFICACION) {
                $valor = (string) $nivel->enlace_valor;
                $query->whereHas('especificaciones', function ($q) use ($valor) {
                    $q->where('valor', 'ilike', '%' . $valor . '%');
                });
            } elseif ($nivel->tipo_enlace === Menu::TIPO_CATEGORIA) {
                // Si la categoría ya no existe, el menú no muestra nada (no "todo").
                $nivel->categoria ? $query->enCategoria($nivel->categoria) : $query->whereRaw('false');
            }
        }

        return $query->segunDisponibilidadDelMenu($menu);
    }

    /**
     * Los productos de una categoría: los asignados a ella y a cualquiera de sus
     * subcategorías ("Ropa" incluye lo de "Ropa › Remeras").
     */
    public function scopeEnCategoria($query, Categoria $categoria)
    {
        $ids = Categoria::idsConDescendientes([$categoria->id]);

        return $query->whereIn('productos.id', function ($sub) use ($ids) {
            $sub->select('producto_id')->from('categoria_producto')->whereIn('categoria_id', $ids);
        });
    }

    /** Los que todavía no tienen ninguna categoría (para el aviso del listado). */
    /**
     * El producto con este código (id_proveedor), sin mayúsculas ni espacios de más:
     * es único por tienda (índice productos_codigo_unico) y es la clave con la que
     * una planilla de Excel dice qué producto actualizar.
     */
    public function scopeConCodigo($query, string $codigo)
    {
        // La segunda condición no filtra nada de más: es la del índice, que es parcial, y
        // sin repetirla Postgres no lo usa y recorre la tabla entera.
        return $query->whereRaw("lower(trim(id_proveedor)) = ? and trim(id_proveedor) <> ''", [mb_strtolower(trim($codigo), 'UTF-8')]);
    }

    public function scopeSinCategoria($query)
    {
        return $query->whereNotIn('productos.id', function ($sub) {
            $sub->select('producto_id')->from('categoria_producto');
        });
    }

    /** La disponibilidad que pide el menú: todos, sólo con stock, o con stock o por encargue. */
    public function scopeSegunDisponibilidadDelMenu($query, ?Menu $menu)
    {
        if (!$menu) {
            return $query;
        }

        if ($menu->filtro_stock === 'con_stock') {
            $query->where('stock', '>', 0);
        } elseif ($menu->filtro_stock === 'con_stock_y_encargue') {
            $query->where(function ($q) {
                $q->where('stock', '>', 0)->orWhere('por_encargue', true);
            });
        }

        return $query;
    }

    /**
     * Lo que muestra cada tarjeta de la tienda, sin una consulta por producto.
     *
     * Las variantes (cuántas activas y el "Desde $…") no van acá como withCount: la
     * subconsulta se calculaba para cada fila antes de ordenar y cortar la página.
     * Después de paginar, Producto::cargarResumenDeVariantes($pagina).
     */
    public function scopeParaLaGrilla($query)
    {
        // imagenes: las fotos adicionales, que se deslizan en la tarjeta.
        return $query->with(['proveedor', 'etiquetasPublicas', 'especificaciones', 'moneda', 'imagenes']);
    }

    public function scopeDisponibles($query)
    {
        return $query->where('disponible', true)
                     ->where(function ($q) {
                         $q->where('stock', '>', 0)
                           ->orWhere('por_encargue', true);
                     });
    }

    /**
     * Productos visibles en la tienda pública: habilitados y, si la configuración
     * no permite mostrar productos sin stock, con stock disponible o por encargue.
     * Es el mismo criterio que usa TiendaController para listar productos, y el
     * que debe usarse para decidir qué productos entran al sitemap.
     */
    public function scopeVisiblesEnTienda($query)
    {
        $query->where('disponible', true);

        if (!Configuracion::mostrarProductosSinStock()) {
            $query->where(function ($q) {
                $q->where('stock', '>', 0)->orWhere('por_encargue', true);
            });
        }

        return $query;
    }

    // ─── URL pública: /producto/{slug}/{id} ──────────────────────────────────
    //
    // El id identifica al producto; el slug que lo precede es decorativo (mismo
    // esquema que MercadoLibre o Amazon). Gracias a eso el slug no necesita ser
    // único ni estable: se puede editar la descripción las veces que haga falta y
    // ninguna URL publicada deja de resolver -- si el slug no es el actual,
    // TiendaController::show() responde 301 hacia la forma canónica.
    //
    // El id va en un SEGMENTO PROPIO y no pegado con guión. Con la forma vieja
    // (/producto/{slug}-{id}) había que adivinar por regex dónde terminaba el slug
    // y empezaba el id, y con slugs que terminan en número la adivinanza fallaba:
    // /producto/jcb-991-00131 servía el id 131 -- un producto distinto -- en lugar
    // de un 404. Afectaba a 1.651 productos del catálogo de oleomc.

    /** Slug usado en la URL cuando el producto no tiene uno propio. */
    const SLUG_POR_DEFECTO = 'producto';

    /**
     * Slug decorativo a partir de la descripción. Puede repetirse entre productos.
     * Devuelve null si la descripción no deja nada slugificable (ej. "!!!").
     */
    public static function generarSlug($descripcion)
    {
        // rtrim: Str::limit puede cortar sobre un guión y dejarlo colgando.
        $slug = rtrim(Str::limit(Str::slug((string) $descripcion), 100, ''), '-');

        if ($slug === '') {
            return null;
        }

        // Un slug de puros dígitos (descripción "12345") sería indistinguible de un id
        // en la ruta corta /producto/{id}, y volvería a abrir la ambigüedad que este
        // esquema elimina: pedir el slug suelto serviría el producto con ese id.
        if (ctype_digit($slug)) {
            $slug = self::SLUG_POR_DEFECTO . '-' . $slug;
        }

        return $slug;
    }

    /** Slug tal como aparece en la URL (nunca vacío, para no dejar un segmento hueco). */
    public function slugUrl()
    {
        return $this->slug ? $this->slug : self::SLUG_POR_DEFECTO;
    }

    /**
     * URL pública canónica. Único lugar donde se arma, para que los call sites no
     * tengan que saber que la ruta lleva dos parámetros.
     */
    public function url()
    {
        return route('tienda.show', [$this->slugUrl(), $this->id]);
    }

    /**
     * El id es la route key en todas las rutas que reciben un {producto}
     * (carrito, admin): son internas y no necesitan el slug decorativo.
     */
    public function getRouteKeyName()
    {
        return 'id';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        // Guarda: sin esto, un valor no numérico llega como texto a una columna
        // integer de Postgres y revienta con un 500 en vez de un 404.
        if (!ctype_digit((string) $value)) {
            abort(404);
        }

        return $this->where('id', (int) $value)->firstOrFail();
    }
}
