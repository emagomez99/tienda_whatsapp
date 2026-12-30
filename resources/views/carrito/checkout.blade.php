@extends('layouts.app')

@section('title', 'Finalizar Pedido')

@section('content')
<div class="container py-4">
    <h2 class="tienda-titulo"><i class="bi bi-whatsapp"></i> Finalizar Pedido</h2>

    @php
        $todosAjustes = array_merge($ajustes ?? [], session('ajustes_stock', []));
    @endphp
    @if(!empty($todosAjustes))
        <div class="alert alert-warning mt-3">
            <i class="bi bi-exclamation-triangle"></i> <strong>Tu pedido cambió antes de continuar:</strong>
            <ul class="mb-0 mt-1">
                @foreach($todosAjustes as $ajuste)
                    <li>{{ $ajuste }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4 mt-1">
        <div class="col-md-7">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-person"></i> Datos de contacto</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('carrito.enviar') }}" method="POST">
                        @csrf
                        {{-- Identifica este envío: un doble clic no crea dos pedidos. --}}
                        <input type="hidden" name="envio" value="{{ $envio }}">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="nombre" class="form-label">Nombre *</label>
                                <input type="text" class="form-control @error('nombre') is-invalid @enderror" id="nombre" name="nombre" value="{{ old('nombre') }}" required>
                                @error('nombre')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="apellido" class="form-label">Apellido *</label>
                                <input type="text" class="form-control @error('apellido') is-invalid @enderror" id="apellido" name="apellido" value="{{ old('apellido') }}" required>
                                @error('apellido')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email *</label>
                            <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" required>
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="mb-3">
                            @include('partials.intl-tel-input', ['inputId' => 'celular-input', 'fieldName' => 'celular', 'value' => '', 'required' => true, 'label' => 'Celular'])
                        </div>

                        @if($pedirDireccion)
                        <hr class="my-3">
                        <h6 class="text-muted mb-3"><i class="bi bi-geo-alt"></i> Dirección de envío</h6>

                        <div class="mb-3">
                            <label for="direccion" class="form-label">Dirección *</label>
                            <input type="text" class="form-control @error('direccion') is-invalid @enderror" id="direccion" name="direccion" value="{{ old('direccion') }}" placeholder="Ej: Av. Corrientes 1234" required>
                            @error('direccion')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="localidad" class="form-label">Localidad *</label>
                                <input type="text" class="form-control @error('localidad') is-invalid @enderror" id="localidad" name="localidad" value="{{ old('localidad') }}" required>
                                @error('localidad')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="provincia" class="form-label">Provincia *</label>
                                <input type="text" class="form-control @error('provincia') is-invalid @enderror" id="provincia" name="provincia" value="{{ old('provincia') }}" required>
                                @error('provincia')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="cp" class="form-label">Código Postal *</label>
                            <input type="text" class="form-control @error('cp') is-invalid @enderror" id="cp" name="cp" value="{{ old('cp') }}" placeholder="Ej: 1414" required>
                            @error('cp')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        @endif

                        @if(!empty($mediosDePago))
                        @php
                            // Con un solo medio no hay nada que elegir: ya va marcado.
                            $medioElegido = (string) old('medio_pago_id', count($mediosDePago) === 1 ? $mediosDePago[0]['medio']->id : '');
                        @endphp
                        <hr class="my-3">
                        <h6 class="text-muted mb-3" id="titulo-medios-pago"><i class="bi bi-wallet2"></i> ¿Cómo vas a pagar?</h6>
                        <div class="d-grid gap-2 mb-3" role="radiogroup" aria-labelledby="titulo-medios-pago">
                            @foreach($mediosDePago as $opcion)
                                @php $medio = $opcion['medio']; @endphp
                                <label class="medio-pago-opcion border rounded p-3 d-flex gap-3 align-items-start @error('medio_pago_id') border-danger @enderror" for="medio-pago-{{ $medio->id }}">
                                    <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="medio_pago_id" id="medio-pago-{{ $medio->id }}"
                                           value="{{ $medio->id }}" {{ $medioElegido === (string) $medio->id ? 'checked' : '' }} required>
                                    {{-- Con logos (Visa, Mastercard…), van debajo del nombre; si no, el dibujo a la izquierda. --}}
                                    @if(!$medio->listaDeLogos())
                                        @include('partials.medio-pago-icono', ['medio' => $medio, 'claseIcono' => 'fs-4 lh-1 text-primary flex-shrink-0'])
                                    @endif
                                    <span class="flex-grow-1 min-w-0">
                                        <strong>{{ $medio->nombre }}</strong>
                                        @if($opcion['texto'] !== '')
                                            <span class="badge {{ $medio->ajusteGeneral()->esDescuento() ? 'text-bg-success' : 'text-bg-secondary' }} ms-1">{{ $opcion['texto'] }}</span>
                                        @endif
                                        @if($medio->listaDeLogos())
                                            <span class="d-block mt-1">@include('partials.medio-pago-icono', ['medio' => $medio, 'alto' => 24])</span>
                                        @endif
                                        @if($medio->detalle)
                                            <small class="d-block text-muted mt-1 medio-pago-detalle">{!! nl2br(e($medio->detalle)) !!}</small>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('medio_pago_id')
                            <div class="text-danger small mb-3"><i class="bi bi-exclamation-circle"></i> {{ $message }}</div>
                        @enderror
                        @if($mostrarPrecios)
                            {{-- El resumen queda arriba: acá se repite el total del medio elegido, al lado del botón. --}}
                            <div class="d-flex justify-content-between align-items-baseline border rounded px-3 py-2 mb-3 d-none" id="total-elegido" aria-live="polite">
                                <span class="fw-semibold">Total a pagar</span>
                                <span class="fw-bold text-primary fs-5" id="total-elegido-monto"></span>
                            </div>
                        @endif
                        @endif

                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i> Al enviar el pedido, serás redirigido a WhatsApp para completar la comunicación con el vendedor.
                        </div>

                        <div class="d-flex flex-column-reverse flex-sm-row justify-content-sm-between gap-2 mt-2">
                            <a href="{{ route('carrito.index') }}" class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left"></i> Volver al carrito
                            </a>
                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-whatsapp"></i> Enviar pedido por WhatsApp
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-5">
            <div class="card checkout-resumen">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-cart3"></i> Resumen del pedido</h5>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        @foreach($productos as $item)
                            <li class="list-group-item d-flex justify-content-between align-items-start">
                                <div class="ms-2 me-auto">
                                    <div class="fw-bold">{{ $item['linea']->descripcion() }}</div>
                                    <small class="text-muted">Cantidad: {{ $item['cantidad'] }}</small>
                                    @if($avisoEncargue = $item['linea']->avisoDeEncargue())
                                        <div class="aviso-encargue">{{ $avisoEncargue }}</div>
                                    @endif
                                    @if($item['linea']->codigo())
                                        <br><small class="text-muted">Cod: {{ $item['linea']->codigo() }}</small>
                                    @endif
                                </div>
                                @if($mostrarPrecios)
                                    <span class="checkout-subtotal">
                                        {{ App\Support\PrecioAConsultar::importe($item['producto']->moneda ? $item['producto']->moneda->simbolo : '$', $item['subtotal']) }}
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if($mostrarPrecios)
                        {{-- Sin medio elegido, el total de siempre; al elegir uno, el suyo (con su descuento o recargo). --}}
                        <div class="card-footer" data-totales-medio="">
                            @foreach($totalesPorMoneda as $grupo)
                                @php $simbolo = $grupo['moneda'] ? $grupo['moneda']->simbolo : '$'; @endphp
                                <div class="d-flex justify-content-between{{ $loop->first ? '' : ' mt-1' }}">
                                    <strong>{{ $grupo['moneda'] ? 'Total ' . $grupo['moneda']->nombre . ':' : 'Total:' }}</strong>
                                    <strong class="text-primary">{{ App\Support\PrecioAConsultar::importe($simbolo, $grupo['total']) }}</strong>
                                </div>
                            @endforeach
                        </div>
                        @if($totalIncompleto)
                            <div class="small text-muted px-3 pb-2">Sin contar los productos con precio a consultar.</div>
                        @endif
                        @foreach($mediosDePago ?? [] as $opcion)
                            <div class="card-footer d-none" data-totales-medio="{{ $opcion['medio']->id }}">
                                @foreach($opcion['totales'] as $montos)
                                    <div class="{{ $loop->first ? '' : 'mt-2' }}">
                                        @if($montos['ajuste'] != 0)
                                            <div class="d-flex justify-content-between small text-muted">
                                                <span>Subtotal{{ $montos['nombre'] ? ' ' . $montos['nombre'] : '' }}:</span>
                                                <span>{{ $montos['simbolo'] }}{{ number_format($montos['subtotal'], 2, ',', '.') }}</span>
                                            </div>
                                            <div class="d-flex justify-content-between small {{ $montos['ajuste'] < 0 ? 'text-success' : 'text-muted' }}">
                                                <span>{{ $montos['ajuste'] < 0 ? 'Descuento' : 'Recargo' }} por pagar con {{ $opcion['medio']->nombre }}:</span>
                                                <span class="text-nowrap">{{ $montos['ajuste'] < 0 ? '-' : '+' }}{{ $montos['simbolo'] }}{{ number_format(abs($montos['ajuste']), 2, ',', '.') }}</span>
                                            </div>
                                        @endif
                                        <div class="d-flex justify-content-between">
                                            <strong>{{ $montos['nombre'] ? 'Total ' . $montos['nombre'] . ':' : 'Total:' }}</strong>
                                            <strong class="text-primary" data-total-texto>{{ App\Support\PrecioAConsultar::importe($montos['simbolo'], $montos['total']) }}</strong>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@if(!empty($mediosDePago))
@push('styles')
<style>
    .medio-pago-opcion { cursor: pointer; transition: border-color .15s, background-color .15s; }
    .medio-pago-opcion:hover { border-color: var(--bs-primary) !important; }
    .medio-pago-opcion:has(input:checked) { border-color: var(--bs-primary) !important; background: rgba(var(--bs-primary-rgb), .06); }
    .medio-pago-detalle { overflow-wrap: anywhere; }
</style>
@endpush
@push('scripts')
<script>
    // El total del resumen según el medio de pago elegido (ya calculado en el servidor).
    (function () {
        var radios = document.querySelectorAll('input[name="medio_pago_id"]');
        function mostrar() {
            var elegido = document.querySelector('input[name="medio_pago_id"]:checked');
            var id = elegido ? elegido.value : '';
            document.querySelectorAll('[data-totales-medio]').forEach(function (bloque) {
                bloque.classList.toggle('d-none', bloque.getAttribute('data-totales-medio') !== id);
            });
            var caja = document.getElementById('total-elegido');
            var bloque = id ? document.querySelector('[data-totales-medio="' + id + '"]') : null;
            if (caja) {
                var montos = bloque ? Array.prototype.map.call(bloque.querySelectorAll('[data-total-texto]'), function (el) { return el.textContent.trim(); }) : [];
                document.getElementById('total-elegido-monto').textContent = montos.join(' + ');
                caja.classList.toggle('d-none', montos.length === 0);
            }
        }
        radios.forEach(function (r) { r.addEventListener('change', mostrar); });
        mostrar();
    })();
</script>
@endpush
@endif

