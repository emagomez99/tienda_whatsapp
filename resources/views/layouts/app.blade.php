<!DOCTYPE html>
@php
    // Barra del menú, botones y fondo (Configuración › Apariencia). Con un fondo
    // oscuro, la tienda usa el tema oscuro de Bootstrap: campos, ventanas y menús
    // desplegables también se pintan oscuros. Ver App\Support\ColoresDeLaTienda.
    $coloresTienda = App\Models\Configuracion::coloresDeLaTienda();
    $menuClaro = $coloresTienda->menu()->esClaro();
@endphp
<html lang="es" @if($coloresTienda->fondoOscuro()) data-bs-theme="dark" @endif>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        // @section('title', $valor) ya escapa el valor, y acá abajo se vuelve a escapar
        // al imprimirlo: "Johnson & Johnson" llegaba como "Johnson &amp;amp; Johnson" a
        // la pestaña y a la vista previa de WhatsApp. Se decodifica una vez y se escapa
        // una sola vez al imprimir.
        $seccion = function ($nombre) use ($__env) {
            return html_entity_decode(trim($__env->yieldContent($nombre)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        };
        $seo = App\Services\SeoService::metaTags([
            'title'       => $seccion('title'),
            'description' => $seccion('meta_description'),
            'image'       => $seccion('meta_image'),
            'type'        => $seccion('meta_type'),
            'canonical'   => $seccion('meta_canonical'),
        ]);
    @endphp
    <title>{{ $seo->title }}</title>
    <meta name="description" content="{{ $seo->description }}">
    @if($seo->tieneKeywords())
        <meta name="keywords" content="{{ $seo->keywords }}">
    @endif
    <meta name="robots" content="{{ $seo->robotsContent() }}">
    <link rel="canonical" href="{{ $seo->url }}">

    <meta property="og:type" content="{{ $seo->type }}">
    <meta property="og:url" content="{{ $seo->url }}">
    <meta property="og:title" content="{{ $seo->title }}">
    <meta property="og:description" content="{{ $seo->description }}">
    <meta property="og:image" content="{{ $seo->image }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo->title }}">
    <meta name="twitter:description" content="{{ $seo->description }}">
    <meta name="twitter:image" content="{{ $seo->image }}">

    @php $googleSiteVerification = App\Models\Configuracion::googleSiteVerification(); @endphp
    @if($googleSiteVerification)
        <meta name="google-site-verification" content="{{ $googleSiteVerification }}">
    @endif

    <script type="application/ld+json">{!! App\Services\SeoService::jsonLd(App\Services\SeoService::organizationSchema()) !!}</script>
    @stack('schema')

    @stack('meta')

    @php $googleAnalyticsId = App\Models\Configuracion::googleAnalyticsId(); @endphp
    @if($googleAnalyticsId)
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $googleAnalyticsId }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', @json($googleAnalyticsId));
        </script>
    @endif

    @php $favicon = App\Models\Configuracion::favicon(); @endphp
    @if($favicon)
        <link rel="icon" href="{{ url('storage/' . $favicon) }}" type="image/x-icon">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    {{-- El aspecto de la tienda: tokens y componentes (ver public/css/tienda.css). El
         ?v= cambia con el archivo, así el navegador no se queda con uno viejo. --}}
    <link href="{{ asset('css/tienda.css') }}?v={{ @filemtime(public_path('css/tienda.css')) }}" rel="stylesheet">
    @php
        $menuEnSidebar = App\Models\Configuracion::menuEnSidebar();
    @endphp
    {{-- Sólo lo que depende de los Ajustes de cada tienda; todo lo demás está en tienda.css. --}}
    <style>
        :root {
            /* Marca (botones, precios), barra del menú y fondo, con sus textos legibles. */
            @foreach($coloresTienda->variables() as $variable => $valor)
            {{ $variable }}: {{ $valor }};
            @endforeach
            --logo-alto: {{ App\Models\Configuracion::logoAlto() }}px;
        }
    </style>
    @stack('styles')
</head>
<body>
    @php
        $cantidadCarrito = array_sum(session()->get('carrito', []));
        $logoTienda = App\Models\Configuracion::logo();
        $mostrarNombre = App\Models\Configuracion::mostrarNombreTienda();
        $nombreTienda = App\Models\Configuracion::nombreTienda();
    @endphp
    <nav class="navbar navbar-expand-lg {{ $menuClaro ? 'navbar-light' : 'navbar-dark' }} navbar-custom sticky-top">
        <div class="container">

            {{-- === BARRA MOBILE: 3 columnas flex, oculta en desktop === --}}
            <div class="d-flex d-lg-none align-items-center w-100">

                {{-- Izquierda: abre drawer --}}
                <div class="barra-movil-lado">
                    <button class="navbar-toggler border-0 p-1" type="button"
                            data-bs-toggle="offcanvas" data-bs-target="#menuDrawer" aria-label="Abrir menú">
                        <span class="navbar-toggler-icon"></span>
                    </button>
                </div>

                {{-- Centro: logo --}}
                <a class="navbar-brand mb-0 d-flex align-items-center" href="{{ route('tienda.index') }}">
                    @if($logoTienda)
                        <img src="{{ url('storage/' . $logoTienda) }}" alt="{{ $nombreTienda }}"
                             class="logo-tienda {{ $mostrarNombre ? 'me-2' : '' }}">
                    @else
                        <i class="bi bi-shop me-2"></i>
                    @endif
                    @if($mostrarNombre || !$logoTienda)
                        {{ $nombreTienda }}
                    @endif
                </a>

                {{-- Derecha: carrito --}}
                <div class="barra-movil-lado barra-movil-lado-derecho">
                    <a href="{{ route('carrito.index') }}"
                       class="icono-barra text-sobre-menu text-decoration-none position-relative p-1 {{ request()->routeIs('carrito.*') ? 'opacity-75' : '' }}">
                        <i class="bi bi-cart3"></i>
                        <span class="cart-badge-mobile badge-carrito badge bg-danger rounded-pill position-absolute top-0 start-100 translate-middle{{ $cantidadCarrito > 0 ? '' : ' d-none' }}">
                            {{ $cantidadCarrito ?: '' }}
                        </span>
                    </a>
                </div>
            </div>

            {{-- === LOGO DESKTOP (oculto en mobile) === --}}
            <a class="navbar-brand d-none d-lg-flex align-items-center" href="{{ route('tienda.index') }}">
                @if($logoTienda)
                    <img src="{{ url('storage/' . $logoTienda) }}" alt="{{ $nombreTienda }}"
                         class="logo-tienda {{ $mostrarNombre ? 'me-2' : '' }}">
                @else
                    <i class="bi bi-shop me-2"></i>
                @endif
                @if($mostrarNombre || !$logoTienda)
                    {{ $nombreTienda }}
                @endif
            </a>

            {{-- === MENÚ COLAPSABLE === --}}
            <div class="collapse navbar-collapse" id="navbarNav">
                @if(!$menuEnSidebar)
                    @include('components.menu-tienda')
                @endif
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item d-none d-lg-block">
                        <a class="nav-link {{ request()->routeIs('carrito.*') ? 'active' : '' }}" href="{{ route('carrito.index') }}">
                            <i class="bi bi-cart3 icono-barra"></i>
                            <span class="cart-badge-desktop badge bg-danger{{ $cantidadCarrito > 0 ? '' : ' d-none' }}">
                                {{ $cantidadCarrito ?: '' }}
                            </span>
                        </a>
                    </li>
                    @auth
                        @if(auth()->user()->isAdmin())
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('admin.dashboard') }}">
                                    <i class="bi bi-gear icono-barra"></i> Admin
                                </a>
                            </li>
                        @endif
                        <li class="nav-item">
                            <form action="{{ route('logout') }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="nav-link btn btn-link">
                                    <i class="bi bi-box-arrow-right icono-barra"></i> Salir
                                </button>
                            </form>
                        </li>
                    @else
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('login') }}" title="Acceder" aria-label="Acceder">
                                <i class="bi bi-person icono-barra"></i>
                            </a>
                        </li>
                    @endauth
                </ul>
            </div>

        </div>
    </nav>
    <script>
        // El número del carrito de la barra. Este navegador recuerda el último: con
        // "atrás" la página vuelve como estaba guardada, con el número de ese momento
        // (agregabas uno y seguía diciendo 1). Va acá, pegado a la barra, para ponerlo
        // antes de que se vea y que no salte de 1 a 2. Abajo (pageshow) se confirma
        // con la tienda.
        var cantidadEnCarrito = {{ (int) $cantidadCarrito }};
        var enElCarrito = {{ request()->routeIs('carrito.*') ? 'true' : 'false' }};

        function recordarNumeroDelCarrito(cantidad) {
            try { localStorage.setItem('carrito-cantidad', String(cantidad)); } catch (e) {}
        }
        function numeroRecordadoDelCarrito() {
            try {
                var guardado = parseInt(localStorage.getItem('carrito-cantidad'), 10);
                return isNaN(guardado) ? null : guardado;
            } catch (e) { return null; }
        }
        function ponerNumeroEnLaBarra(cantidad) {
            cantidadEnCarrito = cantidad;
            document.querySelectorAll('.cart-badge-mobile, .cart-badge-desktop').forEach(function (badge) {
                badge.textContent = cantidad > 0 ? cantidad : '';
                badge.classList.toggle('d-none', cantidad <= 0);
            });
        }
        function volvioConAtras() {
            var navegacion = window.performance && performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
            return !!navegacion && navegacion.type === 'back_forward';
        }

        if (!volvioConAtras()) {
            recordarNumeroDelCarrito(cantidadEnCarrito);   // recién traída de la tienda: es el de ahora
        } else if (!enElCarrito && numeroRecordadoDelCarrito() !== null) {
            ponerNumeroEnLaBarra(numeroRecordadoDelCarrito());   // en el carrito no: se recarga (ver abajo)
        }
    </script>

    {{-- Drawer mobile --}}
    <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="menuDrawer" aria-labelledby="menuDrawerLabel">
        <div class="offcanvas-header">
            <a class="text-sobre-menu text-decoration-none fw-bold fs-5" href="{{ route('tienda.index') }}" id="menuDrawerLabel">
                @if($logoTienda)
                    <img src="{{ url('storage/' . $logoTienda) }}" alt="{{ $nombreTienda }}" class="logo-tienda-drawer">
                    @if($mostrarNombre) <span class="ms-2">{{ $nombreTienda }}</span> @endif
                @else
                    <i class="bi bi-shop me-2"></i>{{ $nombreTienda }}
                @endif
            </a>
            <button type="button" class="btn-close {{ $menuClaro ? '' : 'btn-close-white' }}" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column p-0">
            <nav class="flex-grow-1 overflow-auto">
                @include('components.menu-drawer')
            </nav>
            <div class="p-3 drawer-pie">
                @auth
                    @if(auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="drawer-footer-link">
                            <i class="bi bi-gear me-2"></i> Admin
                        </a>
                    @endif
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="drawer-footer-link btn btn-link p-0 w-100 text-start">
                            <i class="bi bi-box-arrow-right me-2"></i> Salir
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="drawer-footer-link">
                        <i class="bi bi-person me-2"></i> Acceder
                    </a>
                @endauth
            </div>
        </div>
    </div>

    <div id="toast-container" class="toast-container position-fixed bottom-0 end-0 p-3">
        @if(session('success'))
            <div class="toast align-items-center text-bg-success border-0" role="alert" data-bs-autohide="true" data-bs-delay="4000">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-check-circle me-1"></i> {{ session('success') }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        @endif
        @if(session('warning'))
            <div class="toast align-items-center text-bg-warning border-0" role="alert" data-bs-autohide="true" data-bs-delay="5000">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-exclamation-triangle me-1"></i> {{ session('warning') }}</div>
                    <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        @endif
        @if(session('error'))
            <div class="toast align-items-center text-bg-danger border-0" role="alert" data-bs-autohide="true" data-bs-delay="4000">
                <div class="d-flex">
                    <div class="toast-body"><i class="bi bi-x-circle me-1"></i> {{ session('error') }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        @endif
    </div>

    <main class="flex-grow-1">

        @if($menuEnSidebar)
            {{-- El menú al costado sólo en pantallas grandes: más chico se usa el de las
                 tres rayitas, y los productos ocupan todo el ancho. --}}
            <div class="container py-4">
                <div class="tienda-con-lateral">
                    <aside class="sidebar-menu d-none d-lg-block">
                        @include('components.menu-sidebar')
                    </aside>
                    <div class="tienda-con-lateral-contenido">
                        @yield('content-inner')
                        @yield('content')
                    </div>
                </div>
            </div>
        @else
            @yield('content')
        @endif
    </main>

    {{-- Pie: del color de la barra del menú (arman un marco), en cuatro columnas que en
         el celular se apilan. Todo sale de lo cargado en el panel; una columna sin datos
         no aparece. Estilos en .tienda-pie (tienda.css). --}}
    <footer class="tienda-pie">
        <div class="container">
            @php
                $pieDescripcion = App\Models\Configuracion::seoDescripcionDefault();
                $pieWhatsapp    = App\Models\Configuracion::socialWhatsapp();
                $pieLugar       = App\Models\Configuracion::ubicacionActiva()
                    ? implode(', ', array_filter([App\Models\Configuracion::direccion(), App\Models\Configuracion::ciudad(), App\Models\Configuracion::provincia()]))
                    : '';
                // Comprar: las opciones del menú; de las que agrupan (Fragancias), sus hijas.
                $pieEnlaces = collect();
                foreach (App\Services\MenuDeLaTienda::opciones() as $opcion) {
                    foreach ($opcion->esContenedor() ? $opcion->hijos() : [$opcion] as $enlace) {
                        if (!$enlace->esContenedor()) $pieEnlaces->push($enlace);
                    }
                }
                $pieEnlaces = $pieEnlaces->take(8);
                $pieMedios = tenancy()->initialized ? App\Models\MedioDePago::activos()->get() : collect();
            @endphp
            @php
                $footerSocial = [];
                $inst = App\Models\Configuracion::socialInstagram();
                $face = App\Models\Configuracion::socialFacebook();
                $twit = App\Models\Configuracion::socialTwitter();
                $tikt = App\Models\Configuracion::socialTiktok();
                $yout = App\Models\Configuracion::socialYoutube();
                $wapp = App\Models\Configuracion::socialWhatsapp();
                if ($inst) $footerSocial[] = ['url' => $inst, 'icon' => 'bi-instagram',  'color' => '#E1306C', 'label' => 'Instagram'];
                if ($face) $footerSocial[] = ['url' => $face, 'icon' => 'bi-facebook',   'color' => '#1877F2', 'label' => 'Facebook'];
                if ($twit) $footerSocial[] = ['url' => $twit, 'icon' => 'bi-twitter-x',  'color' => '#000',    'label' => 'Twitter/X'];
                if ($tikt) $footerSocial[] = ['url' => $tikt, 'icon' => 'bi-tiktok',     'color' => '#010101', 'label' => 'TikTok'];
                if ($yout) $footerSocial[] = ['url' => $yout, 'icon' => 'bi-youtube',    'color' => '#FF0000', 'label' => 'YouTube'];
                if ($wapp) $footerSocial[] = ['url' => 'https://wa.me/' . preg_replace('/\D/', '', $wapp), 'icon' => 'bi-whatsapp', 'color' => '#25D366', 'label' => 'WhatsApp'];
            @endphp
            <div class="row g-4 g-lg-5">
                {{-- La tienda: logo, de qué se trata y las redes. --}}
                <div class="col-12 col-lg-4">
                    <a href="{{ route('tienda.index') }}" class="pie-marca d-inline-flex align-items-center gap-2 text-decoration-none mb-3">
                        @if($logoTienda)
                            <img src="{{ url('storage/' . $logoTienda) }}" alt="{{ $nombreTienda }}" class="pie-logo">
                        @endif
                        @if($mostrarNombre || !$logoTienda)
                            <span class="fw-semibold">{{ $nombreTienda }}</span>
                        @endif
                    </a>
                    @if($pieDescripcion)
                        <p class="pie-texto mb-3">{{ $pieDescripcion }}</p>
                    @endif
                    @if(count($footerSocial) > 0)
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($footerSocial as $red)
                                <a href="{{ $red['url'] }}" target="_blank" rel="noopener noreferrer"
                                   aria-label="{{ $red['label'] }}" title="{{ $red['label'] }}"
                                   class="pie-red footer-social-icon" style="--red: {{ $red['color'] }};">
                                    <i class="bi {{ $red['icon'] }}"></i>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if($pieEnlaces->isNotEmpty())
                    <div class="col-6 col-lg">
                        <div class="pie-titulo">Comprar</div>
                        <ul class="list-unstyled mb-0">
                            @foreach($pieEnlaces as $enlace)
                                <li><a href="{{ $enlace->url() }}" class="pie-enlace">{{ $enlace->nombre() }}</a></li>
                            @endforeach
                            <li><a href="{{ route('carrito.index') }}" class="pie-enlace">Mi carrito</a></li>
                        </ul>
                    </div>
                @endif

                @if($pieWhatsapp || $pieLugar)
                    <div class="col-6 col-lg">
                        <div class="pie-titulo">Contacto</div>
                        <ul class="list-unstyled mb-0">
                            @if($pieWhatsapp)
                                <li>
                                    <a href="https://wa.me/{{ preg_replace('/\D/', '', $pieWhatsapp) }}" target="_blank" rel="noopener noreferrer" class="pie-enlace">
                                        <i class="bi bi-whatsapp me-1"></i> {{ $pieWhatsapp }}
                                    </a>
                                </li>
                            @endif
                            @if($pieLugar)
                                <li class="pie-texto pt-1"><i class="bi bi-geo-alt me-1"></i> {{ $pieLugar }}</li>
                            @endif
                        </ul>
                    </div>
                @endif

                @if($pieMedios->isNotEmpty())
                    <div class="col-12 col-lg-3">
                        <div class="pie-titulo">Medios de pago</div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @foreach($pieMedios as $medio)
                                @if($medio->listaDeLogos())
                                    @include('partials.medio-pago-icono', ['medio' => $medio, 'alto' => 24])
                                @else
                                    <span class="pie-medio"><i class="bi {{ App\Models\MedioDePago::iconoValido($medio->icono) }}"></i> {{ $medio->nombre }}</span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="pie-abajo d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
                <div>&copy; {{ date('Y') }} {{ $nombreTienda }}. Todos los derechos reservados.</div>
                <a href="https://tredevs.com.ar/" target="_blank" rel="noopener" class="creado-por d-inline-flex align-items-center gap-1 text-decoration-none">
                    Creado por <img src="/img/tredevs.ico" alt="Tredevs">
                </a>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    @include('partials.toast-js')
    @include('partials.numeros-js')
    @include('partials.encargue-js')
    @include('partials.gesto-menu-js', ['menu' => 'menuDrawer'])
    <script>
        // Inicializar toasts de flash al cargar
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('#toast-container .toast').forEach(function (el) {
                new bootstrap.Toast(el).show();
            });
        });

        // showToast(mensaje, tipo) está en partials/toast-js (lo comparte el panel).

        // Actualizar badge del carrito (mobile y desktop)
        // Para llamar la atención al agregar: la foto vuela al carrito de la barra y, al
        // llegar, el carrito se sacude y el número salta (ver .vuelo-al-carrito y
        // .carrito-salta en tienda.css). Con "reducir movimiento" no vuela nada y el
        // carrito parpadea en vez de saltar.
        // cantidadEnCarrito y enElCarrito están arriba, pegados a la barra.
        var volandoAlCarrito = false;
        var sinMovimiento = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        function carritoVisible() {
            return Array.prototype.map.call(document.querySelectorAll('.cart-badge-mobile, .cart-badge-desktop'), function (b) { return b.parentElement; })
                .filter(function (enlace) { return enlace.getBoundingClientRect().width > 0; })[0] || null;
        }

        function animarCarrito(claseIcono, claseNumero) {
            document.querySelectorAll('.cart-badge-mobile, .cart-badge-desktop').forEach(function (badge) {
                [[badge.parentElement.querySelector('.bi-cart3'), claseIcono], [badge, claseNumero]].forEach(function (par) {
                    if (!par[0]) return;
                    par[0].classList.remove('carrito-salta', 'carrito-recuerda', 'badge-salta');
                    void par[0].offsetWidth;   // vuelve a arrancar la animación si ya estaba
                    par[0].classList.add(par[1]);
                });
            });
        }

        function sacudirCarrito() {
            animarCarrito('carrito-salta', 'badge-salta');
        }

        // Con productos en el carrito, cada tanto un bamboleo suave: "acordate que tenés
        // cosas acá". No en el carrito ni en el checkout (ya lo está viendo), ni con la
        // pestaña escondida, ni mientras vuela una foto.
        var recordatorioDelCarrito = null;
        function recordarCarrito() {
            clearInterval(recordatorioDelCarrito);
            if (cantidadEnCarrito <= 0 || enElCarrito) return;
            recordatorioDelCarrito = setInterval(function () {
                if (!document.hidden && !volandoAlCarrito) animarCarrito('carrito-recuerda', 'badge-salta');
            }, 8000);
        }
        recordarCarrito();

        /** La foto del producto (la de su tarjeta, o la que se ve en la ficha) vuela al carrito. */
        window.volarAlCarrito = function (desde) {
            if (sinMovimiento) return;
            var tarjeta = desde && desde.closest('.producto-card');
            var imagenes = tarjeta
                ? [tarjeta.querySelector('img')]
                : document.querySelectorAll('.ficha-galeria .carousel-item.active img, .ficha-galeria img, .ficha-movil-imagen .carousel-item.active img, .ficha-movil-imagen img');
            var imagen = Array.prototype.filter.call(imagenes, function (img) { return img && img.getBoundingClientRect().width > 0; })[0];
            var destino = carritoVisible();
            if (!imagen || !destino) return;

            var desdeCaja = imagen.getBoundingClientRect();
            var hastaCaja = destino.getBoundingClientRect();
            var vuelo = imagen.cloneNode();
            vuelo.removeAttribute('id');
            vuelo.removeAttribute('onerror');
            vuelo.className = 'vuelo-al-carrito';
            vuelo.style.left = desdeCaja.left + 'px';
            vuelo.style.top = desdeCaja.top + 'px';
            vuelo.style.width = desdeCaja.width + 'px';
            vuelo.style.height = desdeCaja.height + 'px';
            document.body.appendChild(vuelo);
            volandoAlCarrito = true;

            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    var dx = (hastaCaja.left + hastaCaja.width / 2) - (desdeCaja.left + desdeCaja.width / 2);
                    var dy = (hastaCaja.top + hastaCaja.height / 2) - (desdeCaja.top + desdeCaja.height / 2);
                    vuelo.style.transform = 'translate(' + dx + 'px, ' + dy + 'px) scale(.1)';
                    vuelo.style.opacity = '.5';
                });
            });
            setTimeout(function () {
                vuelo.remove();
                volandoAlCarrito = false;
                sacudirCarrito();
            }, 700);
        };

        function pintarNumeroDelCarrito(cantidad) {
            ponerNumeroEnLaBarra(cantidad);
            recordarNumeroDelCarrito(cantidad);
            recordarCarrito();   // empieza con el primer producto, se corta si queda vacío
        }

        function updateCartBadge(cantidad) {
            // Sumó algo: el carrito se sacude (si hay una foto volando, lo hace al llegar).
            // Con "reducir movimiento" también: tienda.css lo cambia por un parpadeo quieto.
            if (cantidad > cantidadEnCarrito && !volandoAlCarrito) sacudirCarrito();
            pintarNumeroDelCarrito(cantidad);
        }

        // Al volver con "atrás" (o "adelante"), el número de ahora. En el carrito y el
        // checkout, si cambió, se recarga: la lista también era la de antes.
        function corregirNumeroDelCarrito(cantidad) {
            if (cantidad === null || cantidad === cantidadEnCarrito) return;
            if (enElCarrito) { location.reload(); return; }
            pintarNumeroDelCarrito(cantidad);
        }
        window.addEventListener('pageshow', function (evento) {
            if (!evento.persisted && !volvioConAtras()) return;

            // Guardada entera en el navegador: el recordado, ya, antes de que se vea.
            corregirNumeroDelCarrito(numeroRecordadoDelCarrito());
            // Y lo confirma la tienda: pudo cambiar en otro navegador o vencer la sesión.
            fetch(@json(route('carrito.cantidad')), { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (datos) { if (datos) corregirNumeroDelCarrito(datos.cantidad_carrito); })
                .catch(function () {});   // sin conexión: queda el recordado
        });
    </script>
    <script>
        // Manejo de submenús anidados
        document.addEventListener('DOMContentLoaded', function() {
            // Para dispositivos táctiles y clics
            document.querySelectorAll('.dropdown-menu .dropend > .dropdown-toggle').forEach(function(element) {
                element.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();

                    // Cerrar otros submenús del mismo nivel
                    var parent = this.closest('.dropdown-menu');
                    parent.querySelectorAll('.dropend > .dropdown-menu.show').forEach(function(openMenu) {
                        if (openMenu !== this.nextElementSibling) {
                            openMenu.classList.remove('show');
                        }
                    }.bind(this));

                    // Toggle del submenú actual
                    var submenu = this.nextElementSibling;
                    if (submenu) {
                        submenu.classList.toggle('show');
                    }
                });
            });

            // Cerrar submenús cuando se cierra el menú padre
            document.querySelectorAll('.nav-item.dropdown').forEach(function(dropdown) {
                dropdown.addEventListener('hidden.bs.dropdown', function() {
                    this.querySelectorAll('.dropdown-menu.show').forEach(function(submenu) {
                        submenu.classList.remove('show');
                    });
                });
            });
        });
    </script>
    @include('partials.modal-confirmar')
    @stack('scripts')
</body>
</html>
