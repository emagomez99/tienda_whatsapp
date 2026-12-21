{{--
    El panel de la plataforma (todas las tiendas). Mismo sistema de diseño que el panel
    de cada tienda (public/css/admin.css: menú lateral que se achica, barra, modo
    oscuro, cartelitos, confirmación), con la identidad de la plataforma: su logo y su
    verde como marca de la opción activa. Estructura de consola, como la de sorteos-app.

    Secciones: title, content. Para la ruta de arriba: migas (opcional).

    Con varias instancias (PLATAFORMA_CONSOLAS), la barra lleva el selector para saltar
    a la consola de la otra (Producción | Pruebas); fuera de producción, en ámbar.
--}}
@php
    $admin = auth('plataforma')->user();
    $consolas = App\Support\ConsolasDeLaPlataforma::paraElegir(request()->getHost());
    $consolaActual = collect($consolas)->firstWhere('actual', true);
    $enPruebas = $consolaActual && !$consolaActual['produccion'];
    $nombrePlataforma = (string) config('plataforma.nombre');
    $marca = $nombrePlataforma === 'TiendaWA' ? 'Tienda<b>WA</b>' : e($nombrePlataforma);
    $logo = trim(view('central.partials.logo')->render());
    $opciones = [
        ['url' => route('plataforma.panel'), 'texto' => 'Tiendas', 'icono' => 'bi-shop', 'activa' => request()->routeIs('plataforma.panel', 'plataforma.tiendas.edit')],
        ['url' => route('plataforma.tiendas.create'), 'texto' => 'Nueva tienda', 'icono' => 'bi-plus-circle', 'activa' => request()->routeIs('plataforma.tiendas.create')],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $enPruebas ? $consolaActual['nombre'] . ' · ' : '' }}@yield('title', 'Tiendas') · Consola de {{ $nombrePlataforma }}</title>
    @include('central.partials.favicon')
    @include('admin.partials.preferencias-inicio')
    <link href="{{ asset('vendor/fuentes/inter.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}" rel="stylesheet">
    <style>
        /* La identidad de la plataforma: el verde de TiendaWA en la opción activa. */
        :root { --admin-color: #0E7A4B; --admin-texto: #ffffff; --admin-texto-rgb: 255, 255, 255; }
        .plataforma-marca { display: flex; align-items: center; gap: .6rem; text-decoration: none; color: var(--panel-texto); min-width: 0; }
        .plataforma-marca svg { width: 32px; height: 32px; flex-shrink: 0; }
        .plataforma-marca-texto { display: flex; flex-direction: column; line-height: 1.1; min-width: 0; }
        .plataforma-marca-texto strong { font-weight: 750; font-size: 1.05rem; letter-spacing: -.02em; }
        .plataforma-marca-texto strong b { color: #0E7A4B; font-weight: 750; }
        [data-bs-theme="dark"] .plataforma-marca-texto strong b { color: #3ddc97; }
        .plataforma-marca-texto small { color: var(--panel-texto-suave); font-size: .72rem; font-weight: 500; }
        .menu-plegado .plataforma-marca-texto { display: none; }
        .plataforma-usuario { display: flex; align-items: center; gap: .6rem; padding: .25rem .25rem .6rem; min-width: 0; }
        .plataforma-usuario-datos { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
        .plataforma-usuario-datos span { font-weight: 600; font-size: .875rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .plataforma-usuario-datos small { color: var(--panel-texto-suave); font-size: .75rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .menu-plegado .plataforma-usuario { justify-content: center; padding-bottom: .4rem; }
        .menu-plegado .plataforma-usuario-datos, .menu-plegado .plataforma-salir-texto { display: none; }
        .plataforma-migas { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin: 0; padding: 0; list-style: none; font-size: .9rem; min-width: 0; }
        .plataforma-migas li + li::before { content: '›'; color: var(--panel-texto-tenue); margin-right: .35rem; }
        .plataforma-migas a { color: var(--panel-texto-suave); text-decoration: none; }
        .plataforma-migas a:hover { color: var(--panel-texto); }
        .plataforma-migas [aria-current] { color: var(--panel-texto); font-weight: 600; }
        .plataforma-insignia { display: inline-flex; align-items: center; gap: .35rem; font-size: .75rem; font-weight: 600; color: #0E7A4B; background: #e3f6ec; border-radius: 999px; padding: .25rem .65rem; white-space: nowrap; }
        [data-bs-theme="dark"] .plataforma-insignia { color: #75d7a6; background: rgba(25, 135, 84, .2); }
        .plataforma-consolas { display: inline-flex; flex-shrink: 0; border: 1px solid var(--panel-borde); border-radius: 999px; padding: 2px; background: var(--panel-superficie); }
        .plataforma-consola { font-size: .75rem; font-weight: 600; line-height: 1; padding: .35rem .7rem; border-radius: 999px; color: var(--panel-texto-suave); text-decoration: none; white-space: nowrap; }
        a.plataforma-consola:hover { color: var(--panel-texto); background: var(--panel-superficie-suave); }
        .plataforma-consola.actual { color: #fff; background: #0E7A4B; }
        .plataforma-consola.actual.pruebas { color: #fff; background: #B45309; }
        [data-bs-theme="dark"] .plataforma-consola.actual.pruebas { background: #D97706; }
    </style>
    @stack('styles')
</head>
<body class="panel">
    <aside class="panel-menu offcanvas-lg offcanvas-start" tabindex="-1" id="adminDrawer" aria-label="Menú de la consola">
        <div class="panel-menu-marca">
            <a href="{{ route('plataforma.panel') }}" class="plataforma-marca" title="{{ $nombrePlataforma }} — Tiendas">
                {!! $logo !!}
                <span class="plataforma-marca-texto"><strong>{!! $marca !!}</strong><small>Consola de plataforma</small></span>
            </a>
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#adminDrawer" aria-label="Cerrar el menú"></button>
        </div>

        <button type="button" class="panel-menu-plegar d-none d-lg-inline-flex" id="plegar-menu"
                aria-controls="adminDrawer" aria-expanded="true" title="Achicar el menú" aria-label="Achicar el menú">
            <i class="bi bi-chevron-left"></i>
        </button>

        <nav class="panel-menu-opciones" aria-label="Menú principal">
            <div class="panel-menu-grupo">Plataforma</div>
            @foreach($opciones as $opcion)
                <a href="{{ $opcion['url'] }}" title="{{ $opcion['texto'] }}" class="panel-menu-item {{ $opcion['activa'] ? 'active' : '' }}"
                   @if($opcion['activa']) aria-current="page" @endif>
                    <i class="bi {{ $opcion['icono'] }}"></i> {{ $opcion['texto'] }}
                </a>
            @endforeach
            @if(config('plataforma.landing'))
                <div class="panel-menu-grupo">Sitio</div>
                <a href="{{ url('/') }}" target="_blank" rel="noopener" title="Ver la página de inicio" class="panel-menu-item">
                    <i class="bi bi-house"></i> Página de inicio
                </a>
            @endif
        </nav>

        <div class="panel-menu-pie">
            <div class="plataforma-usuario" title="{{ $admin->email }}">
                <span class="panel-avatar">{{ mb_strtoupper(mb_substr($admin->nombre, 0, 1)) }}</span>
                <span class="plataforma-usuario-datos"><span>{{ $admin->nombre }}</span><small>{{ $admin->email }}</small></span>
            </div>
            <form method="POST" action="{{ route('plataforma.salir') }}">
                @csrf
                <button type="submit" class="panel-menu-item" title="Cerrar sesión">
                    <i class="bi bi-box-arrow-right"></i> <span class="plataforma-salir-texto">Cerrar sesión</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="panel-principal">
        <header class="panel-barra">
            <button class="btn btn-link panel-barra-boton d-lg-none" type="button"
                    data-bs-toggle="offcanvas" data-bs-target="#adminDrawer" aria-controls="adminDrawer" aria-label="Abrir el menú">
                <i class="bi bi-list"></i>
            </button>
            <nav aria-label="Ruta" class="flex-grow-1 min-w-0">
                <ol class="plataforma-migas">
                    <li><a href="{{ route('plataforma.panel') }}">Consola</a></li>
                    @yield('migas')
                </ol>
            </nav>
            @if($consolas)
                <nav class="plataforma-consolas" aria-label="Consolas de la plataforma">
                    @foreach($consolas as $consola)
                        @if($consola['actual'])
                            <span class="plataforma-consola actual {{ $consola['produccion'] ? '' : 'pruebas' }}" aria-current="page">{{ $consola['nombre'] }}</span>
                        @else
                            <a class="plataforma-consola" href="{{ $consola['url'] }}" title="Ir a la consola de {{ $consola['nombre'] }}">{{ $consola['nombre'] }}</a>
                        @endif
                    @endforeach
                </nav>
            @else
                <span class="plataforma-insignia d-none d-sm-inline-flex"><i class="bi bi-shield-lock"></i> Plataforma</span>
            @endif
            <button class="btn btn-link panel-barra-boton" type="button" id="cambiar-tema" title="Modo oscuro" aria-label="Modo oscuro" aria-pressed="false">
                <i class="bi bi-moon"></i>
            </button>
        </header>

        <main class="contenido-panel">
            @yield('content')
        </main>
    </div>

    <div id="toast-container" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:1100;">
        @if(session('success'))
            <div class="toast align-items-center text-bg-success border-0" role="alert" data-bs-autohide="true" data-bs-delay="4000">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-check-circle me-1"></i> {{ session('success') }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
                </div>
            </div>
        @endif
        @if(session('error'))
            <div class="toast align-items-center text-bg-danger border-0" role="alert" data-bs-autohide="false">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-x-circle me-1"></i> {{ session('error') }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
                </div>
            </div>
        @endif
    </div>

    <script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('#toast-container .toast').forEach(function (el) { new bootstrap.Toast(el).show(); });
        });

        // Modo oscuro y menú achicado: los mismos de la tienda, recordados en este navegador
        // (admin/partials/preferencias-inicio los aplica al cargar).
        (function () {
            var raiz = document.documentElement;
            function recordar(clave, valor) {
                try { valor === null ? localStorage.removeItem(clave) : localStorage.setItem(clave, valor); } catch (e) {}
            }
            var tema = document.getElementById('cambiar-tema');
            function pintarTema() {
                var oscuro = raiz.getAttribute('data-bs-theme') === 'dark';
                var texto = oscuro ? 'Modo claro' : 'Modo oscuro';
                tema.title = texto;
                tema.setAttribute('aria-label', texto);
                tema.setAttribute('aria-pressed', oscuro ? 'true' : 'false');
                tema.querySelector('.bi').className = 'bi ' + (oscuro ? 'bi-sun' : 'bi-moon');
            }
            tema.addEventListener('click', function () {
                var oscuro = raiz.getAttribute('data-bs-theme') === 'dark';
                if (oscuro) { raiz.removeAttribute('data-bs-theme'); } else { raiz.setAttribute('data-bs-theme', 'dark'); }
                recordar('panel-tema', oscuro ? null : 'oscuro');
                pintarTema();
            });
            pintarTema();

            var plegar = document.getElementById('plegar-menu');
            function pintarMenu() {
                var plegado = raiz.classList.contains('menu-plegado');
                var texto = plegado ? 'Agrandar el menú' : 'Achicar el menú';
                plegar.title = texto;
                plegar.setAttribute('aria-label', texto);
                plegar.setAttribute('aria-expanded', plegado ? 'false' : 'true');
            }
            plegar.addEventListener('click', function () {
                var plegado = raiz.classList.toggle('menu-plegado');
                recordar('panel-menu', plegado ? 'plegado' : null);
                pintarMenu();
            });
            pintarMenu();
        })();
    </script>
    @include('partials.modal-confirmar')
    @stack('scripts')
</body>
</html>
