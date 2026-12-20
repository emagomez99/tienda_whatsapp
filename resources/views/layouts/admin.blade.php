<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') - {{ config('app.name', 'Tienda MC') }}</title>
    <meta name="robots" content="noindex, nofollow">
    @php $favicon = App\Models\Configuracion::favicon(); @endphp
    @if($favicon)
        <link rel="icon" href="{{ url('storage/' . $favicon) }}" type="image/x-icon">
    @endif
    @include('admin.partials.preferencias-inicio')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    {{-- El aspecto del panel: tokens y componentes (ver public/css/admin.css). El
         ?v= cambia con el archivo, así el navegador no se queda con uno viejo. --}}
    <link href="{{ asset('css/admin.css') }}?v={{ @filemtime(public_path('css/admin.css')) }}" rel="stylesheet">
    @php
        // El color de la tienda es identidad (la marca de la opción activa y la vista
        // previa del menú de la tienda); las acciones del panel usan su propio color.
        // Ver App\Support\ColorHex.
        $colorAdmin = App\Models\Configuracion::colorPrimario();
        $textoAdmin = $colorAdmin->textoLegible();
    @endphp
    <style>
        :root {
            --admin-color: {{ $colorAdmin->hex() }};
            --admin-texto: {{ $textoAdmin->hex() }};
            --admin-texto-rgb: {{ $textoAdmin->rgb() }};
        }
    </style>
    @stack('styles')
