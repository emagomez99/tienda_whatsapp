<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        // Los que se buscan por número: con letras (o un número que no entra en la
        // columna) la base daba error en vez de "no encontrado".
        foreach (['pedido', 'proveedor', 'usuario', 'perfil', 'moneda', 'etiqueta', 'valor', 'categoria', 'menu', 'importacion', 'item'] as $parametro) {
            Route::pattern($parametro, '[0-9]{1,18}');
        }

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            // Rutas centrales (plataforma)
            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));

            // Rutas de la tienda — el middleware inicializa el tenant por dominio.
            // ScopeSessions: una sesión sirve sólo en la tienda donde empezó.
            Route::middleware(['web', \Stancl\Tenancy\Middleware\InitializeTenancyByDomain::class, \App\Http\Middleware\CheckTenantActivo::class, \Stancl\Tenancy\Middleware\ScopeSessions::class])
                ->namespace($this->namespace)
                ->group(base_path('routes/tenant.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });

        // Cada cosa con su cuenta, por tienda y conexión: con "throttle:10,1" suelto
        // compartían una sola, y mirar 10 productos dejaba afuera del ingreso.
        $limites = [
            'producto' => Limit::perMinutes(3, 180),
            'ingreso'  => Limit::perMinute(10),
            'pedido'   => Limit::perMinutes(10, 20),
        ];
        foreach ($limites as $nombre => $limite) {
            RateLimiter::for($nombre, function (Request $request) use ($limite) {
                return (clone $limite)->by(tenant('id') . '|' . $request->ip());
            });
        }
    }
}
