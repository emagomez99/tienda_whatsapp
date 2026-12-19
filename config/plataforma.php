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
