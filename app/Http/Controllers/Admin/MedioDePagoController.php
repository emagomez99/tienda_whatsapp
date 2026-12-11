<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MedioDePago;
use App\Models\Moneda;
use App\Support\AjusteDePago;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

/**
 * Medios de pago: todos en una sola pantalla, como una lista de interruptores, y se
 * guardan juntos. Agregar uno propio o borrarlo son acciones aparte.
 */
class MedioDePagoController extends Controller
{
    public function __construct()
    {
        $this->middleware('permiso:medios_pago.ver')->only(['index']);
        $this->middleware('permiso:medios_pago.gestionar')->only(['update', 'store', 'destroy', 'mover']);
    }

    public function index()
    {
        $medios = MedioDePago::orderBy('orden')->orderBy('id')->withCount(['productos', 'pedidos'])->get();
        $base = Moneda::base();

        return view('admin.medios-pago.index', [
            'medios'     => $medios,
            'simbolo'    => $base ? $base->simbolo : '$',
            'puedeEditar' => auth()->user()->puede('medios_pago.gestionar'),
        ]);
    }

    /** Guarda todos los medios de la lista de una vez. */
    public function update(Request $request)
    {
        $ids = MedioDePago::pluck('id')->all();
        $validador = validator($request->all(), [
            'medios'             => 'required|array',
            'medios.*.nombre'    => 'required|string|max:60',
            'medios.*.icono'     => 'nullable|string|max:40',
            'medios.*.logos'     => 'nullable|array|max:' . count(MedioDePago::LOGOS),
            'medios.*.logos.*'   => 'nullable|string|max:20',
            'medios.*.detalle'   => 'nullable|string|max:500',
            'medios.*.activo'    => 'nullable|boolean',
            'medios.*.ajuste'    => 'required|in:' . implode(',', [AjusteDePago::NINGUNO, AjusteDePago::DESCUENTO, AjusteDePago::RECARGO]),
            'medios.*.modo'      => 'required|in:' . AjusteDePago::PORCENTAJE . ',' . AjusteDePago::MONTO,
            'medios.*.valor'     => 'nullable|numeric|min:0|max:' . AjusteDePago::MAX_MONTO,
        ], self::mensajes());
        $validador->after(function (Validator $v) use ($request) {
            // Un medio prendido con "Descuento" y sin cuánto: mejor avisar que guardar "nada".
            self::validarTopes($v, (array) $request->input('medios', []), 'medios', true);
        });
        $datos = $validador->validate();

        DB::transaction(function () use ($datos, $ids) {
            foreach ($datos['medios'] as $id => $fila) {
                if (!in_array((int) $id, $ids, true)) {
                    continue;   // uno que se borró mientras la pantalla estaba abierta
                }
                $ajuste = AjusteDePago::de($fila['ajuste'], $fila['modo'], $fila['valor'] ?? 0);
                // Sin ninguno marcado no llega el campo: es "sin logos" (se muestra el dibujo).
                $logos = MedioDePago::logosValidos($fila['logos'] ?? []);
                MedioDePago::whereKey((int) $id)->update([
                    'nombre'  => trim($fila['nombre']),
                    'icono'   => MedioDePago::iconoValido($fila['icono'] ?? null),
                    // update() del query builder no pasa por los casts: va como JSON a mano.
                    'logos'   => $logos ? json_encode($logos) : null,
                    'detalle' => isset($fila['detalle']) && trim($fila['detalle']) !== '' ? trim($fila['detalle']) : null,
                    'activo'  => !empty($fila['activo']),
                    // Sin valor no hay ajuste: se guarda "ninguno" y no un descuento de 0.
                    'ajuste'  => $ajuste->ajuste,
                    'modo'    => $ajuste->esNinguno() ? $fila['modo'] : $ajuste->modo,
                    'valor'   => $ajuste->valor,
                    'updated_at' => now(),
                ]);
            }
        });

        $activos = MedioDePago::where('activo', true)->count();

        return redirect()->route('admin.medios-pago.index')->with('success', $activos === 0
            ? 'Guardado. No hay ningún medio de pago prendido: tus clientes no eligen cómo pagar.'
            : 'Guardado. Tus clientes eligen entre ' . $activos . ($activos === 1 ? ' medio de pago.' : ' medios de pago.'));
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:60',
            'icono'  => 'nullable|string|max:40',
        ], [
            'nombre.required' => 'Escribí cómo se llama el medio de pago (por ejemplo, «Cuenta DNI»).',
        ]);

        $nombre = trim($datos['nombre']);
        if (MedioDePago::whereRaw('lower(trim(nombre)) = ?', [mb_strtolower($nombre, 'UTF-8')])->exists()) {
            return back()->withInput()->withErrors(['nombre' => "Ya hay un medio de pago que se llama «{$nombre}»."]);
        }

        MedioDePago::create([
            'nombre' => $nombre,
            'icono'  => MedioDePago::iconoValido($datos['icono'] ?? null),
            'activo' => true,
            'ajuste' => AjusteDePago::NINGUNO,
            'modo'   => AjusteDePago::PORCENTAJE,
            'valor'  => 0,
            'orden'  => (int) MedioDePago::max('orden') + 1,
        ]);

        return redirect()->route('admin.medios-pago.index')->with('success', "Se agregó «{$nombre}». Ya lo pueden elegir tus clientes.");
    }

    /** Sube o baja un medio en la lista (el orden en que lo ve el cliente). */
    public function mover(Request $request, MedioDePago $medio)
    {
        $request->validate(['direccion' => 'required|in:arriba,abajo']);
        $lista = MedioDePago::orderBy('orden')->orderBy('id')->get()->values();
        $pos = $lista->search(function ($m) use ($medio) { return $m->id === $medio->id; });
        $otra = $request->input('direccion') === 'arriba' ? $pos - 1 : $pos + 1;

        if ($pos !== false && isset($lista[$otra])) {
            $ordenado = $lista->all();
            [$ordenado[$pos], $ordenado[$otra]] = [$ordenado[$otra], $ordenado[$pos]];
            DB::transaction(function () use ($ordenado) {
                foreach ($ordenado as $i => $m) {
                    MedioDePago::whereKey($m->id)->update(['orden' => $i + 1]);
                }
            });
        }

        return redirect()->route('admin.medios-pago.index');
    }

    public function destroy(MedioDePago $medio)
    {
        $nombre = $medio->nombre;
        // Los pedidos hechos con él guardan el nombre: siguen diciendo cómo se pagó.
        $medio->delete();

        return redirect()->route('admin.medios-pago.index')->with('success', "Se eliminó «{$nombre}».");
    }

    /**
     * Un descuento en porcentaje no puede pasar del 100% ni un recargo del 1.000%.
     * Lo usa también el formulario del producto.
     */
    public static function validarTopes(Validator $v, array $filas, string $prefijo, bool $exigirValor = false): void
    {
        foreach ($filas as $clave => $fila) {
            if (!is_array($fila)) {
                continue;
            }
            $conAjuste = in_array($fila['ajuste'] ?? null, [AjusteDePago::DESCUENTO, AjusteDePago::RECARGO], true);
            if ($exigirValor && $conAjuste && !(is_numeric($fila['valor'] ?? null) && (float) $fila['valor'] > 0)) {
                $v->errors()->add("{$prefijo}.{$clave}.valor", 'Escribí de cuánto es el ' . $fila['ajuste'] . '.');
                continue;
            }
            if (($fila['modo'] ?? null) !== AjusteDePago::PORCENTAJE || !is_numeric($fila['valor'] ?? null)) {
                continue;
            }
            $tope = ($fila['ajuste'] ?? null) === AjusteDePago::DESCUENTO ? AjusteDePago::MAX_DESCUENTO_PORCENTAJE
                : (($fila['ajuste'] ?? null) === AjusteDePago::RECARGO ? AjusteDePago::MAX_RECARGO_PORCENTAJE : null);
            if ($tope !== null && (float) $fila['valor'] > $tope) {
                $v->errors()->add("{$prefijo}.{$clave}.valor", ($fila['ajuste'] === AjusteDePago::DESCUENTO
                    ? 'Un descuento no puede ser de más del 100%.'
                    : 'Un recargo no puede ser de más del 1.000%.'));
            }
        }
    }

    public static function mensajes(): array
    {
        return [
            'medios.*.nombre.required' => 'Cada medio de pago necesita un nombre.',
            'medios.*.nombre.max'      => 'El nombre de un medio de pago puede tener hasta 60 letras.',
            'medios.*.detalle.max'     => 'Lo que ve el cliente puede tener hasta 500 letras.',
            'medios.*.valor.numeric'   => 'El descuento o recargo tiene que ser un número.',
            'medios.*.valor.min'       => 'El descuento o recargo no puede ser negativo.',
            'medios.*.ajuste.in'       => 'Elegí si es un descuento, un recargo o nada.',
            'medios.*.modo.in'         => 'Elegí si es un porcentaje o un monto fijo.',
        ];
    }
}
