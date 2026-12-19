<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * El panel de la plataforma solo existe en los dominios centrales (tiendawa.com.ar).
 * Desde el dominio de una tienda: 404, como si no existiera. Quién entra lo decide
 * el guard "plataforma" (ver Central\IngresoController).
 */
class SoloDominioCentral
{
    public function handle(Request $request, Closure $next)
    {
        if (!in_array($request->getHost(), config('tenancy.central_domains', []), true)) {
            abort(404);
        }

        return $next($request);
    }
}
