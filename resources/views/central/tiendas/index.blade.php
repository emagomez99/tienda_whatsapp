{{--
    Las tiendas de la plataforma (Central\TenantController@index). Los números de cada
    una salen de App\Services\ResumenDeTiendas (dos consultas para todas).
    Variables: $tiendas (con domains), $resumen (por id).
--}}
@extends('layouts.plataforma')

@section('title', 'Tiendas')
@section('migas')
    <li aria-current="page">Tiendas</li>
@endsection

@section('content')
@php
    $activas = $tiendas->where('activo', true)->count();
    $inactivas = $tiendas->count() - $activas;
    $productos = array_sum(array_column($resumen, 'productos'));
    $pedidos = array_sum(array_column($resumen, 'pedidos'));
    $esquema = request()->getScheme();
    $planes = ['free' => 'Gratis', 'basic' => 'Básico', 'pro' => 'Pro'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h3 class="mb-1"><i class="bi bi-shop"></i> Tiendas</h3>
        <p class="text-muted mb-0 cifras">
            {{ $tiendas->count() }} en total · {{ $activas }} {{ $activas === 1 ? 'activa' : 'activas' }}
            @if($inactivas) · <span class="text-danger">{{ $inactivas }} {{ $inactivas === 1 ? 'inactiva' : 'inactivas' }}</span> @endif
        </p>
    </div>
    <a href="{{ route('plataforma.tiendas.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Nueva tienda</a>
</div>

<div class="row g-3 mb-4">
    @foreach([
        ['Tiendas activas', $activas, 'de ' . $tiendas->count(), 'bi-shop'],
        ['Productos', $productos, 'entre todas las tiendas', 'bi-box-seam'],
        ['Pedidos', $pedidos, 'en los últimos ' . App\Services\ResumenDeTiendas::DIAS . ' días', 'bi-bag-check'],
        ['Inactivas', $inactivas, $inactivas ? 'sus clientes ven «cerrado»' : 'ninguna', 'bi-pause-circle'],
    ] as [$rotulo, $valor, $nota, $icono])
        <div class="col-6 col-xl-3">
            <div class="panel-dato"><div class="card"><div class="card-body">
                <div class="text-muted small"><i class="bi {{ $icono }}"></i> {{ $rotulo }}</div>
                <div class="panel-dato-valor cifras">{{ number_format($valor, 0, ',', '.') }}</div>
                <div class="panel-dato-nota text-muted">{{ $nota }}</div>
            </div></div></div>
        </div>
    @endforeach
</div>

<div class="card">
    @if($tiendas->isEmpty())
        <div class="card-body text-center py-5">
            <div class="display-6 text-muted mb-2"><i class="bi bi-shop"></i></div>
            <h5>Todavía no hay tiendas</h5>
            <p class="text-muted">Creá la primera: se arma su base y su dueño ya puede entrar.</p>
            <a href="{{ route('plataforma.tiendas.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Nueva tienda</a>
        </div>
    @else
        <div class="card-body border-bottom py-3">
            <div class="input-group" style="max-width: 360px;">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="search" class="form-control" id="buscar-tienda" placeholder="Buscar por nombre o dominio" aria-label="Buscar tienda">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Tienda</th>
                        <th class="text-end d-none d-md-table-cell">Productos</th>
                        <th class="text-end d-none d-md-table-cell">Pedidos <span class="fw-normal text-muted">({{ App\Services\ResumenDeTiendas::DIAS }} días)</span></th>
                        <th class="d-none d-lg-table-cell">Último pedido</th>
                        <th class="d-none d-lg-table-cell">Plan</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($tiendas as $tienda)
                        @php
                            $numeros = $resumen[$tienda->id] ?? null;
                            $dominio = optional($tienda->domains->first())->domain;
                        @endphp
                        <tr data-buscar="{{ mb_strtolower($tienda->nombre . ' ' . $tienda->id . ' ' . $tienda->domains->pluck('domain')->implode(' ')) }}">
                            <td class="texto-largo">
                                <strong>{{ $tienda->nombre }}</strong>
                                <div class="small text-muted">
                                    @forelse($tienda->domains as $d)
                                        <a href="{{ $esquema }}://{{ $d->domain }}" target="_blank" rel="noopener">{{ $d->domain }}</a>@if(!$loop->last), @endif
                                    @empty
                                        <span class="text-danger">sin dominio</span>
                                    @endforelse
                                    · <code class="small">{{ $tienda->id }}</code>
                                </div>
                            </td>
                            @if($numeros)
                                <td class="text-end cifras d-none d-md-table-cell">{{ number_format($numeros['productos'], 0, ',', '.') }}</td>
                                <td class="text-end cifras d-none d-md-table-cell">{{ number_format($numeros['pedidos'], 0, ',', '.') }}</td>
                                <td class="d-none d-lg-table-cell small">
                                    @if($numeros['ultimoPedido'])
                                        <span title="{{ $numeros['ultimoPedido']->format('d/m/Y H:i') }}">{{ $numeros['ultimoPedido']->format('d/m/Y') }}</span>
                                    @else
                                        <span class="text-muted">Nunca</span>
                                    @endif
                                </td>
                            @else
                                <td colspan="3" class="d-none d-md-table-cell small text-warning"><i class="bi bi-exclamation-triangle"></i> Su base no está armada</td>
                            @endif
                            <td class="d-none d-lg-table-cell"><span class="insignia">{{ $planes[$tienda->plan] ?? $tienda->plan }}</span></td>
                            <td>
                                @if($tienda->activo)
                                    <span class="insignia insignia-pagado"><i class="bi bi-circle-fill" style="font-size:.45rem"></i> Activa</span>
                                @else
                                    <span class="insignia insignia-por-cobrar"><i class="bi bi-pause-fill"></i> Inactiva</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    @if($dominio)
                                        {{-- Abre el panel de la tienda: el ingreso lo hace uno (no entra solo). --}}
                                        <a href="{{ $esquema }}://{{ $dominio }}/admin" target="_blank" rel="noopener" class="btn btn-sm btn-primary text-nowrap"
                                           title="Abrir el panel de esta tienda (entrás con tu usuario de la tienda)">
                                            <i class="bi bi-box-arrow-in-right"></i> <span class="d-none d-sm-inline">Entrar a la tienda</span>
                                        </a>
                                        <a href="{{ $esquema }}://{{ $dominio }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Ver la tienda" aria-label="Ver la tienda {{ $tienda->nombre }}">
                                            <i class="bi bi-globe"></i>
                                        </a>
                                    @endif
                                    <a href="{{ route('plataforma.tiendas.edit', $tienda) }}" class="btn btn-sm btn-outline-primary" title="Editar" aria-label="Editar {{ $tienda->nombre }}">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    <tr id="sin-resultados" class="d-none"><td colspan="7" class="text-center text-muted py-4">Ninguna tienda coincide con lo que buscás.</td></tr>
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // Buscar en la lista, en el momento (son pocas tiendas: no hace falta ir al servidor).
    (function () {
        var campo = document.getElementById('buscar-tienda');
        if (!campo) return;
        var filas = document.querySelectorAll('tr[data-buscar]');
        var vacio = document.getElementById('sin-resultados');
        campo.addEventListener('input', function () {
            var texto = campo.value.trim().toLowerCase();
            var visibles = 0;
            filas.forEach(function (fila) {
                var ve = !texto || fila.getAttribute('data-buscar').indexOf(texto) !== -1;
                fila.classList.toggle('d-none', !ve);
                if (ve) visibles++;
            });
            vacio.classList.toggle('d-none', visibles > 0);
        });
    })();
</script>
@endpush
