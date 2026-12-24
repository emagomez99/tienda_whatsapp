<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Perfil;
use App\Models\Permiso;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PerfilController extends Controller
{
    public function __construct()
    {
        $this->middleware('permiso:perfiles.ver')->only(['index', 'show']);
        $this->middleware('permiso:perfiles.gestionar')->only(['create', 'store', 'edit', 'update', 'destroy']);
    }

    public function index()
    {
        $perfiles = Perfil::with('permisos')->withCount('usuarios')->orderBy('nombre')->get();
        return view('admin.perfiles.index', compact('perfiles'));
    }

    public function create()
    {
        $permisos = $this->permisosQuePuedeDar();
        $catalogo = $this->catalogoDe($permisos);
        return view('admin.perfiles.create', compact('catalogo', 'permisos'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre'       => 'required|string|max:255|unique:perfiles,nombre',
            'descripcion'  => 'nullable|string|max:500',
            'es_superadmin'=> 'boolean',
            'activo'       => 'boolean',
            'permisos'     => 'nullable|array',
            'permisos.*'    => ['bail', 'integer', Rule::in($this->permisosQuePuedeDar()->pluck('id')->all())],
        ], $this->mensajes());

        $perfil = Perfil::create([
            'nombre'        => $request->nombre,
            'descripcion'   => $request->descripcion,
            'es_superadmin' => auth()->user()->puedeTodo() && $request->boolean('es_superadmin'),
            'activo'        => $request->boolean('activo', true),
        ]);

        if ($request->filled('permisos')) {
            $perfil->permisos()->sync($request->permisos);
        }

        return redirect()->route('admin.perfiles.index')
            ->with('success', 'Perfil creado correctamente');
    }

    public function edit(Perfil $perfil)
    {
        $this->abortSiPuedeMas($perfil);
        $perfil->load('permisos', 'usuarios');
        $permisos = $this->permisosQuePuedeDar();
        $catalogo = $this->catalogoDe($permisos);
        $permisosActivos = $perfil->permisos->pluck('id')->toArray();

        return view('admin.perfiles.edit', compact('perfil', 'catalogo', 'permisos', 'permisosActivos'));
    }

    public function update(Request $request, Perfil $perfil)
    {
        $this->abortSiPuedeMas($perfil);

        $request->validate([
            'nombre'        => 'required|string|max:255|unique:perfiles,nombre,' . $perfil->id,
            'descripcion'   => 'nullable|string|max:500',
            'es_superadmin' => 'boolean',
            'activo'        => 'boolean',
            'permisos'      => 'nullable|array',
            'permisos.*'    => ['bail', 'integer', Rule::in($this->permisosQuePuedeDar()->pluck('id')->all())],
        ], $this->mensajes());

        // Desactivar un perfil deja afuera a sus usuarios: que nadie se deje afuera a
        // sí mismo ni al perfil que administra todo.
        if (!$request->boolean('activo')) {
            if ($perfil->id === auth()->user()->perfil_id) {
                throw ValidationException::withMessages(['activo' => 'No podés desactivar tu propio perfil: te quedarías sin poder entrar.']);
            }
            if ($perfil->es_superadmin || $request->boolean('es_superadmin')) {
                throw ValidationException::withMessages(['activo' => 'El perfil que administra todo no se puede desactivar.']);
            }
        }

        $perfil->update([
            'nombre'        => $request->nombre,
            'descripcion'   => $request->descripcion,
            'es_superadmin' => auth()->user()->puedeTodo() ? $request->boolean('es_superadmin') : $perfil->es_superadmin,
            'activo'        => $request->boolean('activo'),
        ]);

        $perfil->permisos()->sync($request->permisos ?? []);

        return redirect()->route('admin.perfiles.index')
            ->with('success', 'Perfil actualizado correctamente');
    }

    public function destroy(Perfil $perfil)
    {
        $this->abortSiPuedeMas($perfil);

        if ($perfil->usuarios()->exists()) {
            return redirect()->route('admin.perfiles.index')
                ->with('error', 'No se puede eliminar un perfil con usuarios asignados');
        }

        $perfil->delete();

        return redirect()->route('admin.perfiles.index')
            ->with('success', 'Perfil eliminado correctamente');
    }

    /** Un perfil que puede más que quien está en el panel no se toca (ver User::abarcaPerfil). */
    private function abortSiPuedeMas(Perfil $perfil)
    {
        if (!auth()->user()->abarcaPerfil($perfil)) {
            abort(403);
        }
    }

    /**
     * Los permisos que puede poner en un perfil: los que él mismo tiene. Si no,
     * alcanzaba con el permiso de gestionar perfiles para darse todos los demás.
     *
     * @return \Illuminate\Support\Collection nombre => Permiso
     */
    private function permisosQuePuedeDar()
    {
        return Permiso::all()
            ->filter(function (Permiso $permiso) { return auth()->user()->puede($permiso->nombre); })
            ->keyBy('nombre');
    }

    /** El catálogo sin los grupos que quedarían vacíos en el formulario. */
    private function catalogoDe($permisos): array
    {
        return array_filter(Permiso::catalogo(), function (array $nombres) use ($permisos) {
            return $permisos->hasAny($nombres);
        });
    }

    private function mensajes(): array
    {
        return [
            'permisos.*.integer' => 'Uno de los permisos no existe.',
            'permisos.*.in'      => 'Sólo podés dar permisos que vos también tenés.',
        ];
    }
}
