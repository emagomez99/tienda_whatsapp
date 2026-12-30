{{--
    Barra para acomodar lo que se ve en el catálogo: el botón "Filtrar" (con un globito
    que cuenta lo elegido), "Ordenar por" a la vista y una fichita con ✕ por cada
    filtro puesto. El botón abre el panel desde la derecha (en el celular, pantalla
    completa) con:
      - los filtros opcionales por característica (Año, Forma, Marca…), del menú o de
        la categoría (App\Support\FiltrosDelCatalogo). Los obligatorios de un menú no
        van acá: están a la vista (components/filtros-cascada), sin ellos no se ve nada;
      - el rango de precio y "Solo con stock" (App\Support\RefinadoDelCatalogo).
    Los filtros por característica cargan por AJAX (script de components/filtros-cascada,
    que busca .filtro-select, #contador-resultados, #total-productos y #btn-limpiar);
    precio, stock y orden viajan en la dirección y recargan la página.
    El botón de abajo dice cuántos productos se van a ver ("Ver 12 productos"), al día
    con cada característica elegida; con precio o stock cambiados aplica eso y recarga,
    y si no, sólo cierra el panel (lo elegido ya se ve aplicado).
--}}
@php
    $refinado = App\Support\RefinadoDelCatalogo::desde(request());
    $cascadaEnPanel = $filtrosDelCatalogo->enPanel();
    $sinParametros = function (array $nombres) {
        $resto = array_diff_key(request()->query(), array_flip(array_merge($nombres, ['page'])));
        return url()->current() . ($resto ? '?' . http_build_query($resto) : '');
    };
    $formatoPrecio = function ($n) { return '$' . number_format($n, 0, ',', '.'); };

    $fichas = [];
    if ($refinado->precioDesde() !== null || $refinado->precioHasta() !== null) {
        $desde = $refinado->precioDesde();
        $hasta = $refinado->precioHasta();
        $fichas[] = [
            $desde !== null && $hasta !== null ? 'De ' . $formatoPrecio($desde) . ' a ' . $formatoPrecio($hasta)
                : ($desde !== null ? 'Desde ' . $formatoPrecio($desde) : 'Hasta ' . $formatoPrecio($hasta)),
            $sinParametros(['precio_desde', 'precio_hasta']),
        ];
    }
    if ($refinado->conStock()) {
        $fichas[] = ['Solo con stock', $sinParametros(['con_stock'])];
    }
@endphp

{{-- Una fila: el buscador a la izquierda (de un tamaño cómodo, no toda la pantalla) y,
     a la derecha como el embudo del panel, Ordenar por y Filtrar. En el celular el
     buscador ocupa la primera línea y los controles bajan. Los ids del buscador los
     usan los scripts de tienda/index y components/filtros-cascada. --}}
<div class="d-flex flex-wrap align-items-center gap-2 mb-2 barra-refinar">
    {{-- Buscador: píldora con la lupa (que también busca) y la ✕ para borrar, adentro. --}}
    <div class="buscador-catalogo me-auto">
        <div class="buscador-pildora">
            <button class="buscador-lupa" type="button" id="btn-buscar" aria-label="Buscar"><i class="bi bi-search"></i></button>
            <input type="search" id="buscar-productos" placeholder="Buscar productos" value="{{ request('buscar') }}" autocomplete="off" aria-label="Buscar productos">
            <button class="buscador-borrar" type="button" id="btn-limpiar-busqueda" style="display: none;" aria-label="Borrar la búsqueda"><i class="bi bi-x-circle-fill"></i></button>
        </div>
        <small class="text-muted ms-3" id="busqueda-contexto" style="display: none;">
            <i class="bi bi-info-circle"></i> Buscando dentro de los productos filtrados
        </small>
    </div>

    @if($cascadaEnPanel)
        <span class="small text-muted" id="contador-resultados" style="display: none;"><span id="total-productos">0</span> productos</span>
    @endif

    <div class="refinar-pildora">
        <i class="bi bi-arrow-down-up" aria-hidden="true"></i>
        <select id="refinar-orden" aria-label="Ordenar por">
            @foreach(App\Support\RefinadoDelCatalogo::ordenes() as $valor => $texto)
                <option value="{{ $valor }}" {{ $refinado->ordenElegido() === $valor ? 'selected' : '' }}>{{ $valor === '' ? 'Ordenar' : $texto }}</option>
            @endforeach
        </select>
    </div>
    <button type="button" class="refinar-pildora refinar-boton" data-bs-toggle="offcanvas" data-bs-target="#panel-refinar" aria-controls="panel-refinar">
        <i class="bi bi-sliders2" aria-hidden="true"></i> Filtros
        <span class="refinar-cuenta {{ $refinado->cantidad() ? '' : 'd-none' }}" id="refinar-globito" data-servidor="{{ $refinado->cantidad() }}">{{ $refinado->cantidad() }}</span>
    </button>
</div>

<div class="d-flex flex-wrap gap-2 mb-3" id="refinar-fichas">
    @foreach($fichas as [$texto, $url])
        <span class="refinar-ficha">
            {{ $texto }}
            <a href="{{ $url }}" title="Quitar este filtro" aria-label="Quitar {{ $texto }}"><i class="bi bi-x"></i></a>
        </span>
    @endforeach
</div>

<div class="offcanvas offcanvas-end panel-refinar" tabindex="-1" id="panel-refinar" aria-labelledby="panel-refinar-titulo">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title" id="panel-refinar-titulo"><i class="bi bi-funnel"></i> Filtrar</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column gap-3">
        @if($cascadaEnPanel)
            @php
                $etiquetasFiltro = $filtrosDelCatalogo->etiquetas();
                $filtrosRequeridos = false;
                $filtrosConfig = $filtrosDelCatalogo->config();
            @endphp
            @include('tienda.partials.selects-cascada', ['enPanel' => true])
        @endif

        @if(App\Models\Configuracion::mostrarPrecios())
        <div>
            <div class="form-label small fw-bold mb-1">Precio</div>
            <div class="d-flex align-items-center gap-2">
                <input type="number" id="refinar-precio-desde" class="form-control" min="0" step="1" placeholder="Desde" value="{{ $refinado->precioDesde() }}" aria-label="Precio desde">
                <span class="text-muted">a</span>
                <input type="number" id="refinar-precio-hasta" class="form-control" min="0" step="1" placeholder="Hasta" value="{{ $refinado->precioHasta() }}" aria-label="Precio hasta">
            </div>
        </div>
        @endif

        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="refinar-con-stock" {{ $refinado->conStock() ? 'checked' : '' }}>
            <label class="form-check-label" for="refinar-con-stock">Solo con stock (para llevar ya)</label>
        </div>
    </div>
    <div class="border-top p-3 d-flex gap-2">
        @if($cascadaEnPanel)
            {{-- El script de los filtros del menú necesita su #btn-limpiar; queda oculto
                 porque "Limpiar" de al lado ya vuelve todo a cero. --}}
            <span id="btn-limpiar" class="d-none"></span>
        @endif
        @php
            $filtrosDelMenu = array_values(array_filter(array_keys(request()->query()), function ($k) { return (bool) preg_match('/^f\d+$/', $k); }));
            // Cuántos se ven ahora (sin los filtros obligatorios de un menú elegidos, todavía no se sabe).
            $totalVisible = (isset($productos) && method_exists($productos, 'total') && empty($filtrosIncompletos)) ? $productos->total() : null;
        @endphp
        <a href="{{ $sinParametros(array_merge(['precio_desde', 'precio_hasta', 'con_stock'], $filtrosDelMenu)) }}" class="btn btn-outline-secondary" id="refinar-limpiar">Limpiar</a>
        <button type="button" class="btn btn-primary flex-grow-1" id="refinar-aplicar" @if($totalVisible !== null) data-total="{{ $totalVisible }}" @endif>
            <i class="bi bi-check2"></i>
            <span id="refinar-aplicar-texto">
                @if($totalVisible === null) Ver productos
                @elseif($totalVisible === 0) No hay productos con estos filtros
                @else Ver {{ $totalVisible }} {{ $totalVisible === 1 ? 'producto' : 'productos' }}
                @endif
            </span>
        </button>
    </div>
</div>

@push('scripts')
<script>
(function () {
    // Precio, stock y orden viajan en la dirección: se arma y se recarga la página.
    function irCon(cambios) {
        var url = new URL(window.location.href);
        Object.keys(cambios).forEach(function (clave) {
            if (cambios[clave] === '' || cambios[clave] === null) url.searchParams.delete(clave);
            else url.searchParams.set(clave, cambios[clave]);
        });
        url.searchParams.delete('page');
        window.location.href = url.toString();
    }

    document.getElementById('refinar-orden').addEventListener('change', function () {
        irCon({ orden: this.value });
    });

    // El botón dice cuántos productos se van a ver. Las características se aplican al
    // elegirlas (components/filtros-cascada avisa el total con "catalogo:productos"); el
    // precio y el stock, al tocarlo: si cambiaron, todavía no se sabe cuántos quedan.
    var boton = document.getElementById('refinar-aplicar');
    var textoBoton = document.getElementById('refinar-aplicar-texto');
    // Con los precios ocultos no hay rango: quedan como campos vacíos.
    var desde = document.getElementById('refinar-precio-desde') || document.createElement('input');
    var hasta = document.getElementById('refinar-precio-hasta') || document.createElement('input');
    var conStock = document.getElementById('refinar-con-stock');
    var inicial = { desde: desde.value, hasta: hasta.value, conStock: conStock.checked };
    var total = boton.dataset.total !== undefined ? parseInt(boton.dataset.total, 10) : null;
    var buscando = false;

    function precioOStockCambiaron() {
        return desde.value !== inicial.desde || hasta.value !== inicial.hasta || conStock.checked !== inicial.conStock;
    }
    function rotular() {
        if (buscando) textoBoton.textContent = 'Buscando…';
        else if (total === null || precioOStockCambiaron()) textoBoton.textContent = 'Ver productos';
        else if (total === 0) textoBoton.textContent = 'No hay productos con estos filtros';
        else textoBoton.textContent = 'Ver ' + total + (total === 1 ? ' producto' : ' productos');
    }
    document.addEventListener('catalogo:productos', function (e) {
        buscando = !!e.detail.cargando;
        if (!buscando) total = e.detail.total;
        rotular();
    });
    [desde, hasta].forEach(function (campo) { campo.addEventListener('input', rotular); });
    conStock.addEventListener('change', rotular);

    boton.addEventListener('click', function () {
        if (precioOStockCambiaron()) {
            irCon({ precio_desde: desde.value, precio_hasta: hasta.value, con_stock: conStock.checked ? '1' : '' });
            return;
        }
        // Lo demás ya se ve aplicado: sólo se cierra el panel.
        var panel = document.getElementById('panel-refinar');
        if (window.bootstrap && bootstrap.Offcanvas) bootstrap.Offcanvas.getOrCreateInstance(panel).hide();
    });

    // Los filtros del menú que van en el panel: una fichita por cada uno elegido, y el
    // globito suma los elegidos a precio y stock.
    var fichas = document.getElementById('refinar-fichas');
    var globito = document.getElementById('refinar-globito');
    var selects = document.querySelectorAll('#panel-refinar .filtro-select');
    if (!selects.length) return;

    function pintar() {
        fichas.querySelectorAll('.ficha-menu').forEach(function (f) { f.remove(); });
        var elegidos = 0;
        selects.forEach(function (select) {
            if (!select.value) return;
            elegidos++;
            var ficha = document.createElement('span');
            ficha.className = 'refinar-ficha ficha-menu';
            ficha.appendChild(document.createTextNode(select.dataset.nombre + ': ' + select.options[select.selectedIndex].text + ' '));
            var quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.className = 'refinar-ficha-quitar';
            quitar.setAttribute('aria-label', 'Quitar ' + select.dataset.nombre);
            quitar.innerHTML = '<i class="bi bi-x"></i>';
            quitar.addEventListener('click', function () {
                select.value = '';
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
            ficha.appendChild(quitar);
            fichas.insertBefore(ficha, fichas.firstChild);
        });
        var total = elegidos + parseInt(globito.dataset.servidor || '0', 10);
        globito.textContent = total;
        globito.classList.toggle('d-none', total === 0);
    }

    selects.forEach(function (select) { select.addEventListener('change', function () { setTimeout(pintar, 0); }); });
    // Los valores se cargan por AJAX al entrar: se repinta cuando llegan.
    var observador = new MutationObserver(function () { pintar(); });
    selects.forEach(function (select) { observador.observe(select, { childList: true }); });
    pintar();
})();
</script>
@endpush
