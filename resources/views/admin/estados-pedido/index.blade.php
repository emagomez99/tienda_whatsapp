@extends('layouts.admin')

@section('title', 'Estados de los pedidos')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h3 class="mb-0"><i class="bi bi-flag"></i> Estados de los pedidos</h3>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <x-ayuda id="ayuda-estados-pedido" titulo="Cómo funcionan los estados">
            @include('admin.ayudas.estados-pedido')
        </x-ayuda>
        <a href="{{ route('admin.pedidos.index') }}" class="btn btn-outline-secondary" title="Ir a Pedidos">
            <i class="bi bi-bag-check"></i><span class="d-none d-sm-inline"> Pedidos</span>
        </a>
    </div>
</div>

<p class="text-muted mb-4">
    Son los pasos por los que pasa un pedido. Cada uno es una pestaña en Pedidos, y en cada pedido elegís en cuál está.
    Cambiales el nombre o el color como te quede más cómodo.
</p>

@if($errors->any())
    <div class="alert alert-danger py-2">
        <i class="bi bi-exclamation-circle"></i> Revisá lo marcado en rojo.
        @if($errors->has('nombre'))<div class="small mt-1">{{ $errors->first('nombre') }}</div>@endif
    </div>
@endif

<form action="{{ route('admin.estados-pedido.update') }}" method="POST" id="form-estados">
    @csrf
    @method('PUT')

    <div class="card">
        <ul class="list-group list-group-flush">
        @foreach($estados as $estado)
            @php
                $campo = 'estados.' . $estado->id;
                $color = App\Models\PedidoEstado::colorValido(old($campo . '.color', $estado->color));
                $icono = App\Models\PedidoEstado::iconoValido(old($campo . '.icono', $estado->icono));
                $nombre = old($campo . '.nombre', $estado->nombre);
            @endphp
            <li class="list-group-item py-3" data-estado>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    {{-- Igual que <x-insignia>, con nombres para que el script la vaya pintando. --}}
                    <span class="insignia estado-muestra" style="{{ (new App\Models\PedidoEstado(['color' => $color]))->estilo() }}" data-muestra><i class="bi {{ $icono }}" data-muestra-icono aria-hidden="true"></i><span data-muestra-nombre>{{ $nombre }}</span></span>
                    <div class="flex-grow-1" style="min-width: 12rem;">
                        <label class="visually-hidden" for="nombre-{{ $estado->id }}">Nombre</label>
                        <input type="text" class="form-control @error($campo . '.nombre') is-invalid @enderror" id="nombre-{{ $estado->id }}" data-nombre
                               name="estados[{{ $estado->id }}][nombre]" value="{{ $nombre }}" maxlength="40" required>
                        @error($campo . '.nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="visually-hidden" for="color-{{ $estado->id }}">Color</label>
                        <select class="form-select w-auto" id="color-{{ $estado->id }}" name="estados[{{ $estado->id }}][color]" data-color>
                            @foreach(App\Models\PedidoEstado::COLORES as $clave => [$nombreColor, $fondo, $letra])
                                <option value="{{ $clave }}" data-fondo="{{ $fondo }}" data-letra="{{ $letra }}" {{ $color === $clave ? 'selected' : '' }}>{{ $nombreColor }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-selector-icono name="estados[{{ $estado->id }}][icono]" id="icono-{{ $estado->id }}"
                                      :opciones="App\Models\PedidoEstado::ICONOS" :valor="$icono" data-icono />

                    <div class="btn-group btn-group-sm">
                        <button type="submit" form="mover-{{ $estado->id }}-arriba" class="btn btn-outline-secondary" title="Subir" {{ $loop->first ? 'disabled' : '' }}>
                            <i class="bi bi-arrow-up"></i>
                        </button>
                        <button type="submit" form="mover-{{ $estado->id }}-abajo" class="btn btn-outline-secondary" title="Bajar" {{ $loop->last ? 'disabled' : '' }}>
                            <i class="bi bi-arrow-down"></i>
                        </button>
                        @if($estado->base)
                            <span class="btn btn-outline-secondary disabled" title="{{ $estado->motivoParaNoBorrar() }}"><i class="bi bi-lock"></i></span>
                        @else
                            <button type="submit" form="borrar-estado-{{ $estado->id }}" class="btn btn-outline-danger" title="Borrar este estado">
                                <i class="bi bi-trash"></i>
                            </button>
                        @endif
                    </div>
                </div>
                <div class="small text-muted mt-1">
                    {{ $estado->etapaEnPalabras() }}
                    · {{ $estado->pedidos_count === 1 ? '1 pedido' : $estado->pedidos_count . ' pedidos' }}
                    @if($estado->base) · <i class="bi bi-lock"></i> Fijo: no se borra @endif
                </div>
            </li>
        @endforeach
        </ul>
    </div>

    @include('admin.partials.barra-guardar', [
        'textoGuardar' => 'Guardar',
        'cancelarUrl'  => route('admin.estados-pedido.index'),
        'formId'       => 'form-estados',
    ])
</form>

{{-- Fuera del formulario principal: no se pueden anidar formularios. Los botones de cada fila los envían con form="…". --}}
@foreach($estados as $estado)
    <form id="mover-{{ $estado->id }}-arriba" action="{{ route('admin.estados-pedido.mover', $estado) }}" method="POST" class="d-none">
        @csrf @method('PATCH') <input type="hidden" name="direccion" value="arriba">
    </form>
    <form id="mover-{{ $estado->id }}-abajo" action="{{ route('admin.estados-pedido.mover', $estado) }}" method="POST" class="d-none">
        @csrf @method('PATCH') <input type="hidden" name="direccion" value="abajo">
    </form>
    @unless($estado->base)
        @php $base = $estados->first(function ($e) use ($estado) { return $e->base && $e->etapa === $estado->etapa; }); @endphp
        <form id="borrar-estado-{{ $estado->id }}" action="{{ route('admin.estados-pedido.destroy', $estado) }}" method="POST" class="d-none"
              data-confirmar="¿Borrar «{{ $estado->nombre }}»?"
              data-confirmar-detalle="{{ $estado->pedidos_count > 0 ? ($estado->pedidos_count === 1 ? 'El pedido que está así pasa' : 'Los ' . $estado->pedidos_count . ' pedidos que están así pasan') . ' a «' . ($base ? $base->nombre : '') . '». El stock no cambia.' : 'Ningún pedido está así.' }}"
              data-confirmar-boton="Sí, borrar">
            @csrf @method('DELETE')
        </form>
    @endunless
@endforeach

<div class="card mt-4 mb-5">
    <div class="card-body">
        <form action="{{ route('admin.estados-pedido.store') }}" method="POST" class="row g-2 align-items-end">
            @csrf
            <div class="col-12 col-md-3">
                <label for="nuevo-estado" class="form-label small mb-1">¿Te falta un paso? Agregalo</label>
                <input type="text" class="form-control @error('nombre') is-invalid @enderror" id="nuevo-estado" name="nombre" maxlength="40"
                       value="{{ old('nombre') }}" placeholder="Ej.: Enviado por correo, Esperando la seña">
            </div>
            <div class="col-12 col-md-3">
                <label for="nuevo-etapa" class="form-label small mb-1">¿Cuándo va?</label>
                <select class="form-select" id="nuevo-etapa" name="etapa">
                    @foreach(App\Models\PedidoEstado::etapasParaSumar() as $valor => $texto)
                        <option value="{{ $valor }}" {{ old('etapa', 'confirmado') === $valor ? 'selected' : '' }}>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="nuevo-color" class="form-label small mb-1">Color</label>
                <select class="form-select" id="nuevo-color" name="color">
                    @foreach(App\Models\PedidoEstado::COLORES as $clave => [$nombreColor])
                        <option value="{{ $clave }}" {{ old('color', 'celeste') === $clave ? 'selected' : '' }}>{{ $nombreColor }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label for="nuevo-icono" class="form-label small mb-1">Ícono</label>
                <x-selector-icono name="icono" id="nuevo-icono" :opciones="App\Models\PedidoEstado::ICONOS" :valor="old('icono', 'bi-truck')" />
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-plus-circle"></i> Agregar</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
    .estado-muestra { min-width: 7rem; justify-content: center; }
</style>
@endpush

@push('scripts')
<script>
    // La muestra de cada fila sigue al nombre, al color y al ícono mientras se eligen.
    document.querySelectorAll('[data-estado]').forEach(function (fila) {
        var muestra = fila.querySelector('[data-muestra]');
        var muestraNombre = fila.querySelector('[data-muestra-nombre]');
        var muestraIcono = fila.querySelector('[data-muestra-icono]');
        var nombre = fila.querySelector('[data-nombre]');
        var color = fila.querySelector('[data-color]');
        function pintar() {
            var opcion = color.options[color.selectedIndex];
            var icono = fila.querySelector('[data-icono]:checked');
            muestraNombre.textContent = nombre.value.trim() || '…';
            if (icono) muestraIcono.className = 'bi ' + icono.value;
            muestra.style.backgroundColor = opcion.getAttribute('data-fondo');
            muestra.style.color = opcion.getAttribute('data-letra');
        }
        nombre.addEventListener('input', pintar);
        fila.addEventListener('change', pintar);   // el color y el ícono (los radios del selector)
    });
</script>
@endpush