</head>
<body class="panel">
    @php
        $user = auth()->user();
        $logoAdmin = App\Models\Configuracion::logo();
        $logoConFondo = $logoAdmin && App\Models\Configuracion::logoNecesitaFondoClaro();
        $nombreAdmin = App\Models\Configuracion::nombreTienda();
        $gruposMenu = App\Support\MenuDelPanel::para($user);
        $gruposConfiguracion = App\Support\MenuDelPanel::configuracion($user);
        $enConfiguracion = $gruposConfiguracion && App\Support\MenuDelPanel::estaEnConfiguracion();
        $avisos = App\Support\AvisosDelPanel::para($user);
        $totalAvisos = array_sum($avisos);
    @endphp

    {{-- ═══════════════════════════════════════════════
         MENÚ LATERAL: fijo en escritorio, cajón (☰) en celular.
         offcanvas-lg de Bootstrap: el mismo marcado sirve para los dos.
    ═══════════════════════════════════════════════ --}}
    <aside class="panel-menu offcanvas-lg offcanvas-start {{ $enConfiguracion ? 'en-configuracion' : '' }}" tabindex="-1" id="adminDrawer" aria-label="Menú del panel">
        <div class="panel-menu-marca">
            <a href="{{ route('admin.dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none" title="{{ $nombreAdmin }} — Inicio">
                @if($logoAdmin)
                    <img src="{{ url('storage/' . $logoAdmin) }}" alt="{{ $nombreAdmin }}" class="{{ $logoConFondo ? 'logo-con-fondo' : '' }}">
                @else
                    <span class="panel-menu-inicial">{{ mb_strtoupper(mb_substr($nombreAdmin, 0, 1)) }}</span>
                    <span class="panel-menu-nombre">{{ $nombreAdmin }}</span>
                @endif
            </a>
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#adminDrawer" aria-label="Cerrar el menú"></button>
        </div>

        {{-- En escritorio el menú no se abre y cierra: se achica a los íconos y vuelve.
             Botón redondo sobre el borde del menú, con una flecha que apunta hacia
             donde va (‹ achica, › agranda). --}}
        <button type="button" class="panel-menu-plegar d-none d-lg-inline-flex" id="plegar-menu"
                aria-controls="adminDrawer" aria-expanded="true" title="Achicar el menú" aria-label="Achicar el menú">
            <i class="bi bi-chevron-left"></i>
        </button>

        {{-- Dos vistas, como en Tiendanube: el menú de todos los días y el de Configuración,
             que se desliza encima al tocar "Configuración". La que no se ve queda inert
             (ni el tabulador ni un lector de pantalla entran). --}}
        <div class="panel-menu-vistas">
            <nav class="panel-menu-opciones panel-menu-vista-principal" aria-label="Menú principal" @if($enConfiguracion) inert @endif>
                @foreach($gruposMenu as $titulo => $opciones)
                    @if($titulo !== '')
                        <div class="panel-menu-grupo">{{ $titulo }}</div>
                    @endif
                    @foreach($opciones as $opcion)
                        {{-- title: con el menú achicado sólo se ve el ícono. --}}
                        <a href="{{ $opcion['url'] }}" title="{{ $opcion['texto'] }}" class="panel-menu-item {{ $opcion['activa'] ? 'active' : '' }}"
                           @if($opcion['activa']) aria-current="page" @endif>
                            <i class="bi {{ $opcion['icono'] }}"></i> {{ $opcion['texto'] }}
                            @if($opcion['aviso'] !== null && array_key_exists($opcion['aviso'], $avisos))
                                @php $cuantos = $avisos[$opcion['aviso']]; @endphp
                                <span class="panel-aviso panel-menu-aviso" data-aviso="{{ $opcion['aviso'] }}" @if(!$cuantos) hidden @endif>
                                    <span data-aviso-numero>{{ $cuantos > 99 ? '99+' : $cuantos }}</span><span class="visually-hidden"> sin confirmar</span>
                                </span>
                            @endif
                        </a>
                    @endforeach
                @endforeach
            </nav>

            @if($gruposConfiguracion)
                <nav class="panel-menu-opciones panel-menu-vista-configuracion" aria-label="Configuración" @unless($enConfiguracion) inert @endunless>
                    <button type="button" class="panel-menu-item panel-menu-volver" data-menu-vista="principal" title="Volver al menú">
                        <i class="bi bi-arrow-left"></i> Configuración
                    </button>
                    @foreach($gruposConfiguracion as $titulo => $opciones)
                        <div class="panel-menu-grupo">{{ $titulo }}</div>
                        @foreach($opciones as $opcion)
                            <a href="{{ $opcion['url'] }}" title="{{ $opcion['texto'] }}" class="panel-menu-item {{ $opcion['activa'] ? 'active' : '' }}"
                               @if($opcion['ancla']) data-ancla="{{ $opcion['ancla'] }}" @endif
                               @if($opcion['activa']) aria-current="page" @endif>
                                <i class="bi {{ $opcion['icono'] }}"></i> {{ $opcion['texto'] }}
                            </a>
                        @endforeach
                    @endforeach
                </nav>
            @endif
        </div>

        {{-- Configuración y Ayuda siempre a mano. "Ver tienda" y "Cerrar sesión" están arriba a la derecha. --}}
        <div class="panel-menu-pie">
            @if($gruposConfiguracion)
                <button type="button" class="panel-menu-item panel-menu-ir-configuracion" data-menu-vista="configuracion" title="Configuración">
                    <i class="bi bi-gear"></i> Configuración
                </button>
            @endif
            <a href="{{ route('admin.ayuda.index') }}" title="Ayuda" class="panel-menu-item {{ request()->routeIs('admin.ayuda.*') ? 'active' : '' }}"
               @if(request()->routeIs('admin.ayuda.*')) aria-current="page" @endif>
                <i class="bi bi-question-circle"></i> Ayuda
            </a>
        </div>
    </aside>

    <div class="panel-principal">
        {{-- ═══════════════════════════════════════════════
             BARRA SUPERIOR
        ═══════════════════════════════════════════════ --}}
        <header class="panel-barra">
            <button class="btn btn-link panel-barra-boton position-relative d-lg-none" type="button"
                    data-bs-toggle="offcanvas" data-bs-target="#adminDrawer" aria-controls="adminDrawer" aria-label="Abrir el menú">
                <i class="bi bi-list"></i>
                {{-- En el celular el menú está cerrado: el globito va sobre el ☰. --}}
                @if($avisos)
                    <span class="panel-aviso panel-barra-aviso" data-aviso-total @if(!$totalAvisos) hidden @endif>
                        <span data-aviso-numero>{{ $totalAvisos > 99 ? '99+' : $totalAvisos }}</span><span class="visually-hidden"> pedidos sin confirmar</span>
                    </span>
                @endif
            </button>
            <a class="panel-barra-marca d-lg-none" href="{{ route('admin.dashboard') }}">
                @if($logoAdmin)
                    <img src="{{ url('storage/' . $logoAdmin) }}" alt="{{ $nombreAdmin }}" class="{{ $logoConFondo ? 'logo-con-fondo' : '' }}">
                @else
                    {{ $nombreAdmin }}
                @endif
            </a>

            <div class="ms-auto d-flex align-items-center gap-1">
                <a class="btn btn-link panel-barra-boton d-none d-md-inline-flex" href="{{ route('tienda.index') }}" target="_blank">
                    <i class="bi bi-shop"></i><span class="ms-1">Ver tienda</span>
                </a>
                {{-- Sólo cambia el panel, y sólo en este navegador: la tienda no se toca. --}}
                <button class="btn btn-link panel-barra-boton" type="button" id="cambiar-tema"
                        title="Modo oscuro" aria-label="Modo oscuro" aria-pressed="false">
                    <i class="bi bi-moon"></i>
                </button>
                <div class="dropdown">
                    <button class="btn btn-link panel-barra-boton" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="panel-avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                        <span class="d-none d-md-inline ms-1">{{ $user->name }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><span class="dropdown-item-text text-muted small">{{ $user->email }}</span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item d-md-none" href="{{ route('tienda.index') }}" target="_blank">
                                <i class="bi bi-shop me-1"></i> Ver tienda
                            </a>
                        </li>
                        <li>
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="dropdown-item">
                                    <i class="bi bi-box-arrow-right me-1"></i> Cerrar sesión
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        {{-- ═══════════════════════════════════════════════
             CONTENIDO
        ═══════════════════════════════════════════════ --}}
        <main class="contenido-panel">
            @yield('content')
        </main>
    </div>

    {{-- Toasts --}}
    <div id="toast-container" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:1100;">
        @if(session('success'))
            <div class="toast align-items-center text-bg-success border-0" role="alert" data-bs-autohide="true" data-bs-delay="4000">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-check-circle me-1"></i> {{ session('success') }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        @endif
        {{-- Un aviso (ej. "No se devolvió el stock de..."): queda hasta que se cierra, para poder leerlo. --}}
        @if(session('warning'))
            <div class="toast align-items-center text-bg-warning border-0" role="alert" data-bs-autohide="false">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-exclamation-triangle me-1"></i> {{ session('warning') }}</div>
                    <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
                </div>
            </div>
        @endif
        {{-- Un error queda hasta que se cierra: en 4 segundos no se llega a leer. --}}
        @if(session('error'))
            <div class="toast align-items-center text-bg-danger border-0" role="alert" data-bs-autohide="false">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-x-circle me-1"></i> {{ session('error') }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
                </div>
            </div>
        @endif
        {{-- Lo que no pasó la validación: hay pantallas que no lo muestran al lado del
             campo (cambiar una cantidad, renombrar un valor) y parecía que no pasaba nada. --}}
        @if(isset($errors) && $errors->any())
            <div class="toast align-items-center text-bg-danger border-0" role="alert" data-bs-autohide="false">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-x-circle me-1"></i> No se guardó: {{ $errors->first() }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
                </div>
            </div>
        @endif
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    {{-- showToast(): lo usan pantallas del panel (Variantes del producto) y antes sólo existía en la tienda. --}}
    @include('partials.toast-js')
    @include('partials.numeros-js')
    @include('partials.gesto-menu-js', ['menu' => 'adminDrawer'])
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('#toast-container .toast').forEach(function (el) {
                new bootstrap.Toast(el).show();
            });
        });

        // Modo oscuro y menú achicado: se recuerdan en este navegador y se aplican al
        // cargar desde el <head> (admin/partials/preferencias-inicio).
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

            // Menú principal ⇄ Configuración: se cambia en el lugar, sin ir a otra página.
            var menu = document.getElementById('adminDrawer');
            var vistaPrincipal = menu.querySelector('.panel-menu-vista-principal');
            var vistaConfiguracion = menu.querySelector('.panel-menu-vista-configuracion');
            menu.querySelectorAll('[data-menu-vista]').forEach(function (boton) {
                boton.addEventListener('click', function () {
                    var aConfiguracion = boton.getAttribute('data-menu-vista') === 'configuracion';
                    menu.classList.toggle('en-configuracion', aConfiguracion);
                    vistaPrincipal.inert = aConfiguracion;
                    if (vistaConfiguracion) vistaConfiguracion.inert = !aConfiguracion;
                    // El foco sigue al menú que aparece (teclado y lector de pantalla).
                    var primero = aConfiguracion ? vistaConfiguracion.querySelector('.panel-menu-volver') : vistaPrincipal.querySelector('.panel-menu-item');
                    if (primero) primero.focus({ preventScroll: true });
                });
            });

            // En Ajustes, la pestaña abierta marca su opción del menú (el #pestaña no llega al servidor).
            function marcarPestania() {
                var abierta = document.querySelector('#tabs-config .nav-link.active');
                var ancla = abierta ? (abierta.getAttribute('data-bs-target') || '').replace('#', '') : null;
                menu.querySelectorAll('[data-ancla]').forEach(function (opcion) {
                    var es = ancla !== null && opcion.getAttribute('data-ancla') === ancla;
                    opcion.classList.toggle('active', es);
                    if (es) { opcion.setAttribute('aria-current', 'page'); } else { opcion.removeAttribute('aria-current'); }
                });
            }
            document.addEventListener('DOMContentLoaded', marcarPestania);
            document.addEventListener('shown.bs.tab', marcarPestania);
            // Otra pestaña estando ya en Ajustes no recarga la página: en el celular, cerrar el cajón.
            menu.querySelectorAll('[data-ancla]').forEach(function (opcion) {
                opcion.addEventListener('click', function () {
                    if (opcion.pathname === location.pathname && menu.classList.contains('show') && window.bootstrap) {
                        bootstrap.Offcanvas.getOrCreateInstance(menu).hide();
                    }
                });
            });
        })();
    </script>
    <script>
        // Los botones que recargan la página para algo chico (ocultar/mostrar en una
        // lista) llevan data-mantener-lugar: al volver, la página queda donde estaba
        // y no arriba de todo, con los desplegables que estaban abiertos. Sólo si se
        // vuelve a la misma dirección.
        (function () {
            var CLAVE = 'panel-lugar';
            try {
                var guardado = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
                sessionStorage.removeItem(CLAVE);
                if (guardado && guardado.url === location.pathname + location.search) {
                    (guardado.abiertos || []).forEach(function (id) {
                        var caja = document.getElementById(id);
                        if (!caja || !caja.classList.contains('collapse')) return;
                        caja.classList.add('show');
                        document.querySelectorAll('[data-bs-target="#' + id + '"]').forEach(function (b) {
                            b.classList.remove('collapsed');
                            b.setAttribute('aria-expanded', 'true');
                        });
                    });
                    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
                    window.scrollTo(0, guardado.y);
                }
            } catch (e) {}

            document.addEventListener('submit', function (e) {
                if (!e.target.closest('[data-mantener-lugar]') || e.defaultPrevented) return;
                try {
                    sessionStorage.setItem(CLAVE, JSON.stringify({
                        url: location.pathname + location.search,
                        y: window.scrollY,
                        abiertos: Array.prototype.map.call(document.querySelectorAll('.collapse.show[id]'), function (c) { return c.id; })
                    }));
                } catch (err) {}
            });
        })();
    </script>
    @if($avisos)
    <script>
        // Los globitos del menú (ver App\Support\AvisosDelPanel): se preguntan cada
        // minuto, así un pedido nuevo se ve sin recargar. También van en el título de
        // la pestaña, que se ve aunque el panel quede atrás de otra.
        (function () {
            var url = @json(route('admin.avisos'));
            var titulo = document.title;
            var antes = @json((object) $avisos);

            function ponerNumero(globito, n) {
                globito.hidden = n === 0;
                globito.querySelector('[data-aviso-numero]').textContent = n > 99 ? '99+' : String(n);
            }
            function pintar(avisos) {
                var total = 0;
                Object.keys(avisos).forEach(function (clave) {
                    var n = parseInt(avisos[clave], 10) || 0;
                    total += n;
                    document.querySelectorAll('[data-aviso="' + clave + '"]').forEach(function (g) { ponerNumero(g, n); });
                });
                document.querySelectorAll('[data-aviso-total]').forEach(function (g) { ponerNumero(g, total); });
                document.title = (total ? '(' + total + ') ' : '') + titulo;
            }

            var reloj = setInterval(function () {
                fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                    .then(function (avisos) {
                        if ((avisos.pedidos || 0) > (antes.pedidos || 0) && typeof showToast === 'function') {
                            showToast((avisos.pedidos - (antes.pedidos || 0)) === 1 ? 'Llegó un pedido nuevo.' : 'Llegaron pedidos nuevos.', 'info');
                        }
                        antes = avisos;
                        pintar(avisos);
                    })
                    // Sesión vencida o sin conexión: deja de preguntar (al volver a entrar arranca de nuevo).
                    .catch(function () { clearInterval(reloj); });
            }, 60000);
            pintar(antes);
        })();
    </script>
    @endif
    @include('partials.modal-confirmar')
    @stack('scripts')

    {{-- Va DESPUÉS del stack para que los popovers que agreguen las vistas también
         queden inicializados. getOrCreateInstance evita duplicar la instancia si
         alguna vista ya lo hizo por su cuenta. --}}
    <script>
        (function () {
            if (typeof bootstrap === 'undefined' || !bootstrap.Popover) return;

            document.querySelectorAll('[data-bs-toggle="popover"]').forEach(function (el) {
                bootstrap.Popover.getOrCreateInstance(el);
            });
        })();
    </script>
</body>
</html>
