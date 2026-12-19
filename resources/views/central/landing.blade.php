{{--
    Landing de la plataforma (portada de tiendawa.com.ar).
    Concepto: "del mostrador al celular" — el negocio de barrio que se pasa a internet.
    Papel, toldo a rayas, carteles pintados a mano, el ticket del pedido, el pizarrón
    del almacén y el cartel de ABIERTO. Estilos en public/css/landing.css y
    comportamiento en public/js/landing.js (como camaleon/transportemafloni).

    Las maquetas (celular, ticket, chat, panel) son HTML y CSS: no hay capturas que
    mantener. Todo lo que dice tiene que existir en el producto.

    Variables (Central\LandingController): $nombre, $contacto (WhatsApp o correo, o
    null: sin botones de contacto), $whatsapp, $correo, $email.
--}}
@php
    $tituloPagina = $nombre . ' · Tu tienda online con los pedidos por WhatsApp';
    $descripcion = 'Creá tu tienda online, compartí el link y recibí cada pedido armado en tu WhatsApp: productos, total y cómo paga. Fácil de usar, sin que tus clientes se registren.';
    $version = function ($ruta) { return asset($ruta) . '?v=' . @filemtime(public_path($ruta)); };

    // El logo: un globito de charla con el toldo de la tienda arriba.
    $logo = '<svg width="38" height="38" viewBox="0 0 40 40" aria-hidden="true">'
        . '<path d="M8 12h24a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H17l-7 5v-5H8a5 5 0 0 1-5-5V17a5 5 0 0 1 5-5z" fill="#fff" stroke="#1E1B16" stroke-width="2.4" stroke-linejoin="round"/>'
        . '<path d="M14.5 22.5l4 4 7.5-7.5" fill="none" stroke="#19A463" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>';
    foreach ([3, 11.5, 20, 28.5] as $i => $x) {
        $logo .= '<path d="M' . $x . ' 3h8.5v8a4.25 4.25 0 0 1-8.5 0z" fill="' . ($i % 2 ? '#FAF4E6' : '#0E7A4B') . '" stroke="#1E1B16" stroke-width="2" stroke-linejoin="round"/>';
    }
    $logo .= '</svg>';
    $marca = $nombre === 'TiendaWA' ? 'Tienda<b>WA</b>' : e($nombre);

    $tilde = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 13c2 1 4 3 6 6 3-6 7-11 13-15"/></svg>';
    $tildeChico = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 13l5 5L20 6"/></svg>';
    $globito = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-12.3 7.5L3 21l2-5.6A8.5 8.5 0 1 1 21 11.5z"/></svg>';
