@extends('layouts.admin')

@section('title', 'Pedidos')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h3 class="mb-0"><i class="bi bi-bag-check"></i> Pedidos</h3>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <x-ayuda id="ayuda-pedidos" titulo="Cómo funcionan los pedidos">
            @include('admin.ayudas.pedidos')
        </x-ayuda>
        @if(auth()->user()->puede('pedidos.gestionar'))
            <a href="{{ route('admin.pedidos.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Crear pedido
            </a>
        @endif
    </div>
</div>

{{-- Filtros (el mismo componente de todos los listados): búsqueda arriba, fechas en
     el panel. El estado va aparte, en pestañas con contadores. Sin fechas elegidas
     se ven los últimos 30 días; "Todas" viaja como desde/hasta vacíos. --}}
@php
    $filtrosActivos = request()->filled('buscar') || $rango->estaActivo();
    // Las fechas tal como vinieron: sin elegir, no viaja ninguna (así "últimos 30
    // días" se sigue moviendo con el calendario y no queda clavado en dos fechas).
    $fechasElegidas = (request()->query->has('desde') || request()->query->has('hasta')) ? $rango->parametros() : [];
    // Parámetros que se conservan al cambiar de pestaña de estado.
    $conBusqueda = array_filter(['buscar' => request('buscar'), 'pago' => request('pago')]);
    $hayEstadoElegido = $estadoElegido || $etapa || $verPorCobrar;

    $porDefecto = !request()->query->has('desde') && !request()->query->has('hasta');
    $fichasFechas = [];
    if ($rango->estaActivo()) {
        $formato = function ($texto) { return $texto ? \Carbon\Carbon::parse($texto)->format('d/m/Y') : '…'; };
        $texto = $porDefecto
            ? 'Últimos 30 días'
            : ($rango->desdeTexto() === $rango->hastaTexto() ? 'El ' . $formato($rango->desdeTexto())
                : (!$rango->hastaTexto() ? 'Desde el ' . $formato($rango->desdeTexto())
                : (!$rango->desdeTexto() ? 'Hasta el ' . $formato($rango->hastaTexto())
                : 'Del ' . $formato($rango->desdeTexto()) . ' al ' . $formato($rango->hastaTexto()))));
        $todas = array_merge(request()->except(['page', 'desde', 'hasta']), ['desde' => '', 'hasta' => '']);
        $fichasFechas[] = ['Fechas: ' . $texto, route('admin.pedidos.index') . '?' . http_build_query($todas)];
    }
    // Los últimos 30 días son lo que se ve al entrar, no un filtro que alguien puso:
    // no suman al globito ni ofrecen "quitar los filtros".
    $fichasPuestas = $porDefecto ? [] : $fichasFechas;
    // Desde el tablero llega "todos los confirmados" (en cualquier paso): no es una
    // pestaña, se ve como fichita para poder sacarla.
    $fichasDeEtapa = [];
    if ($etapa) {
        $textosDeEtapa = ['pendiente' => 'Todos los pendientes', 'confirmado' => 'Todos los confirmados', 'cancelado' => 'Todos los cancelados'];
        $fichasDeEtapa[] = [$textosDeEtapa[$etapa], route('admin.pedidos.index', request()->except(['page', 'estado']))];
    }
