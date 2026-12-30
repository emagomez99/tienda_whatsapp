@extends('layouts.app')

@section('title', 'Carrito')

@section('content')
<div class="container py-4">

    <div class="d-flex align-items-center gap-2 mb-4">
        <h3 class="tienda-titulo"><i class="bi bi-cart3"></i> Mi Carrito</h3>
        @if(!empty($productos))
            <span class="badge bg-secondary rounded-pill">{{ count($productos) }}</span>
        @endif
    </div>

    @if(!empty($ajustes))
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Tu carrito cambió:</strong>
            <ul class="mb-0 mt-1">
                @foreach($ajustes as $ajuste)
                    <li>{{ $ajuste }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(empty($productos))
        <div class="tienda-vacio">
            <span class="tienda-vacio-icono"><i class="bi bi-cart-x"></i></span>
            <p class="text-muted mb-3">Tu carrito está vacío.</p>
            <a href="{{ route('tienda.index') }}" class="btn btn-primary">
                <i class="bi bi-arrow-left"></i> Ver productos
            </a>
        </div>
    @else
        <div class="row g-4 align-items-start">

            {{-- Columna de items --}}
            <div class="col-lg-8">
                <div class="d-flex flex-column gap-3">
                    @foreach($productos as $item)
                        @php
                            $prod = $item['producto'];
                            // Identifica la línea en el DOM: el producto, o el producto y su
                            // variante ("12-5"): la remera M y la L son dos filas.
                            $fila = $item['clave'];
                            $param = $item['linea']->parametros();
                        @endphp
                        <div class="card" id="fila-{{ $fila }}">
                            <div class="card-body p-3">
                                <div class="ci-grid">

                                    {{-- Imagen: lleva a la ficha, igual que el nombre. --}}
                                    <a href="{{ $prod->url() }}" class="ci-img overflow-hidden d-flex align-items-center justify-content-center" title="Ver {{ $prod->descripcion }}">
                                        <img src="{{ $prod->imagen_url ?? '/img/no-image.svg' }}"
                                             alt="{{ $prod->descripcion }}"
                                             class="img-contenida"
                                             onerror="this.onerror=null;this.src='/img/no-image.svg';">
                                    </a>

                                    {{-- Nombre y código --}}
                                    <div class="ci-name">
                                        <a href="{{ $prod->url() }}" class="ci-nombre fw-semibold lh-sm d-block">{{ $prod->descripcion }}</a>
                                        @if($item['variante'])
                                            <span class="badge text-bg-light border fw-normal">{{ $item['variante']->nombreDetallado() }}</span>
                                        @endif
                                        @if($item['linea']->codigo())
                                            <small class="text-muted">{{ $item['linea']->codigo() }}</small>
                                        @endif
                                        @if($prod->etiquetasPublicas->isNotEmpty())
                                            <div class="mt-1">
                                                <button class="btn btn-link btn-sm p-0 text-muted text-decoration-none"
                                                        type="button"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#detalle-{{ $fila }}">
                                                    <i class="bi bi-tags"></i>
                                                    <small>Ver características</small>
                                                </button>
                                                <div class="collapse mt-1" id="detalle-{{ $fila }}">
                                                    <div class="d-flex flex-wrap gap-1">
                                                        @foreach(App\Models\Producto::agruparCaracteristicas($prod->etiquetasPublicas) as $caracteristica)
                                                            <span class="tienda-chip">
                                                                {{ $caracteristica['etiqueta']->nombre }}: {{ $caracteristica['texto'] }}
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    {{-- Precio unitario --}}
                                    @if($mostrarPrecios)
                                        <div class="ci-price text-center">
                                            <div class="text-muted small">Precio</div>
                                            @if($item['linea']->precioAnterior() !== null)
                                                <div class="small text-muted cifras"><del>{{ $prod->moneda ? $prod->moneda->simbolo : '$' }}{{ number_format($item['linea']->precioAnterior(), 2, ',', '.') }}</del></div>
                                            @endif
                                            <div class="small cifras">{{ App\Support\PrecioAConsultar::importe($prod->moneda ? $prod->moneda->simbolo : '$', $item['precio']) }}</div>
                                        </div>
                                    @endif

                                    {{-- Cantidad --}}
                                    <div class="ci-qty qty-control selector-cantidad selector-cantidad-chico d-flex align-items-center"
                                         data-producto-id="{{ $fila }}"
                                         data-url="{{ route('carrito.actualizar', ['producto' => $prod] + $param) }}"
                                         data-stock-url="{{ route('carrito.stock', ['producto' => $prod] + $param) }}"
                                         {{-- Con los precios ocultos no se manda el número: el JS sólo lo usa
                                              para reescribir el subtotal y el total, que en ese caso ni existen. --}}
                                         data-precio="{{ $mostrarPrecios ? $item['precio'] : 0 }}"
                                         data-stock="{{ $item['variante'] ? $item['variante']->stock : ($prod->stock ?? '') }}"
                                         data-moneda-id="{{ $prod->moneda_id ?? '' }}"
                                         data-moneda-simbolo="{{ $prod->moneda ? $prod->moneda->simbolo : '$' }}"
                                         data-moneda-nombre="{{ $prod->moneda ? $prod->moneda->nombre : '' }}">
                                        <button type="button"
                                                class="btn btn-outline-secondary btn-sm btn-decrement"
                                                {{ $item['cantidad'] <= 1 ? 'disabled' : '' }}>
                                            <i class="bi bi-dash"></i>
                                        </button>
                                        <input type="number"
                                               value="{{ $item['cantidad'] }}"
                                               min="1"
                                               data-encargue="{{ $prod->por_encargue ? 1 : 0 }}"
                                               data-en-stock="{{ max(0, (int) $item['linea']->origen()->stock) }}"
                                               data-aviso-siempre
                                               class="form-control form-control-sm text-center qty-input mx-1">
                                        <button type="button"
                                                class="btn btn-outline-secondary btn-sm btn-increment">
                                            <i class="bi bi-plus"></i>
                                        </button>
                                    </div>

                                    {{-- Subtotal --}}
                                    @if($mostrarPrecios)
                                        <div class="ci-sub fw-semibold" id="subtotal-{{ $fila }}">
                                            {{ App\Support\PrecioAConsultar::importe($prod->moneda ? $prod->moneda->simbolo : '$', $item['subtotal']) }}
                                        </div>
                                    @endif

                                    {{-- Eliminar --}}
                                    <form class="ci-del" action="{{ route('carrito.eliminar', ['producto' => $prod] + $param) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="btn btn-link text-danger p-0"
                                                title="Eliminar">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>

                                </div>

                                <div class="qty-feedback text-warning-emphasis small mt-1"></div>
                                {{-- "2 en stock · 1 por encargue": de entrada, y al cambiar la cantidad (partials/encargue-js). --}}
                                @php $avisoEncargue = $item['linea']->avisoDeEncargue(); @endphp
                                <div class="aviso-encargue {{ $avisoEncargue ? '' : 'd-none' }}" aria-live="polite">{{ $avisoEncargue }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-3 text-center text-lg-start">
                    <a href="{{ route('tienda.index') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i> Seguir comprando
                    </a>
                </div>
            </div>

            {{-- Resumen del pedido --}}
            <div class="col-lg-4">
                <div class="card carrito-resumen">
                    <div class="card-body p-4">
                        <h5 class="fw-semibold mb-3">Resumen del pedido</h5>

                        @if($mostrarPrecios)
                            <div id="total-carrito" class="mb-4">
                                @foreach($totalesPorMoneda as $grupo)
                                    @php $simbolo = $grupo['moneda'] ? $grupo['moneda']->simbolo : '$'; @endphp
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">{{ $grupo['moneda'] ? $grupo['moneda']->nombre : 'Total' }}</span>
                                        <span class="fw-bold text-primary carrito-total">{{ App\Support\PrecioAConsultar::importe($simbolo, $grupo['total']) }}</span>
                                    </div>
                                @endforeach
                            </div>
                            @if($totalIncompleto)
                                <div class="small text-muted mt-n3 mb-3">Sin contar los productos con precio a consultar.</div>
                            @endif
                            @if(!empty($descuentosPorPago))
                                {{-- Se elige cómo pagar en el paso siguiente: acá sólo se avisa que conviene. --}}
                                <div class="small text-success mt-n3 mb-3">
                                    @foreach($descuentosPorPago as $texto)
                                        <div><i class="bi bi-tag"></i> {{ $texto }}</div>
                                    @endforeach
                                    <div class="text-muted">Elegís cómo pagar en el paso siguiente.</div>
                                </div>
                            @endif
                        @endif

                        <a href="{{ route('carrito.checkout') }}" class="btn btn-success w-100 py-2">
                            <i class="bi bi-whatsapp me-1"></i> Finalizar pedido
                        </a>

                        <form action="{{ route('carrito.vaciar') }}" method="POST" class="mt-2"
                              data-confirmar="¿Vaciar el carrito?"
                              data-confirmar-detalle="Se quitan todos los productos que agregaste."
                              data-confirmar-boton="Sí, vaciar">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-link text-danger w-100 btn-sm">
                                <i class="bi bi-trash"></i> Vaciar carrito
                            </button>
                        </form>
                    </div>
                </div>
            </div>

        </div>
    @endif
</div>

@if(!empty($productos))
{{-- La grilla de cada fila (.ci-*) está en public/css/tienda.css. --}}
<script>
(function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    let timers = {};

    function enviarActualizacion(control, nuevaCantidad) {
        const url = control.dataset.url;
        const precio = parseFloat(control.dataset.precio);
        const productoId = control.dataset.productoId;
        const input = control.querySelector('.qty-input');
        const feedback = control.closest('.card-body').querySelector('.qty-feedback');
        const btnDec = control.querySelector('.btn-decrement');

        input.value = nuevaCantidad;
        btnDec.disabled = nuevaCantidad <= 1;
        feedback.textContent = '';
        if (window.avisarEncargue) window.avisarEncargue(input);

        clearTimeout(timers[productoId]);
        timers[productoId] = setTimeout(function () {
            const body = new URLSearchParams();
            body.append('_method', 'PUT');
            body.append('cantidad', nuevaCantidad);

            fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: body.toString(),
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                const cantidadFinal = data.cantidad;
                input.value = cantidadFinal;
                btnDec.disabled = cantidadFinal <= 1;
                if (window.avisarEncargue) window.avisarEncargue(input);

                const subtotalEl = document.getElementById('subtotal-' + productoId);
                if (subtotalEl) {
                    const simbolo = control.dataset.monedaSimbolo || '$';
                    subtotalEl.textContent = importe(simbolo, precio * cantidadFinal);
                }
                recalcularTotal();

                if (typeof updateCartBadge === 'function') {
                    updateCartBadge(data.cantidad_carrito);
                }

                if (data.warning) {
                    feedback.textContent = '⚠ ' + data.warning;
                }
            })
            .catch(function () {
                feedback.textContent = 'Error al actualizar.';
            });
        }, 400);
    }

    function recalcularTotal() {
        var grupos = {};
        document.querySelectorAll('.qty-control').forEach(function (control) {
            var precio   = parseFloat(control.dataset.precio);
            var monedaId = control.dataset.monedaId || '0';
            var simbolo  = control.dataset.monedaSimbolo || '$';
            var nombre   = control.dataset.monedaNombre || 'Total';
            var cantidad = parseInt(control.querySelector('.qty-input').value) || 1;
            if (!grupos[monedaId]) {
                grupos[monedaId] = { simbolo: simbolo, nombre: nombre, total: 0 };
            }
            grupos[monedaId].total += precio * cantidad;
        });
        var elTotal = document.getElementById('total-carrito');
        if (elTotal) {
            var html = '';
            Object.values(grupos).forEach(function (g) {
                html += '<div class="d-flex justify-content-between mb-1">' +
                    '<span class="text-muted">' + g.nombre + '</span>' +
                    '<span class="fw-bold text-primary carrito-total">' + importe(g.simbolo, g.total) + '</span>' +
                    '</div>';
            });
            elTotal.innerHTML = html;
        }
    }

    // Como PrecioAConsultar::importe: sin precio no se muestra en cero.
    function importe(simbolo, n) {
        return n > 0 ? simbolo + formatNum(n) : @json(App\Support\PrecioAConsultar::TEXTO_CORTO);
    }

    function formatNum(n) {
        var parts = n.toFixed(2).split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return parts.join(',');
    }

    document.querySelectorAll('.qty-control').forEach(function (control) {
        const input = control.querySelector('.qty-input');
        const btnDec = control.querySelector('.btn-decrement');
        const btnInc = control.querySelector('.btn-increment');
        const productoId = control.dataset.productoId;
        const feedback = control.closest('.card-body').querySelector('.qty-feedback');

        btnDec.addEventListener('click', function () {
            const actual = parseInt(input.value) || 1;
            if (actual > 1) enviarActualizacion(control, actual - 1);
        });

        btnInc.addEventListener('click', function () {
            const actual = parseInt(input.value) || 1;
            const nuevaCantidad = actual + 1;

            fetch(control.dataset.stockUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.stock !== null && nuevaCantidad > data.stock) {
                    feedback.textContent = '⚠ Stock máximo: ' + data.stock;
                } else {
                    feedback.textContent = '';
                    enviarActualizacion(control, nuevaCantidad);
                }
            })
            .catch(function () {
                enviarActualizacion(control, nuevaCantidad);
            });
        });

        input.addEventListener('change', function () {
            const nuevaCantidad = parseInt(input.value) || 1;
            enviarActualizacion(control, nuevaCantidad);
        });
    });
})();
</script>
@endif
@endsection
