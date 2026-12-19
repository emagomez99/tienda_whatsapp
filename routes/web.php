<?php

use App\Http\Controllers\Central\LandingController;
use App\Http\Controllers\Central\TenantController;
use Illuminate\Support\Facades\Route;

// La landing: la portada de cada dominio central, pública.
//
// "/" es también la portada de cada tienda (routes/tenant.php). Esa se registra
// después y sin dominio, así que pisaría a esta: acá va atada a cada dominio
// central, y en los demás sigue siendo la tienda.
foreach (config('tenancy.central_domains', []) as $dominio) {
    Route::domain($dominio)->group(function () {
        Route::get('/', LandingController::class);
    });

    // www.tiendawa.com.ar → tiendawa.com.ar. El certificado comodín también cubre
    // www, y sin esto se buscaría una tienda con ese dominio (404).
    if (strpos($dominio, '.') !== false && !filter_var($dominio, FILTER_VALIDATE_IP)) {
        Route::domain('www.' . $dominio)->group(function () use ($dominio) {
            Route::get('/{camino?}', function () use ($dominio) {
                return redirect()->away(request()->getScheme() . '://' . $dominio . request()->getRequestUri(), 301);
            })->where('camino', '.*');
        });
    }
}

// El panel de la plataforma: solo desde dominios centrales, con usuario y clave.
Route::middleware('central')->group(function () {
    Route::resource('tenants', TenantController::class)
        ->only(['index', 'create', 'store', 'destroy']);
});
