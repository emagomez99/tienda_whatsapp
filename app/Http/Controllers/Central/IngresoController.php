<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Entrar y salir del panel de la plataforma (guard "plataforma", tabla
 * administradores). Los intentos se limitan por correo y por conexión: probar
 * claves de a miles no sirve.
 */
class IngresoController extends Controller
{
    /** Intentos fallidos por minuto con un mismo correo, desde una misma conexión. */
    const POR_CORREO = 5;

    /** Intentos fallidos por minuto desde una misma conexión, con cualquier correo. */
    const POR_CONEXION = 20;

    public function mostrar()
    {
        return view('central.ingresar');
    }

    public function ingresar(Request $request)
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
        if (!$guard->attempt(['email' => $email, 'password' => $datos['password']], $request->boolean('recordarme'))) {
            RateLimiter::hit($porCorreo, 60);
            RateLimiter::hit($porConexion, 60);
            throw ValidationException::withMessages(['email' => 'El correo o la contraseña no son correctos.']);
        }

        RateLimiter::clear($porCorreo);
        $request->session()->regenerate();
        $guard->user()->forceFill(['ultimo_ingreso_at' => now(), 'ultimo_ingreso_ip' => $request->ip()])->save();

        return redirect()->route('plataforma.panel');
    }

    public function salir(Request $request)
    {
        Auth::guard('plataforma')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('plataforma.login');
    }
}