@endphp
<x-filtros :url="route('admin.pedidos.index')" buscar="Buscar por nombre, email, celular o #123" titulo="Filtrar pedidos"
           :campos="[['nombre' => 'pago', 'titulo' => 'Pago', 'opciones' => ['no' => 'Por cobrar', 'si' => 'Pagados']]]"
           :conservar="['estado', 'vista']" :fichas-extra="array_merge($fichasPuestas, $fichasDeEtapa)" :cantidad-extra="count($fichasPuestas)">
    <div>
        <div class="form-label small fw-semibold mb-1">Fechas</div>
        <div class="btn-group btn-group-sm mb-2" role="group" aria-label="Atajos de fechas">
            <button type="button" class="btn btn-outline-primary {{ $porDefecto ? 'active' : '' }}" id="fechas-30">Últimos 30 días</button>
            <button type="button" class="btn btn-outline-primary {{ !$rango->estaActivo() ? 'active' : '' }}" id="fechas-todas">Todas</button>
        </div>
        {{-- El calendario va fijo adentro del panel. Como ventanita flotante quedaba
             fuera del panel: en el celular se cerraba al tocarlo y no acompañaba al
             deslizar. --}}
        <small class="text-muted d-block mb-1">O elegí vos: tocá el primer día y el último.</small>
        <input type="text" id="fechas" class="d-none" aria-hidden="true" tabindex="-1">
        <div class="small fw-semibold mt-1" id="fechas-elegidas" aria-live="polite"></div>
        <input type="hidden" name="desde" id="desde" value="{{ $rango->desdeTexto() }}" {{ $porDefecto ? 'disabled' : '' }} data-viaja-vacio>
        <input type="hidden" name="hasta" id="hasta" value="{{ $rango->hastaTexto() }}" {{ $porDefecto ? 'disabled' : '' }} data-viaja-vacio>
    </div>
</x-filtros>

@if($porDefecto)
    <p class="small text-muted mb-2">
        <i class="bi bi-calendar3"></i> Estás viendo los pedidos de los últimos 30 días.
        <a href="{{ $fichasFechas[0][1] }}">Ver los de todas las fechas</a>
    </p>
@endif

{{-- Una pestaña por estado (los de Estados de los pedidos, en su orden): cada una
     dice cuántos pedidos hay dentro de la búsqueda y las fechas. --}}
<ul class="nav nav-tabs mb-0 nav-desplazable">
    <li class="nav-item">
        <a class="nav-link {{ !$hayEstadoElegido ? 'active' : '' }}"
           href="{{ route('admin.pedidos.index', array_merge($conBusqueda, $fechasElegidas)) }}">
            Todos <span class="badge rounded-pill bg-secondary bg-opacity-25 text-body ms-1">{{ $porEstado->sum() }}</span>
        </a>
    </li>
    @foreach($estados as $pestana)
        <li class="nav-item">
            <a class="nav-link {{ $estadoElegido && $estadoElegido->id === $pestana->id ? 'active' : '' }}"
               href="{{ route('admin.pedidos.index', array_merge($conBusqueda, $fechasElegidas, ['estado' => $pestana->id])) }}">
                <span class="punto-estado" style="{{ $pestana->estilo() }}"></span>
                {{ $pestana->nombre }} <span class="badge rounded-pill bg-secondary bg-opacity-25 text-body ms-1">{{ $porEstado[$pestana->id] ?? 0 }}</span>
            </a>
        </li>
    @endforeach
    {{-- Lo que hay que cobrar: confirmados sin marcar como pagados (Pedido::porCobrar),
         lo mismo que la tarjeta "Por cobrar" de Inicio. --}}
    <li class="nav-item">
        <a class="nav-link {{ $verPorCobrar ? 'active' : '' }}"
           href="{{ route('admin.pedidos.index', array_merge($conBusqueda, $fechasElegidas, ['vista' => 'por-cobrar'])) }}">
            <i class="bi bi-currency-dollar text-warning-emphasis"></i> Por cobrar
            <span class="badge rounded-pill bg-secondary bg-opacity-25 text-body ms-1">{{ $porCobrar }}</span>
        </a>
    </li>
    @if(auth()->user()->puede('pedidos.estados'))
        <li class="nav-item">
            <a class="nav-link text-muted" href="{{ route('admin.estados-pedido.index') }}" title="Cambiar los estados" aria-label="Cambiar los estados">
                <i class="bi bi-gear"></i>
            </a>
        </li>
    @endif
</ul>

