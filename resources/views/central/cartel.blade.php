{{--
    Las páginas sueltas de la plataforma, con el estilo de la landing
    (public/css/landing.css): el toldo, el logo y un cartel colgado de un clavo.
    Las usan errors/tienda-no-encontrada (SE ALQUILA), errors/tenant-inactivo
    (CERRADO) y errors/plataforma-404 (NO HAY).

    Secciones: titulo, cartel (el texto grande), cartel_chico, contenido.
    Variables: $cartelClase (color del cartel), $inicio (a dónde lleva el logo, o null).
--}}
@php
    $nombre = (string) config('plataforma.nombre');
    $logo = trim(view('central.partials.logo')->render());
    $marca = $nombre === 'TiendaWA' ? 'Tienda<b>WA</b>' : e($nombre);
    $inicio = $inicio ?? null;
@endphp
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · {{ $nombre }}</title>
    <meta name="theme-color" content="#FAF4E6">
    <link rel="icon" href="data:image/svg+xml,{{ rawurlencode($logo) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Caveat:wght@700&family=Figtree:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ @filemtime(public_path('css/landing.css')) }}">
</head>
<body class="tw-perdido">
    <div class="tw-toldo" aria-hidden="true"></div>

    <header class="tw-wrap tw-perdido-cabeza">
        @if($inicio)
            <a href="{{ $inicio }}" class="tw-logo">{!! $logo !!}<span>{!! $marca !!}</span></a>
        @else
            <span class="tw-logo">{!! $logo !!}<span>{!! $marca !!}</span></span>
        @endif
    </header>

    <main class="tw-wrap tw-perdido-centro">
        <div class="tw-colgado" aria-hidden="true">
            <svg width="220" height="62" viewBox="0 0 220 62"><path d="M110 9L34 62M110 9l76 53" fill="none" stroke="#1E1B16" stroke-width="2.5" stroke-linecap="round"/><circle cx="110" cy="8" r="6.5" fill="#1E1B16"/></svg>
            <div class="tw-cartel-abierto {{ $cartelClase ?? '' }}"><b>@yield('cartel')</b><span>@yield('cartel_chico')</span></div>
        </div>

        @yield('contenido')
    </main>
</body>
</html>
