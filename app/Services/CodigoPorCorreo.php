<?php

namespace App\Services;

use App\Models\Administrador;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Un código de 6 números que llega al correo del administrador, para lo que la
 * contraseña de la consola sola no alcanza: entrar y eliminar una tienda.
 *
 * Cada uso (`$para`: "ingreso", "eliminar_farmacia") tiene su propio código, que vale
 * para ese administrador, vence a los MINUTOS, aguanta INTENTOS y sirve una sola vez.
 * Entre uno y el siguiente hay una espera que pone cada uso. Se guarda su huella
 * (HMAC con la clave de la app), no el código.
 *
 * Pedir códigos nuevos no da intentos sin fin: cada administrador tiene FALLOS_POR_HORA
 * entre todos los suyos, y después no se verifica ni se manda ninguno hasta que pase.
 */
final class CodigoPorCorreo
{
    const MINUTOS  = 10;
    const INTENTOS = 5;

    const FALLOS_POR_HORA = 15;

    const CORRECTO   = 'correcto';
    const INCORRECTO = 'incorrecto';
    const VENCIDO    = 'vencido';   // no se pidió, venció o se agotaron los intentos
    const BLOQUEADO  = 'bloqueado'; // demasiados códigos equivocados (ver FALLOS_POR_HORA)

    /**
     * Manda un código nuevo. Devuelve false si todavía no pasó la espera desde el
     * anterior (ver minutosParaPedirOtro). Si el correo falla, lanza la excepción y no
     * queda ningún código.
     *
     * @param int      $esperaMinutos hasta poder pedir el siguiente, aunque este venza antes
     * @param callable $armarCorreo   function (string $codigo): Mailable
     */
    public function enviar(Administrador $admin, string $para, int $esperaMinutos, callable $armarCorreo): bool
    {
        if ($this->minutosParaPedirOtro($admin, $para) > 0) {
            return false;
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        /** @var Mailable $correo */
        $correo = $armarCorreo($codigo);
        Mail::to($admin->email)->send($correo);

        $vence = now()->addMinutes(self::MINUTOS);
        Cache::put($this->clave($admin, $para), [
            'huella'   => $this->huella($codigo),
            'intentos' => 0,
            'vence'    => $vence->getTimestamp(),
        ], $vence);

        $hasta = now()->addMinutes($esperaMinutos);
        Cache::put($this->clave($admin, $para) . '_espera', $hasta->getTimestamp(), $hasta);

        return true;
    }

    /** Si hay un código pedido y todavía vale. */
    public function pendiente(Administrador $admin, string $para): bool
    {
        return Cache::has($this->clave($admin, $para));
    }

    /** Cuántos minutos faltan para poder pedir otro código (0: ya se puede). */
    public function minutosParaPedirOtro(Administrador $admin, string $para): int
    {
        $hasta = Cache::get($this->clave($admin, $para) . '_espera');

        return $hasta ? max(0, (int) ceil(($hasta - now()->getTimestamp()) / 60)) : 0;
    }

    /** Cuántos intentos le quedan al código pendiente. */
    public function intentosQueQuedan(Administrador $admin, string $para): int
    {
        $pendiente = Cache::get($this->clave($admin, $para));

        return $pendiente ? self::INTENTOS - $pendiente['intentos'] : 0;
    }

    /** Si se equivocó demasiadas veces en la última hora. */
    public function bloqueado(Administrador $admin): bool
    {
        return RateLimiter::tooManyAttempts($this->claveDeFallos($admin), self::FALLOS_POR_HORA);
    }

    /**
     * De a un intento por administrador: si no, muchos a la vez leían la misma cuenta
     * antes de que alguno la guardara y el tope no los frenaba.
     *
     * @return string CORRECTO (y el código deja de valer), INCORRECTO, VENCIDO o BLOQUEADO
     */
    public function verificar(Administrador $admin, string $para, string $codigo): string
    {
        try {
            return Cache::lock('plataforma_codigo_en_curso_' . $admin->getKey(), 10)->block(5, function () use ($admin, $para, $codigo) {
                return $this->verificarDeAUno($admin, $para, $codigo);
            });
        } catch (LockTimeoutException $e) {
            return self::BLOQUEADO;   // una avalancha de intentos: éste ni se compara
        }
    }

    private function verificarDeAUno(Administrador $admin, string $para, string $codigo): string
    {
        if ($this->bloqueado($admin)) {
            return self::BLOQUEADO;
        }

        $clave = $this->clave($admin, $para);
        $pendiente = Cache::get($clave);
        if (!$pendiente) {
            return self::VENCIDO;
        }

        if (hash_equals($pendiente['huella'], $this->huella(preg_replace('/\D/', '', $codigo)))) {
            Cache::forget($clave);

            return self::CORRECTO;
        }

        RateLimiter::hit($this->claveDeFallos($admin), 3600);
        if ($this->bloqueado($admin)) {
            Cache::forget($clave);

            return self::BLOQUEADO;
        }

        $pendiente['intentos']++;
        if ($pendiente['intentos'] >= self::INTENTOS) {
            Cache::forget($clave);

            return self::VENCIDO;
        }
        Cache::put($clave, $pendiente, max(1, $pendiente['vence'] - now()->getTimestamp()));

        return self::INCORRECTO;
    }

    /** "Ese no es el código. Te quedan 3 intentos." */
    public function avisoDeIncorrecto(Administrador $admin, string $para): string
    {
        $quedan = $this->intentosQueQuedan($admin, $para);

        return 'Ese no es el código. ' . ($quedan === 1 ? 'Te queda 1 intento.' : "Te quedan {$quedan} intentos.");
    }

    /** "Se escribieron demasiados códigos equivocados. Probá de nuevo en 40 minutos." */
    public function avisoDeBloqueo(Administrador $admin): string
    {
        $minutos = max(1, (int) ceil(RateLimiter::availableIn($this->claveDeFallos($admin)) / 60));

        return 'Se escribieron demasiados códigos equivocados. Probá de nuevo en ' . ($minutos === 1 ? '1 minuto.' : $minutos . ' minutos.');
    }

    /** "Podés pedir otro en 5 minutos." */
    public function avisoDeEspera(Administrador $admin, string $para): string
    {
        $minutos = $this->minutosParaPedirOtro($admin, $para);
        if ($minutos <= 0) {
            return 'Podés pedir otro código.';
        }

        return 'Podés pedir otro en ' . ($minutos === 1 ? '1 minuto.' : $minutos . ' minutos.');
    }

    private function clave(Administrador $admin, string $para): string
    {
        return 'plataforma_codigo_' . $para . '_' . $admin->getKey();
    }

    private function claveDeFallos(Administrador $admin): string
    {
        return 'plataforma_codigo_fallos_' . $admin->getKey();
    }

    private function huella(string $codigo): string
    {
        return hash_hmac('sha256', $codigo, (string) config('app.key'));
    }
}
