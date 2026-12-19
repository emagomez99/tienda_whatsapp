{{--
    Editar una tienda (Central\TenantController@edit/update): sus datos y sus
    direcciones; activarla o desactivarla; y, al final, eliminarla.
    Variables: $tienda (con domains), $numeros (de ResumenDeTiendas, o null).
--}}
@extends('layouts.plataforma')

@section('title', $tienda->nombre)
@section('migas')
    <li><a href="{{ route('plataforma.panel') }}">Tiendas</a></li>
    <li aria-current="page">{{ $tienda->nombre }}</li>
@endsection

@section('content')
@php
    $esquema = request()->getScheme();
    $dominio = optional($tienda->domains->first())->domain;
    $dominios = old('dominios', $tienda->domains->pluck('domain')->all()) ?: [''];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div class="texto-largo">
        <h3 class="mb-1">{{ $tienda->nombre }}
            @if($tienda->activo)
                <span class="insignia insignia-pagado align-middle">Activa</span>
            @else
                <span class="insignia insignia-por-cobrar align-middle">Inactiva</span>
            @endif
        </h3>
        <p class="text-muted mb-0 small">
            <code>{{ $tienda->id }}</code> · creada el {{ optional($tienda->created_at)->format('d/m/Y') ?? '—' }}
            @if($numeros)
                · <span class="cifras">{{ number_format($numeros['productos'], 0, ',', '.') }}</span> productos
                · <span class="cifras">{{ $numeros['pedidos'] }}</span> pedidos en {{ App\Services\ResumenDeTiendas::DIAS }} días
            @endif
        </p>
    </div>
    @if($dominio)
        <div class="d-flex gap-2">
            <a href="{{ $esquema }}://{{ $dominio }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-globe"></i> Ver la tienda</a>
            <a href="{{ $esquema }}://{{ $dominio }}/admin" target="_blank" rel="noopener" class="btn btn-primary"><i class="bi bi-box-arrow-in-right"></i> Entrar a la tienda</a>
        </div>
    @endif
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <form method="POST" action="{{ route('plataforma.tiendas.update', $tienda) }}" class="card" novalidate>
            @csrf
            @method('PUT')
            <div class="card-header bg-light">Datos de la tienda</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="nombre">Nombre</label>
                    <input type="text" name="nombre" id="nombre" class="form-control @error('nombre') is-invalid @enderror" value="{{ old('nombre', $tienda->nombre) }}" required>
                    @error('nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-sm-7">
                        <label class="form-label" for="email">Email del dueño</label>
                        <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $tienda->email) }}" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label" for="plan">Plan</label>
                        <select name="plan" id="plan" class="form-select">
                            @foreach(['free' => 'Gratis', 'basic' => 'Básico', 'pro' => 'Pro'] as $valor => $texto)
                                <option value="{{ $valor }}" {{ old('plan', $tienda->plan) === $valor ? 'selected' : '' }}>{{ $texto }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <label class="form-label">Direcciones</label>
                <div id="dominios" class="d-grid gap-2">
                    @foreach($dominios as $i => $d)
                        <div class="input-group">
                            <input type="text" name="dominios[]" class="form-control @error('dominios.' . $i) is-invalid @enderror" value="{{ $d }}"
                                   placeholder="mitienda.com" autocapitalize="off" spellcheck="false" aria-label="Dirección">
                            <button type="button" class="btn btn-outline-secondary" data-quitar-dominio title="Quitar esta dirección" aria-label="Quitar esta dirección"><i class="bi bi-x-lg"></i></button>
                            @error('dominios.' . $i)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                </div>
                @error('dominios')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                <button type="button" class="btn btn-link px-0 mt-1" id="agregar-dominio"><i class="bi bi-plus"></i> Agregar otra dirección</button>
                <div class="form-text">La tienda abre en cualquiera de ellas. Sin http:// ni www (con www también entra).</div>
            </div>
            <div class="card-footer bg-transparent d-flex justify-content-end gap-2">
                <a href="{{ route('plataforma.panel') }}" class="btn btn-outline-secondary">Volver</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Guardar</button>
            </div>
        </form>
    </div>

    <div class="col-lg-5 d-grid gap-4 align-content-start">
        <div class="card">
            <div class="card-header bg-light">Estado</div>
            <div class="card-body">
                @if($tienda->activo)
                    <p class="mb-3">La tienda está <strong>abierta</strong>: sus clientes la ven y pueden hacer pedidos.</p>
                    <form method="POST" action="{{ route('plataforma.tiendas.estado', $tienda) }}"
                          data-confirmar="¿Desactivar «{{ $tienda->nombre }}»?" data-confirmar-detalle="Sus clientes van a ver el cartel de «cerrado» y no van a poder hacer pedidos. No se borra nada: la podés volver a activar cuando quieras." data-confirmar-boton="Sí, desactivar">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning"><i class="bi bi-pause-circle"></i> Desactivar la tienda</button>
                    </form>
                @else
                    <p class="mb-3">La tienda está <strong>desactivada</strong>: sus clientes ven el cartel de «cerrado». Sus datos siguen guardados.</p>
                    <form method="POST" action="{{ route('plataforma.tiendas.estado', $tienda) }}">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="bi bi-play-circle"></i> Activar la tienda</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="card border-danger-subtle">
            <div class="card-header bg-light text-danger">Eliminar</div>
            <div class="card-body">
                <p class="mb-3 small">Se borra la tienda con toda su base: productos, pedidos, usuarios. <strong>No se puede deshacer.</strong> Si sólo querés que no se vea, desactivala.</p>
                <form method="POST" action="{{ route('plataforma.tiendas.destroy', $tienda) }}"
                      data-confirmar="¿Eliminar la tienda «{{ $tienda->nombre }}» ({{ $tienda->id }})?" data-confirmar-detalle="Se borra su base de datos completa. Esta acción no se puede deshacer." data-confirmar-boton="Sí, eliminar">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Eliminar la tienda</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Direcciones: agregar una fila vacía o quitar una (siempre queda al menos una).
    (function () {
        var lista = document.getElementById('dominios');
        document.getElementById('agregar-dominio').addEventListener('click', function () {
            var fila = lista.lastElementChild.cloneNode(true);
            var campo = fila.querySelector('input');
            campo.value = '';
            campo.classList.remove('is-invalid');
            fila.querySelectorAll('.invalid-feedback').forEach(function (d) { d.remove(); });
            lista.appendChild(fila);
            campo.focus();
        });
        lista.addEventListener('click', function (e) {
            var boton = e.target.closest('[data-quitar-dominio]');
            if (!boton) return;
            var fila = boton.closest('.input-group');
            if (lista.children.length > 1) { fila.remove(); } else { fila.querySelector('input').value = ''; }
        });
    })();
</script>
@endpush
