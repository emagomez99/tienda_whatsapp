<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use App\Support\ValidadorDelPanel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Evita que Sanctum registre sus propias migraciones automáticamente.
        // La migración personal_access_tokens está en database/migrations/tenant/
        // y debe correr solo en cada schema de tenant, no en el central.
        Sanctum::ignoreMigrations();
    }

    public function boot()
    {
        Carbon::setLocale('es');

        // Toda paginación con el diseño de la tienda (Bootstrap y en castellano). Sin
        // esto, un ->links() sin vista usa el de Laravel, hecho para Tailwind: en el
        // panel se veía roto (flechas gigantes, "Previous / Next").
        Paginator::defaultView('vendor.pagination.tienda');

        // @json siempre escapado, tenga o no comas la expresión (ver App\Support\JsonSeguro).
        // Las vistas ya compiladas no cambian solas: al desplegar, `php artisan view:clear`.
        Blade::directive('json', function ($expresion) {
            return "<?php echo \\App\\Support\\JsonSeguro::codificar({$expresion}); ?>";
        });

        // Mensajes de validación con mayúscula inicial (ver App\Support\ValidadorDelPanel).
        Validator::resolver(function ($translator, $data, $rules, $messages, $attributes) {
            return new ValidadorDelPanel($translator, $data, $rules, $messages, $attributes);
        });

        // Fuerza search_path=public en la conexión central de PostgreSQL.
        // Necesario porque stancl/tenancy puede interferir con el search_path
        // al cambiar de schema para cada tenant.
        if (config('database.default') === 'pgsql' && !tenancy()->initialized) {
            DB::statement("SET search_path TO public");
        }
    }
}
