<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Configuracion;
use App\Models\Tenant;
use App\Mail\CorreoConCodigoParaEliminar;
use App\Models\User;
use App\Services\CodigoPorCorreo;
use App\Services\ResumenDeTiendas;
use App\Support\DominioDeLaPlataforma;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Las tiendas, desde la consola de la plataforma.
 *
 * Crear una tarda unos segundos (se arma su base entera), así que la consola la
 * crea en dos pedidos y muestra cada paso a medida que termina: store() crea la
 * tienda y su base, y datosIniciales() carga el usuario, las monedas y los permisos.
 * Sin JavaScript, store() hace todo de una vez y vuelve a la lista.
 */
class TenantController extends Controller
{
    /** Un dominio: letras, números y guiones, con al menos un punto (mitienda.com). */
    const DOMINIO = DominioDeLaPlataforma::PATRON;

    /**
     * Un subdominio de la plataforma (farmaciasol): un solo nivel, porque el certificado
     * comodín cubre *.tiendawa.com.ar pero no a.b.tiendawa.com.ar. Sin guion en las puntas.
     */
    const SUBDOMINIO = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/';

    /** Minutos entre un código para eliminar una tienda y el siguiente. */
    const ESPERA_PARA_ELIMINAR = 60;

    public function index()
    {
        $tiendas = Tenant::with('domains')->orderBy('created_at', 'desc')->get();
        $resumen = ResumenDeTiendas::de($tiendas);

        return view('central.tiendas.index', compact('tiendas', 'resumen'));
    }

    public function create()
    {
        return view('central.tiendas.crear', ['sufijo' => DominioDeLaPlataforma::actual()]);
    }

