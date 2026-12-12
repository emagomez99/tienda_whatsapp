@extends('layouts.admin')

@section('title', 'Pedido #' . $pedido->id)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h3 class="mb-1 d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-bag-check"></i> Pedido <span class="text-muted fw-normal">#{{ $pedido->id }}</span></span>
            @include('admin.pedidos.partials.estado-badge')
        </h3>
        <div class="text-muted small">Hecho el {{ $pedido->created_at->format('d/m/Y') }} a las {{ $pedido->created_at->format('H:i') }}</div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <x-ayuda id="ayuda-pedidos" titulo="Cómo funcionan los pedidos">
            @include('admin.ayudas.pedidos')
        </x-ayuda>
        <a href="{{ route('admin.pedidos.index') }}" class="btn btn-outline-secondary" title="Volver">
            <i class="bi bi-arrow-left"></i><span class="d-none d-sm-inline"> Volver</span>
        </a>
    </div>
</div>

@if(session('error_stock'))
<div class="alert alert-danger">
    <i class="bi bi-x-circle"></i> <strong>Stock insuficiente para confirmar el pedido:</strong>
    <ul class="mb-0 mt-1">
        @foreach(session('error_stock') as $e)
            <li>{{ $e }}</li>
        @endforeach
    </ul>
</div>
@endif

@php
    $puedeGestionar = auth()->user()->puede('pedidos.gestionar');
    $porEncargar = $pedido->unidadesPorEncargar();
@endphp
@if($porEncargar > 0)
<div class="alert alert-warning d-flex gap-2">
    <i class="bi bi-hourglass-split"></i>
    <div>
        <strong>Faltan {{ $porEncargar }} {{ $porEncargar === 1 ? 'unidad' : 'unidades' }} que no había en stock.</strong>
        Pedíselas a tu proveedor. Cuando lleguen, sumalas en el producto (Ajustar stock › Ingreso) y tocá <em>Tomar del stock</em> abajo.
    </div>
</div>
@endif

