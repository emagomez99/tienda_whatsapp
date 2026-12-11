<?php

/*
|--------------------------------------------------------------------------
| Create The Application
|--------------------------------------------------------------------------
|
| The first thing we will do is create a new Laravel application instance
| which serves as the "glue" for all the components of Laravel, and is
| the IoC container for the system binding all of the various parts.
|
*/

$app = new Illuminate\Foundation\Application(
    $_ENV['APP_BASE_PATH'] ?? dirname(__DIR__)
);

/*
| El .env se lee sólo a $_SERVER/$_ENV de cada pedido, sin putenv(). Con PHP como
| módulo de Apache en Windows (Laragon, mod_php thread-safe) todos los sitios
| comparten el entorno del proceso: putenv() de otra app Laravel que atendía un
| pedido al mismo tiempo hacía que la tienda leyera su DB_DATABASE ("no existe la
| relación domains") o se quedara sin variables ("Database connection [central]
| not configured"). En Linux con PHP-FPM no pasa, pero así queda aislada igual.
| El código usa env()/config(), nunca getenv(): no cambia nada más.
*/
Illuminate\Support\Env::disablePutenv();

/*
|--------------------------------------------------------------------------
| Bind Important Interfaces
|--------------------------------------------------------------------------
|
| Next, we need to bind some important interfaces into the container so
| we will be able to resolve them when needed. The kernels serve the
| incoming requests to this application from both the web and CLI.
|
*/

$app->singleton(
    Illuminate\Contracts\Http\Kernel::class,
    App\Http\Kernel::class
);

$app->singleton(
    Illuminate\Contracts\Console\Kernel::class,
    App\Console\Kernel::class
);

$app->singleton(
    Illuminate\Contracts\Debug\ExceptionHandler::class,
    App\Exceptions\Handler::class
);

/*
|--------------------------------------------------------------------------
| Return The Application
|--------------------------------------------------------------------------
|
| This script returns the application instance. The instance is given to
| the calling script so we can separate the building of the instances
| from the actual running of the application and sending responses.
|
*/

return $app;