    public function store(Request $request)
    {
        // La dirección: con subdominio llega sólo el nombre (farmaciasol) y se le suma el
        // dominio de la plataforma; con dominio propio, llega completa.
        $sufijo = DominioDeLaPlataforma::actual();
        $enSubdominio = $sufijo && $request->input('tipo_direccion') === 'subdominio';
        $request->merge(['dominio' => mb_strtolower(trim((string) $request->input('dominio')))]);
        // Las de la plataforma: www lleva a la landing, pruebas.… a la otra consola.
        $reservados = DominioDeLaPlataforma::reservados();

        $request->validate([
            // Sólo minúsculas, números y guion bajo: es el nombre de su esquema (tenant_{id}).
            'slug'    => ['required', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', 'unique:tenants,id'],
            'nombre'  => 'required|string|max:255',
            'email'   => 'required|email|max:255|unique:tenants,email',
            'tipo_direccion' => 'nullable|in:subdominio,propio',
            'dominio' => $enSubdominio
                ? ['bail', 'required', 'max:63', 'regex:' . self::SUBDOMINIO,
                    function ($atributo, $valor, $fallar) use ($sufijo, $reservados) {
                        if (in_array($valor . '.' . $sufijo, $reservados, true)) {
                            $fallar('Ese subdominio está reservado.');
                        } elseif (DB::table('domains')->where('domain', $valor . '.' . $sufijo)->exists()) {
                            $fallar('Esa dirección ya es de otra tienda.');
                        }
                    }]
                : ['required', 'string', 'max:255', 'regex:' . self::DOMINIO, Rule::notIn($reservados), 'unique:domains,domain'],
            'plan'    => 'in:free,basic,pro',
            'modo_imagen_producto'         => ['nullable', Rule::in(Configuracion::MODOS_IMAGEN_PRODUCTO)],
            'imagenes_adicionales_activas' => 'nullable|in:true,false',
            'max_imagenes_adicionales'     => 'nullable|integer|min:1|max:20',
        ], [
            'slug.regex'     => 'El identificador va en minúsculas, sin espacios ni tildes: letras, números y guion bajo (ej. rincon_deportivo).',
            'dominio.regex'  => $enSubdominio
                ? 'El subdominio va sin espacios, tildes ni puntos: letras, números y guiones (ej. farmaciasol).'
                : 'La dirección no es válida: va sin http:// ni barras (ej. mitienda.com).',
            'dominio.not_in' => 'Esa dirección es de la plataforma: no puede ser de una tienda.',
            'dominio.unique' => 'Esa dirección ya es de otra tienda.',
        ], [
            'slug' => 'el identificador', 'dominio' => $enSubdominio ? 'el subdominio' : 'la dirección', 'email' => 'el email',
            'modo_imagen_producto' => 'cómo se cargan las imágenes', 'max_imagenes_adicionales' => 'el máximo de fotos',
        ]);

        // Crearla dispara el armado de su base (TenancyServiceProvider: esquema + migraciones).
        $tenant = Tenant::create([
            'id'     => $request->slug,
            'nombre' => $request->nombre,
            'email'  => $request->email,
            'plan'   => $request->plan ?? 'free',
            'activo' => true,
        ]);

        $tenant->domains()->create(['domain' => $enSubdominio ? $request->dominio . '.' . $sufijo : $request->dominio]);

        // Las imágenes de sus productos: cómo se cargan, si llevan fotos adicionales y
        // cuántas. Los datos iniciales no lo pisan; después se cambia en Ajustes › Avanzada.
        $this->enLaTienda($tenant, function () use ($request) {
            Configuracion::establecer('modo_imagen_producto', $request->input('modo_imagen_producto') ?: 'solo_url', 'Modo de carga de imágenes de productos');
            Configuracion::establecer('imagenes_adicionales_activas', $request->input('imagenes_adicionales_activas') ?: 'true', 'Habilitar imágenes adicionales por producto');
            Configuracion::establecer('max_imagenes_adicionales', (string) ($request->input('max_imagenes_adicionales') ?: 3), 'Máximo de imágenes adicionales por producto');
        });

        // La consola sigue con el paso siguiente y va mostrando el avance.
        if ($request->expectsJson()) {
            if (!$request->boolean('seed')) {
                session()->flash('success', "Tienda \"{$tenant->nombre}\" creada.");
            }

            return response()->json([
                'tienda'         => $tenant->id,
                'datosIniciales' => $request->boolean('seed') ? route('plataforma.tiendas.datos-iniciales', $tenant) : null,
                'listo'          => route('plataforma.panel'),
            ]);
        }

        if ($request->boolean('seed')) {
            $this->cargarDatosIniciales($tenant);
        }

        return redirect()->route('plataforma.panel')
            ->with('success', "Tienda \"{$tenant->nombre}\" creada.");
    }

    /** El segundo paso de la creación: el usuario para entrar, las monedas y los permisos. */
    public function datosIniciales(Tenant $tenant)
    {
        $this->cargarDatosIniciales($tenant);
        session()->flash('success', "Tienda \"{$tenant->nombre}\" creada.");

        return response()->json(['listo' => route('plataforma.panel')]);
    }

    public function edit(Tenant $tenant)
    {
        $tenant->load('domains');
        $numeros = ResumenDeTiendas::de(collect([$tenant]))[$tenant->id] ?? null;

        return view('central.tiendas.editar', ['tienda' => $tenant, 'numeros' => $numeros]);
    }

    /** Nombre, email, plan y direcciones (al menos una; ninguna puede ser de otra tienda). */
    public function update(Request $request, Tenant $tenant)
    {
        $request->merge(['dominios' => array_values(array_unique(array_filter(array_map(function ($d) {
            return mb_strtolower(trim((string) $d));
        }, (array) $request->input('dominios', [])))))]);

        $datos = $request->validate([
            'nombre'     => 'required|string|max:255',
            'email'      => ['required', 'email', 'max:255', Rule::unique('tenants', 'email')->ignore($tenant->id)],
            'plan'       => 'in:free,basic,pro',
            'dominios'   => 'required|array|min:1',
            'dominios.*' => ['string', 'max:255', 'regex:' . self::DOMINIO, Rule::notIn(DominioDeLaPlataforma::reservados()),
                Rule::unique('domains', 'domain')->where(function ($q) use ($tenant) {
                    $q->where('tenant_id', '!=', $tenant->id);
                })],
        ], [
            'dominios.required'  => 'La tienda necesita al menos una dirección.',
            'dominios.*.regex'   => 'La dirección «:input» no es válida: va sin http:// ni barras (ej. mitienda.com).',
            'dominios.*.not_in'  => 'La dirección «:input» es de la plataforma: no puede ser de una tienda.',
            'dominios.*.unique'  => 'La dirección «:input» ya es de otra tienda.',
        ], ['email' => 'el email']);

        DB::transaction(function () use ($tenant, $datos) {
            $tenant->update(['nombre' => $datos['nombre'], 'email' => $datos['email'], 'plan' => $datos['plan'] ?? $tenant->plan]);

            $actuales = $tenant->domains()->pluck('domain')->all();
            $tenant->domains()->whereNotIn('domain', $datos['dominios'])->delete();
            foreach (array_diff($datos['dominios'], $actuales) as $nuevo) {
                $tenant->domains()->create(['domain' => $nuevo]);
            }
        });

        return redirect()->route('plataforma.tiendas.edit', $tenant)->with('success', 'Cambios guardados.');
    }

    /** Activar o desactivar: desactivada, sus clientes ven el cartel de «cerrado» (CheckTenantActivo). */
    public function cambiarEstado(Tenant $tenant)
    {
        $tenant->update(['activo' => !$tenant->activo]);

        return redirect()->route('plataforma.tiendas.edit', $tenant)
            ->with('success', $tenant->activo ? 'Tienda activada: ya se ve de nuevo.' : 'Tienda desactivada: sus clientes ven «cerrado».');
    }

    /**
     * Eliminar pide un código que llega al correo de quien está en la consola: con la
     * contraseña sola no alcanza para borrar tiendas (ver CodigoPorCorreo).
     */
    public function pedirCodigoParaEliminar(Tenant $tenant, CodigoPorCorreo $codigos)
    {
        $admin = auth('plataforma')->user();
        $para = $this->paraEliminar($tenant);
        if ($codigos->bloqueado($admin)) {
            return redirect()->route('plataforma.tiendas.edit', $tenant)->with('error', $codigos->avisoDeBloqueo($admin));
        }

        try {
            $enviado = $codigos->enviar($admin, $para, self::ESPERA_PARA_ELIMINAR, function ($codigo) use ($admin, $tenant) {
                return new CorreoConCodigoParaEliminar($admin, $tenant, $codigo, CodigoPorCorreo::MINUTOS);
            });
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('plataforma.tiendas.edit', $tenant)
                ->with('error', 'No se pudo mandar el código por correo, así que la tienda no se puede eliminar. Revisá la configuración de correo del servidor.');
        }

        if ($enviado) {
            return redirect()->route('plataforma.tiendas.eliminar', $tenant);
        }

        // Todavía no pasó la hora: si el último código sigue valiendo, a escribirlo.
        if ($codigos->pendiente($admin, $para)) {
            return redirect()->route('plataforma.tiendas.eliminar', $tenant)
                ->with('aviso', 'Ya te mandamos un código: usá ese. ' . $codigos->avisoDeEspera($admin, $para));
        }

        return redirect()->route('plataforma.tiendas.edit', $tenant)
            ->with('error', 'Ya pediste un código hace poco. ' . $codigos->avisoDeEspera($admin, $para));
    }

    /** Donde se escribe el código que llegó por correo. */
    public function eliminar(Tenant $tenant, CodigoPorCorreo $codigos)
    {
        $admin = auth('plataforma')->user();
        if (!$codigos->pendiente($admin, $this->paraEliminar($tenant))) {
            return redirect()->route('plataforma.tiendas.edit', $tenant);
        }

        return view('central.tiendas.eliminar', [
            'tienda'  => $tenant,
            'correo'  => $admin->email,
            'minutos' => CodigoPorCorreo::MINUTOS,
        ]);
    }

    public function destroy(Request $request, Tenant $tenant, CodigoPorCorreo $codigos)
    {
        $admin = auth('plataforma')->user();
        $para = $this->paraEliminar($tenant);
        $resultado = $codigos->verificar($admin, $para, (string) $request->input('codigo'));

        if ($resultado === CodigoPorCorreo::INCORRECTO) {
            return redirect()->route('plataforma.tiendas.eliminar', $tenant)
                ->withErrors(['codigo' => $codigos->avisoDeIncorrecto($admin, $para)]);
        }
        if ($resultado === CodigoPorCorreo::BLOQUEADO) {
            return redirect()->route('plataforma.tiendas.edit', $tenant)
                ->with('error', 'La tienda no se eliminó. ' . $codigos->avisoDeBloqueo($admin));
        }
        if ($resultado === CodigoPorCorreo::VENCIDO) {
            return redirect()->route('plataforma.tiendas.edit', $tenant)
                ->with('error', 'El código venció o se probó demasiadas veces, así que la tienda no se eliminó. ' . $codigos->avisoDeEspera($admin, $para));
        }

        $nombre = $tenant->nombre;
        $tenant->delete(); // Elimina el tenant y su schema PostgreSQL

        return redirect()->route('plataforma.panel')->with('success', "Tienda \"{$nombre}\" eliminada.");
    }

    /** Cada tienda tiene su código: el de una no sirve para borrar otra. */
    private function paraEliminar(Tenant $tenant): string
    {
        return 'eliminar_' . $tenant->getKey();
    }

    /**
     * Corre TenantDatabaseSeeder en la tienda. Una sola vez: si ya tiene usuarios
     * (un doble clic, un reintento), no se vuelve a sembrar.
     */
    private function cargarDatosIniciales(Tenant $tenant): void
    {
        $this->enLaTienda($tenant, function () {
            if (!User::exists()) {
                Artisan::call('db:seed', ['--class' => 'TenantDatabaseSeeder', '--force' => true]);
            }
        });
    }

    /** Hace algo en la base de la tienda y vuelve a la central aunque falle ($tenant->run() no vuelve). */
    private function enLaTienda(Tenant $tenant, callable $hacer): void
    {
        tenancy()->initialize($tenant);
        try {
            $hacer();
        } finally {
            tenancy()->end();
        }
    }
}
