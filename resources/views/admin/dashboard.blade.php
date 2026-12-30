@extends('layouts.admin')

@section('title', 'Inicio')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h3 class="mb-0"><i class="bi bi-house"></i> Inicio</h3>
        <small class="text-muted">{{ now()->translatedFormat('l j \d\e F') }}</small>
    </div>

    {{-- Mes de las ventas: cambia Confirmados, Total y la lista de pedidos (Por cobrar no: es de todos los meses). --}}
    <form method="GET" action="{{ route('admin.dashboard') }}" class="d-flex align-items-center gap-1" aria-label="Mes de las estadísticas">
        @if($hayMesAnterior)
            <a href="{{ route('admin.dashboard', ['mes' => $mes->anterior()->parametro()]) }}"
               class="btn btn-sm btn-outline-secondary" title="Mes anterior" aria-label="Mes anterior">
                <i class="bi bi-chevron-left"></i>
            </a>
        @else
            <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
        @endif

        <select name="mes" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
            @foreach($meses as $opcion)
                <option value="{{ $opcion->parametro() }}" {{ $opcion->equals($mes) ? 'selected' : '' }}>
                    {{ ucfirst($opcion->nombre()) }}
                </option>
            @endforeach
        </select>

        @if($mes->siguiente())
            <a href="{{ route('admin.dashboard', ['mes' => $mes->siguiente()->parametro()]) }}"
               class="btn btn-sm btn-outline-secondary" title="Mes siguiente" aria-label="Mes siguiente">
                <i class="bi bi-chevron-right"></i>
            </a>
        @else
            <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
        @endif
    </form>
</div>

{{-- Resumen: una sola tarjeta con los números de a dos por tema (productos,
     pedidos, ventas). Cada número es un recuadro que se toca para ver el detalle
     (lo dice la flechita al lado del rótulo) y dice debajo qué es, como una frase
     ("21 / pendientes ›"). Los que piden atención (sin stock, pendientes, por
     cobrar) van sobre amarillo y siempre segundos en su tema, para que el
     amarillo caiga en el mismo lugar en los tres. Los que cambian con el mes
     elegido arriba lo dicen en una línea chica debajo ("🗓 septiembre"), como el
     "de 11 pedidos" de por cobrar; los demás cuentan todo, de cualquier mes. --}}
@php
    $delMes   = $mes->nombreSinElAnioActual();
    $numero   = function ($n) { return number_format($n, 0, ',', '.'); };
    $enPlata  = function ($fila) {
        return ($fila->moneda_simbolo ?? '$') . number_format($fila->total, 0, ',', '.');
    };
    // Las otras monedas, en una línea chica: si no entran, bajan enteras (cada monto
    // es una pieza que no se parte), en vez de esconderse detrás de unos "...".
    $otrasMonedas = function ($filas) use ($enPlata) {
        return $filas->slice(1)->map(function ($fila) use ($enPlata) {
            return '<span class="text-nowrap">' . e($enPlata($fila)) . '</span>';
        })->implode(' · ');
    };
    $sinStock   = $stats['productos_sin_stock'];
    $pendientes = $pedidosStats['pendientes'];
    $vendido    = $pedidosStats['totales_mes'];
    $porCobrar  = $pedidosStats['por_cobrar'];
    $deudores   = $pedidosStats['por_cobrar_pedidos'];
    $confirmadosDelMes = route('admin.pedidos.index', ['estado' => 'confirmado'] + $rangoDelMes);
