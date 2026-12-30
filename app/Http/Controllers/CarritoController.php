<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Models\MedioDePago;
use App\Models\Pedido;
use App\Models\PedidoProducto;
use App\Models\Producto;
use App\Models\Variante;
use App\Support\LineaDeCarrito;
use App\Support\MensajeWhatsapp;
use App\Support\PrecioAConsultar;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * El carrito de la tienda, en la sesión: clave de línea => cantidad (ver
 * LineaDeCarrito). Una línea es un producto o una de sus variantes (Talle M).
 */
class CarritoController extends Controller
{
    public function index()
    {
        $ajustes = $this->validarYCorregirStock();
        // Lo ve el cliente: sólo etiquetas y valores visibles. El mensaje de
        // WhatsApp (enviarPedido) sí lleva todas, porque lo recibe la tienda.
        $lineas = $this->lineas(['especificaciones', 'etiquetasPublicas', 'moneda']);
        $productos = $this->paraLaVista($lineas);
        $totalesPorMoneda = $this->totales($lineas);
        $mostrarPrecios = Configuracion::mostrarPrecios();
        // "Pagando con Efectivo: 10% de descuento", para que el cliente lo sepa antes de seguir.
        $descuentosPorPago = MedioDePago::activos()->get()->filter(function (MedioDePago $m) {
            return $m->ajusteGeneral()->esDescuento();
        })->map(function (MedioDePago $m) {
            return 'Pagando con ' . $m->nombre . ': ' . $m->textoDelAjuste();
        })->values()->all();

        return view('carrito.index', compact('productos', 'totalesPorMoneda', 'mostrarPrecios', 'ajustes', 'descuentosPorPago') + [
            'totalIncompleto' => $this->totalIncompleto($lineas),
        ]);
    }

    public function agregar(Request $request, Producto $producto)
    {
        $cantidad = $this->cantidadPedida($request);
        $carrito = session()->get('carrito', []);

        // Con variantes, se agrega una (Talle M): sin elegirla no se puede.
        $variante = $this->varianteElegida($request, $producto, 'variante_id');
        if ($variante === null && $producto->tieneVariantes()) {
            return $this->respuestaAgregar($request, false, 'Elegí una opción antes de agregarlo (por ejemplo, el talle).', $carrito);
        }

        $clave = LineaDeCarrito::clave($producto->id, $variante ? $variante->id : null);
        $origen = $variante ?: $producto;
        $nombre = $variante ? $variante->descripcionCompleta() : $producto->descripcion;

        // Sin precio se pregunta por WhatsApp (la tienda no ofrece el botón de agregar).
        if (PrecioAConsultar::reemplazaAlCarrito((new LineaDeCarrito($producto, $variante, $cantidad))->precio())) {
            return $this->respuestaAgregar($request, false, 'El precio de "' . $nombre . '" se consulta por WhatsApp.', $carrito);
        }

        $cantidadActual = $carrito[$clave] ?? 0;
        $result  = $origen->evaluarParaLaTienda($cantidadActual + $cantidad);
        $warning = null;

        if (! $result->esSuficiente()) {
            if ($result->cantidad <= 0) {
                return $this->respuestaAgregar($request, false, $result->error, $carrito);
            }
            if ($result->cantidad > $cantidadActual) {
                $warning = 'La cantidad de "' . $nombre . '" fue ajustada al stock disponible (' . $result->cantidad . ').';
            } else {
                return $this->respuestaAgregar($request, false, 'Ya tenés el máximo disponible en el carrito (' . $result->cantidad . ').', $carrito, true);
            }
        }

        $carrito[$clave] = $result->cantidad;
        session()->put('carrito', $carrito);

        return $this->respuestaAgregar($request, true, $warning ?? 'Producto agregado al carrito', $carrito, $warning !== null);
    }

    private function respuestaAgregar(Request $request, bool $ok, string $mensaje, array $carrito, bool $aviso = false)
    {
        if ($request->ajax()) {
            return response()->json(array_filter([
                'success'          => $ok,
                'message'          => $mensaje,
                'warning'          => $aviso,
                'cantidad_carrito' => array_sum($carrito),
            ], function ($v) { return $v !== null; }));
        }

        return redirect()->back()->with($ok && !$aviso ? 'success' : 'warning', $mensaje);
    }

