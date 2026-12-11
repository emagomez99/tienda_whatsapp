@extends('layouts.admin')

@section('title', 'Medios de pago')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h3 class="mb-0"><i class="bi bi-credit-card"></i> Medios de pago</h3>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <x-ayuda id="ayuda-medios-pago" titulo="Cómo funcionan los medios de pago">
            @include('admin.ayudas.medios-pago')
        </x-ayuda>
    </div>
</div>

<p class="text-muted mb-4">
    Prendé los que aceptás. Tu cliente elige uno al hacer el pedido y ve el total con el descuento o el recargo que pongas acá.
    Si no prendés ninguno, no se le pregunta cómo va a pagar.
</p>

@if($errors->any())
    <div class="alert alert-danger py-2">
        <i class="bi bi-exclamation-circle"></i> Revisá lo marcado en rojo.
        @if($errors->has('nombre'))<div class="small mt-1">{{ $errors->first('nombre') }}</div>@endif
    </div>
@endif

<form action="{{ route('admin.medios-pago.update') }}" method="POST" id="form-medios-pago">
    @csrf
    @method('PUT')

    @if($medios->isEmpty())
        <div class="card"><div class="card-body text-muted">Todavía no hay medios de pago. Agregá uno abajo.</div></div>
    @endif

    <div class="d-grid gap-3">
    @foreach($medios as $medio)
        @php
            $campo = 'medios.' . $medio->id;
            $ajuste = old($campo . '.ajuste', $medio->ajuste);
            $modo = old($campo . '.modo', $medio->modo);
            $valor = old($campo . '.valor', $medio->ajuste === 'ninguno' ? '' : App\Support\AjusteDePago::numero((float) $medio->valor));
            $activo = (bool) old($campo . '.activo', $medio->activo);
            $icono = old($campo . '.icono', $medio->icono);
            // Después de un error, lo que se había marcado (aunque no se haya marcado nada).
            $logosElegidos = App\Models\MedioDePago::logosValidos(old('medios') !== null ? old($campo . '.logos', []) : $medio->logos);
        @endphp
        <div class="card medio-pago {{ $activo ? '' : 'medio-pago-apagado' }}" data-medio>
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span class="medio-pago-icono">
                        <span class="logos-pago {{ $logosElegidos ? '' : 'd-none' }}" data-vista-logos>
                            @foreach($logosElegidos as $clave)
                                <img src="{{ App\Models\MedioDePago::urlDelLogo($clave) }}" alt="{{ App\Models\MedioDePago::LOGOS[$clave] }}" class="logo-pago" style="height: 22px">
                            @endforeach
                        </span>
                        <i class="bi {{ App\Models\MedioDePago::iconoValido($icono) }} {{ $logosElegidos ? 'd-none' : '' }}" data-icono-vista></i>
                    </span>
                    <div class="flex-grow-1" style="min-width: 12rem;">
                        <label class="visually-hidden" for="nombre-{{ $medio->id }}">Nombre</label>
                        <input type="text" class="form-control fw-semibold @error($campo . '.nombre') is-invalid @enderror" id="nombre-{{ $medio->id }}"
                               name="medios[{{ $medio->id }}][nombre]" value="{{ old($campo . '.nombre', $medio->nombre) }}" maxlength="60" required {{ $puedeEditar ? '' : 'disabled' }}>
                        @error($campo . '.nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-check form-switch m-0 ms-auto">
                        <input type="hidden" name="medios[{{ $medio->id }}][activo]" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="activo-{{ $medio->id }}" data-activo
                               name="medios[{{ $medio->id }}][activo]" value="1" {{ $activo ? 'checked' : '' }} {{ $puedeEditar ? '' : 'disabled' }}>
                        <label class="form-check-label" for="activo-{{ $medio->id }}" data-activo-texto>{{ $activo ? 'Lo aceptás' : 'No lo aceptás' }}</label>
                    </div>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-4">
                        <label class="form-label small mb-1" for="ajuste-{{ $medio->id }}">Pagando así, ¿tiene descuento o recargo?</label>
                        <select class="form-select" id="ajuste-{{ $medio->id }}" name="medios[{{ $medio->id }}][ajuste]" data-ajuste {{ $puedeEditar ? '' : 'disabled' }}>
                            <option value="ninguno" {{ $ajuste === 'ninguno' ? 'selected' : '' }}>Ni descuento ni recargo</option>
                            <option value="descuento" {{ $ajuste === 'descuento' ? 'selected' : '' }}>Descuento</option>
                            <option value="recargo" {{ $ajuste === 'recargo' ? 'selected' : '' }}>Recargo</option>
                        </select>
                    </div>
                    <div class="col-7 col-md-3" data-solo-con-ajuste>
                        <label class="form-label small mb-1" for="valor-{{ $medio->id }}">¿Cuánto?</label>
                        <input type="number" step="0.01" min="0" inputmode="decimal" class="form-control @error($campo . '.valor') is-invalid @enderror"
                               id="valor-{{ $medio->id }}" name="medios[{{ $medio->id }}][valor]" value="{{ $valor }}" placeholder="Ej.: 10" data-valor {{ $puedeEditar ? '' : 'disabled' }}>
                        @error($campo . '.valor')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-5 col-md-3" data-solo-con-ajuste>
                        <label class="form-label small mb-1" for="modo-{{ $medio->id }}">En</label>
                        <select class="form-select" id="modo-{{ $medio->id }}" name="medios[{{ $medio->id }}][modo]" data-modo {{ $puedeEditar ? '' : 'disabled' }}>
                            <option value="porcentaje" {{ $modo !== 'monto' ? 'selected' : '' }}>% (porcentaje)</option>
                            <option value="monto" {{ $modo === 'monto' ? 'selected' : '' }}>{{ $simbolo }} (monto fijo)</option>
                        </select>
                    </div>
                </div>
                <div class="small mt-2 text-muted" data-ejemplo data-simbolo="{{ $simbolo }}" aria-live="polite"></div>

                {{-- Logos (varios: una tarjeta de crédito acepta Visa, Mastercard…) o, si no, un dibujo. --}}
                <div class="mt-3">
                    <div class="form-label small mb-1" id="logos-titulo-{{ $medio->id }}">Logos que ve tu cliente <span class="text-muted">(tocá los que aceptás)</span></div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="d-flex flex-wrap gap-1" role="group" aria-labelledby="logos-titulo-{{ $medio->id }}">
                            @foreach(App\Models\MedioDePago::LOGOS as $clave => $nombreLogo)
                                <input type="checkbox" class="btn-check" id="logo-{{ $medio->id }}-{{ $clave }}" name="medios[{{ $medio->id }}][logos][]"
                                       value="{{ $clave }}" autocomplete="off" data-logo {{ in_array($clave, $logosElegidos, true) ? 'checked' : '' }} {{ $puedeEditar ? '' : 'disabled' }}>
                                <label class="btn logo-opcion" for="logo-{{ $medio->id }}-{{ $clave }}" title="{{ $nombreLogo }}">
                                    <img src="{{ App\Models\MedioDePago::urlDelLogo($clave) }}" alt="{{ $nombreLogo }}" height="24" style="height: 24px" loading="lazy">
                                </label>
                            @endforeach
                        </div>
                        <div class="d-flex align-items-center gap-2 {{ $logosElegidos ? 'd-none' : '' }}" data-dibujo-caja>
                            <label class="small text-muted mb-0 text-nowrap" for="icono-{{ $medio->id }}">o un dibujo:</label>
                            <select class="form-select form-select-sm w-auto" id="icono-{{ $medio->id }}" name="medios[{{ $medio->id }}][icono]" data-icono {{ $puedeEditar ? '' : 'disabled' }}>
                                @foreach(App\Models\MedioDePago::ICONOS as $clase => $nombreIcono)
                                    <option value="{{ $clase }}" {{ $icono === $clase ? 'selected' : '' }}>{{ $nombreIcono }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <label class="form-label small mb-1" for="detalle-{{ $medio->id }}">Lo que ve tu cliente al elegirlo <span class="text-muted">(opcional)</span></label>
                    <textarea class="form-control form-control-sm @error($campo . '.detalle') is-invalid @enderror" id="detalle-{{ $medio->id }}" rows="2" maxlength="500"
                              name="medios[{{ $medio->id }}][detalle]" placeholder="Ej.: Alias: mi.tienda.mp — Te mandamos el link de pago por WhatsApp." {{ $puedeEditar ? '' : 'disabled' }}>{{ old($campo . '.detalle', $medio->detalle) }}</textarea>
                    @error($campo . '.detalle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 mt-3 small text-muted">
                    @if($medio->productos_count > 0)
                        <span><i class="bi bi-box-seam"></i> {{ $medio->productos_count === 1 ? '1 producto tiene' : $medio->productos_count . ' productos tienen' }} su propio descuento o recargo con este medio.</span>
                    @endif
                    @if($puedeEditar)
                        <div class="btn-group btn-group-sm ms-auto">
                            <button type="submit" form="mover-{{ $medio->id }}-arriba" class="btn btn-outline-secondary" title="Subir: tu cliente lo ve antes" {{ $loop->first ? 'disabled' : '' }}>
                                <i class="bi bi-arrow-up"></i>
                            </button>
                            <button type="submit" form="mover-{{ $medio->id }}-abajo" class="btn btn-outline-secondary" title="Bajar" {{ $loop->last ? 'disabled' : '' }}>
                                <i class="bi bi-arrow-down"></i>
                            </button>
                            <button type="submit" form="eliminar-medio-{{ $medio->id }}" class="btn btn-outline-danger" title="Eliminar este medio de pago">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
    </div>

    @if($puedeEditar && $medios->isNotEmpty())
        @include('admin.partials.barra-guardar', [
            'textoGuardar' => 'Guardar',
            'cancelarUrl'  => route('admin.medios-pago.index'),
            'formId'       => 'form-medios-pago',
        ])
    @endif
</form>

@if($puedeEditar)
    {{-- Fuera del formulario principal: no se pueden anidar formularios. Los botones de cada tarjeta los envían con form="…". --}}
    @foreach($medios as $medio)
        <form id="mover-{{ $medio->id }}-arriba" action="{{ route('admin.medios-pago.mover', $medio) }}" method="POST" class="d-none">
            @csrf @method('PATCH') <input type="hidden" name="direccion" value="arriba">
        </form>
        <form id="mover-{{ $medio->id }}-abajo" action="{{ route('admin.medios-pago.mover', $medio) }}" method="POST" class="d-none">
            @csrf @method('PATCH') <input type="hidden" name="direccion" value="abajo">
        </form>
        <form id="eliminar-medio-{{ $medio->id }}" action="{{ route('admin.medios-pago.destroy', $medio) }}" method="POST" class="d-none"
              data-confirmar="¿Eliminar «{{ $medio->nombre }}»?"
              data-confirmar-detalle="{{ $medio->pedidos_count > 0 ? 'Los ' . $medio->pedidos_count . ' pedidos que se pagaron así lo siguen diciendo. ' : '' }}Si sólo querés dejar de aceptarlo por un tiempo, apagalo en vez de eliminarlo."
              data-confirmar-boton="Sí, eliminar">
            @csrf @method('DELETE')
        </form>
    @endforeach

    <div class="card mt-4 mb-5">
        <div class="card-body">
            <form action="{{ route('admin.medios-pago.store') }}" method="POST" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-6">
                    <label for="nuevo-medio" class="form-label small mb-1">¿Aceptás otro? Agregalo</label>
                    <input type="text" class="form-control @error('nombre') is-invalid @enderror" id="nuevo-medio" name="nombre" maxlength="60"
                           value="{{ old('nombre') }}" placeholder="Ej.: Cuenta DNI, Ualá, Cheque">
                </div>
                <div class="col-7 col-md-3">
                    <label for="nuevo-icono" class="form-label small mb-1">Dibujo</label>
                    <select class="form-select" id="nuevo-icono" name="icono">
                        @foreach(App\Models\MedioDePago::ICONOS as $clase => $nombreIcono)
                            <option value="{{ $clase }}">{{ $nombreIcono }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-5 col-md-3">
                    <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-plus-circle"></i> Agregar</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection

@push('styles')
<style>
    .medio-pago-icono { display: inline-flex; align-items: center; justify-content: center; min-width: 2.5rem; height: 2.5rem; padding: 0 .4rem;
        border-radius: .5rem; background: var(--panel-superficie-pulsada, rgba(0,0,0,.05)); color: var(--bs-primary); font-size: 1.3rem; flex-shrink: 0; }
    .medio-pago-apagado .medio-pago-icono { color: var(--bs-secondary-color); }
    .medio-pago-apagado { opacity: .8; }
    /* Cada logo es un botón que se prende y se apaga: apagado en gris, prendido a color y con borde. */
    .logo-opcion { padding: .2rem; line-height: 0; border: 2px solid transparent; border-radius: .4rem; background: transparent; }
    .logo-opcion img { border-radius: 3px; filter: grayscale(1); opacity: .45; transition: filter .15s, opacity .15s; }
    .logo-opcion:hover img { opacity: .8; }
    .btn-check:checked + .logo-opcion { border-color: var(--bs-primary); background: transparent; }
    .btn-check:checked + .logo-opcion img { filter: none; opacity: 1; }
    .btn-check:focus-visible + .logo-opcion { box-shadow: 0 0 0 .2rem rgba(var(--bs-primary-rgb), .35); }
</style>
@endpush

@push('scripts')
<script>
    // Cada tarjeta: el texto del interruptor, el dibujo elegido, los campos de cuánto
    // (sólo con descuento o recargo) y un ejemplo con números para que se entienda.
    (function () {
        function formatear(n) {
            return n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        document.querySelectorAll('[data-medio]').forEach(function (tarjeta) {
            var activo = tarjeta.querySelector('[data-activo]');
            var activoTexto = tarjeta.querySelector('[data-activo-texto]');
            var ajuste = tarjeta.querySelector('[data-ajuste]');
            var valor = tarjeta.querySelector('[data-valor]');
            var modo = tarjeta.querySelector('[data-modo]');
            var icono = tarjeta.querySelector('[data-icono]');
            var iconoVista = tarjeta.querySelector('[data-icono-vista]');
            var logos = tarjeta.querySelectorAll('[data-logo]');
            var vistaLogos = tarjeta.querySelector('[data-vista-logos]');
            var dibujoCaja = tarjeta.querySelector('[data-dibujo-caja]');
            var ejemplo = tarjeta.querySelector('[data-ejemplo]');
            var simbolo = ejemplo.getAttribute('data-simbolo');

            /** Arriba, al lado del nombre: los logos marcados o, si no hay, el dibujo. */
            function pintarVista() {
                var elegidos = Array.prototype.filter.call(logos, function (c) { return c.checked; });
                vistaLogos.innerHTML = '';
                elegidos.forEach(function (c) {
                    var original = document.querySelector('label[for="' + c.id + '"] img');
                    var img = document.createElement('img');
                    img.src = original.src;
                    img.alt = original.alt;
                    img.className = 'logo-pago';
                    img.style.height = '22px';
                    vistaLogos.appendChild(img);
                });
                var hayLogos = elegidos.length > 0;
                vistaLogos.classList.toggle('d-none', !hayLogos);
                iconoVista.className = 'bi ' + icono.value + (hayLogos ? ' d-none' : '');
                dibujoCaja.classList.toggle('d-none', hayLogos);
            }

            function actualizar() {
                activoTexto.textContent = activo.checked ? 'Lo aceptás' : 'No lo aceptás';
                tarjeta.classList.toggle('medio-pago-apagado', !activo.checked);
                pintarVista();

                var hay = ajuste.value !== 'ninguno';
                tarjeta.querySelectorAll('[data-solo-con-ajuste]').forEach(function (el) { el.classList.toggle('d-none', !hay); });

                var cuanto = parseFloat(valor.value);
                if (!hay) {
                    // Sin descuento ni recargo igual se ofrece: que no parezca que no se ve.
                    ejemplo.textContent = activo.checked
                        ? 'Tu cliente lo ve en la ficha de cada producto y al finalizar la compra, al precio de siempre.'
                        : 'Apagado: tu cliente no lo ve.';
                    return;
                }
                if (isNaN(cuanto) || cuanto <= 0) {
                    ejemplo.textContent = 'Escribí cuánto.';
                    return;
                }
                var signo = ajuste.value === 'descuento' ? -1 : 1;
                if (modo.value === 'porcentaje') {
                    var precio = 10000;
                    var final = Math.max(0, precio + signo * Math.round(precio * cuanto) / 100);
                    ejemplo.textContent = 'Ejemplo: un producto de ' + simbolo + formatear(precio) + ' queda en ' + simbolo + formatear(final) + '.';
                } else {
                    ejemplo.textContent = 'Ejemplo: una compra de ' + simbolo + formatear(10000) + ' queda en ' + simbolo +
                        formatear(Math.max(0, 10000 + signo * cuanto)) + '. Es una vez por compra, no por producto.';
                }
            }

            [activo, ajuste, valor, modo, icono].concat(Array.prototype.slice.call(logos)).forEach(function (el) {
                if (!el) return;
                el.addEventListener('input', actualizar);
                el.addEventListener('change', actualizar);
            });
            actualizar();
        });
    })();
</script>
@endpush