@endphp
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $tituloPagina }}</title>
    <meta name="description" content="{{ $descripcion }}">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="{{ $nombre }}">
    <meta property="og:title" content="{{ $tituloPagina }}">
    <meta property="og:description" content="{{ $descripcion }}">
    <meta property="og:url" content="{{ url('/') }}">
    <meta name="theme-color" content="#FAF4E6">
    <link rel="icon" href="data:image/svg+xml,{{ rawurlencode($logo) }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700;12..96,800&family=Caveat:wght@500;700&family=Courier+Prime:wght@400;700&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ $version('css/landing.css') }}">

    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => $nombre,
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'description' => $descripcion,
        'url' => url('/'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
</head>
<body>
    <a href="#contenido" class="tw-skip">Saltar al contenido</a>
    <div id="tw-progreso" aria-hidden="true"></div>

    {{-- El toldo de la vidriera. --}}
    <div class="tw-toldo" aria-hidden="true"></div>

    <header class="tw-header" id="tw-header">
        <div class="tw-wrap tw-header-inner">
            <a href="{{ url('/') }}" class="tw-logo" aria-label="{{ $nombre }}, inicio">{!! $logo !!}<span>{!! $marca !!}</span></a>
            <nav class="tw-nav" aria-label="Secciones">
                <a href="#como-funciona">Cómo funciona</a>
                <a href="#que-incluye">Qué incluye</a>
                <a href="#facil">Fácil de usar</a>
                <a href="#preguntas">Preguntas</a>
            </nav>
            @if($contacto)
                <a href="{{ $contacto }}" class="tw-btn tw-btn--chico" target="_blank" rel="noopener">Quiero mi tienda</a>
            @endif
            <button type="button" class="tw-burger" id="tw-burger" aria-expanded="false" aria-controls="tw-menu-movil">
                <span></span><span></span><span></span>
                <span class="tw-sr">Menú</span>
            </button>
        </div>
    </header>

    <div class="tw-menu-movil" id="tw-menu-movil">
        <a class="tw-menu-link" href="#como-funciona">Cómo funciona</a>
        <a class="tw-menu-link" href="#que-incluye">Qué incluye</a>
        <a class="tw-menu-link" href="#facil">Fácil de usar</a>
        <a class="tw-menu-link" href="#preguntas">Preguntas</a>
        @if($contacto)
            <a href="{{ $contacto }}" class="tw-btn" target="_blank" rel="noopener">{!! $globito !!} Quiero mi tienda</a>
        @endif
        <p class="tw-menu-nota">tu tienda, abierta las 24 horas ✌</p>
    </div>

    <main id="contenido">

    {{-- ══════════════ HERO ══════════════ --}}
    <section class="tw-hero">
        <div class="tw-wrap tw-hero-grid">
            <div>
                <span class="tw-abierto tw-entra tw-d1"><i aria-hidden="true"></i> Abierto las 24 horas</span>
                <h1 class="tw-h1 tw-entra tw-d2">
                    Tu tienda online, con los pedidos directo a tu
                    <span class="tw-resaltado">WhatsApp<svg viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true"><path d="M6 24C50 18 120 15 194 21"/></svg></span>
                </h1>
                <p class="tw-lead tw-entra tw-d3">
                    Cargás tus productos, compartís el link y cada pedido te llega armado:
                    qué lleva, cuánto sale y cómo paga. Vos seguís atendiendo como siempre.
                </p>
                <div class="tw-hero-acciones tw-entra tw-d4">
                    @if($contacto)
                        <a href="{{ $contacto }}" class="tw-btn" target="_blank" rel="noopener">{!! $globito !!} Quiero mi tienda</a>
                    @endif
                    <a href="#como-funciona" class="tw-link"><span>Ver cómo funciona</span> ↓</a>
                </div>
                <ul class="tw-hero-checks tw-entra tw-d5">
                    <li>{!! $tildeChico !!} Se ve bien en el celu</li>
                    <li>{!! $tildeChico !!} Tus clientes no se registran</li>
                    <li>{!! $tildeChico !!} Sin saber de computación</li>
                </ul>
            </div>

            {{-- La mesa: el celular con la tienda, el ticket que sale y la nota. Decorativa. --}}
            <div class="tw-mesa" aria-hidden="true">
                <div class="tw-celu">
                    <div class="tw-pantalla">
                        <div class="tw-isla"><span></span></div>
                        <div class="tw-tienda-head">
                            <div class="tw-tienda-nombre">
                                <span>Rincón Deportivo</span>
                                <span class="tw-tienda-bolsa">
                                    <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l-1 12H7z"/><path d="M9 8a3 3 0 0 1 6 0"/></svg>
                                    <i>2</i>
                                </span>
                            </div>
                            <div class="tw-tienda-buscar">
                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                                Buscar productos
                            </div>
                        </div>
                        <div class="tw-tienda-chips"><span class="is-on">Todo</span><span>Ropa</span><span>Calzado</span><span>Bolsos</span></div>
                        <div class="tw-tienda-grilla">
                            <div class="tw-prod">
                                <div class="tw-prod-img" style="background:#D6F2DF;color:#0E7A4B;">
                                    <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M20.4 3.5 16 2a4 4 0 0 1-8 0L3.6 3.5a2 2 0 0 0-1.3 2.2l.6 3.5a1 1 0 0 0 1 .8H6v10a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V10h2.2a1 1 0 0 0 1-.8l.6-3.5a2 2 0 0 0-1.4-2.2z"/></svg>
                                </div>
                                <b>Remera dry-fit</b><strong>$ 29.000</strong><em>Talles S a XL</em>
                            </div>
                            <div class="tw-prod">
                                <div class="tw-prod-img" style="background:#FFE1D6;color:#C2410C;">
                                    <span class="tw-prod-oferta">OFERTA</span>
                                    <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M8 10h8M8 18h8M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
                                </div>
                                <b>Mochila training</b><s>$ 64.000</s><strong>$ 57.000</strong>
                            </div>
                            <div class="tw-prod">
                                <div class="tw-prod-img" style="background:#FFF3B0;color:#8A6A00;">
                                    <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="6"/><path d="M12 10v2l1 1M16.1 7.7l-.8-4.1a2 2 0 0 0-2-1.6h-2.7a2 2 0 0 0-2 1.6l-.8 4.1M7.9 16.4l.8 4a2 2 0 0 0 2 1.6h2.7a2 2 0 0 0 2-1.6l.8-4"/></svg>
                                </div>
                                <b>Reloj deportivo</b><strong>$ 98.000</strong><em>Últimos 2</em>
                            </div>
                            <div class="tw-prod">
                                <div class="tw-prod-img" style="background:#F9D3DF;color:#BE185D;">
                                    <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="15" r="4"/><circle cx="18" cy="15" r="4"/><path d="M14 15a2 2 0 0 0-4 0M2.5 13 5 7c.7-1.3 1.4-2 3-2M21.5 13 19 7c-.7-1.3-1.5-2-3-2"/></svg>
                                </div>
                                <b>Lentes de sol</b><strong>$ 41.000</strong><em>Envío a todo el país</em>
                            </div>
                        </div>
                        <div class="tw-enviar">{!! $globito !!} Enviar pedido por WhatsApp</div>
                    </div>
                </div>

                {{-- La cinta va afuera del ticket: el borde en zigzag (máscara) la cortaría. --}}
                <div class="tw-ticket-lugar">
                <span class="tw-cinta"></span>
                <div class="tw-ticket">
                    <div class="tw-ticket-centro"><b>*** NUEVO PEDIDO ***</b><br>#1043 · 19/12 20:14</div>
                    <hr>
                    Sofía Ruiz<br>341 555-0192<br>Av. Pellegrini 1520, Rosario
                    <hr>
                    <div class="tw-ticket-fila"><span>1 Remera (M)</span><span>29.000</span></div>
                    <div class="tw-ticket-fila"><span>1 Mochila</span><span>57.000</span></div>
                    <hr>
                    <div class="tw-ticket-fila tw-ticket-total"><span>TOTAL</span><span>$ 86.000</span></div>
                    <small>Paga con: Transferencia</small>
                </div>
                </div>

                <div class="tw-nota tw-nota--hero">
                    <svg viewBox="0 0 90 60" width="90" height="60"><path d="M24 56C14 36 30 14 66 6"/><path d="M53 2l13 4-7 11"/></svg>
                    ¡así te llega cada pedido!
                </div>
            </div>
        </div>
    </section>

    {{-- ══════════════ CARTELES DE RUBROS ══════════════ --}}
    <section class="tw-carteles" aria-label="Rubros">
        <p class="tw-carteles-titulo tw-mano">sirve para cualquier rubro:</p>
        @php
            $rubros = ['Ropa y calzado', 'Ferretería', 'Farmacia', 'Perfumería', 'Repuestos', 'Almacén', 'Deportes', 'Golosinas', 'Electrónica', 'Cosmética', 'Mascotas', 'Librería', 'Regalería', 'Accesorios'];
            $giros = [-2, 1.5, -1, 2.5, -2.5, 1, 0.5, -1.5];
        @endphp
        <div class="tw-cinta-carteles">
            {{-- Dos veces la lista: la animación corre la mitad y el loop no se nota. --}}
            <div class="tw-cinta-pista">
                @foreach(array_merge($rubros, $rubros) as $i => $rubro)
                    <span class="tw-cartel tw-cartel--{{ ($i % 6) + 1 }}" style="transform:rotate({{ $giros[$i % count($giros)] }}deg)" @if($i >= count($rubros)) aria-hidden="true" @endif>{{ $rubro }}</span>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ══════════════ CÓMO FUNCIONA ══════════════ --}}
    <section class="tw-section" id="como-funciona">
        <div class="tw-wrap">
            <div class="tw-cabeza tw-revela">
                <h2 class="tw-h2">Así de simple</h2>
                <span class="tw-mano">(en serio, son tres pasos)</span>
            </div>

            @php
                $pasos = [
                    ['Cargás tus productos', 'Con foto, precio y stock. De a uno desde el celular, o todos juntos con una planilla de Excel.',
                        '<path d="M10 22L32 13l22 9v24l-22 9-22-9z"/><path d="M10 22l22 9 22-9M32 31v24M21 17.5l22 9V34"/>'],
                    ['Compartís el link', 'En tu Instagram, en tus estados de WhatsApp, donde quieras. Tus clientes ven precios y stock sin tener que preguntarte.',
                        '<rect x="16" y="8" width="24" height="46" rx="5"/><path d="M25 47h6M46 22q6 6 0 14M51 16q11 12 0 26"/>'],
                    ['Te llega el pedido', 'Eligen, completan sus datos y te llega el mensaje listo: productos, total y cómo pagan. Además, queda guardado en tu panel.',
                        '<path d="M9 15q0-6 6-6h34q6 0 6 6v20q0 6-6 6H27L15 51l2-10h-2q-6 0-6-6z"/><path d="M22 25l6 6 12-12"/>'],
                ];
            @endphp
            <div class="tw-pasos" data-escalonado="0.12">
                <svg class="tw-camino" viewBox="0 0 1000 60" preserveAspectRatio="none" aria-hidden="true"><path d="M0 30C120-5 230 60 340 30S560 0 670 30s210 30 330-5"/></svg>
                @foreach($pasos as $i => [$tituloPaso, $textoPaso, $dibujo])
                    <article class="tw-paso tw-revela">
                        <div class="tw-paso-num">
                            <svg viewBox="0 0 82 82" aria-hidden="true"><path d="M41 5C62 4 77 19 76 40S60 77 39 76 5 60 6 39 21 6 45 7"/></svg>
                            {{ $i + 1 }}
                        </div>
                        <svg class="tw-paso-dibujo" viewBox="0 0 64 64" aria-hidden="true">{!! $dibujo !!}</svg>
                        <h3 class="tw-h3">{{ $tituloPaso }}</h3>
                        <p>{{ $textoPaso }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ══════════════ EL PEDIDO ══════════════ --}}
    <section class="tw-section tw-oscura" id="pedidos">
        <div class="tw-wrap tw-dos">
            <div class="tw-revela">
                <h2 class="tw-h2">Se terminó el <span class="tw-tachado">«precio por privado»</span></h2>
                <p class="tw-lead">
                    Tus clientes ven precio y stock en la tienda, arman el pedido y te lo mandan por
                    WhatsApp con todo lo que necesitás para prepararlo.
                </p>
                <ul class="tw-lista">
                    <li>{!! $tilde !!} Los productos, con talle, color y cantidad.</li>
                    <li>{!! $tilde !!} El total, con el precio del medio de pago que eligió.</li>
                    <li>{!! $tilde !!} Nombre, celular y dirección para el envío.</li>
                    <li>{!! $tilde !!} El mensaje lo armás a tu manera: elegís qué datos lleva.</li>
                </ul>
            </div>

            <div class="tw-chat-lugar tw-revela" aria-hidden="true">
              <div class="tw-chat">
                <div class="tw-chat-head">
                    <span class="tw-chat-avatar">SR</span>
                    <span><b>Sofía Ruiz</b><small>en línea</small></span>
                </div>
                <div class="tw-chat-cuerpo">
                    <p class="tw-chat-fecha"><span>Hoy</span></p>
                    <div class="tw-msg">
                        <p><b>🛒 NUEVO PEDIDO #1043</b></p>
                        <p><b>Cliente:</b><br>Nombre: Sofía Ruiz<br>Celular: 341 555-0192</p>
                        <p><b>Dirección:</b><br>Av. Pellegrini 1520, Rosario<br>Santa Fe - CP: 2000</p>
                        <p><b>Productos:</b><br>1 x Remera dry-fit · Talle M<br>1 x Mochila training</p>
                        <p><b>Total: $ 86.000</b><br>Paga con: Transferencia</p>
                        <div class="tw-msg-hora">20:14 <span>✓✓</span></div>
                    </div>
                </div>
              </div>
                <div class="tw-nota tw-nota--chat">
                    <svg viewBox="0 0 90 60" width="80" height="54"><path d="M8 52C20 30 40 18 72 14"/><path d="M61 7l11 7-9 9"/></svg>
                    y queda guardado en tu panel
                </div>
            </div>
        </div>
    </section>

    {{-- ══════════════ PIZARRÓN: TODO INCLUIDO ══════════════ --}}
    <section class="tw-section" id="que-incluye">
        <div class="tw-wrap">
            @php
                $incluye = [
                    ['Categorías y menú', 'Ordenás tus productos en estantes. El menú de la tienda se arma solo.'],
                    ['Filtros', 'Tus clientes filtran por marca, talle, color o lo que vos definas.'],
                    ['Talles y colores', 'Cada variante con su propio stock.'],
                    ['Stock y encargos', 'Con su historial. Si se agota, te lo pueden encargar igual.'],
                    ['Precio según cómo paga', 'Efectivo, transferencia o tarjeta, con su descuento o recargo.'],
                    ['Ofertas', 'Precio anterior tachado, para que se note.'],
                    ['Catálogo con Excel', 'Subís o bajás todo con una planilla: 50 productos o 30.000.'],
                    ['Pesos o dólares', 'Con el costo y la cotización, ves cuánto ganás en cada producto.'],
                    ['Aparecés en Google', 'Cada producto y cada categoría con su propia página.'],
                    ['Tu equipo, con permisos', 'Cada uno entra con su usuario y ve solo lo que le toca.'],
                    ['Ayuda en cada pantalla', 'Explicaciones simples y con ejemplos, para no depender de nadie.'],
                    ['Tu propia dirección', 'tunegocio.tiendawa.com.ar, o el dominio de tu negocio.'],
                ];
            @endphp
            <div class="tw-marco tw-revela">
                <div class="tw-pizarron">
                    <div class="tw-pizarron-titulo">
                        <h2>Todo incluido</h2>
                        <p>lo que trae cada tienda</p>
                    </div>
                    <ul class="tw-menu-items">
                        @foreach($incluye as [$cosa, $detalle])
                            <li>
                                <div class="tw-item-linea"><b>{{ $cosa }}</b><i aria-hidden="true"></i><span>✓</span></div>
                                <p>{{ $detalle }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>

    {{-- ══════════════ FÁCIL DE USAR ══════════════ --}}
    <section class="tw-section" id="facil" style="padding-top:0;">
        <div class="tw-wrap tw-dos">
            <div class="tw-revela">
                <h2 class="tw-h2">Si sabés mandar un audio, sabés manejar tu tienda</h2>
                <p class="tw-lead">
                    El panel está pensado para cualquiera: palabras simples, nada de jerga técnica,
                    y funciona igual desde la compu que desde el celular.
                </p>
                <div class="tw-tres">
                    <div><b>Ayuda a mano</b><span>Cada pantalla te explica qué hacer.</span></div>
                    <div><b>Desde el celu</b><span>Cargá un producto o mirá un pedido desde donde estés.</span></div>
                    <div><b>Tus datos, tuyos</b><span>Bajá tu catálogo a Excel cuando quieras.</span></div>
                </div>
            </div>

            <div class="tw-revela" aria-hidden="true" style="position:relative;">
                <div class="tw-postit">acá caen todos tus pedidos ↓</div>
                <div class="tw-panel">
                    <div class="tw-panel-barra"><i></i><i></i><i></i><span>tunegocio.tiendawa.com.ar/admin</span></div>
                    <div class="tw-panel-cuerpo">
                        <div class="tw-panel-lado"><span class="is-on">Pedidos</span><span>Productos</span><span>Categorías</span><span>Ajustes</span></div>
                        <div class="tw-panel-main">
                            <h4>Pedidos <small>3 nuevos hoy</small></h4>
                            <div class="tw-fila"><b>#1043</b><span>Sofía Ruiz</span><strong>$ 86.000</strong><em class="tw-estado tw-estado--nuevo">Nuevo</em></div>
                            <div class="tw-fila"><b>#1042</b><span>Martín Gómez</span><strong>$ 29.000</strong><em class="tw-estado tw-estado--pagado">Pagado</em></div>
                            <div class="tw-fila"><b>#1041</b><span>Lucía Fernández</span><strong>$ 139.000</strong><em class="tw-estado tw-estado--pagado">Pagado</em></div>
                            <div class="tw-fila"><b>#1040</b><span>Diego Pereyra</span><strong>$ 57.000</strong><em class="tw-estado tw-estado--entregado">Entregado</em></div>
                            <div class="tw-fila"><b>#1039</b><span>Carla Benítez</span><strong>$ 41.000</strong><em class="tw-estado tw-estado--entregado">Entregado</em></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ══════════════ PREGUNTAS, COMO UNA CHARLA ══════════════ --}}
    <section class="tw-section" id="preguntas" style="padding-top:0;">
        <div class="tw-wrap">
            <div class="tw-cabeza tw-cabeza--centro tw-revela">
                <h2 class="tw-h2">Preguntas de mostrador</h2>
                <span class="tw-mano">las que más nos hacen</span>
            </div>
            @php
                $preguntas = [
                    ['¿Mis clientes tienen que registrarse?', 'No. Eligen los productos, completan su nombre, celular y dirección, y te mandan el pedido. Sin usuarios ni contraseñas.'],
                    ['¿Y cómo me pagan?', 'Como ya cobrás hoy: transferencia, efectivo, Mercado Pago o tarjeta. La tienda muestra cuánto sale con cada medio y en el pedido te dice cuál eligió. El cobro lo coordinás vos con tu cliente.'],
                    ['No sé nada de computación…', 'No hace falta. Si sabés mandar un WhatsApp, podés cargar un producto. Y cada pantalla tiene su ayuda con ejemplos.'],
                    ['Tengo muchísimos productos', 'Bajás una planilla de Excel, la completás y la subís: antes de guardar te muestra qué va a cambiar. Hay tiendas con más de 30.000 productos.'],
                    ['¿Y si me quedo sin stock?', 'Vos elegís: que no se muestre, que se vea como agotado o que te lo puedan encargar igual.'],
                    ['¿Puedo usar el dominio de mi negocio?', 'Sí. Podés usar tunegocio.tiendawa.com.ar o el dominio que ya tengas.'],
                ];
            @endphp
            <div class="tw-charla tw-revela">
                <div class="tw-charla-head">
                    {!! $logo !!}
                    <span><b>{{ $nombre }}</b><small>en línea</small></span>
                </div>
                <dl class="tw-charla-cuerpo">
                    @foreach($preguntas as [$pregunta, $respuesta])
                        <dt class="tw-burbuja tw-burbuja--pregunta">{{ $pregunta }}</dt>
                        <dd class="tw-burbuja tw-burbuja--respuesta" data-quien="{{ $nombre }}">{{ $respuesta }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>
    </section>

    {{-- ══════════════ CIERRE: EL CARTEL DE ABIERTO ══════════════ --}}
    <section class="tw-cierre">
        <div class="tw-wrap">
            <div class="tw-colgado" aria-hidden="true">
                <svg width="220" height="62" viewBox="0 0 220 62"><path d="M110 9L34 62M110 9l76 53" fill="none" stroke="#1E1B16" stroke-width="2.5" stroke-linecap="round"/><circle cx="110" cy="8" r="6.5" fill="#1E1B16"/></svg>
                <div class="tw-cartel-abierto"><b>ABIERTO</b><span>las 24 horas, todos los días</span></div>
            </div>
            <h2 class="tw-h2">¿Abrimos la tuya?</h2>
            <p class="tw-lead">Contanos qué vendés y te ayudamos a ponerla en marcha.</p>
            @if($contacto)
                <a href="{{ $contacto }}" class="tw-btn" target="_blank" rel="noopener">{!! $globito !!} Quiero mi tienda</a>
                @if($whatsapp && $correo)
                    <a href="{{ $correo }}" class="tw-cierre-mail">o escribinos a {{ $email }}</a>
                @endif
            @endif
        </div>
    </section>
    </main>

    <footer class="tw-pie">
        <div class="tw-toldo" aria-hidden="true"></div>
        <div class="tw-wrap tw-pie-adentro">
            <a href="{{ url('/') }}" class="tw-logo">{!! $logo !!}<span>{!! $marca !!}</span></a>
            <nav aria-label="Pie">
                <a href="#como-funciona">Cómo funciona</a>
                <a href="#que-incluye">Qué incluye</a>
                <a href="#preguntas">Preguntas</a>
                @if($whatsapp)<a href="{{ $whatsapp }}" target="_blank" rel="noopener">WhatsApp</a>@endif
                @if($correo)<a href="{{ $correo }}">{{ $email }}</a>@endif
            </nav>
            <span class="tw-pie-firma">hecho en Argentina, para el comercio de acá</span>
        </div>
        {{-- La firma, como en sorteos.tredevs.com.ar: quién la hizo y su WhatsApp. --}}
        @if(!empty($creador['nombre']))
            <div class="tw-wrap tw-pie-abajo">
                <a class="tw-pie-credito" href="{{ $creador['web'] }}" target="_blank" rel="noopener">
                    Creado por <img src="{{ asset('img/tredevs.ico') }}" alt="" width="20" height="20"> <strong>{{ $creador['nombre'] }}</strong>
                </a>
                @if($creador['whatsapp_url'])
                    <a class="tw-pie-credito" href="{{ $creador['whatsapp_url'] }}" target="_blank" rel="noopener">
                        {!! $globito !!} WhatsApp de {{ $creador['nombre'] }}
                    </a>
                @endif
                <span>&copy; {{ date('Y') }} {{ $creador['nombre'] }}</span>
            </div>
        @endif
    </footer>

    <script src="{{ $version('js/landing.js') }}" defer></script>
</body>
</html>