    /**
     * Cuántas unidades hay en el carrito. La pide la página cuando se vuelve con
     * "atrás" (ver layouts/app): el navegador la muestra como estaba, con el número
     * de antes. Sin guardar en ningún lado: tiene que ser el de ahora.
     */
    public function cantidad()
    {
        return response()
            ->json(['cantidad_carrito' => array_sum(session()->get('carrito', []))])
            ->header('Cache-Control', 'no-store');
    }

    public function actualizar(Request $request, Producto $producto)
    {
        $cantidad = (int) $request->input('cantidad', 1);
        $carrito = session()->get('carrito', []);
        $variante = $this->varianteElegida($request, $producto, 'variante');
        $clave = LineaDeCarrito::clave($producto->id, $variante ? $variante->id : null);

        $result  = ($variante ?: $producto)->evaluarParaLaTienda($cantidad);
        $warning = null;
        if (! $result->esSuficiente()) {
            $cantidad = $result->cantidad;
            $warning  = 'Stock ' . $cantidad;
        }

        if ($cantidad > 0) {
            $carrito[$clave] = $cantidad;
        } else {
            unset($carrito[$clave]);
        }

        session()->put('carrito', $carrito);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'warning' => $warning,
                'cantidad' => $cantidad,
                'cantidad_carrito' => array_sum($carrito),
            ]);
        }

        if ($warning) {
            return redirect()->route('carrito.index')->with('warning', $warning);
        }

        return redirect()->route('carrito.index')->with('success', 'Carrito actualizado');
    }

    public function eliminar(Request $request, Producto $producto)
    {
        $variante = $this->varianteElegida($request, $producto, 'variante');
        $carrito = session()->get('carrito', []);
        unset($carrito[LineaDeCarrito::clave($producto->id, $variante ? $variante->id : null)]);
        session()->put('carrito', $carrito);

        return redirect()->route('carrito.index')->with('success', 'Producto eliminado del carrito');
    }

    public function vaciar()
    {
        session()->forget('carrito');

        return redirect()->route('carrito.index')->with('success', 'Carrito vaciado');
    }

    public function checkout()
    {
        $ajustes = $this->validarYCorregirStock();

        if (empty(session()->get('carrito', []))) {
            return redirect()->route('carrito.index')->with('error', 'El carrito está vacío');
        }

        $lineas = $this->lineas(['moneda']);
        $productos = $this->paraLaVista($lineas);
        $totalesPorMoneda = $this->totales($lineas);
        $mostrarPrecios = Configuracion::mostrarPrecios();
        $pedirDireccion = Configuracion::pedirDireccionEnvio();
        $mediosDePago = $this->opcionesDePago($lineas, $totalesPorMoneda);

        return view('carrito.checkout', compact('productos', 'totalesPorMoneda', 'mostrarPrecios', 'pedirDireccion', 'ajustes', 'mediosDePago') + [
            'envio' => (string) Str::uuid(),
            'totalIncompleto' => $this->totalIncompleto($lineas),
        ]);
    }

    /**
     * Los medios de pago activos, cada uno con cómo queda el total pagando así: el
     * checkout los muestra para elegir y cambia el total sin ir al servidor. Vacío si
     * la tienda no ofrece ninguno (el checkout de siempre).
     */
    private function opcionesDePago(array $lineas, array $totalesPorMoneda): array
    {
        $opciones = [];
        foreach (MedioDePago::activos()->get() as $medio) {
            $cuenta = $medio->cuentaPara($lineas);
            $totales = [];
            foreach ($cuenta->totales as $monedaId => $montos) {
                $moneda = $totalesPorMoneda[$monedaId]['moneda'] ?? null;
                $totales[] = $montos + [
                    'moneda_id' => $monedaId,
                    'simbolo'   => $moneda ? $moneda->simbolo : '$',
                    'nombre'    => $moneda ? $moneda->nombre : null,
                ];
            }
            $opciones[] = [
                'medio'   => $medio,
                'texto'   => $medio->textoDelAjuste(),
                'totales' => $totales,
                'cambia'  => $cuenta->tieneAjuste(),
            ];
        }

        return $opciones;
    }

    /**
     * Manda el pedido, una sola vez por checkout: el formulario trae un código propio
     * ("envio"). Con un doble clic llegan dos pedidos a la vez con el mismo carrito; el
     * segundo espera al primero y va al mismo WhatsApp, sin crear otro.
     */
    public function enviarPedido(Request $request)
    {
        $request->validate(['envio' => 'nullable|uuid']);
        // Sin código: un checkout que quedó abierto de antes de que existiera.
        if (!$request->filled('envio')) {
            return redirect()->away($this->crearPedido($request));
        }

        $clave = 'tenant_' . tenant('id') . '_envio_' . strtolower($request->input('envio'));

        try {
            return Cache::lock($clave . '_en_curso', 60)->block(10, function () use ($request, $clave) {
                $carrito = session()->get('carrito', []);
                $enviado = Cache::get($clave);
                // Con otro carrito es un pedido nuevo (volvió atrás y agregó algo).
                if ($enviado && (empty($carrito) || $carrito == $enviado['carrito'])) {
                    session()->forget('carrito');
                    return redirect()->away($enviado['url']);
                }

                $url = $this->crearPedido($request);
                Cache::put($clave, ['carrito' => $carrito, 'url' => $url], 600);

                return redirect()->away($url);
            });
        } catch (LockTimeoutException $e) {
            return redirect()->route('carrito.index')->with('warning', 'Tu pedido se está enviando. Esperá unos segundos antes de probar de nuevo.');
        }
    }

    /** Valida, guarda el pedido y vacía el carrito. Devuelve la dirección de WhatsApp con el mensaje armado. */
    private function crearPedido(Request $request): string
    {
        $pedirDireccion = Configuracion::pedirDireccionEnvio();
        $reglaDireccion = $pedirDireccion ? 'required|string|max:255' : 'nullable|string|max:255';

        // Si la tienda ofrece medios de pago, hay que elegir uno de los activos.
        $medios = MedioDePago::activos()->get();
        $reglaMedio = $medios->isEmpty() ? 'nullable' : 'required|integer|in:' . $medios->pluck('id')->implode(',');

        $request->validate([
            'medio_pago_id' => $reglaMedio,
            'nombre'    => 'required|string|max:255',
            'apellido'  => 'required|string|max:255',
            'email'     => 'required|email|max:255',
            'celular'   => 'required|string|max:50',
            'direccion' => $reglaDireccion,
            'localidad' => $reglaDireccion,
            'provincia' => $reglaDireccion,
            'cp'        => $pedirDireccion ? 'required|string|max:20' : 'nullable|string|max:20',
        ], [
            'medio_pago_id.required' => 'Elegí cómo vas a pagar.',
            'medio_pago_id.in'       => 'Ese medio de pago ya no está disponible. Elegí otro.',
            'medio_pago_id.integer'  => 'Elegí cómo vas a pagar.',
        ]);
        $medio = $medios->isEmpty() ? null : $medios->firstWhere('id', (int) $request->input('medio_pago_id'));

        // Re-validar stock en el momento del envío (otro usuario pudo haber comprado)
        $ajustes = $this->validarYCorregirStock();
        if (!empty($ajustes)) {
            session()->flash('ajustes_stock', $ajustes);
            throw new HttpResponseException(redirect()->route('carrito.checkout'));
        }

        $lineas = $this->lineas(['especificaciones', 'etiquetas', 'moneda']);
        if (empty($lineas)) {
            throw new HttpResponseException(redirect()->route('carrito.index')->with('error', 'El carrito está vacío'));
        }

        $mostrarPrecios = Configuracion::mostrarPrecios();
        $totalesPorMoneda = $this->totales($lineas);
        // Con medio de pago, los totales ya con su descuento o recargo.
        $cuenta = $medio ? $medio->cuentaPara($lineas) : null;
        $productosTexto = '';
        $productosTextoDetalle = '';

        foreach ($lineas as $linea) {
            $producto = $linea->producto;
            $simbolo = $producto->moneda ? $producto->moneda->simbolo : '$';
            $lineaBase = '• ' . $linea->descripcion();
            if ($linea->codigo()) {
                $lineaBase .= ' (' . $linea->codigo() . ')';
            }
            $lineaBase .= " x{$linea->cantidad}";
            // La tienda ve en el mensaje cuántas tiene que encargar.
            if ($aviso = $linea->avisoDeEncargue()) {
                $lineaBase .= " ({$aviso})";
            }
            if ($mostrarPrecios) {
                $lineaBase .= ' - ' . PrecioAConsultar::importe($simbolo, $linea->subtotal());
            }

            $productosTexto .= $lineaBase . "\n";
            $productosTextoDetalle .= $lineaBase . "\n";

            if ($producto->etiquetas->count() > 0) {
                $etiquetasTexto = collect(Producto::agruparCaracteristicas($producto->etiquetas))->map(function ($c) {
                    return "{$c['etiqueta']->nombre}={$c['texto']}";
                })->implode(', ');
                $productosTextoDetalle .= "  Características: {$etiquetasTexto}\n";
            }

            if ($producto->especificaciones->count() > 0) {
                $especificacionesTexto = $producto->especificaciones->map(function ($e) {
                    return "{$e->clave}={$e->valor}";
                })->implode(', ');
                $productosTextoDetalle .= "  Info: {$especificacionesTexto}\n";
            }
        }

        $totalTexto = '';
        if ($mostrarPrecios) {
            foreach ($totalesPorMoneda as $monedaId => $grupo) {
                $simbolo = $grupo['moneda'] ? $grupo['moneda']->simbolo : '$';
                $montos = $cuenta ? $cuenta->totales[$monedaId] : null;
                if ($montos && $montos['ajuste'] != 0.0) {
                    $totalTexto .= "Subtotal {$simbolo}: " . number_format($montos['subtotal'], 2, ',', '.') . "\n"
                        . ($montos['ajuste'] < 0 ? 'Descuento' : 'Recargo') . " por pagar con {$medio->nombre}: "
                        . ($montos['ajuste'] < 0 ? '-' : '+') . $simbolo . number_format(abs($montos['ajuste']), 2, ',', '.') . "\n";
                }
                $total = $montos ? $montos['total'] : $grupo['total'];
                $totalTexto .= $grupo['total'] > 0
                    ? "*Total {$simbolo}: " . number_format($total, 2, ',', '.') . "*\n"
                    : '*Total: ' . PrecioAConsultar::TEXTO_CORTO . "*\n";
            }
            if ($this->totalIncompleto($lineas)) {
                $totalTexto .= "(sin contar los productos a consultar)\n";
            }
            $totalTexto = rtrim($totalTexto);
        }

        $plantilla = Configuracion::templateWhatsapp();
        $medioTexto = $medio ? $medio->nombre : '';
        // Una plantilla armada antes de los medios de pago no tiene {medio_pago}: igual
        // tiene que llegar cómo paga el cliente, así que va con el total.
        if ($medio && strpos($plantilla, '{medio_pago}') === false) {
            $totalTexto = ltrim($totalTexto . "\n*Forma de pago:* " . $medio->nombre, "\n");
        }

        // El pedido, sus ítems y sus totales juntos: si algo falla a la mitad no
        // queda un pedido sin ítems o sin total en el panel.
        $pedido = DB::transaction(function () use ($request, $lineas, $totalesPorMoneda, $medio, $cuenta) {
            // Guardar pedido en la base de datos
            $pedido = Pedido::create([
                'nombre'    => $request->nombre,
                'apellido'  => $request->apellido,
                'email'     => $request->email,
                'celular'   => $request->celular,
                'direccion' => $request->direccion,
                'localidad' => $request->localidad,
                'provincia' => $request->provincia,
                'cp'        => $request->cp,
                'estado'    => 'pendiente',
                'medio_pago_id'     => $medio ? $medio->id : null,
                'medio_pago_nombre' => $medio ? $medio->nombre : null,
                'medio_pago_regla'  => $medio ? $medio->reglaParaElPedido($cuenta) : null,
            ]);

            foreach ($lineas as $i => $linea) {
                PedidoProducto::create([
                    'pedido_id'       => $pedido->id,
                    'producto_id'     => $linea->producto->id,
                    'variante_id'     => $linea->variante ? $linea->variante->id : null,
                    'descripcion'     => $linea->descripcion(),
                    'precio_unitario' => $linea->precio(),
                    'cantidad'        => $linea->cantidad,
                    'subtotal'        => $linea->subtotal(),
                    'moneda_id'       => $linea->producto->moneda_id,
                    'ajuste_unitario' => $cuenta ? $cuenta->ajustesUnitarios[$i] : 0,
                ]);
            }

            // Guardar totales por moneda (con el descuento o recargo del medio de pago).
            foreach ($totalesPorMoneda as $monedaId => $grupo) {
                $montos = $cuenta ? $cuenta->totales[$monedaId] : null;
                $pedido->totales()->create([
                    'moneda_id' => $monedaId ?: null,
                    'total'     => $montos ? $montos['total'] : $grupo['total'],
                    'ajuste'    => $montos ? $montos['ajuste'] : 0,
                ]);
            }

            return $pedido;
        });

        // Mensaje con la plantilla configurable. MensajeWhatsapp limpia lo que queda de
        // los datos vacíos (la dirección cuando no se pide, un email que falta...).
        $mensaje = MensajeWhatsapp::armar($plantilla, [
            'pedido_id'          => $pedido->id,
            'nombre'             => $request->nombre,
            'apellido'           => $request->apellido,
            'email'              => $request->email,
            'celular'            => $request->celular,
            'direccion'          => $pedirDireccion ? $request->direccion : '',
            'localidad'          => $pedirDireccion ? $request->localidad : '',
            'provincia'          => $pedirDireccion ? $request->provincia : '',
            'cp'                 => $pedirDireccion ? $request->cp : '',
            'productos'          => rtrim($productosTexto),
            'productos+detalles' => rtrim($productosTextoDetalle),
            'total'              => $totalTexto,
            'medio_pago'         => $medioTexto,
        ]);

        // Obtener número de WhatsApp del administrador
        $whatsapp = Configuracion::whatsappAdmin();

        // Limpiar carrito
        session()->forget('carrito');

        // Codificar mensaje para URL (api.whatsapp.com evita la redirección de wa.me que puede corromper emojis)
        $phone = preg_replace('/\D/', '', $whatsapp);
        $mensajeCodificado = rawurlencode($mensaje);

        return "https://api.whatsapp.com/send?phone={$phone}&text={$mensajeCodificado}";
    }

    public function cantidadItems()
    {
        $carrito = session()->get('carrito', []);
        return array_sum($carrito);
    }

    public function stockProducto(Request $request, Producto $producto)
    {
        $variante = $this->varianteElegida($request, $producto, 'variante');

        return response()->json(['stock' => ($variante ?: $producto)->stockMaximo()]);
    }

    /** Un número entero de 1 en adelante: "abc", 0 o -3 no se piden. */
    private function cantidadPedida(Request $request): int
    {
        $request->validate(['cantidad' => 'nullable|integer|min:1|max:100000']);

        return (int) $request->input('cantidad', 1);
    }

    /** La variante que vino en el pedido, si es de este producto. */
    private function varianteElegida(Request $request, Producto $producto, string $campo): ?Variante
    {
        if (!$request->filled($campo)) {
            return null;
        }

        $variante = Variante::where('producto_id', $producto->id)->with('valores')->find((int) $request->input($campo));
        if ($variante) {
            $variante->setRelation('producto', $producto);
        }

        return $variante;
    }

    /**
     * Las líneas del carrito con su producto (y variante), en el orden en que se
     * agregaron. Las de productos que ya no existen se saltean.
     *
     * @return LineaDeCarrito[]
     */
    private function lineas(array $con = []): array
    {
        $carrito = session()->get('carrito', []);
        $ids = [];
        $idsVariantes = [];
        foreach (array_keys($carrito) as $clave) {
            [$productoId, $varianteId] = LineaDeCarrito::leerClave($clave);
            $ids[] = $productoId;
            if ($varianteId) {
                $idsVariantes[] = $varianteId;
            }
        }

        // Con el conteo de variantes: validarYCorregirStock pregunta tieneVariantes()
        // por cada línea, y sin esto era una consulta por producto.
        $productos = Producto::with($con)->withCount('variantes')->whereIn('id', array_unique($ids))->get()->keyBy('id');
        $variantes = empty($idsVariantes)
            ? collect()
            : Variante::with('valores.etiqueta')->whereIn('id', array_unique($idsVariantes))->get()->keyBy('id');

        $lineas = [];
        foreach ($carrito as $clave => $cantidad) {
            [$productoId, $varianteId] = LineaDeCarrito::leerClave($clave);
            $producto = $productos[$productoId] ?? null;
            if (!$producto) {
                continue;
            }
            $variante = null;
            if ($varianteId) {
                $variante = $variantes[$varianteId] ?? null;
                if (!$variante || (int) $variante->producto_id !== (int) $producto->id) {
                    continue;
                }
                $variante->setRelation('producto', $producto);
            }
            $lineas[] = new LineaDeCarrito($producto, $variante, (int) $cantidad);
        }

        return $lineas;
    }

    /** Lo que esperan las vistas del carrito y del checkout. */
    private function paraLaVista(array $lineas): array
    {
        return array_map(function (LineaDeCarrito $linea) {
            return [
                'linea'    => $linea,
                'clave'    => $linea->claveDeLinea(),
                'producto' => $linea->producto,
                'variante' => $linea->variante,
                'cantidad' => $linea->cantidad,
                'precio'   => $linea->precio(),
                'subtotal' => $linea->subtotal(),
            ];
        }, $lineas);
    }

    /** moneda_id => ['moneda' => Moneda|null, 'total' => ...] */
    private function totales(array $lineas): array
    {
        $totales = [];
        foreach ($lineas as $linea) {
            $monedaId = $linea->producto->moneda_id ?? 0;
            if (!isset($totales[$monedaId])) {
                $totales[$monedaId] = ['moneda' => $linea->producto->moneda, 'total' => 0];
            }
            $totales[$monedaId]['total'] += $linea->subtotal();
        }

        return $totales;
    }

    /** Hay productos con precio y otros a consultar: el total no los cuenta a todos. */
    private function totalIncompleto(array $lineas): bool
    {
        $aConsultar = count(array_filter($lineas, function (LineaDeCarrito $linea) { return $linea->precioAConsultar(); }));

        return $aConsultar > 0 && $aConsultar < count($lineas);
    }

    private function validarYCorregirStock()
    {
        $carrito = session()->get('carrito', []);
        $ajustes = [];
        $quedan = [];

        foreach ($this->lineas() as $linea) {
            $clave = $linea->claveDeLinea();
            $quedan[$clave] = true;
            $nombre = $linea->descripcion();

            // Un carrito armado antes de que el producto tuviera variantes: no se sabe cuál.
            if (!$linea->variante && $linea->producto->tieneVariantes()) {
                unset($carrito[$clave]);
                $ajustes[] = '"' . $nombre . '" fue eliminado del carrito: ahora tiene opciones (por ejemplo, talles). Volvé a agregarlo eligiendo una.';
                continue;
            }

            // Se agregó cuando tenía precio y ya no: en el total contaría como gratis.
            if (PrecioAConsultar::reemplazaAlCarrito($linea->precio())) {
                unset($carrito[$clave]);
                $ajustes[] = '"' . $nombre . '" se quitó del carrito: ahora su precio se consulta por WhatsApp.';
                continue;
            }

            $result = $linea->origen()->evaluarParaLaTienda($linea->cantidad);
            if (! $result->esSuficiente()) {
                if ($result->cantidad <= 0) {
                    unset($carrito[$clave]);
                    $aLaVenta = $linea->producto->disponible && (!$linea->variante || $linea->variante->activa);
                    $ajustes[] = $aLaVenta
                        ? '"' . $nombre . '" fue eliminado del carrito porque no tiene stock disponible.'
                        : '"' . $nombre . '" fue eliminado del carrito porque ya no está a la venta.';
                } else {
                    $carrito[$clave] = $result->cantidad;
                    $ajustes[] = 'La cantidad de "' . $nombre . '" fue ajustada a ' . $result->cantidad . ' (stock disponible).';
                }
            }
        }

        // Las líneas de productos que ya no existen se van sin aviso. Si lo que ya no
        // existe es la opción (se le quitó el Color al producto), se avisa: el cliente
        // la había elegido y si no la ve más no sabe qué pasó.
        $sinOpcion = [];
        foreach (array_keys($carrito) as $clave) {
            if (!isset($quedan[(string) $clave])) {
                [$productoId, $varianteId] = LineaDeCarrito::leerClave($clave);
                if ($varianteId) {
                    $sinOpcion[] = $productoId;
                }
                unset($carrito[$clave]);
            }
        }
        if ($sinOpcion) {
            foreach (Producto::whereIn('id', array_unique($sinOpcion))->orderBy('descripcion')->pluck('descripcion') as $nombre) {
                $ajustes[] = 'La opción de "' . $nombre . '" que elegiste ya no está a la venta y se quitó del carrito. Fijate si hay otra que te sirva.';
            }
        }

        if (!empty($ajustes) || count($carrito) !== count(session()->get('carrito', []))) {
            session()->put('carrito', $carrito);
        }

        return $ajustes;
    }
}
