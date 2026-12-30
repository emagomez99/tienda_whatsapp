{{--
    Barra fija al pie de un formulario del panel (producto, categoría, menú,
    característica, proveedor, moneda, usuario, perfil), con el mismo criterio que la
    de Ajustes: los botones quedan siempre a mano, sin tener que subir a buscarlos.
    Va adentro del <form>. El aspecto, en .panel-barra-guardar (public/css/admin.css).

    Además avisa si hay cambios sin guardar y pide confirmación antes de perderlos al
    salir por un enlace (Cancelar, Volver, el menú) o al enviar otro formulario de la
    página (ej. el ajuste de stock, que recarga).

    Parámetros:
      $textoGuardar — texto del botón principal
      $cancelarUrl  — adónde vuelve "Cancelar"
      $formId       — id del <form> que vigila (por defecto form-producto)
      $textoCancelar — (opcional) "Salir" si guardar se queda en la página: después de
                      guardar ya no cancela nada
      $nota         — (opcional) aclaración corta al lado de los botones, en pantallas anchas
--}}
<div class="panel-barra-guardar">
    <div class="d-flex justify-content-end align-items-center gap-2">
        {{-- En celular el texto se acorta para que los botones entren en una línea. --}}
        <span class="text-warning-emphasis small me-auto text-nowrap d-none" id="cambios-sin-guardar">
            <i class="bi bi-circle-fill panel-barra-guardar-punto"></i>
            <span class="d-none d-sm-inline">Cambios sin guardar</span><span class="d-sm-none">Sin guardar</span>
        </span>
        @isset($nota)
            <span class="small text-muted d-none d-md-inline me-1">{{ $nota }}</span>
        @endisset
        <a href="{{ $cancelarUrl }}" class="btn btn-outline-secondary text-nowrap">{{ $textoCancelar ?? 'Cancelar' }}</a>
        <button type="submit" class="btn btn-primary px-3 px-sm-4 text-nowrap" id="boton-guardar">
            <i class="bi bi-check2"></i> {{ $textoGuardar }}
        </button>
    </div>
</div>