<div class="row g-4">

    {{-- Al costado (arriba en el celular): una tarjeta por tema, como en Tiendanube.
         Qué hacer con el pedido, cómo paga y quién es. --}}
    <div class="col-lg-4 order-lg-2">
        <div class="d-grid gap-3">

            {{-- Estado: los botones que mueven el stock (Confirmar, Cancelar) y, sin
                 moverlo, en qué paso está (sólo los de su etapa). --}}
            <div class="card">
                <div class="card-body">
                    <div class="panel-rotulo mb-2">Estado</div>
                    @if($pedido->esCancelado())
                        <p class="small text-muted mb-0">Está cancelado. Si se había descontado stock, ya volvió.</p>
                    @else
                        @if($puedeGestionar && $estadosDeSuEtapa->count() > 1)
                            <form method="POST" action="{{ route('admin.pedidos.estado', $pedido) }}" class="mb-2">
                                @csrf @method('PATCH')
                                <label for="pedido-estado" class="form-label small mb-1">¿En qué paso está?</label>
                                <select id="pedido-estado" name="pedido_estado_id" class="form-select"
                                        onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                                    @foreach($estadosDeSuEtapa as $opcion)
                                        <option value="{{ $opcion->id }}" {{ $opcion->id === $pedido->pedido_estado_id ? 'selected' : '' }}>{{ $opcion->nombre }}</option>
                                    @endforeach
                                </select>
                                <noscript><button class="btn btn-sm btn-outline-primary mt-2">Cambiar</button></noscript>
                            </form>
                        @endif
                        @if($pedido->esPendiente())
                            <p class="small text-muted mb-2">Revisalo y confirmalo: ahí se descuenta el stock.</p>
                        @endif
                        @if($puedeGestionar)
                            <div class="d-grid gap-2">
                                @if($pedido->esPendiente())
                                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalConfirmar">
                                        <i class="bi bi-check-circle"></i> Confirmar pedido
                                    </button>
                                @endif
                                <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalCancelar">
                                    <i class="bi bi-x-circle"></i> Cancelar pedido
                                </button>
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            {{-- Pago: cuánto, cómo y si ya pagó. --}}
            <div class="card">
                <div class="card-body">
                    <div class="panel-rotulo mb-2">Pago</div>
                    @foreach($pedido->totalesVisibles() as $pt)
                        <div class="fs-5 fw-bold lh-sm">
                            {{ $pt->moneda ? $pt->moneda->simbolo : '$' }}{{ number_format($pt->total, 2, ',', '.') }}
                            @if($pt->moneda)<small class="text-muted fw-normal fs-6">{{ $pt->moneda->codigo }}</small>@endif
                        </div>
                    @endforeach
                    @if($pedido->medio_pago_nombre)
                        @php $ajusteDelPago = $pedido->ajusteDelMedioDePago(); @endphp
                        <div class="mt-2 d-flex flex-wrap align-items-center gap-1">
                            @include('partials.medio-pago-icono', ['medio' => $pedido->medioDePago, 'alto' => 18])
                            <span>{{ $pedido->medio_pago_nombre }}</span>
                            @if(!$ajusteDelPago->esNinguno())
                                <span class="badge {{ $ajusteDelPago->esDescuento() ? 'text-bg-success' : 'text-bg-secondary' }} fw-normal">{{ $ajusteDelPago->texto() }}{{ $ajusteDelPago->esMonto() ? ' por compra' : '' }}</span>
                            @endif
                        </div>
                    @endif
                    {{-- Pagado se marca; sin pagar no se dice nada (es lo normal hasta que paga). --}}
                    @if($puedeGestionar)
                        <form method="POST" action="{{ route('admin.pedidos.pagado', $pedido) }}" class="form-check form-switch m-0 mt-3">
                            @csrf @method('PATCH')
                            <input type="hidden" name="pagado" value="{{ $pedido->estaPagado() ? 0 : 1 }}">
                            <input class="form-check-input" type="checkbox" role="switch" id="pedido-pagado" {{ $pedido->estaPagado() ? 'checked' : '' }}
                                   onchange="this.form.submit()">
                            <label class="form-check-label {{ $pedido->estaPagado() ? '' : 'small text-muted' }}" for="pedido-pagado">
                                @if($pedido->estaPagado())
                                    <span class="fw-semibold text-success">Pagado</span> <span class="small text-muted">el {{ $pedido->pagado_at->format('d/m/Y H:i') }}</span>
                                @else
                                    Marcar como pagado
                                @endif
                            </label>
                        </form>
                    @elseif($pedido->estaPagado())
                        <div class="mt-3 text-success fw-semibold">Pagado <span class="small text-muted fw-normal">el {{ $pedido->pagado_at->format('d/m/Y H:i') }}</span></div>
                    @endif
                </div>
            </div>

            {{-- Cliente: quién es, cómo escribirle y adónde va. --}}
            <div class="card">
                <div class="card-body">
                    <div class="panel-rotulo mb-2">Cliente</div>
                    <div class="fw-semibold">{{ $pedido->nombre }} {{ $pedido->apellido }}</div>
                    @if($pedido->celular)
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                            <span>{{ $pedido->celular }}</span>
                            <a href="https://wa.me/{{ ltrim($pedido->celular, '+') }}" target="_blank" rel="noopener"
                               class="btn btn-sm btn-success py-0 px-2" title="Escribir por WhatsApp">
                                <i class="bi bi-whatsapp"></i> WhatsApp
                            </a>
                        </div>
                    @endif
                    @if($pedido->email)
                        <div class="small text-muted text-break mt-1">{{ $pedido->email }}</div>
                    @endif
                    @if($pedido->direccion || $pedido->localidad || $pedido->provincia || $pedido->cp)
                        <div class="panel-rotulo mt-3 mb-1">Entrega</div>
                        <div>
                            {{ implode(', ', array_filter([$pedido->direccion, $pedido->localidad, $pedido->provincia])) }}
                            @if($pedido->cp)<span class="text-muted">(CP {{ $pedido->cp }})</span>@endif
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>

    {{-- Productos del pedido --}}
    <div class="col-lg-8 order-lg-1">
        @php $editable = ! $pedido->esCancelado(); @endphp
        <div class="card">
            <div class="card-header fw-semibold"><i class="bi bi-list-ul"></i> Productos</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tabla-productos">
                        <thead class="table-light">
                            <tr>
                                <th>Descripción</th>
                                {{-- En el celular el precio de cada uno baja debajo del nombre:
                                     con cuatro columnas había que deslizar para ver el subtotal. --}}
                                <th class="text-end d-none d-sm-table-cell">Precio unit.</th>
                                <th class="text-center">Cantidad</th>
                                <th class="text-end">Subtotal</th>
                                @if($editable)<th style="width:1%"></th>@endif
                            </tr>
                        </thead>
                        <tbody id="tbody-productos">
                        @foreach($pedido->items as $item)
                            <tr>
                                <td>
                                    @if($item->producto)
                                        <a href="{{ route('admin.productos.edit', $item->producto) . '?_back_url=' . urlencode(route('admin.pedidos.show', $pedido)) }}" class="text-decoration-none">
                                            {{ $item->descripcion }}
                                        </a>
                                    @else
                                        {{ $item->descripcion }}
                                        <small class="text-muted">(producto eliminado)</small>
                                    @endif
                                    @if($pedido->esConfirmado() && $item->por_encargar > 0)
                                        @php
                                            $origenDelItem = $item->producto ? $item->origenDeStock() : null;
                                            $hayEnStock = $origenDelItem ? max(0, (int) $origenDelItem->stock) : 0;
                                        @endphp
                                        <div class="small mt-1 d-flex flex-wrap align-items-center gap-2">
                                            <x-insignia icono="bi-hourglass-split" variante="aviso">Faltan {{ $item->por_encargar }}: por encargar</x-insignia>
                                            @if($hayEnStock > 0 && $puedeGestionar)
                                                <form method="POST" action="{{ route('admin.pedidos.productos.tomar-stock', [$pedido, $item]) }}" class="d-inline">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-success py-0">
                                                        <i class="bi bi-box-arrow-in-down"></i> Tomar {{ min($hayEnStock, $item->por_encargar) }} del stock
                                                    </button>
                                                </form>
                                            @elseif($item->producto)
                                                <span class="text-muted">Cuando te llegue, sumalo al stock del producto.</span>
                                            @endif
                                        </div>
                                    @endif
                                    <div class="small text-muted d-sm-none">{{ $item->moneda ? $item->moneda->simbolo : '$' }}{{ number_format($item->precio_unitario, 2, ',', '.') }} c/u</div>
                                </td>
                                <td class="text-end d-none d-sm-table-cell">{{ $item->moneda ? $item->moneda->simbolo : '$' }}{{ number_format($item->precio_unitario, 2, ',', '.') }}</td>
                                <td class="text-center">
                                    @if($editable)
                                        <form method="POST"
                                              action="{{ route('admin.pedidos.productos.update', [$pedido, $item]) }}"
                                              class="d-inline-flex align-items-center gap-1">
                                            @csrf @method('PUT')
                                            <input type="number" name="cantidad" value="{{ $item->cantidad }}"
                                                   min="1" class="form-control form-control-sm text-center" style="width:52px" aria-label="Cantidad">
                                            <button class="btn btn-sm btn-outline-primary" title="Guardar">
                                                <i class="bi bi-check"></i>
                                            </button>
                                        </form>
                                    @else
                                        {{ $item->cantidad }}
                                    @endif
                                </td>
                                <td class="text-end">{{ $item->moneda ? $item->moneda->simbolo : '$' }}{{ number_format($item->subtotal, 2, ',', '.') }}</td>
                                @if($editable)
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-danger"
                                                title="Eliminar"
                                                onclick="confirmarEliminarItem('{{ route('admin.pedidos.productos.destroy', [$pedido, $item]) }}')">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot class="table-light">
                            @if($pedido->tieneAjustePorMedioDePago())
                                {{-- Lo que suman los productos, y el descuento o recargo por cómo paga. --}}
                                <tr class="small">
                                    <td class="d-none d-sm-table-cell"></td>
                                    <td colspan="2" class="text-end text-muted">Subtotal</td>
                                    <td class="text-end text-muted">
                                        @foreach($pedido->totalesVisibles() as $pt)
                                            <div>{{ $pt->moneda ? $pt->moneda->simbolo : '$' }}{{ number_format($pt->subtotal(), 2, ',', '.') }}</div>
                                        @endforeach
                                    </td>
                                    @if($editable)<td></td>@endif
                                </tr>
                                <tr class="small">
                                    <td class="d-none d-sm-table-cell"></td>
                                    <td colspan="2" class="text-end text-muted">Pagando con {{ $pedido->medio_pago_nombre }}</td>
                                    <td class="text-end">
                                        @foreach($pedido->totalesVisibles() as $pt)
                                            <div class="{{ (float) $pt->ajuste < 0 ? 'text-success' : 'text-muted' }}">
                                                {{ (float) $pt->ajuste < 0 ? '-' : '+' }}{{ $pt->moneda ? $pt->moneda->simbolo : '$' }}{{ number_format(abs((float) $pt->ajuste), 2, ',', '.') }}
                                            </div>
                                        @endforeach
                                    </td>
                                    @if($editable)<td></td>@endif
                                </tr>
                            @endif
                            <tr>
                                <td class="d-none d-sm-table-cell"></td>
                                <td colspan="2" class="text-end fw-bold">Total</td>
                                <td class="text-end fw-bold">
                                    @foreach($pedido->totalesVisibles() as $pt)
                                        <div>{{ $pt->moneda ? $pt->moneda->simbolo : '$' }}{{ number_format($pt->total, 2, ',', '.') }}</div>
                                    @endforeach
                                </td>
                                @if($editable)
                                <td class="text-end">
                                    <button type="button" id="btn-nueva-fila" class="btn btn-sm btn-outline-primary" title="Agregar producto">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </td>
                                @endif
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>
{{-- Modal: Confirmar pedido --}}
@if($pedido->esPendiente())
<div class="modal fade" id="modalConfirmar" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title"><i class="bi bi-check-circle text-success"></i> Confirmar pedido</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">¿Confirmás el pedido <strong>#{{ $pedido->id }}</strong> de <strong>{{ $pedido->nombre }} {{ $pedido->apellido }}</strong>?</p>
                <p class="small text-muted mb-0">Se descuenta del stock.</p>
                {{-- Sólo si pasa en este pedido: lo que se pide sin stock y no alcanza. --}}
                @foreach($pedido->items as $item)
                    @php
                        $origenDelItem = $item->producto && $item->producto->por_encargue ? $item->origenDeStock() : null;
                        $faltan = $origenDelItem ? $item->cantidad - max(0, (int) $origenDelItem->stock) : 0;
                    @endphp
                    @if($faltan > 0)
                        <p class="small mb-0 mt-1"><i class="bi bi-hourglass-split text-warning"></i> De «{{ $item->descripcion }}» faltan {{ $faltan }}: quedan por encargar.</p>
                    @endif
                @endforeach
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Volver</button>
                <form method="POST" action="{{ route('admin.pedidos.confirmar', $pedido) }}">
                    @csrf
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-circle"></i> Sí, confirmar
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Modal: Cancelar pedido --}}
@if(! $pedido->esCancelado())
<div class="modal fade" id="modalCancelar" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title"><i class="bi bi-x-circle text-danger"></i> Cancelar pedido</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>¿Cancelás el pedido <strong>#{{ $pedido->id }}</strong>?</p>
                @if($pedido->esConfirmado())
                    <p class="text-muted mb-0"><i class="bi bi-arrow-counterclockwise"></i> Lo que se descontó vuelve al stock.</p>
                @endif
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Volver</button>
                <form method="POST" action="{{ route('admin.pedidos.cancelar', $pedido) }}">
                    @csrf
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-x-circle"></i> Sí, cancelar
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Modal: Eliminar ítem --}}
@if($editable)
<div class="modal fade" id="modalEliminarItem" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title"><i class="bi bi-trash text-danger"></i> Eliminar ítem</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>¿Eliminás este ítem del pedido?</p>
                @if($pedido->esConfirmado())
                    <p class="text-muted mb-0"><i class="bi bi-arrow-counterclockwise"></i> Lo que se descontó de este ítem vuelve al stock.</p>
                @else
                    <p class="text-muted mb-0"><i class="bi bi-info-circle"></i> El pedido todavía no descontó stock: no cambia nada en el stock.</p>
                @endif
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Volver</button>
                <form id="formEliminarItem" method="POST">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash"></i> Sí, eliminar
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function confirmarEliminarItem(url) {
    document.getElementById('formEliminarItem').action = url;
    new bootstrap.Modal(document.getElementById('modalEliminarItem')).show();
}
</script>
@endpush
@endif

