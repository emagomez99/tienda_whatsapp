@extends('layouts.admin')

@section('title', 'Monedas')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h3 class="mb-0"><i class="bi bi-currency-exchange"></i> Monedas</h3>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <x-ayuda id="ayuda-monedas" titulo="Cómo funcionan las monedas">
            @include('admin.ayudas.monedas')
        </x-ayuda>
        @if(auth()->user()->puede('monedas.crear'))
        <a href="{{ route('admin.monedas.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Crear moneda
        </a>
        @endif
    </div>
</div>

{{-- Sin banner explicativo a propósito: en qué moneda cobra la tienda se configura en
     Ajustes, así que explicarlo acá era enseñar un concepto para una pantalla donde no
     se decide nada de eso. Lo que hace cada marca se aprende donde se marca, y las
     consecuencias de guardar una cotización se avisan cuando pasan (el overlay de
     recálculo y el mensaje posterior), que llega mejor que un cartel permanente.

     Lo único que sobrevive es el estado roto: sin moneda de la tienda no hay contra
     qué cotizar y la pantalla no funciona. --}}
@if(!$base)
    <div class="alert alert-warning d-flex gap-2 py-2 px-3 mb-4">
        <i class="bi bi-exclamation-triangle mt-1"></i>
        <div class="small">
            <span class="fw-semibold d-block mb-1">Falta definir en qué moneda cobrás.</span>
            <span>
                Las cotizaciones se escriben contra ella, así que hasta configurarla no se pueden
                convertir precios.
                <a href="{{ route('admin.configuraciones.index') }}#pane-tienda" class="fw-semibold">Ir a Configuración › Datos de la tienda</a>.
            </span>
        </div>
    </div>
@endif

<x-filtros :url="route('admin.monedas.index')" buscar="Buscar por nombre o código" titulo="Filtrar monedas"
           :campos="[['nombre' => 'activa', 'titulo' => 'Estado', 'todos' => 'Todas', 'opciones' => ['1' => 'Activas', '0' => 'Inactivas']]]" />

<div class="card">
    <div class="card-body">
        @if($monedas->isEmpty())
            @include('admin.partials.vacio', ['icono' => 'bi-currency-exchange', 'filtrado' => 'Ninguna moneda coincide con lo que buscás', 'nada' => 'Todavía no hay monedas', 'url' => route('admin.monedas.index')])
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Moneda</th>
                            <th class="text-end">Cotización</th>
                            <th class="d-none d-md-table-cell">Estado</th>
                            {{-- Venta y compra en columnas propias: apiladas en una sola
                                 celda había que pasar el mouse por cada badge para saber
                                 cuál era cuál, y son dos datos que se comparan entre sí
                                 (un proveedor en dólares con precios en pesos es
                                 justamente lo que el modo margen resuelve). --}}
                            <th class="text-end d-none d-md-table-cell" title="Productos con precio de venta en esta moneda">
                                Prod. venta
                            </th>
                            <th class="text-end d-none d-md-table-cell" title="Productos con precio de compra en esta moneda">
                                Prod. compra
                            </th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($monedas as $moneda)
                            @php $enUso = $moneda->productos_count > 0 || $moneda->productos_de_compra_count > 0; @endphp
                            <tr>
                                <td>
                                    <strong>{{ $moneda->nombre }}</strong>
                                    <span class="text-muted">({{ $moneda->codigo }})</span>
                                    <span class="badge bg-light text-muted fw-normal">{{ $moneda->simbolo }}</span>
                                    @if($moneda->es_base)
                                        <span class="badge bg-primary ms-1" title="Es la moneda en la que trabaja tu tienda">Tu moneda</span>
                                    @endif
                                    @if($moneda->es_default)
                                        <span class="badge text-bg-info ms-1" title="Viene elegida al cargar un producto nuevo">Favorita</span>
                                    @endif
                                    @if(!$moneda->activa)
                                        <span class="badge bg-secondary ms-1 d-md-none">Inactiva</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    {{-- La base no se cotiza: el "1" que se guarda es
                                         la unidad de medida, no un valor cargado. --}}
                                    @if($moneda->es_base)
                                        <span class="text-muted">—</span>
                                        <div class="text-muted small">Es tu moneda</div>
                                    @else
                                        <span class="fw-semibold">{{ rtrim(rtrim(number_format($moneda->cotizacion, 6, ',', '.'), '0'), ',') }}</span>
                                        @if($base)
                                            <div class="text-muted small">1 {{ $moneda->codigo }} = {{ rtrim(rtrim(number_format($moneda->cotizacion, 6, ',', '.'), '0'), ',') }} {{ $base->codigo }}</div>
                                        @endif
                                    @endif
                                </td>
                                <td class="d-none d-md-table-cell">
                                    @if($moneda->activa)
                                        <span class="badge bg-success">Activa</span>
                                    @else
                                        <span class="badge bg-secondary">Inactiva</span>
                                    @endif
                                </td>
                                {{-- El cero se atenúa: en una tabla de conteos lo que se
                                     busca es dónde hay algo, y un cero con el mismo peso
                                     visual que un 30.900 compite por la atención. --}}
                                <td class="text-end cifras d-none d-md-table-cell">
                                    <span class="{{ $moneda->productos_count > 0 ? 'fw-semibold' : 'text-muted opacity-50' }}">
                                        {{ number_format($moneda->productos_count, 0, ',', '.') }}
                                    </span>
                                </td>
                                <td class="text-end cifras d-none d-md-table-cell">
                                    <span class="{{ $moneda->productos_de_compra_count > 0 ? 'fw-semibold' : 'text-muted opacity-50' }}">
                                        {{ number_format($moneda->productos_de_compra_count, 0, ',', '.') }}
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        @if(auth()->user()->puede('monedas.editar'))
                                        <a href="{{ route('admin.monedas.edit', $moneda) }}" class="btn btn-sm btn-outline-primary" title="Editar" aria-label="Editar {{ $moneda->nombre }}">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        @endif
                                        @if($moneda->es_base || $enUso)
                                            <button type="button" class="btn btn-sm btn-outline-danger" disabled
                                                    title="{{ $moneda->es_base ? 'Es la moneda de tu tienda' : 'Está en uso por productos' }}">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        @else
                                            @if(auth()->user()->puede('monedas.eliminar'))
                                            <form action="{{ route('admin.monedas.destroy', $moneda) }}" method="POST"
                                                  data-confirmar="¿Eliminar la moneda {{ $moneda->nombre }}?"
                                                  data-confirmar-boton="Sí, eliminar">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar" aria-label="Eliminar {{ $moneda->nombre }}">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-center">
                {{ $monedas->withQueryString()->links() }}
            </div>
        @endif
    </div>