@endphp
<div class="card resumen mb-4">
    <x-resumen-grupo titulo="Productos" icono="bi-box-seam">
        <x-slot name="nota"><i class="bi bi-check-circle-fill"></i> {{ $numero($stats['productos_disponibles']) }} disponibles</x-slot>
        <a href="{{ route('admin.productos.index') }}" class="resumen-dato">
            <span class="resumen-valor cifras">{{ $numero($stats['productos']) }}</span>
            <span class="resumen-rotulo">en total</span>
        </a>
        <a href="{{ route('admin.productos.index', ['stock' => 'sin']) }}" class="resumen-dato{{ $sinStock > 0 ? ' alerta' : '' }}">
            <span class="resumen-valor cifras {{ $sinStock > 0 ? 'text-warning-emphasis' : 'text-muted' }}">
                {{ $numero($sinStock) }}@if($sinStock > 0) <i class="bi bi-exclamation-triangle-fill"></i>@endif
            </span>
            <span class="resumen-rotulo">sin stock</span>
        </a>
    </x-resumen-grupo>

    <x-resumen-grupo titulo="Pedidos" icono="bi-bag-check">
        <a href="{{ $confirmadosDelMes }}" class="resumen-dato">
            <span class="resumen-valor cifras">{{ $numero($pedidosStats['confirmados']) }}</span>
            <span class="resumen-rotulo">confirmados</span>
            <span class="resumen-nota"><i class="bi bi-calendar3" aria-hidden="true"></i> <span class="visually-hidden">en</span> {{ $delMes }}</span>
        </a>
        <a href="{{ route('admin.pedidos.index', ['estado' => 'pendiente']) }}" class="resumen-dato{{ $pendientes > 0 ? ' alerta' : '' }}">
            <span class="resumen-valor cifras {{ $pendientes > 0 ? 'text-warning-emphasis' : 'text-muted' }}">
                {{ $numero($pendientes) }}@if($pendientes > 0) <i class="bi bi-hourglass-split"></i>@endif
            </span>
            <span class="resumen-rotulo">pendientes</span>
        </a>
    </x-resumen-grupo>

    {{-- Con varias monedas, la de la tienda va grande y las otras en una línea chica
         abajo. Lo vendido lleva a los mismos pedidos que "confirmados": son esos.
         Por cobrar: todos los confirmados sin marcar como pagados, de cualquier mes. --}}
    <x-resumen-grupo titulo="Ventas" icono="bi-cash-stack">
        <a href="{{ $confirmadosDelMes }}" class="resumen-dato">
            <span class="resumen-valor cifras {{ $vendido->isEmpty() ? 'text-muted' : 'text-success' }}">{{ $vendido->isEmpty() ? '$0' : $enPlata($vendido->first()) }}</span>
            @if($vendido->count() > 1)
                <span class="resumen-otras cifras text-success">{!! $otrasMonedas($vendido) !!}</span>
            @endif
            <span class="resumen-rotulo">vendido</span>
            <span class="resumen-nota"><i class="bi bi-calendar3" aria-hidden="true"></i> <span class="visually-hidden">en</span> {{ $delMes }}</span>
        </a>
        <a href="{{ route('admin.pedidos.index', ['vista' => 'por-cobrar', 'desde' => '', 'hasta' => '']) }}"
           class="resumen-dato{{ $deudores > 0 ? ' alerta' : '' }}">
            <span class="resumen-valor cifras {{ $porCobrar->isEmpty() ? 'text-muted' : 'text-warning-emphasis' }}">{{ $porCobrar->isEmpty() ? '$0' : $enPlata($porCobrar->first()) }}</span>
            @if($porCobrar->count() > 1)
                <span class="resumen-otras cifras text-warning-emphasis">{!! $otrasMonedas($porCobrar) !!}</span>
            @endif
            <span class="resumen-rotulo">por cobrar</span>
            @if($deudores > 0)
                <span class="resumen-nota">de {{ $numero($deudores) }} {{ $deudores == 1 ? 'pedido' : 'pedidos' }}</span>
            @endif
        </a>
    </x-resumen-grupo>
</div>

