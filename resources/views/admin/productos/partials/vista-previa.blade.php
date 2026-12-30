{{--
    Vista previa en vivo de cómo queda el producto en el listado de la tienda.
    Compartida por el alta y la edición; $producto viene sólo en edición.

    Replica la card de tienda/partials/productos-grid.blade.php y sus reglas: qué
    badge lleva según stock y encargue, si se muestra el precio, y si el producto
    aparece o no en la tienda (Producto::scopeVisiblesEnTienda). Es sólo una ayuda
    visual: lo que vale es lo que guarda el servidor.

    Lee los campos del formulario por id y nombre, así que si se renombran en las
    vistas hay que actualizar el script de abajo.
--}}
@php
    $productoPrevio = isset($producto) ? $producto : null;
    $colorTienda    = App\Models\Configuracion::colorPrimario();
@endphp
<div class="vista-previa-producto" id="vista-previa-producto"
     style="--preview-primario: {{ $colorTienda->hex() }}; --preview-primario-texto: {{ $colorTienda->textoLegible()->hex() }}; --preview-primario-tinta: {{ $colorTienda->legibleSobreBlanco()->hex() }};">
    <div class="small text-muted mb-2"><i class="bi bi-eye"></i> Así se ve en la tienda</div>

    <div id="vp-aviso" class="alert alert-warning small py-2 px-3 mb-2 d-none">
        <i class="bi bi-eye-slash me-1"></i><span id="vp-aviso-texto"></span>
    </div>

    {{-- La tienda es clara: su vista previa también, aunque el panel esté en modo oscuro. --}}
    <div class="card vp-card" id="vp-card" data-bs-theme="light">
        {{-- Las fotos de la galería, en su orden: con varias se deslizan como en la tienda. --}}
        <div class="position-relative vp-fotos" id="vp-fotos" style="height: 170px;" data-fotos>
            <div class="fotos-lista" id="vp-fotos-lista"></div>
            <button type="button" class="fotos-flecha anterior d-none" aria-label="Foto anterior" disabled><i class="bi bi-chevron-left"></i></button>
            <button type="button" class="fotos-flecha siguiente d-none" aria-label="Foto siguiente"><i class="bi bi-chevron-right"></i></button>
            <div class="fotos-puntos d-none" id="vp-fotos-puntos" aria-hidden="true"></div>
            <span id="vp-encargue" class="badge bg-warning text-dark position-absolute d-none" style="top: 9px; left: 9px; font-size: .72rem;">
                <i class="bi bi-clock"></i> Por encargue
            </span>
            <div id="vp-agotado" class="vp-agotado d-none"><span>Sin stock</span></div>
        </div>
        <div class="card-body d-flex flex-column px-3 pt-3 pb-2">
            <h6 class="vp-nombre mb-2" id="vp-nombre"></h6>
            <div class="d-flex flex-wrap gap-1 mb-2" id="vp-etiquetas"></div>
            <div class="text-muted mb-2" id="vp-especificaciones" style="font-size: .78rem; line-height: 1.6;"></div>
            @if(App\Models\Configuracion::mostrarPrecios())
                <div class="mt-auto pt-1">
                    <div class="small lh-1 d-none" id="vp-oferta"><del class="text-muted" id="vp-precio-anterior"></del> <span class="badge text-bg-success" id="vp-ahorro"></span></div>
                    <span class="fs-5 fw-bold vp-precio" id="vp-precio"></span>
                </div>
            @else
                <div class="mt-auto pt-1 small text-muted fst-italic">Los precios están ocultos en la tienda.</div>
            @endif
        </div>
        <div class="card-footer border-0 bg-transparent px-3 pb-3 pt-1">
            <span id="vp-boton-agregar" class="btn btn-sm w-100 vp-boton"><i class="bi bi-cart-plus"></i> Agregar</span>
            <span id="vp-boton-agotado" class="btn btn-light btn-sm w-100 text-muted d-none" style="border: 1px solid #e9ecef; pointer-events: none;">
                <i class="bi bi-x-circle me-1"></i> Sin stock
            </span>
        </div>
    </div>
</div>

