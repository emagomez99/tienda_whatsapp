<?php

namespace App\Services;

use App\Mail\CorreoConCodigoParaEliminar;
use App\Models\Administrador;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Eliminar una tienda pide un código que llega al correo del administrador: con la
 * contraseña de la consola sola no alcanza para borrar tiendas.
 *
 * El código vale para esa tienda y ese administrador, vence a los MINUTOS, aguanta
 * INTENTOS y se usa una sola vez. Se guarda su huella, no el código.
 */
final class CodigoParaEliminarTienda
{
    const MINUTOS  = 10;
    const INTENTOS = 5;

    /**
     * Entre un código y el siguiente, aunque el primero haya vencido o se hayan agotado
     * sus intentos: así no se pueden ir probando códigos nuevos.
     */
    const ESPERA_MINUTOS = 60;

    const CORRECTO   = 'correcto';
    const INCORRECTO = 'incorrecto';
    const VENCIDO    = 'vencido';   // no se pidió, venció o se agotaron los intentos

    /**
     * Manda un código nuevo por correo. Devuelve false si todavía no pasó
     * ESPERA_MINUTOS desde el anterior (ver minutosParaPedirOtro). Si el correo falla,
     * lanza la excepción y no queda ningún código.
     */
    public function enviar(Administrador $admin, Tenant $tienda): bool
    {
        if ($this->minutosParaPedirOtro($admin, $tienda) > 0) {
            return false;
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Mail::to($admin->email)->send(new CorreoConCodigoParaEliminar($admin, $tienda, $codigo, self::MINUTOS));

        $vence = now()->addMinutes(self::MINUTOS);
        Cache::put($this->clave($admin, $tienda), [
            'huella'   => $this->huella($codigo),
            'intentos' => 0,
            'vence'    => $vence->getTimestamp(),
        ], $vence);
        Cache::put($this->claveDelEnvio($admin, $tienda), now()->getTimestamp(), now()->addMinutes(self::ESPERA_MINUTOS));

        return true;
    }

    /** Cuántos minutos faltan para poder pedir otro código (0: ya se puede). */
    public function minutosParaPedirOtro(Administrador $admin, Tenant $tienda): int
    {
        $enviado = Cache::get($this->claveDelEnvio($admin, $tienda));
        if (!$enviado) {
            return 0;
        }

        return max(0, (int) ceil(($enviado + self::ESPERA_MINUTOS * 60 - now()->getTimestamp()) / 60));
    }

    /** Si hay un código pedido y todavía vale. */
    public function pendiente(Administrador $admin, Tenant $tienda): bool
    {
        return Cache::has($this->clave($admin, $tienda));
    }

    /** Cuántos intentos le quedan al código pendiente. */
    public function intentosQueQuedan(Administrador $admin, Tenant $tienda): int
    {
        $pendiente = Cache::get($this->clave($admin, $tienda));

        return $pendiente ? self::INTENTOS - $pendiente['intentos'] : 0;
    }

    /** @return string CORRECTO (y el código deja de valer), INCORRECTO o VENCIDO */
    public function verificar(Administrador $admin, Tenant $tienda, string $codigo): string
    {
        $clave = $this->clave($admin, $tienda);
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

    private function clave(Administrador $admin, Tenant $tienda): string
    {
        return 'plataforma_eliminar_' . $admin->getKey() . '_' . $tienda->getKey();
    }

    /** Cuándo se mandó el último: dura ESPERA_MINUTOS, más que el código. */
    private function claveDelEnvio(Administrador $admin, Tenant $tienda): string
    {
        return $this->clave($admin, $tienda) . '_enviado';
    }

    private function huella(string $codigo): string
    {
        return hash_hmac('sha256', $codigo, (string) config('app.key'));
    }
}
