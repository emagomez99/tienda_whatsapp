<?php

namespace App\Services;

use App\Models\Administrador;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Un código de 6 números que llega al correo del administrador, para lo que la
 * contraseña de la consola sola no alcanza: entrar y eliminar una tienda.
 *
 * Cada uso (`$para`: "ingreso", "eliminar_farmacia") tiene su propio código, que vale
 * para ese administrador, vence a los MINUTOS, aguanta INTENTOS y sirve una sola vez.
 * Entre uno y el siguiente hay una espera que pone cada uso. Se guarda su huella
 * (HMAC con la clave de la app), no el código.
 */
final class CodigoPorCorreo
{
    const MINUTOS  = 10;
    const INTENTOS = 5;

    const CORRECTO   = 'correcto';
    const INCORRECTO = 'incorrecto';
    const VENCIDO    = 'vencido';   // no se pidió, venció o se agotaron los intentos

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

    /** @return string CORRECTO (y el código deja de valer), INCORRECTO o VENCIDO */
    public function verificar(Administrador $admin, string $para, string $codigo): string
    {
        $clave = $this->clave($admin, $para);
        $pendiente = Cache::get($clave);
        if (!$pendiente) {
            return self::VENCIDO;
        }

        if (hash_equals($pendiente['huella'], $this->huella(preg_replace('/\D/', '', $codigo)))) {
            Cache::forget($clave);

            return self::CORRECTO;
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

    private function huella(string $codigo): string
    {
        return hash_hmac('sha256', $codigo, (string) config('app.key'));
    }
}
