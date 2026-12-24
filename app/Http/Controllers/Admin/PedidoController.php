<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\PedidoEstado;
use App\Models\PedidoProducto;
use App\Models\Producto;
use App\Models\StockMovimiento;
use App\Models\Variante;
use App\Support\BusquedaDeTexto;
use App\Support\Paginas;
use App\Support\RangoFechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PedidoController extends Controller
{
    public function __construct()
    {
        $this->middleware('permiso:pedidos.ver')->only(['index', 'show']);
        $this->middleware('permiso:pedidos.gestionar')->only(['create', 'store', 'buscarCliente', 'sugerirClientes', 'confirmar', 'cancelar', 'updateProducto', 'destroyProducto', 'addProducto', 'cambiarEstado', 'pagado', 'tomarDelStock']);
    }

    public function index(Request $request)
    {
        // Al entrar sin elegir fechas se ven los últimos 30 días. "Todas las fechas"
        // llega como desde/hasta vacíos, que no es lo mismo que no mandarlos.
        $rango = $request->query->has('desde') || $request->query->has('hasta')
            ? RangoFechas::desdeTextos($request->query('desde'), $request->query('hasta'))
            : RangoFechas::ultimosDias(30);

        // Búsqueda y fechas primero, sin el estado: así los contadores de cada pestaña
        // de estado dicen cuántos hay de cada uno dentro de lo que se está buscando.
        $query = Pedido::query();
        $rango->aplicarA($query, 'created_at');

        $buscar = is_string($request->query('buscar')) ? trim($request->query('buscar')) : '';
        // "#48" o "48": el número de pedido (hasta 18 cifras: más no entra en la columna).
        $numero = ltrim($buscar, '#');
        $esNumero = $numero !== '' && ctype_digit($numero) && strlen($numero) <= 18;
        if ($buscar !== '' && $buscar[0] === '#') {
            $query->where('id', $esNumero ? $numero : 0);
        } elseif ($buscar !== '') {
            // Palabra por palabra y sin tildes: "ana perez" encuentra a "Ana" "Pérez",
            // que están en dos columnas distintas.
            $query->where(function ($q) use ($buscar, $numero, $esNumero) {
                $q->where(function ($q) use ($buscar) {
                    foreach (BusquedaDeTexto::palabras($buscar) as $palabra) {
                        $patron = BusquedaDeTexto::patron($palabra);
                        $q->where(function ($q) use ($patron) {
                            foreach (['nombre', 'apellido', 'email', 'celular'] as $columna) {
                                BusquedaDeTexto::contiene($q, $columna, $patron);
                            }
                        });
                    }
                });
                if ($esNumero) {
                    $q->orWhere('id', $numero);
                }
            });
        }

        // Pago: un filtro del panel, como la búsqueda (los contadores lo respetan).
        $pago = in_array($request->query('pago'), ['si', 'no'], true) ? $request->query('pago') : null;
        if ($pago) {
            $pago === 'si' ? $query->whereNotNull('pagado_at') : $query->whereNull('pagado_at');
        }

        $porEstado = (clone $query)
            ->select('pedido_estado_id', DB::raw('COUNT(*) as cantidad'))
            ->groupBy('pedido_estado_id')
            ->pluck('cantidad', 'pedido_estado_id');
        // La pestaña "Por cobrar" (?vista=por-cobrar), con su contador dentro de la búsqueda y las fechas.
        $porCobrar = (clone $query)->porCobrar()->count();
        $verPorCobrar = $request->query('vista') === 'por-cobrar';

        // Una pestaña por estado (?estado=5). El tablero manda la etapa
        // (?estado=confirmado: todos los confirmados, estén en preparación o entregados).
        // Si la etapa tiene un solo estado, es su pestaña.
        $estados = PedidoEstado::enOrden();
        $filtro = $verPorCobrar ? null : $request->query('estado');
        $etapa = in_array($filtro, [PedidoEstado::PENDIENTE, PedidoEstado::CONFIRMADO, PedidoEstado::CANCELADO], true) ? $filtro : null;
        $estadoElegido = is_string($filtro) && ctype_digit($filtro) ? $estados->firstWhere('id', (int) $filtro) : null;
        if ($etapa && $estados->where('etapa', $etapa)->count() === 1) {
            $estadoElegido = $estados->firstWhere('etapa', $etapa);
            $etapa = null;
        }

        $pedidos = Paginas::enRango($query
            ->when($verPorCobrar, function ($q) {
                $q->porCobrar();
            })
            ->when($etapa, function ($q) use ($etapa) {
                $q->where('estado', $etapa);
            })
            ->when($estadoElegido, function ($q) use ($estadoElegido) {
                $q->where('pedido_estado_id', $estadoElegido->id);
            })
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            // Los ítems, con lo justo: las unidades y qué lleva (al pasar el mouse) y si falta encargar algo.
            ->with(['totales.moneda', 'pedidoEstado', 'items' => function ($q) {
                $q->select('id', 'pedido_id', 'descripcion', 'cantidad', 'por_encargar')->orderBy('id');
            }])
            ->paginate(20)
            ->withQueryString()
            // "Todas las fechas" viaja como desde/hasta vacíos, y withQueryString los
            // pierde: sin esto, la página 2 volvía a "últimos 30 días".
            ->appends($request->query->has('desde') || $request->query->has('hasta') ? $rango->parametros() : []));

        // "Volver" desde un pedido lleva a la lista como estaba (pestaña, búsqueda, fechas,
        // página). Va en la sesión y no en la dirección del pedido: confirmar, cambiar
        // el estado o marcar pagado recargan el pedido y la perderían.
        $request->session()->put(self::LISTA_EN_SESION, $request->fullUrl());

        return view('admin.pedidos.index', compact('pedidos', 'rango', 'porEstado', 'estados', 'estadoElegido', 'etapa', 'porCobrar', 'verPorCobrar'));
    }

    private const LISTA_EN_SESION = 'pedidos.lista';

    /**
     * Adónde ir después de una acción: a la lista (con sus filtros) si se hizo desde
     * el menú ⋮ de la lista (volver=lista), si no al pedido.
     */
    private function despuesDeLaAccion(Pedido $pedido)
    {
        return request()->input('volver') === 'lista'
            ? redirect($this->volverALaLista())
            : redirect()->route('admin.pedidos.show', $pedido);
    }

    /** La lista como se vio por última vez, o la de siempre. Sólo una de Pedidos de este panel. */
    private function volverALaLista(): string
    {
        $lista = session(self::LISTA_EN_SESION);
        $base = route('admin.pedidos.index');

        return is_string($lista) && ($lista === $base || strpos($lista, $base . '?') === 0) ? $lista : $base;
    }

    public function create()
    {
        return view('admin.pedidos.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre'               => 'required|string|max:100',
            'apellido'             => 'nullable|string|max:100',
            'email'                => 'nullable|email|max:150',
            'celular'              => 'nullable|string|max:30',
            'direccion'            => 'nullable|string|max:200',
            'localidad'            => 'nullable|string|max:100',
            'provincia'            => 'nullable|string|max:100',
            'cp'                   => 'nullable|string|max:20',
            'productos'            => 'nullable|array',
            'productos.*.id'       => 'required|integer|exists:productos,id',
            'productos.*.variante_id' => 'nullable|integer',
            'productos.*.cantidad' => 'required|integer|min:1|max:1000000',
        ]);

        $pedido = \DB::transaction(function () use ($data) {
            $pedido = Pedido::create([
                'nombre'    => $data['nombre'],
                'apellido'  => $data['apellido']  ?? '',
                'email'     => $data['email']     ?? '',
                'celular'   => $data['celular']   ?? '',
                'direccion' => $data['direccion'] ?? '',
                'localidad' => $data['localidad'] ?? '',
                'provincia' => $data['provincia'] ?? '',
                'cp'        => $data['cp']        ?? '',
                'estado'    => 'pendiente',
            ]);

            foreach ($data['productos'] ?? [] as $p) {
                $producto = Producto::findOrFail($p['id']);
                // Con variantes, el ítem es de una (Talle M): su nombre y su precio.
                $variante = !empty($p['variante_id'])
                    ? Variante::where('producto_id', $producto->id)->findOrFail((int) $p['variante_id'])
                    : null;
                if (!$variante && $producto->tieneVariantes()) {
                    throw ValidationException::withMessages(['productos' => '"' . $producto->descripcion . '" tiene variantes: elegí cuál.']);
                }
                $precio = (float) ($variante ? $variante->precioFinal() : $producto->precioCobrado());
                $pedido->items()->create([
                    'producto_id'     => $producto->id,
                    'variante_id'     => $variante ? $variante->id : null,
                    'descripcion'     => $variante ? $variante->descripcionCompleta() : $producto->descripcion,
                    'precio_unitario' => $precio,
                    'cantidad'        => (int) $p['cantidad'],
                    'subtotal'        => $precio * (int) $p['cantidad'],
                    'moneda_id'       => $producto->moneda_id,
                ]);
            }

            if (!empty($data['productos'])) {
                $pedido->recalcularTotal();
            }

            return $pedido;
        });

        return redirect()->route('admin.pedidos.show', $pedido)
            ->with('success', 'Pedido creado.');
    }

    public function sugerirClientes(Request $request)
    {
        $q = trim($request->get('q', ''));
        if (strlen($q) < 2) {
            return response()->json([]);
        }

        // Un pedido por cliente (el último), elegido en la base: antes se traían todos los
        // que coincidían para quedarse con 8.
        $ultimos = Pedido::where(function ($query) use ($q) {
                $query->where('nombre',   'ilike', "%{$q}%")
                      ->orWhere('apellido', 'ilike', "%{$q}%")
                      ->orWhere('celular',  'ilike', "%{$q}%");
            })
            ->groupByRaw('lower(nombre), lower(apellido), lower(celular)')
            ->orderByRaw('max(id) desc')
            ->limit(8)
            ->selectRaw('max(id) as id');

        $resultados = Pedido::whereIn('id', $ultimos)
            ->orderBy('id', 'desc')
            ->get(['nombre', 'apellido', 'email', 'celular', 'direccion', 'localidad', 'provincia', 'cp']);

        return response()->json($resultados);
    }

    public function buscarCliente(Request $request)
    {
        $celular = trim($request->get('celular', ''));
        if (!$celular) {
            return response()->json(['found' => false]);
        }

        $pedido = Pedido::where('celular', 'ilike', '%' . $celular . '%')
            ->orderBy('created_at', 'desc')
            ->first(['nombre', 'apellido', 'email', 'celular', 'direccion', 'localidad', 'provincia', 'cp']);

        if (!$pedido) {
            return response()->json(['found' => false]);
        }

        return response()->json(['found' => true, 'data' => $pedido]);
    }

    public function show(Pedido $pedido)
    {
        $pedido->load('items.producto', 'items.variante', 'items.moneda', 'totales.moneda', 'pedidoEstado');
        // A cuáles se puede pasar sin mover el stock: los de su misma etapa.
        $estadosDeSuEtapa = PedidoEstado::where('etapa', $pedido->estado)->orderBy('orden')->orderBy('id')->get();

        return view('admin.pedidos.show', [
            'pedido'           => $pedido,
            'estadosDeSuEtapa' => $estadosDeSuEtapa,
            'volver'           => $this->volverALaLista(),
        ]);
    }

    public function cambiarEstado(Request $request, Pedido $pedido)
    {
        $request->validate(['pedido_estado_id' => 'required|integer']);
        $nuevo = PedidoEstado::find((int) $request->input('pedido_estado_id'));
        $error = $nuevo ? $pedido->cambiarEstado($nuevo) : 'Ese estado ya no existe.';

        return $this->despuesDeLaAccion($pedido)
            ->with($error ? 'error' : 'success', $error ?: 'El pedido #' . $pedido->id . ' ahora está «' . $nuevo->nombre . '».');
    }

    public function pagado(Request $request, Pedido $pedido)
    {
        $request->validate(['pagado' => 'required|boolean']);
        $pedido->marcarPagado($request->boolean('pagado'));

        return $this->despuesDeLaAccion($pedido)
            ->with('success', $pedido->estaPagado() ? 'Pedido #' . $pedido->id . ' marcado como pagado.' : 'Se quitó la marca de pagado del pedido #' . $pedido->id . '.');
    }

    /** Llegó lo encargado de un ítem: se descuenta del stock. Ver Pedido::tomarDelStock. */
    public function tomarDelStock(Pedido $pedido, PedidoProducto $item)
    {
        $this->asegurarQueEsDelPedido($pedido, $item);
        $resultado = $pedido->tomarDelStock($item);

        return redirect()->route('admin.pedidos.show', $pedido)
            ->with($resultado['ok'] ? 'success' : 'error', $resultado['ok'] ? $resultado['mensaje'] : $resultado['error']);
    }

    /**
     * Confirma y descuenta el stock. Todo en una transacción con el pedido
     * bloqueado: un doble clic descontaba dos veces, y si un ítem fallaba a la mitad
     * (otra venta se llevó el stock) los anteriores ya se habían descontado con el
     * pedido todavía pendiente, y al reintentar se descontaban otra vez.
     */
    public function confirmar(Pedido $pedido)
    {
        try {
            $problema = DB::transaction(function () use ($pedido) {
                if (! $pedido->bloquear()->esPendiente()) {
                    return ['error' => 'Solo se pueden confirmar pedidos pendientes.'];
                }

                $pedido->load(['items.producto' => function ($q) { $q->withCount('variantes'); }, 'items.variante.valores']);

                // Validar stock antes de confirmar (el de la variante, si el ítem es de una)
                $errores = [];
                foreach ($pedido->items as $item) {
                    if (!$item->producto) {
                        continue;
                    }
                    if (!$item->variante_id && $item->producto->tieneVariantes()) {
                        $errores[] = '"' . $item->descripcion . '": ahora tiene variantes. Quitalo y volvé a agregarlo eligiendo cuál.';
                        continue;
                    }
                    $origen = $item->origenDeStock();
                    if (! $item->producto->por_encargue && $origen->stock < $item->cantidad) {
                        $errores[] = '"' . $item->descripcion . '": stock disponible ' . $origen->stock . ', requerido ' . $item->cantidad;
                    }
                }

                if (!empty($errores)) {
                    return ['error_stock' => $errores];
                }

                // Se descuenta lo que hay. Lo que falta (de un producto que se pide sin
                // stock) queda anotado en el ítem: cuando llegue, "Tomar del stock".
                foreach ($pedido->itemsParaMoverStock() as $item) {
                    $origen = $item->producto ? $item->origenDeStock() : null;
                    $sale = $origen && $origen->stock > 0 ? min($item->cantidad, $origen->stock) : 0;
                    if ($sale > 0) {
                        $origen->registrarMovimiento(
                            -$sale,
                            StockMovimiento::TIPO_SALIDA_PEDIDO,
                            'Pedido #' . $pedido->id . ' confirmado',
                            $pedido->id,
                            auth()->id()
                        );
                    }
                    $item->update(['por_encargar' => $item->cantidad - $sale]);
                }

                $pedido->update(['estado' => 'confirmado']);

                return null;
            });
        } catch (\UnderflowException $e) {
            $problema = ['error' => 'El stock cambió mientras se confirmaba (¿otra venta al mismo tiempo?). No se descontó nada. ' . $e->getMessage()];
        }

        // Si algo falta, al pedido aunque se haya confirmado desde la lista: ahí se ve qué.
        if ($problema) {
            return redirect()->route('admin.pedidos.show', $pedido)->with($problema);
        }

        return $this->despuesDeLaAccion($pedido)
            ->with('success', 'Pedido #' . $pedido->id . ' confirmado y stock descontado.');
    }

    public function cancelar(Pedido $pedido)
    {
        // Con el pedido bloqueado: dos "Cancelar" a la vez devolvían el stock dos veces.
        $sinDevolver = [];
        $error = DB::transaction(function () use ($pedido, &$sinDevolver) {
            if ($pedido->bloquear()->esCancelado()) {
                return 'El pedido ya está cancelado.';
            }

            // Si estaba confirmado, vuelve al stock lo que se descontó (no lo que
            // faltaba encargar: eso nunca salió).
            if ($pedido->esConfirmado()) {
                $pedido->load(['items.producto' => function ($q) { $q->withCount('variantes'); }, 'items.variante.valores']);
                foreach ($pedido->itemsParaMoverStock() as $item) {
                    if ($item->descontado() === 0) {
                        continue;
                    }
                    if ($this->puedeDevolver($item)) {
                        $item->origenDeStock()->registrarMovimiento(
                            $item->descontado(),
                            StockMovimiento::TIPO_DEVOLUCION_PEDIDO,
                            'Pedido #' . $pedido->id . ' cancelado',
                            $pedido->id,
                            auth()->id()
                        );
                    } else {
                        $sinDevolver[] = $item->descripcion;
                    }
                }
            }

            $pedido->update(['estado' => 'cancelado']);

            return null;
        });

        if ($error) {
            return $this->despuesDeLaAccion($pedido)->with('error', $error);
        }

        $redireccion = $this->despuesDeLaAccion($pedido)->with('success', 'Pedido #' . $pedido->id . ' cancelado.');

        return $sinDevolver ? $redireccion->with('warning', $this->avisoSinDevolver($sinDevolver)) : $redireccion;
    }

    /**
     * Un ítem confirmado cuyo stock no tiene adónde volver (se borró la opción que se
     * vendió, o el producto) se avisa: si no, el dueño cree que el stock volvió.
     */
    private function avisoSinDevolver(array $descripciones): string
    {
        return 'No se devolvió el stock de ' . implode(', ', array_map(function ($d) { return '"' . $d . '"'; }, $descripciones))
            . ': esa opción o ese producto ya no existe. Si lo tenés, sumalo a mano desde el producto.';
    }

    public function updateProducto(Request $request, Pedido $pedido, PedidoProducto $item)
    {
        $this->asegurarQueEsDelPedido($pedido, $item);

        if ($pedido->esCancelado()) {
            return redirect()->route('admin.pedidos.show', $pedido)
                ->with('error', 'No se puede editar un pedido cancelado.');
        }

        $request->validate(['cantidad' => 'required|integer|min:1|max:1000000']);

        if (! $item->producto) {
            return redirect()->route('admin.pedidos.show', $pedido)
                ->with('error', 'El producto ya no existe.');
        }

        $resultado = $pedido->actualizarItem($item->producto, (int) $request->cantidad, $item);

        return redirect()->route('admin.pedidos.show', $pedido)
            ->with($resultado['ok'] ? 'success' : 'error', $resultado['ok'] ? 'Ítem actualizado.' : $resultado['error']);
    }

    public function destroyProducto(Pedido $pedido, PedidoProducto $item)
    {
        $this->asegurarQueEsDelPedido($pedido, $item);

        // La devolución y el borrado van juntos y con el pedido bloqueado: dos clics
        // en "Quitar" devolvían el stock dos veces.
        $sinDevolver = false;
        $devuelto = false;
        $error = DB::transaction(function () use ($pedido, $item, &$sinDevolver, &$devuelto) {
            if ($pedido->bloquear()->esCancelado()) {
                return 'No se puede editar un pedido cancelado.';
            }
            // La cantidad de ahora: lo que falta encargar pudo cambiar desde que se abrió la pantalla.
            $item = PedidoProducto::find($item->id);
            if (!$item) {
                return 'Ese ítem ya no estaba en el pedido.';
            }

            // Con el pedido confirmado, vuelve al stock lo que se había descontado.
            if ($pedido->esConfirmado() && $item->descontado() > 0) {
                if ($this->puedeDevolver($item)) {
                    $item->origenDeStock()->registrarMovimiento(
                        $item->descontado(),
                        StockMovimiento::TIPO_DEVOLUCION_PEDIDO,
                        'Ítem eliminado del pedido #' . $pedido->id,
                        $pedido->id,
                        auth()->id()
                    );
                    $devuelto = true;
                } else {
                    $sinDevolver = true;
                }
            }

            $item->delete();
            $pedido->recalcularTotal();

            return null;
        });

        if ($error) {
            return redirect()->route('admin.pedidos.show', $pedido)->with('error', $error);
        }

        if ($sinDevolver) {
            return redirect()->route('admin.pedidos.show', $pedido)
                ->with('success', 'Ítem eliminado.')
                ->with('warning', $this->avisoSinDevolver([$item->descripcion]));
        }

        $msg = $devuelto ? 'Ítem eliminado y stock restaurado.' : 'Ítem eliminado.';

        return redirect()->route('admin.pedidos.show', $pedido)->with('success', $msg);
    }

    public function addProducto(Request $request, Pedido $pedido)
    {
        if ($pedido->esCancelado()) {
            return redirect()->route('admin.pedidos.show', $pedido)
                ->with('error', 'No se puede editar un pedido cancelado.');
        }

        $request->validate([
            'producto_id' => 'required|exists:productos,id',
            'variante_id' => 'nullable|integer',
            'cantidad'    => 'required|integer|min:1|max:1000000',
        ]);

        $producto  = Producto::findOrFail($request->producto_id);
        $variante  = $request->filled('variante_id')
            ? Variante::where('producto_id', $producto->id)->findOrFail((int) $request->variante_id)
            : null;
        $resultado = $pedido->agregarProducto($producto, (int) $request->cantidad, $variante);

        return redirect()->route('admin.pedidos.show', $pedido)
            ->with($resultado['ok'] ? 'success' : 'error', $resultado['ok'] ? 'Producto agregado al pedido.' : $resultado['error']);
    }

    /**
     * El ítem de la URL tiene que ser de este pedido: si no, se podía cambiar o
     * quitar (y mover su stock) un ítem de otro pedido escribiendo su número.
     */
    private function asegurarQueEsDelPedido(Pedido $pedido, PedidoProducto $item): void
    {
        if ((int) $item->pedido_id !== (int) $pedido->id) {
            abort(404);
        }
    }

    /**
     * Si el stock de este ítem tiene adónde volver: a su variante (Talle M) o al
     * producto. No si el producto se borró, ni si pasó a tener variantes después
     * del pedido: no se sabe a cuál devolverlo. Cuánto vuelve lo dice
     * PedidoProducto::descontado (lo que faltaba encargar nunca salió).
     */
    private function puedeDevolver(PedidoProducto $item): bool
    {
        if (!$item->producto) {
            return false;
        }

        return $item->variante_id ? (bool) $item->variante : !$item->producto->tieneVariantes();
    }
}
