<?php

use App\Http\Controllers\Central\IngresoController;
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

// El panel de la plataforma (todas las tiendas): solo en los dominios centrales, en
// una dirección que no se adivina (config plataforma.ruta) y con su propio ingreso.
// Sin haber entrado, todo menos /login da 404: no lleva al ingreso (ver Authenticate).
Route::middleware('central')->prefix(config('plataforma.ruta'))->name('plataforma.')->group(function () {
    Route::middleware('guest:plataforma')->group(function () {
        Route::get('/login', [IngresoController::class, 'mostrar'])->name('login');
        Route::post('/login', [IngresoController::class, 'ingresar'])->name('login.enviar');
        // Después de la contraseña, el código que llega al correo.
        Route::get('/login/codigo', [IngresoController::class, 'codigo'])->name('login.codigo');
        Route::post('/login/codigo', [IngresoController::class, 'confirmar'])->name('login.confirmar');
    });

    Route::middleware('auth:plataforma')->group(function () {
        Route::post('/salir', [IngresoController::class, 'salir'])->name('salir');
        Route::get('/', [TenantController::class, 'index'])->name('panel');
        Route::get('/tiendas/crear', [TenantController::class, 'create'])->name('tiendas.create');
        Route::post('/tiendas', [TenantController::class, 'store'])->name('tiendas.store');
        Route::post('/tiendas/{tenant}/datos-iniciales', [TenantController::class, 'datosIniciales'])->name('tiendas.datos-iniciales');
        Route::get('/tiendas/{tenant}/editar', [TenantController::class, 'edit'])->name('tiendas.edit');
        Route::put('/tiendas/{tenant}', [TenantController::class, 'update'])->name('tiendas.update');
        Route::post('/tiendas/{tenant}/estado', [TenantController::class, 'cambiarEstado'])->name('tiendas.estado');
        // Eliminar, en dos pasos: el código llega al correo y se escribe en la consola.
        Route::post('/tiendas/{tenant}/eliminar', [TenantController::class, 'pedirCodigoParaEliminar'])->name('tiendas.eliminar.codigo');
        Route::get('/tiendas/{tenant}/eliminar', [TenantController::class, 'eliminar'])->name('tiendas.eliminar');
        Route::delete('/tiendas/{tenant}', [TenantController::class, 'destroy'])->name('tiendas.destroy');
    });
});