<div class="card border-top-0 rounded-top-0">
    <div class="card-body p-0">
        @if($pedidos->isEmpty())
            {{-- Vacío: que se entienda por qué y cómo salir. Lo más común es que no
                 haya pedidos en los últimos 30 días (lo que se ve al entrar) pero sí antes. --}}
            @php $verTodos = route('admin.pedidos.index', ['desde' => '', 'hasta' => '']); @endphp
            <div class="text-center py-5">
                <i class="bi bi-bag text-muted display-6"></i>
                @if($porDefecto && !request()->filled('buscar') && !request()->filled('pago') && !$hayEstadoElegido)
                    <p class="fw-semibold mt-2 mb-1">No hay pedidos en los últimos 30 días</p>
                    <a href="{{ $verTodos }}" class="btn btn-outline-primary btn-sm mt-2">Ver los pedidos de todas las fechas</a>
                @elseif(!$filtrosActivos && !request()->filled('pago') && !$hayEstadoElegido)
                    <p class="fw-semibold mt-2 mb-1">Todavía no recibiste ningún pedido</p>
                    <p class="text-muted small mb-0">Cuando un cliente compre en tu tienda, su pedido aparece acá.</p>
                @else
                    <p class="fw-semibold mt-2 mb-1">Ningún pedido coincide con lo que buscás</p>
                    <a href="{{ $verTodos }}" class="btn btn-outline-primary btn-sm mt-2">Quitar los filtros y ver todos</a>
                @endif
            </div>
        @else
            @php $conAcciones = auth()->user()->puede('pedidos.gestionar'); @endphp
            {{-- Celular: una tarjeta por pedido, sin scroll lateral. Toda la tarjeta abre el
                 pedido (stretched-link) menos el ⋮, que va encima con su menú: un menú no
                 puede ir dentro de un enlace. --}}
            <div class="list-group list-group-flush d-md-none">
                @foreach($pedidos as $pedido)
                    <div class="list-group-item list-group-item-action py-3 position-relative">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="min-width: 0;">
                                <a href="{{ route('admin.pedidos.show', $pedido) }}" class="stretched-link text-reset text-decoration-none fw-semibold text-truncate d-block">{{ $pedido->nombre }} {{ $pedido->apellido }}</a>
                                <div class="small text-muted">
                                    <span class="cifras">#{{ $pedido->id }}</span> · {{ $pedido->created_at->format('d/m/Y H:i') }}
                                </div>
                            </div>
                            <div class="d-flex align-items-start gap-2 flex-shrink-0">
                                <div class="d-flex flex-column align-items-end gap-1">
                                    @include('admin.pedidos.partials.estado-badge')
                                    @include('admin.pedidos.partials.pago-badge')
                                    @include('admin.pedidos.partials.por-encargar')
                                    @foreach($pedido->totalesVisibles() as $pt)
                                        <div class="small fw-semibold mt-1">{{ $pt->moneda ? $pt->moneda->simbolo : '$' }}{{ number_format($pt->total, 2, ',', '.') }}</div>
                                    @endforeach
                                </div>
                                @if($conAcciones)
                                    <div class="acciones-sobre-enlace">@include('admin.pedidos.partials.acciones')</div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="table-responsive d-none d-md-block">
                {{-- Como en Tiendanube: lo justo en cada columna y el detalle al pasar el
                     mouse (la dirección, qué productos lleva). El número y el nombre abren el pedido. --}}
                @php
                    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
                    $anioActual = now()->year;
                @endphp
                <table class="table table-hover mb-0 tabla-pedidos">
                    <thead class="table-light">
                        <tr>
                            <th>Pedido</th>
                            <th>Fecha</th>
                            <th>Cliente</th>
                            <th class="text-end">Total</th>
                            <th>Productos</th>
                            <th>Pago</th>
                            <th>Estado</th>
                            @if($conAcciones)<th class="text-end"><span class="visually-hidden">Acciones</span></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($pedidos as $pedido)
                        @php
                            $url = route('admin.pedidos.show', $pedido);
                            $fecha = $pedido->created_at;
                            $direccion = trim(implode(', ', array_filter([$pedido->direccion, $pedido->localidad, $pedido->provincia])) . ($pedido->cp ? ' (CP ' . $pedido->cp . ')' : ''));
                            $unidades = (int) $pedido->items->sum('cantidad');
                        @endphp
                        <tr>
                            <td><a href="{{ $url }}" class="fw-semibold text-decoration-none cifras">#{{ $pedido->id }}</a></td>
                            <td class="text-nowrap lh-sm">
                                {{ $fecha->day }} {{ $meses[$fecha->month - 1] }}{{ $fecha->year !== $anioActual ? ' ' . $fecha->year : '' }}
                                <div class="small text-muted">{{ $fecha->format('H:i') }}</div>
                            </td>
                            <td class="lh-sm">
                                <a href="{{ $url }}" class="text-decoration-none">{{ $pedido->nombre }} {{ $pedido->apellido }}</a>
                                @if($direccion !== '')
                                    <i class="bi bi-geo-alt text-muted ms-1" title="{{ $direccion }}" aria-label="Dirección: {{ $direccion }}" role="img"></i>
                                @endif
                                @if($pedido->celular)<div class="small text-muted">{{ $pedido->celular }}</div>@endif
                            </td>
                            <td class="text-end text-nowrap">
                                @foreach($pedido->totalesVisibles() as $pt)
                                    <div class="lh-sm">{{ $pt->moneda ? $pt->moneda->simbolo : '$' }}{{ number_format($pt->total, 2, ',', '.') }}</div>
                                @endforeach
                            </td>
                            <td class="text-nowrap">
                                <span class="text-muted" title="{{ $pedido->items->map(function ($i) { return $i->cantidad . ' × ' . $i->descripcion; })->implode("\n") }}">
                                    {{ $unidades }} unid. <i class="bi bi-info-circle small"></i>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex flex-column align-items-start gap-1">
                                    @include('admin.pedidos.partials.pago-badge')
                                    @if($pedido->medio_pago_nombre)<span class="small text-muted lh-sm">{{ $pedido->medio_pago_nombre }}</span>@endif
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-column align-items-start gap-1">
                                    @include('admin.pedidos.partials.estado-badge')
                                    @include('admin.pedidos.partials.por-encargar')
                                </div>
                            </td>
                            @if($conAcciones)
                                <td class="text-end">@include('admin.pedidos.partials.acciones')</td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($pedidos->hasPages())
                <div class="p-3">
                    {{ $pedidos->links('vendor.pagination.tienda') }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<style>
    /* Todo alineado arriba, como en Tiendanube: con "Pago" en dos líneas (cartelito y
       cómo paga), centrar dejaba su cartelito más arriba que el del estado. */
    .tabla-pedidos > tbody > tr > td { vertical-align: top; padding-top: .75rem; padding-bottom: .75rem; }
    /* El ⋮ de cada pedido: redondo, como en Tiendanube; el menú con un ícono por acción. */
    .boton-acciones { width: 2rem; height: 2rem; padding: 0; border-radius: 50%; border: 1px solid var(--panel-borde, #dee2e6); color: var(--panel-texto); }
    .boton-acciones:hover, .boton-acciones[aria-expanded="true"] { background: var(--panel-superficie-suave); }
    .menu-acciones .dropdown-item { display: flex; align-items: center; gap: .6rem; padding-top: .45rem; padding-bottom: .45rem; }
    .menu-acciones .dropdown-item .bi { width: 1.1rem; text-align: center; font-size: 1.05rem; }
    /* En el celular el ⋮ va encima del enlace que cubre la tarjeta (stretched-link, z-index 1). */
    .acciones-sobre-enlace { position: relative; z-index: 2; }
    /* Con su menú abierto, la tarjeta va por encima de las demás: si no, el ⋮ de la
       tarjeta de abajo (también en z-index 2, y más adelante) quedaba sobre el menú. */
    .list-group-item:has(.dropdown-menu.show) { z-index: 3; }
    /* El color de cada estado, en su pestaña. */
    .punto-estado { display: inline-block; width: .6rem; height: .6rem; border-radius: 50%; margin-right: .2rem; vertical-align: middle; }
    /* El calendario de fechas, fijo dentro del panel de filtros y de su ancho. */
    .offcanvas .flatpickr-calendar.inline { margin: 0 auto; box-shadow: none; border: 1px solid var(--panel-borde, #dee2e6); max-width: 100%; }
    /* Modo oscuro: el calendario venía todo blanco. Se pinta con los colores del panel. */
    [data-bs-theme="dark"] .flatpickr-calendar, [data-bs-theme="dark"] .flatpickr-months .flatpickr-month,
    [data-bs-theme="dark"] .flatpickr-weekdays, [data-bs-theme="dark"] span.flatpickr-weekday,
    [data-bs-theme="dark"] .flatpickr-monthDropdown-months, [data-bs-theme="dark"] .flatpickr-monthDropdown-month { background: var(--panel-superficie); color: var(--panel-texto); fill: var(--panel-texto); }
    [data-bs-theme="dark"] .flatpickr-months .flatpickr-prev-month svg, [data-bs-theme="dark"] .flatpickr-months .flatpickr-next-month svg { fill: var(--panel-texto); }
    [data-bs-theme="dark"] .flatpickr-current-month input.cur-year { color: var(--panel-texto); }
    [data-bs-theme="dark"] .flatpickr-day { color: var(--panel-texto); }
    [data-bs-theme="dark"] .flatpickr-day.prevMonthDay, [data-bs-theme="dark"] .flatpickr-day.nextMonthDay,
    [data-bs-theme="dark"] .flatpickr-day.flatpickr-disabled { color: var(--panel-texto-tenue); }
    [data-bs-theme="dark"] .flatpickr-day:hover, [data-bs-theme="dark"] .flatpickr-day.inRange { background: var(--panel-superficie-pulsada); border-color: var(--panel-superficie-pulsada); box-shadow: -5px 0 0 var(--panel-superficie-pulsada), 5px 0 0 var(--panel-superficie-pulsada); }
    [data-bs-theme="dark"] .flatpickr-day.today { border-color: var(--panel-texto-tenue); }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/es.js"></script>
<script>
// Rango de fechas en el panel de filtros. Se aplica con "Ver resultados".
// "Últimos 30 días" = sin desde/hasta (lo de siempre); "Todas" = desde/hasta vacíos.
(function () {
    var desde = document.getElementById('desde');
    var hasta = document.getElementById('hasta');
    var form  = desde.form;

    function aTexto(fecha) {
        return flatpickr.formatDate(fecha, 'Y-m-d');
    }
    function usar(habilitados) {
        desde.disabled = hasta.disabled = !habilitados;
    }

    var elegidas = document.getElementById('fechas-elegidas');
    function mostrar(fechas) {
        elegidas.textContent = fechas.length === 2
            ? (aTexto(fechas[0]) === aTexto(fechas[1]) ? 'El ' + flatpickr.formatDate(fechas[0], 'd/m/Y')
                : 'Del ' + flatpickr.formatDate(fechas[0], 'd/m/Y') + ' al ' + flatpickr.formatDate(fechas[1], 'd/m/Y'))
            : (fechas.length === 1 ? 'Ahora tocá el último día' : '');
    }

    var calendario = flatpickr('#fechas', {
        mode: 'range',
        inline: true,
        // "1 oct 2026 – 15 oct 2026": meses abreviados en minúscula, como se escriben en castellano.
        locale: Object.assign({}, flatpickr.l10ns.es, {
            rangeSeparator: ' – ',
            months: {
                shorthand: flatpickr.l10ns.es.months.shorthand.map(function (m) { return m.toLowerCase(); }),
                longhand: flatpickr.l10ns.es.months.longhand
            }
        }),
        dateFormat: 'j M Y',
        defaultDate: [desde.value, hasta.value].filter(Boolean).map(function (v) { return flatpickr.parseDate(v, 'Y-m-d'); }),
        onChange: function (fechas) {
            mostrar(fechas);
            if (fechas.length < 2) return;   // falta el último día
            desde.value = aTexto(fechas[0]);
            hasta.value = aTexto(fechas[1]);
            usar(true);
        }
    });
    mostrar(calendario.selectedDates);

    document.getElementById('fechas-30').addEventListener('click', function () {
        calendario.clear();
        usar(false);
        form.requestSubmit ? form.requestSubmit() : form.submit();
    });
    document.getElementById('fechas-todas').addEventListener('click', function () {
        calendario.clear();
        desde.value = '';
        hasta.value = '';
        usar(true);
        form.requestSubmit ? form.requestSubmit() : form.submit();
    });
})();
</script>
@endpush