@if($editable)
@push('scripts')
<script>
(function () {
    var urlBuscar  = '{{ route('admin.productos.buscar') }}';
    var urlAdd     = '{{ route('admin.pedidos.productos.add', $pedido) }}';
    var csrfToken  = '{{ csrf_token() }}';
    var tbody      = document.getElementById('tbody-productos');

    function escaparHtml(texto) {
        var div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    }

    function initFila(fila) {
        var inputBuscar = fila.querySelector('.fila-buscar');
        var inputId     = fila.querySelector('.fila-id');
        var inputCant   = fila.querySelector('.fila-cantidad');
        var dropdown    = fila.querySelector('.fila-dropdown');
        var btnOk       = fila.querySelector('.btn-fila-ok');
        var btnCancel   = fila.querySelector('.btn-fila-cancel');
        var timer       = null;

        function posicionarDropdown() {
            var rect = inputBuscar.getBoundingClientRect();
            var maxH = 240;
            var spaceBelow = window.innerHeight - rect.bottom;
            dropdown.style.left  = rect.left + 'px';
            dropdown.style.width = Math.max(rect.width, 340) + 'px';
            if (spaceBelow < maxH + 8) {
                dropdown.style.top    = 'auto';
                dropdown.style.bottom = (window.innerHeight - rect.top + 2) + 'px';
            } else {
                dropdown.style.top    = (rect.bottom + 2) + 'px';
                dropdown.style.bottom = 'auto';
            }
        }

        inputBuscar.addEventListener('input', function () {
            clearTimeout(timer);
            inputId.value = '';
            inputId.dataset.variante = '';
            btnOk.disabled = true;
            var q = this.value.trim();
            if (q.length < 2) { dropdown.style.display = 'none'; return; }
            timer = setTimeout(function () {
                fetch(urlBuscar + '?q=' + encodeURIComponent(q))
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        dropdown.innerHTML = '';
                        if (data.length === 0) {
                            dropdown.innerHTML = '<div class="list-group-item text-muted small">Sin resultados</div>';
                            posicionarDropdown();
                            dropdown.style.display = 'block';
                            return;
                        }
                        data.forEach(function (p) {
                            var item = document.createElement('button');
                            item.type = 'button';
                            item.className = 'list-group-item list-group-item-action py-2';
                            var stockTxt  = p.stock !== null ? ' · stock: ' + p.stock : ' · por encargue';
                            var codigoTxt = p.codigo ? ' <small class="text-muted">(' + escaparHtml(p.codigo) + ')</small>' : '';
                            item.innerHTML = '<span class="fw-semibold">' + escaparHtml(p.descripcion) + '</span>' + codigoTxt +
                                '<br><small class="text-muted">$' + parseFloat(p.precio).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + stockTxt + '</small>';
                            item.addEventListener('click', function () {
                                inputBuscar.value = p.descripcion;
                                inputId.value     = p.id;
                                inputId.dataset.variante = p.variante_id ? String(p.variante_id) : '';   // Talle M…
                                btnOk.disabled    = false;
                                dropdown.style.display = 'none';
                                inputCant.focus();
                            });
                            dropdown.appendChild(item);
                        });
                        posicionarDropdown();
                        dropdown.style.display = 'block';
                    });
            }, 250);
        });

        document.addEventListener('click', function (e) {
            if (!dropdown.contains(e.target) && e.target !== inputBuscar) {
                dropdown.style.display = 'none';
            }
        });

        btnOk.addEventListener('click', function () {
            if (!inputId.value) { inputBuscar.focus(); return; }
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = urlAdd;
            form.innerHTML =
                '<input type="hidden" name="_token" value="' + csrfToken + '">' +
                '<input type="hidden" name="producto_id" value="' + inputId.value + '">' +
                '<input type="hidden" name="variante_id" value="' + (inputId.dataset.variante || '') + '">' +
                '<input type="hidden" name="cantidad" value="' + inputCant.value + '">';
            document.body.appendChild(form);
            form.submit();
        });

        btnCancel.addEventListener('click', function () {
            fila.remove();
        });

        inputBuscar.focus();
    }

    document.getElementById('btn-nueva-fila').addEventListener('click', function () {
        var cols = 5;
        var tr = document.createElement('tr');
        tr.className = 'table-primary';
        tr.innerHTML =
            '<td class="py-2 ps-3">' +
                '<div class="position-relative">' +
                    '<input type="text" class="form-control form-control-sm fila-buscar" placeholder="Buscar por nombre o código..." autocomplete="off">' +
                    '<input type="hidden" class="fila-id">' +
                    '<div class="fila-dropdown list-group shadow" style="position:fixed;z-index:1055;display:none;min-width:min(340px, 90vw);max-height:240px;overflow-y:auto;"></div>' +
                '</div>' +
            '</td>' +
            '<td class="d-none d-sm-table-cell"></td>' +
            '<td class="text-center py-2">' +
                '<input type="number" class="form-control form-control-sm text-center fila-cantidad" value="1" min="1" style="width:52px">' +
            '</td>' +
            '<td></td>' +
            '<td class="text-end py-2">' +
                '<div class="d-flex justify-content-end gap-1">' +
                    '<button type="button" class="btn btn-sm btn-success btn-fila-ok" disabled title="Confirmar"><i class="bi bi-check-lg"></i></button>' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary btn-fila-cancel" title="Cancelar"><i class="bi bi-x-lg"></i></button>' +
                '</div>' +
            '</td>';
        tbody.appendChild(tr);
        initFila(tr);
    });
})();
</script>
@endpush
@endif

@endsection
