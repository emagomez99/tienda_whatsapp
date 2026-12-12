<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\PedidoEstado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * La lista de estados de los pedidos: todos en una pantalla y se guardan juntos
 * (nombre y color). Sumar uno, moverlo o borrarlo son acciones aparte, como en
 * Medios de pago. Ver PedidoEstado.
 */
class PedidoEstadoController extends Controller
{
    public function __construct()
    {
        $this->middleware('permiso:pedidos.estados');
    }

    public function index()
    {
        return view('admin.estados-pedido.index', [
            'estados' => PedidoEstado::orderBy('orden')->orderBy('id')->withCount('pedidos')->get(),
        ]);
    }

    /** Guarda el nombre y el color de todos. */
    public function update(Request $request)
    {
        $datos = $request->validate([
            'estados'          => 'required|array',
            'estados.*.nombre' => 'required|string|max:40',
            'estados.*.color'  => ['required', Rule::in(array_keys(PedidoEstado::COLORES))],
            'estados.*.icono'  => ['nullable', Rule::in(array_keys(PedidoEstado::ICONOS))],
        ], [
            'estados.*.nombre.required' => 'Cada estado necesita un nombre.',
            'estados.*.nombre.max'      => 'El nombre de un estado puede tener hasta 40 letras.',
        ]);

        $ids = PedidoEstado::pluck('id')->all();
        $nombres = [];
        foreach ($datos['estados'] as $id => $fila) {
            if (in_array((int) $id, $ids, true)) {
                $nombres[(int) $id] = trim($fila['nombre']);
            }
        }
        $repetido = $this->repetido($nombres);
        if ($repetido !== null) {
            return back()->withInput()->with('error', "Hay dos estados que se llaman «{$repetido}»: en la lista no se distinguirían.");
        }

        DB::transaction(function () use ($datos, $nombres) {
            foreach ($nombres as $id => $nombre) {
                $fila = $datos['estados'][$id];
                PedidoEstado::whereKey($id)->update(array_merge([
                    'nombre'     => $nombre,
                    'color'      => PedidoEstado::colorValido($fila['color']),
                    'updated_at' => now(),
                ], isset($fila['icono']) ? ['icono' => PedidoEstado::iconoValido($fila['icono'])] : []));
            }
        });

        return redirect()->route('admin.estados-pedido.index')->with('success', 'Guardado.');
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:40',
            'color'  => ['required', Rule::in(array_keys(PedidoEstado::COLORES))],
            'icono'  => ['nullable', Rule::in(array_keys(PedidoEstado::ICONOS))],
            'etapa'  => ['required', Rule::in(array_keys(PedidoEstado::etapasParaSumar()))],
        ], [
            'nombre.required' => 'Escribí cómo se llama el estado (por ejemplo, «Enviado por correo»).',
            'nombre.max'      => 'El nombre de un estado puede tener hasta 40 letras.',
            'etapa.required'  => 'Elegí si va antes o después de confirmar.',
        ]);

        $nombre = trim($datos['nombre']);
        if (PedidoEstado::whereRaw('lower(trim(nombre)) = ?', [mb_strtolower($nombre, 'UTF-8')])->exists()) {
            return back()->withInput()->withErrors(['nombre' => "Ya hay un estado que se llama «{$nombre}»."]);
        }

        DB::transaction(function () use ($datos, $nombre) {
            // Va al final de su etapa: uno de "antes de confirmar" queda antes de los
            // confirmados, y ninguno queda después de Cancelado.
            $orden = (int) PedidoEstado::whereIn('etapa', $datos['etapa'] === PedidoEstado::PENDIENTE
                ? [PedidoEstado::PENDIENTE]
                : [PedidoEstado::PENDIENTE, PedidoEstado::CONFIRMADO])->max('orden') + 1;
            PedidoEstado::where('orden', '>=', $orden)->increment('orden');

            PedidoEstado::create([
                'nombre' => $nombre,
                'color'  => PedidoEstado::colorValido($datos['color']),
                'icono'  => PedidoEstado::iconoValido($datos['icono'] ?? null),
                'etapa'  => $datos['etapa'],
                'base'   => false,
                'orden'  => $orden,
            ]);
        });

        return redirect()->route('admin.estados-pedido.index')->with('success', "Se agregó «{$nombre}».");
    }

    /** Sube o baja un estado en la lista (el orden de las pestañas de Pedidos). */
    public function mover(Request $request, PedidoEstado $estado)
    {
        $request->validate(['direccion' => 'required|in:arriba,abajo']);
        $lista = PedidoEstado::orderBy('orden')->orderBy('id')->get()->values();
        $pos = $lista->search(function ($e) use ($estado) { return $e->id === $estado->id; });
        $otra = $request->input('direccion') === 'arriba' ? $pos - 1 : $pos + 1;

        if ($pos !== false && isset($lista[$otra])) {
            $ordenado = $lista->all();
            [$ordenado[$pos], $ordenado[$otra]] = [$ordenado[$otra], $ordenado[$pos]];
            DB::transaction(function () use ($ordenado) {
                foreach ($ordenado as $i => $e) {
                    PedidoEstado::whereKey($e->id)->update(['orden' => $i + 1]);
                }
            });
        }

        return redirect()->route('admin.estados-pedido.index');
    }

    /** Lo borra; sus pedidos pasan al de base de su etapa (de "En preparación" a "Confirmado"). */
    public function destroy(PedidoEstado $estado)
    {
        if ($estado->base) {
            return redirect()->route('admin.estados-pedido.index')->with('error', $estado->motivoParaNoBorrar());
        }

        $base = PedidoEstado::deBase($estado->etapa);
        $movidos = DB::transaction(function () use ($estado, $base) {
            // Misma etapa: el stock no cambia, sólo el nombre que se ve.
            $movidos = Pedido::where('pedido_estado_id', $estado->id)->update(['pedido_estado_id' => $base->id]);
            $estado->delete();

            return $movidos;
        });

        return redirect()->route('admin.estados-pedido.index')->with('success', "Se borró «{$estado->nombre}»."
            . ($movidos ? ' ' . ($movidos === 1 ? 'Su pedido pasó' : "Sus {$movidos} pedidos pasaron") . " a «{$base->nombre}»." : ''));
    }

    /** El primer nombre que aparece dos veces (sin mirar mayúsculas), o null. */
    private function repetido(array $nombres): ?string
    {
        $vistos = [];
        foreach ($nombres as $nombre) {
            $clave = mb_strtolower($nombre, 'UTF-8');
            if (isset($vistos[$clave])) {
                return $nombre;
            }
            $vistos[$clave] = true;
        }

        return null;
    }
}
