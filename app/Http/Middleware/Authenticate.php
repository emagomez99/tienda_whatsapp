<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        if (! $request->expectsJson()) {
            return route('login');
        }
    }

    /**
     * El panel de la plataforma no se le muestra a quien no entró: "no existe" (404),
     * sin llevarlo al ingreso, para no delatar dónde está. Solo quien sabe la
     * dirección completa (/3devs.tenants/login) llega al formulario.
     */
    protected function unauthenticated($request, array $guards)
    {
        if (in_array('plataforma', $guards, true)) {
            abort(404);
        }

        parent::unauthenticated($request, $guards);
    }
}
