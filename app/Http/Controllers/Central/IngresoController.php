<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Mail\CorreoConCodigoParaIngresar;
use App\Models\Administrador;
use App\Services\CodigoPorCorreo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Entrar y salir del panel de la plataforma (guard "plataforma", tabla
 * administradores). Los intentos se limitan por correo y por conexión: probar
 * claves de a miles no sirve.
 *
 * Con la contraseña no alcanza: llega un código al correo del administrador y se
 * entra recién al escribirlo (ver CodigoPorCorreo). Se apaga con
 * PLATAFORMA_CODIGO_AL_INGRESAR=false, por si el correo del servidor deja de andar.
 */
class IngresoController extends Controller
{
    /** Intentos fallidos por minuto con un mismo correo, desde una misma conexión. */
    const POR_CORREO = 5;

    /** Intentos fallidos por minuto desde una misma conexión, con cualquier correo. */
    const POR_CONEXION = 20;

    /** Minutos entre un código para entrar y el siguiente. */
    const ESPERA_ENTRE_CODIGOS = 1;

    /** En la sesión: quién escribió bien su contraseña y espera el código. */
    const PENDIENTE = 'plataforma_ingreso_pendiente';

    const PARA = 'ingreso';

    public function mostrar()
    {
        return view('central.ingresar');
    }

    public function ingresar(Request $request, CodigoPorCorreo $codigos)
    {
        $datos = $request->validate([
            'email'    => 'required|string|max:255',
            'password' => 'required|string|max:255',
        ], [], ['email' => 'correo', 'password' => 'contraseña']);

        $email = mb_strtolower(trim($datos['email']), 'UTF-8');
        $porCorreo = 'ingreso-plataforma|' . $email . '|' . $request->ip();
        $porConexion = 'ingreso-plataforma|' . $request->ip();

        foreach ([$porCorreo => self::POR_CORREO, $porConexion => self::POR_CONEXION] as $clave => $maximo) {
            if (RateLimiter::tooManyAttempts($clave, $maximo)) {
                throw ValidationException::withMessages([
                    'email' => 'Demasiados intentos. Probá de nuevo en ' . RateLimiter::availableIn($clave) . ' segundos.',
                ]);
            }
        }

        $guard = Auth::guard('plataforma');
        if (!$guard->validate(['email' => $email, 'password' => $datos['password']])) {
            RateLimiter::hit($porCorreo, 60);
            RateLimiter::hit($porConexion, 60);
            throw ValidationException::withMessages(['email' => 'El correo o la contraseña no son correctos.']);
        }
        RateLimiter::clear($porCorreo);

        /** @var Administrador $admin */
        $admin = $guard->getLastAttempted();
        $recordarme = $request->boolean('recordarme');

        if (!config('plataforma.codigo_al_ingresar')) {
            return $this->entrar($request, $admin, $recordarme);
        }

        if ($codigos->bloqueado($admin)) {
            throw ValidationException::withMessages(['email' => $codigos->avisoDeBloqueo($admin)]);
        }

        try {
            $enviado = $codigos->enviar($admin, self::PARA, self::ESPERA_ENTRE_CODIGOS, function ($codigo) use ($admin, $request) {
                return new CorreoConCodigoParaIngresar($admin, $codigo, CodigoPorCorreo::MINUTOS, (string) $request->ip());
            });
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages([
                'email' => 'No se pudo mandar el código por correo, así que no se puede entrar. Revisá la configuración de correo del servidor.',
            ]);
        }

        if (!$enviado && !$codigos->pendiente($admin, self::PARA)) {
            throw ValidationException::withMessages(['email' => 'Ya pediste un código hace un momento. ' . $codigos->avisoDeEspera($admin, self::PARA)]);
        }

        $request->session()->put(self::PENDIENTE, ['id' => $admin->getKey(), 'recordarme' => $recordarme]);

        return redirect()->route('plataforma.login.codigo')
            ->with('aviso', $enviado ? null : 'Ya te mandamos un código hace un momento: usá ese.');
    }

    /** Donde se escribe el código que llegó por correo. */
    public function codigo(Request $request)
    {
        $admin = $this->pendiente($request);
        if (!$admin) {
            return redirect()->route('plataforma.login');
        }

        return view('central.ingresar-codigo', ['correo' => $admin->email, 'minutos' => CodigoPorCorreo::MINUTOS]);
    }

    public function confirmar(Request $request, CodigoPorCorreo $codigos)
    {
        $admin = $this->pendiente($request);
        if (!$admin) {
            return redirect()->route('plataforma.login');
        }

        $resultado = $codigos->verificar($admin, self::PARA, (string) $request->input('codigo'));
        if ($resultado === CodigoPorCorreo::INCORRECTO) {
            return redirect()->route('plataforma.login.codigo')->withErrors(['codigo' => $codigos->avisoDeIncorrecto($admin, self::PARA)]);
        }
        if ($resultado === CodigoPorCorreo::BLOQUEADO) {
            $request->session()->forget(self::PENDIENTE);

            return redirect()->route('plataforma.login')->withErrors(['email' => $codigos->avisoDeBloqueo($admin)]);
        }
        if ($resultado === CodigoPorCorreo::VENCIDO) {
            $request->session()->forget(self::PENDIENTE);

            return redirect()->route('plataforma.login')->withErrors([
                'email' => 'El código venció o se probó demasiadas veces. Escribí de nuevo tu contraseña para recibir otro.',
            ]);
        }

        $recordarme = (bool) $request->session()->get(self::PENDIENTE . '.recordarme');
        $request->session()->forget(self::PENDIENTE);

        return $this->entrar($request, $admin, $recordarme);
    }

    public function salir(Request $request)
    {
        Auth::guard('plataforma')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('plataforma.login');
    }

    private function entrar(Request $request, Administrador $admin, bool $recordarme)
    {
        Auth::guard('plataforma')->login($admin, $recordarme);
        $request->session()->regenerate();
        $admin->forceFill(['ultimo_ingreso_at' => now(), 'ultimo_ingreso_ip' => $request->ip()])->save();

        return redirect()->route('plataforma.panel');
    }

    /** Quién escribió bien su contraseña en esta sesión y espera el código. */
    private function pendiente(Request $request): ?Administrador
    {
        $id = $request->session()->get(self::PENDIENTE . '.id');

        return $id ? Administrador::find($id) : null;
    }
}