@push('styles')
<style>
    /* Los avisos salen abajo a la derecha, justo sobre "Guardar": con esta barra, van arriba de ella. */
    #toast-container { margin-bottom: 4.25rem; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    var form   = document.getElementById(@json($formId ?? 'form-producto'));
    var aviso  = document.getElementById('cambios-sin-guardar');
    if (!form || !aviso) return;

    var inicial = null, saliendo = false, espera = null;

    /**
     * Lo que se enviaría, más el texto de los editores enriquecidos (Quill escribe en
     * su campo oculto recién al enviar). Comparar contra la foto inicial, en vez de
     * marcar "sucio" con el primer evento, hace que deshacer un cambio lo limpie.
     */
    function foto() {
        var partes = [];
        new FormData(form).forEach(function (valor, clave) {
            if (clave === '_token') return;
            partes.push(clave + '=' + (valor instanceof File ? valor.name + ':' + valor.size : valor));
        });
        form.querySelectorAll('[contenteditable="true"]').forEach(function (editor) {
            partes.push('editor=' + editor.innerHTML);
        });
        return partes.join('&');
    }

    function hayCambios() {
        return inicial !== null && !saliendo && foto() !== inicial;
    }

    function revisar() {
        clearTimeout(espera);
        espera = setTimeout(function () {
            var cambios = hayCambios();
            aviso.classList.toggle('d-none', !cambios);
            if (cambios) cuidarElAtras();
        }, 150);
    }

    /**
     * El botón "Atrás" del navegador: con el primer cambio se agrega un paso al
     * historial en la misma dirección. Así "Atrás" no sale de la página sino que
     * vuelve a ese paso, y se puede preguntar con el modal propio en vez del aviso
     * del navegador.
     */
    var atrasCuidado = false;
    function cuidarElAtras() {
        if (atrasCuidado || !window.history || !history.pushState) return;
        atrasCuidado = true;
        history.pushState({ sinGuardar: true }, '', location.href);
    }

    window.addEventListener('popstate', function (e) {
        if (!atrasCuidado || (e.state && e.state.sinGuardar)) return;
        atrasCuidado = false;
        if (!hayCambios()) {   // deshizo los cambios: "Atrás" sale como siempre
            history.back();
            return;
        }
        cuidarElAtras();   // se queda en la página mientras decide
        confirmarSalida(function () { history.go(-2); });
    });

    // La foto se toma cuando los componentes ya armaron sus campos (etiquetas,
    // editor, imágenes): antes, el propio armado contaría como cambio.
    window.addEventListener('load', function () {
        setTimeout(function () { inicial = foto(); }, 300);
    });

    ['input', 'change', 'click', 'keyup'].forEach(function (evento) {
        form.addEventListener(evento, revisar, true);
    });

    // Hay campos que se completan solos sin disparar eventos (la dirección web se
    // recalcula en el servidor a partir del nombre): una pasada por segundo los cubre.
    setInterval(revisar, 1000);

    form.addEventListener('submit', function (e) {
        saliendo = true;
        // Al final de todo: si otro script frenó el envío (una confirmación), no se guarda nada.
        setTimeout(function () {
            if (e.defaultPrevented) { saliendo = false; return; }
            guardando(true);
            // En el celular, cerrar el teclado: si no, sigue abierto al recargar y tapa esta barra.
            if (document.activeElement) document.activeElement.blur();
        }, 0);
    });

    // "Guardando…" y bloqueado: con fotos o internet lento parecía que no pasaba nada, y
    // un segundo toque mandaba todo dos veces.
    var boton = document.getElementById('boton-guardar');
    var comoEstaba = boton.innerHTML;
    function guardando(si) {
        boton.disabled = si;
        boton.innerHTML = si ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Guardando…' : comoEstaba;
    }
    // Con "Atrás" el navegador puede devolver la página tal cual quedó, con el botón trabado.
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) { saliendo = false; guardando(false); }
    });

    function confirmarSalida(continuar) {
        window.confirmarAccion({
            texto:   'Hay cambios sin guardar.',
            detalle: 'Si salís ahora se pierden.',
            cancelar: 'Seguir editando',
            boton:   'Salir'
        }, function () {
            saliendo = true;
            continuar();
        });
    }

    // Enlaces que sacan de la página: Cancelar, Volver, el menú lateral...
    document.addEventListener('click', function (e) {
        var enlace = e.target.closest('a[href]');
        if (!enlace || !hayCambios()) return;

        var href = enlace.getAttribute('href');
        if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
        // Otra pestaña de la misma página (Configuración › Redes sociales estando en Ajustes): no se sale.
        if (enlace.hash && enlace.pathname === location.pathname && enlace.search === location.search) return;
        if (enlace.target === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey) return;

        e.preventDefault();
        confirmarSalida(function () { window.location.href = enlace.href; });
    }, true);

    // Otros formularios de la página (ej. ajustar stock) recargan y perderían lo editado.
    document.addEventListener('submit', function (e) {
        var otro = e.target;
        // Los que ya piden confirmación propia (data-confirmar) no se encadenan con esta.
        if (otro === form || otro.hasAttribute('data-confirmar')) return;
        if (otro.dataset.salidaConfirmada === '1' || !hayCambios()) return;

        e.preventDefault();
        e.stopImmediatePropagation();
        confirmarSalida(function () {
            otro.dataset.salidaConfirmada = '1';
            if (typeof otro.requestSubmit === 'function') {
                otro.requestSubmit();
            } else {
                otro.submit();
            }
        });
    }, true);

    // Cerrar la pestaña, recargar o escribir otra dirección: el navegador no deja
    // mostrar un modal propio en ese momento, sólo su aviso estándar. Los enlaces,
    // otros formularios y el botón "Atrás" sí usan el modal propio (arriba).
    window.addEventListener('beforeunload', function (e) {
        if (!hayCambios()) return;
        e.preventDefault();
        e.returnValue = '';
    });
})();
</script>
@endpush