{{-- Contenido principal --}}
<div class="row g-3">
    {{-- Pedidos recientes --}}
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center py-2">
                <span class="fw-semibold">
                    <i class="bi bi-bag-check"></i>
                    {{ $mes->esActual() ? 'Últimos pedidos' : 'Pedidos de ' . $mes->nombre() }}
                </span>
                <a href="{{ route('admin.pedidos.index') }}" class="btn btn-sm btn-outline-secondary py-0">Ver todos</a>
            </div>
            <div class="card-body p-0">
                @if($pedidosRecientes->isEmpty())
                    <p class="text-muted p-3 mb-0 small">{{ $mes->esActual() ? 'No hay pedidos aún.' : 'No hubo pedidos en ' . $mes->nombre() . '.' }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">#</th>
                                    <th>Cliente</th>
                                    <th class="d-none d-md-table-cell">Total</th>
                                    <th>Estado</th>
                                    <th class="d-none d-md-table-cell">Fecha</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($pedidosRecientes as $pedido)
                                <tr>
                                    <td class="ps-3"><span class="small text-muted cifras">#{{ $pedido->id }}</span></td>
                                    <td class="small">{{ $pedido->nombre }} {{ $pedido->apellido }}</td>
                                    <td class="small d-none d-md-table-cell">
                                        @foreach($pedido->totalesVisibles() as $pt)
                                            <div class="lh-sm">{{ $pt->moneda ? $pt->moneda->simbolo : '$' }}{{ number_format($pt->total, 2, ',', '.') }}</div>
                                        @endforeach
                                    </td>
                                    <td>@include('admin.pedidos.partials.estado-badge')</td>
                                    <td class="small text-muted d-none d-md-table-cell">{{ $pedido->created_at->format('d/m H:i') }}</td>
                                    <td>
                                        <a href="{{ route('admin.pedidos.show', $pedido) }}" class="btn btn-sm btn-outline-primary py-0 px-2">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Productos recientes --}}
        <div class="card shadow-sm mt-3">
            <div class="card-header d-flex justify-content-between align-items-center py-2">
                <span class="fw-semibold"><i class="bi bi-clock-history"></i> Productos recientes</span>
                <a href="{{ route('admin.productos.index') }}" class="btn btn-sm btn-outline-secondary py-0">Ver todos</a>
            </div>
            <div class="card-body p-0">
                @if($productosRecientes->isEmpty())
                    <p class="text-muted p-3 mb-0 small">No hay productos registrados.</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Descripción</th>
                                    <th class="d-none d-md-table-cell">Proveedor</th>
                                    <th>Precio</th>
                                    <th class="d-none d-md-table-cell">Stock</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($productosRecientes as $producto)
                                    <tr>
                                        <td class="ps-3">
                                            <a href="{{ route('admin.productos.edit', $producto) }}" class="small">{{ $producto->descripcion }}</a>
                                        </td>
                                        <td class="small text-muted d-none d-md-table-cell">{{ $producto->proveedor->nombre ?? '-' }}</td>
                                        <td class="small">@include('admin.productos.partials.precio-en-lista')</td>
                                        <td class="small d-none d-md-table-cell">{{ $producto->stock }}</td>
                                        <td>
                                            @if($producto->disponible)
                                                <span class="badge bg-success">Disponible</span>
                                            @else
                                                <span class="badge bg-secondary">No disp.</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Panel lateral --}}
    <div class="col-lg-4">
        {{-- Acciones rápidas.

             Cada acción es una fila con ícono, qué hace y adónde lleva, en vez de
             cuatro botones iguales apilados: con botones idénticos había que leer el
             texto de cada uno para distinguirlos. El pedido va primero porque es lo
             que más se hace en el día, y es la única destacada -- si se destacan todas,
             no se destaca ninguna.

             Sólo se muestran las acciones que el usuario puede ejecutar: ofrecer un
             botón que después devuelve "no tenés permiso" es peor que no ofrecerlo. --}}
        @php
            // auth()->user() y no $user: el layout define esa variable en su propio
            // cuerpo, que Blade evalúa DESPUÉS de capturar esta sección.
            $usuario  = auth()->user();
            $acciones = [];

            if ($usuario->puede('pedidos.gestionar')) {
                $acciones[] = [
                    'url'      => route('admin.pedidos.create'),
                    'icono'    => 'bi-bag-plus',
                    'titulo'   => 'Crear pedido',
                    'detalle'  => 'Cargar un nuevo pedido',
                    'destacar' => true,
                ];
            }

            if ($usuario->puede('productos.crear')) {
                $acciones[] = [
                    'url'     => route('admin.productos.create'),
                    'icono'   => 'bi-box-seam',
                    'titulo'  => 'Crear producto',
                    'detalle' => 'Sumar un artículo al catálogo',
                ];
            }

            if ($usuario->puede('proveedores.crear')) {
                $acciones[] = [
                    'url'     => route('admin.proveedores.create'),
                    'icono'   => 'bi-truck',
                    'titulo'  => 'Crear proveedor',
                    'detalle' => 'Dar de alta un nuevo proveedor',
                ];
            }

            if ($usuario->puede('configuraciones.ver')) {
                $acciones[] = [
                    'url'     => route('admin.configuraciones.index'),
                    'icono'   => 'bi-sliders',
                    'titulo'  => 'Ajustes',
                    'detalle' => 'Logo, colores, WhatsApp y más',
                ];
            }
        @endphp

        @if(count($acciones))
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2">
                <span class="fw-semibold"><i class="bi bi-lightning-charge"></i> Acciones rápidas</span>
            </div>
            <div class="card-body p-0">
                @foreach($acciones as $accion)
                    @php $destacar = !empty($accion['destacar']); @endphp
                    <a href="{{ $accion['url'] }}" class="accion-rapida{{ $destacar ? ' destacada' : '' }}">
                        <span class="accion-icono">
                            <i class="bi {{ $accion['icono'] }}"></i>
                        </span>
                        <span class="accion-texto">
                            <span class="accion-titulo">{{ $accion['titulo'] }}</span>
                            <span class="accion-detalle">{{ $accion['detalle'] }}</span>
                        </span>
                        <i class="bi bi-chevron-right accion-flecha"></i>
                    </a>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Resumen pedidos --}}
        <div class="card shadow-sm">
            <div class="card-header py-2">
                <span class="fw-semibold"><i class="bi bi-bar-chart"></i> Pedidos de {{ $mes->nombre() }}</span>
            </div>
            <div class="card-body p-0">
                <a href="{{ route('admin.pedidos.index', ['estado' => 'pendiente'] + $rangoDelMes) }}" class="text-decoration-none">
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                        <span class="small"><i class="bi bi-hourglass-split text-warning me-1"></i> Pendientes</span>
                        <span class="badge bg-warning text-dark">{{ $pedidosStats['pendientes_mes'] }}</span>
                    </div>
                </a>
                <a href="{{ route('admin.pedidos.index', ['estado' => 'confirmado'] + $rangoDelMes) }}" class="text-decoration-none">
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                        <span class="small"><i class="bi bi-check-circle text-success me-1"></i> Confirmados</span>
                        <span class="badge bg-success">{{ $pedidosStats['confirmados'] }}</span>
                    </div>
                </a>
                <a href="{{ route('admin.pedidos.index', ['estado' => 'cancelado'] + $rangoDelMes) }}" class="text-decoration-none">
                    <div class="d-flex justify-content-between align-items-center px-3 py-2">
                        <span class="small"><i class="bi bi-x-circle text-danger me-1"></i> Cancelados</span>
                        <span class="badge bg-danger">{{ $pedidosStats['cancelados'] }}</span>
                    </div>
                </a>
            </div>
        </div>
    </div>
</div>
@endsection
