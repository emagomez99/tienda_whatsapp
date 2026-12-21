<?php

/*
 * La plataforma (routes/web.php), en los dominios centrales:
 *  - la landing que presenta el producto (la portada, pública);
 *  - el panel para crear y borrar tiendas, con su propio ingreso
 *    (App\Models\Administrador, `php artisan plataforma:admin`).
 */
return [
    // Dónde está el panel (tiendawa.com.ar/3devs.tenants): una dirección que no se
    // adivina. La vieja (/tenants) no redirige acá, para no delatarla.
    'ruta' => trim(env('PLATAFORMA_RUTA', '3devs.tenants'), '/'),

    // Para entrar, además de la contraseña, un código que llega al correo. Se apaga
    // (false) solo si el correo del servidor deja de andar: sin él no se podría entrar.
    'codigo_al_ingresar' => (bool) env('PLATAFORMA_CODIGO_AL_INGRESAR', true),

    // Si la portada muestra la landing. En una instancia de pruebas va en false: la
    // portada da "NO HAY", como cualquier página que no existe, y no compite en Google
    // con la de verdad. La consola sigue andando igual.
    'landing' => (bool) env('PLATAFORMA_LANDING', true),

    // Las consolas de cada instancia, para saltar de una a otra (ver
    // App\Support\ConsolasDeLaPlataforma). Igual en el .env de todas; la primera es
    // producción. Vacío: sin selector.
    'consolas' => env('PLATAFORMA_CONSOLAS', ''),

    // Cómo se presenta en la landing.
    'nombre' => env('PLATAFORMA_NOMBRE', 'TiendaWA'),

    // Contacto de la landing ("Quiero mi tienda"). El WhatsApp con código de país y
    // sin el 15; por defecto, el de Tredevs. Sin WhatsApp ni correo, no hay botones.
    'whatsapp' => env('PLATAFORMA_WHATSAPP', '542915387194'),
    'email'    => env('PLATAFORMA_EMAIL', ''),

    // Quién la hizo: la firma del pie ("Creado por Tredevs", como en sorteos.tredevs.com.ar).
    'creador' => [
        'nombre'   => 'Tredevs',
        'web'      => 'https://tredevs.com.ar/',
        'whatsapp' => '542915387194',
    ],
];