</div>

{{-- Todas las equivalencias, derivadas de la cotización de cada moneda contra la
     base. Se muestran porque una cotización se lee de a pares ("1 dólar son 1500
     pesos"), aunque por debajo se guarde un solo número por moneda: así se pueden
     contrastar con la realidad sin sacar la cuenta a mano. --}}
@if($todas->count() > 1)
<div class="card mt-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-1">
        <span><i class="bi bi-arrow-left-right"></i> Equivalencias</span>
        <small class="text-muted">Cada fila dice cuánto vale 1 unidad de esa moneda</small>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0 text-end">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">1 unidad de…</th>
                        @foreach($todas as $destino)
                            <th>{{ $destino->codigo }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($todas as $origen)
                        <tr>
                            <th class="text-start fw-normal">
                                {{-- En el celular sólo el código: con el nombre entero la tabla no entraba. --}}
                                <span class="d-none d-sm-inline">{{ $origen->nombre }} <span class="text-muted">({{ $origen->codigo }})</span></span>
                                <span class="d-sm-none">{{ $origen->codigo }}</span>
                                @if($origen->es_base)
                                    <span class="badge bg-primary ms-1 d-none d-sm-inline-block">Tu moneda</span>
                                @endif
                            </th>
                            @foreach($todas as $destino)
                                @php
                                    // Se usa el factor y no convertirA(): convertir
                                    // redondea a centavos porque mueve dinero, y una
                                    // tasa como 0,00067 se mostraría en cero.
                                    $equivale = ($origen->id === $destino->id || (float) $destino->cotizacion <= 0)
                                        ? null
                                        : App\Support\PrecioVenta::factor($origen->cotizacion, $destino->cotizacion);
                                    // Una cotización puede ser 1500 o 0,00067: los
                                    // decimales se ajustan a la magnitud para que el
                                    // número chico no se muestre como cero.
                                    $decimales = $equivale === null ? 0 : ($equivale >= 100 ? 2 : ($equivale >= 1 ? 4 : 6));
                                @endphp
                                <td class="{{ $equivale === null ? 'table-light' : '' }}">
                                    @if($equivale === null)
                                        <span class="text-muted">—</span>
                                    @else
                                        {{ rtrim(rtrim(number_format($equivale, $decimales, ',', '.'), '0'), ',') }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif
@endsection