@push('styles')
<style>
    .vista-previa-producto { position: sticky; top: 76px; }
    .vp-card { border: none; border-radius: 14px; overflow: hidden; box-shadow: 0 1px 6px rgba(0,0,0,.07); }
    .vp-card.vp-oculto { opacity: .45; }
    .vp-nombre { font-weight: 600; line-height: 1.35; min-height: 1.35em; word-break: break-word; }
    .vp-precio { color: var(--preview-primario); }
    .vp-precio.vp-sin-precio { color: #6c757d; font-size: 1rem !important; font-weight: 600 !important; }
    .vp-boton { background: var(--preview-primario); color: var(--preview-primario-texto); pointer-events: none; }
    .vp-agotado {
        position: absolute; inset: 0; background: rgba(255,255,255,.6);
        display: flex; align-items: center; justify-content: center;
    }
    .vp-agotado span { background: rgba(0,0,0,.48); color: #fff; padding: .25rem .9rem; border-radius: 4px; }
    .vp-etiqueta { background: rgba(13,202,240,.12); color: #0a6a77; font-size: .7rem; }
    /* Las fotos que se deslizan: las mismas reglas que la tarjeta de la tienda (tienda.css). */
    .vp-fotos .fotos-lista {
        display: flex; height: 100%; overflow-x: auto; overflow-y: hidden;
        scroll-snap-type: x mandatory; overscroll-behavior-x: contain; scrollbar-width: none;
    }
    .vp-fotos .fotos-lista::-webkit-scrollbar { display: none; }
    .vp-fotos .fotos-foto { flex: 0 0 100%; height: 100%; scroll-snap-align: start; scroll-snap-stop: always; }
    .vp-fotos .fotos-foto img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
    .vp-fotos .fotos-flecha {
        position: absolute; top: 50%; transform: translateY(-50%); z-index: 2;
        width: 28px; height: 28px; padding: 0; display: flex; align-items: center; justify-content: center;
        border: 1px solid #e7e9ee; border-radius: 50%; background: rgba(255,255,255,.92); color: #1d2433;
        opacity: 0; transition: opacity .2s;
    }
    .vp-fotos .fotos-flecha.anterior { left: 6px; }
    .vp-fotos .fotos-flecha.siguiente { right: 6px; }
    .vp-card:hover .fotos-flecha:not(:disabled), .vp-fotos .fotos-flecha:focus-visible { opacity: 1; }
    .vp-fotos .fotos-flecha:disabled { pointer-events: none; }
    .vp-fotos .fotos-flecha.d-none { display: none; }
    .vp-fotos .fotos-puntos { position: absolute; left: 0; right: 0; bottom: 6px; display: flex; justify-content: center; gap: 5px; pointer-events: none; }
    .vp-fotos .fotos-puntos.d-none { display: none; }
    .vp-fotos .fotos-puntos span { width: 6px; height: 6px; border-radius: 3px; background: rgba(29,36,51,.25); transition: width .2s, background .2s; }
    .vp-fotos .fotos-puntos span.activo { width: 14px; background: var(--preview-primario-tinta); }
    .vp-agotado { pointer-events: none; }
</style>
@endpush

@push('scripts')
@include('partials.fotos-deslizables-js')
<script>
(function () {
    var form = document.getElementById('form-producto');
    if (!form) return;

    // Datos del servidor que el formulario no tiene.
    var DATOS = {
        etiquetasVisibles: @json($etiquetas->where('visible_usuarios', true)->pluck('id')->map(function ($id) { return (string) $id; })->values()),
        // Valores ocultos desde el panel, por etiqueta, en su forma normalizada
        // (EtiquetaValor::normalizar): tampoco se muestran en la tienda.
        valoresOcultos: @json(App\Models\EtiquetaValor::where('visible', false)->get(['etiqueta_id', 'normalizado'])->groupBy('etiqueta_id')->map(function ($valores) { return $valores->pluck('normalizado'); })),
        simbolos: @json($monedas->mapWithKeys(function ($m) { return [$m->id => $m->simbolo]; })),
        mostrarSinStock: @json(App\Models\Configuracion::mostrarProductosSinStock()),
        // En edición el stock no es un campo: se ajusta con movimientos.
        stockGuardado: @json($productoPrevio ? (int) $productoPrevio->stock : null)
    };

    var el = function (id) { return document.getElementById(id); };

    function texto(valor) {
        var span = document.createElement('span');
        span.textContent = valor;
        return span.innerHTML;
    }

    // Mismo formato que Producto::getPrecioConMonedaAttribute: $4.500,00.
    function formatearPrecio(numero, simbolo) {
        return simbolo + numero.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function precio() {
        var margen = el('modo-margen');
        if (margen && margen.checked) {
            var calculado = el('precio-calculado');
            return calculado ? calculado.textContent.trim() : '—';
        }
        var moneda  = el('moneda_id');
        var simbolo = moneda && moneda.value && DATOS.simbolos[moneda.value] ? DATOS.simbolos[moneda.value] : '$';
        var valor   = parseFloat((el('precio') || {}).value);
        var consultar = el('modo-consultar');
        if (consultar && consultar.checked) return formatearPrecio(0, simbolo);
        return valor > 0 ? formatearPrecio(valor, simbolo) : '—';   // todavía no lo escribió
    }

    // Las fotos en el orden de la galería (partials/galeria): la primera es la principal.
    function fotos() {
        var lista = Array.prototype.map.call(form.querySelectorAll('#galeria-items .galeria-item img'), function (img) {
            return img.getAttribute('src');
        });
        return lista.length ? lista : ['/img/no-image.svg'];
    }

    // Se rearma sólo si cambiaron las fotos: si no, cada clic (las flechas también)
    // la volvería a la primera.
    var fotosPintadas = null;
    function pintarFotos() {
        var lista = fotos();
        if (lista.join('\n') === fotosPintadas) return;
        fotosPintadas = lista.join('\n');

        var tira = el('vp-fotos-lista'), puntos = el('vp-fotos-puntos');
        tira.innerHTML = '';
        puntos.innerHTML = '';
        lista.forEach(function (src) {
            var foto = document.createElement('div');
            foto.className = 'fotos-foto';
            var img = document.createElement('img');
            img.alt = '';
            img.onerror = function () { this.onerror = null; this.src = '/img/no-image.svg'; };
            img.src = src;
            foto.appendChild(img);
            tira.appendChild(foto);
            puntos.appendChild(document.createElement('span'));
        });
        tira.scrollLeft = 0;

        var varias = lista.length > 1;
        el('vp-fotos').querySelectorAll('.fotos-flecha, .fotos-puntos').forEach(function (parte) {
            parte.classList.toggle('d-none', !varias);
        });
        window.fotosDeslizables.pintar(el('vp-fotos'));
    }

    function stock() {
        // Con variantes, el stock es la suma de las que se venden (Producto::recalcularStockDeVariantes).
        var variantes = form.querySelectorAll('#variantes-filas tr');
        if (variantes.length) {
            var suma = 0;
            variantes.forEach(function (fila) {
                var activa = fila.querySelector('.variante-activa');
                var cantidad = parseInt((fila.querySelector('.variante-stock') || {}).value, 10);
                if ((!activa || activa.checked) && !isNaN(cantidad)) suma += cantidad;
            });
            return suma;
        }
        if (DATOS.stockGuardado !== null) return DATOS.stockGuardado;
        var valor = parseInt((el('stock') || {}).value, 10);
        return isNaN(valor) ? 0 : valor;
    }

    function etiquetas() {
        var html = '';
        // Cada fila es una etiqueta (ver partials/etiquetas): su id y nombre van en la fila.
        // Con varios valores (fichitas), van juntos: "Talle: S, M, L".
        form.querySelectorAll('.etiqueta-row').forEach(function (fila) {
            var id = fila.dataset.etiquetaId;
            if (!id || DATOS.etiquetasVisibles.indexOf(id) === -1) return;
            var ocultos = DATOS.valoresOcultos[id] || [];
            var campos = Array.prototype.slice.call(fila.querySelectorAll('.etiqueta-valor-chip, .etiqueta-valor'));
            var lista = campos.map(function (c) { return c.value.trim(); }).filter(function (v) {
                return v !== '' && ocultos.indexOf(v.replace(/\s+/g, ' ').toLowerCase()) === -1;
            });
            if (!lista.length) return;
            html += '<span class="badge fw-normal vp-etiqueta">' + texto(fila.dataset.nombre) + ': ' + texto(lista.join(', ')) + '</span>';
        });
        return html;
    }

    function especificaciones() {
        var html = '';
        form.querySelectorAll('.especificacion-row').forEach(function (fila) {
            var clave = fila.querySelector('.especificacion-clave');
            var valor = fila.querySelector('.especificacion-valor');
            if (!clave || !valor || !clave.value.trim() || !valor.value.trim()) return;
            html += texto(clave.value.trim()) + ': <strong>' + texto(valor.value.trim()) + '</strong><br>';
        });
        return html;
    }

    function actualizar() {
        var nombre      = (el('descripcion') || {}).value || '';
        var disponible  = el('disponible') ? el('disponible').checked : true;
        var porEncargue = el('por_encargue') ? el('por_encargue').checked : false;
        var conStock    = stock() > 0;
        var sePuedePedir = disponible && (conStock || porEncargue);   // Producto::estaDisponible

        el('vp-nombre').innerHTML = nombre.trim() ? texto(nombre) : '<span class="text-muted fw-normal fst-italic">Nombre del producto</span>';
        pintarFotos();
        el('vp-etiquetas').innerHTML = etiquetas();
        el('vp-especificaciones').innerHTML = especificaciones();
        if (el('vp-precio')) {
            // Con precio con descuento (menor que el de venta): el de venta tachado y la oferta.
            var lista = precio();
            var oferta = parseFloat((el('precio_oferta') || {}).value);
            var numeroLista = parseFloat(lista.replace(/[^\d,]/g, '').replace(',', '.'));
            var hayOferta = !isNaN(oferta) && oferta > 0 && !isNaN(numeroLista) && oferta < numeroLista;
            var simbolo = lista.replace(/[\d.,\s]+$/, '') || '$';
            // Con "Consultar", la tienda dice "Consultar precio" (App\Support\PrecioAConsultar).
            var sinPrecio = !hayOferta && numeroLista === 0;
            el('vp-precio').textContent = hayOferta ? formatearPrecio(oferta, simbolo) : (sinPrecio ? @json(App\Support\PrecioAConsultar::TEXTO) : lista);
            el('vp-precio').classList.toggle('vp-sin-precio', sinPrecio);
            el('vp-oferta').classList.toggle('d-none', !hayOferta);
            el('vp-precio-anterior').textContent = hayOferta ? lista : '';
            el('vp-ahorro').textContent = hayOferta ? '-' + Math.round((1 - oferta / numeroLista) * 100) + '%' : '';
        }

        el('vp-encargue').classList.toggle('d-none', conStock || !porEncargue);
        el('vp-agotado').classList.toggle('d-none', conStock || porEncargue);
        el('vp-boton-agregar').classList.toggle('d-none', !sePuedePedir);
        el('vp-boton-agotado').classList.toggle('d-none', sePuedePedir);

        // Producto::scopeVisiblesEnTienda
        var motivo = null;
        if (!disponible) {
            motivo = 'No se muestra en la tienda: está marcado como no disponible.';
        } else if (!conStock && !porEncargue && !DATOS.mostrarSinStock) {
            motivo = 'No se muestra en la tienda: no tiene stock y la tienda oculta los productos sin stock.';
        }
        el('vp-aviso').classList.toggle('d-none', !motivo);
        el('vp-aviso-texto').textContent = motivo || '';
        el('vp-card').classList.toggle('vp-oculto', !!motivo);
    }

    // Un solo listener para todo el formulario: también alcanza a las filas de
    // etiquetas y especificaciones que se agregan después. El "click" cubre los
    // botones que cambian campos ocultos sin disparar eventos.
    var pendiente = false;
    function programar() {
        if (pendiente) return;
        pendiente = true;
        setTimeout(function () { pendiente = false; actualizar(); }, 30);
    }
    ['input', 'change', 'click'].forEach(function (evento) { form.addEventListener(evento, programar); });

    actualizar();
})();
</script>
@endpush
