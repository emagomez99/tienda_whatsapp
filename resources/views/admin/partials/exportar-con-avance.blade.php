{{--
    Exportar a Excel con barra de avance. Con miles de productos la planilla tarda
    (oleomc: 30.000, unos 20 segundos) y con un enlace común no se veía nada hasta
    que bajaba: parecía colgado.

    Uso: data-exportar en el enlace de exportar, y este partial en el stack de scripts.

        <a href="{{ route('admin.importaciones.exportar') }}" data-exportar>Exportar</a>

    La planilla se pide por detrás con un código; con ese código se pregunta cada
    segundo cuántos productos lleva (ImportacionController::avanceDeExportacion) y,
    cuando llega, se baja sola. Si termina enseguida, la ventana ni aparece. Sin
    JavaScript sigue siendo un enlace común.
--}}
<div class="modal fade" id="modalExportar" tabindex="-1" aria-labelledby="modalExportarTitulo" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title" id="modalExportarTitulo"><i class="bi bi-file-earmark-spreadsheet"></i> Exportando tus productos</h5>
            </div>
            <div class="modal-body">
                <div id="exportar-avance">
                    <div class="d-flex justify-content-between gap-2 small mb-1">
                        <span id="exportar-texto"></span>
                        <span id="exportar-numeros" class="text-nowrap"></span>
                    </div>
                    <div class="progress" role="progressbar" aria-label="Avance de la exportación" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" id="exportar-barra"></div>
                    </div>
                    <p class="small text-muted mb-0 mt-2">Cuando termine, la planilla se baja sola. No cierres esta página.</p>
                </div>
                <p class="text-danger mb-0 d-none" id="exportar-error"></p>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary" id="exportar-cancelar">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var ventanaEl = document.getElementById('modalExportar');
    // Sin lo necesario, el enlace funciona como siempre.
    if (!ventanaEl || typeof bootstrap === 'undefined' || !window.fetch || !window.AbortController || !window.crypto) return;

    var URL_AVANCE = @json(route('admin.importaciones.exportar.avance'));
    var ventana = bootstrap.Modal.getOrCreateInstance(ventanaEl);
    var texto = document.getElementById('exportar-texto');
    var numeros = document.getElementById('exportar-numeros');
    var barra = document.getElementById('exportar-barra');
    var cajaAvance = document.getElementById('exportar-avance');
    var cajaError = document.getElementById('exportar-error');
    var botonCancelar = document.getElementById('exportar-cancelar');
    var formato = function (n) { return n.toLocaleString('es-AR'); };

    /** La exportación en curso (una por vez): { corte, reloj, aparecer, mayor, termino }. */
    var enCurso = null;

    // Bootstrap no cierra una ventana que se está abriendo: si terminó justo en ese
    // momento, se cierra apenas termina de abrirse.
    var debeCerrarse = false;
    ventanaEl.addEventListener('shown.bs.modal', function () { if (debeCerrarse) ventana.hide(); });
    function abrirVentana() { debeCerrarse = false; ventana.show(); }
    function cerrarVentana() { debeCerrarse = true; ventana.hide(); }

    function codigoNuevo() {
        var bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    /** Barra rayada en movimiento: está trabajando, pero no hay número para mostrar. */
    function pintarSinNumero(mensaje) {
        texto.textContent = mensaje;
        barra.style.width = '100%';
        barra.classList.add('progress-bar-striped', 'progress-bar-animated');
    }

    function pintar(exportacion, hechos, total) {
        if (!total) { pintarSinNumero('Buscando tus productos…'); return; }

        hechos = Math.max(hechos, exportacion.mayor);   // una respuesta atrasada no la hace volver
        exportacion.mayor = hechos;
        numeros.textContent = formato(hechos) + ' de ' + formato(total);
        if (hechos >= total) {
            pintarSinNumero('Ya casi: armando el archivo…');
        } else {
            texto.textContent = 'Pasando tus productos a la planilla';
            barra.classList.remove('progress-bar-striped', 'progress-bar-animated');
            barra.style.width = Math.round(hechos * 100 / total) + '%';
        }
    }

    function mostrarError(mensaje) {
        cajaAvance.classList.add('d-none');
        cajaError.textContent = mensaje;
        cajaError.classList.remove('d-none');
        botonCancelar.textContent = 'Cerrar';
        abrirVentana();
    }

    function dejarDePreguntar(exportacion) {
        exportacion.termino = true;
        clearInterval(exportacion.reloj);
        clearTimeout(exportacion.aparecer);
    }

    /** El nombre que puso el servidor (productos-2026-12-20.xlsx). */
    function nombreDelArchivo(disposicion) {
        var encontrado = /filename="?([^";]+)"?/i.exec(disposicion);
        return encontrado ? encontrado[1] : 'productos.xlsx';
    }

    function guardar(archivo, nombre) {
        var direccion = URL.createObjectURL(archivo);
        var enlace = document.createElement('a');
        enlace.href = direccion;
        enlace.download = nombre;
        document.body.appendChild(enlace);
        enlace.click();
        enlace.remove();
        setTimeout(function () { URL.revokeObjectURL(direccion); }, 30000);
    }

    function exportar(direccion) {
        var codigo = codigoNuevo();
        var url = new URL(direccion, location.href);
        url.searchParams.set('avance', codigo);

        var esta = enCurso = { corte: new AbortController(), mayor: 0, termino: false };
        cajaAvance.classList.remove('d-none');
        cajaError.classList.add('d-none');
        botonCancelar.textContent = 'Cancelar';
        numeros.textContent = '';
        pintar(esta, 0, null);

        // Si son pocos y termina enseguida, ni hace falta mostrar la ventana.
        esta.aparecer = setTimeout(abrirVentana, 600);

        esta.reloj = setInterval(function () {
            fetch(URL_AVANCE + '?codigo=' + codigo, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (avance) { if (avance && !esta.termino) pintar(esta, avance.hechos, avance.total); })
                .catch(function () {});   // si una pregunta falla, la próxima la reemplaza
        }, 1000);

        fetch(url.toString(), { credentials: 'same-origin', signal: esta.corte.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                var disposicion = r.headers.get('Content-Disposition') || '';
                if (r.status === 401 || r.status === 419) throw new Error('sesion');
                if (!r.ok || disposicion.indexOf('attachment') === -1) throw new Error('servidor');
                dejarDePreguntar(esta);
                numeros.textContent = '';
                pintarSinNumero('Bajando la planilla…');
                return r.blob().then(function (archivo) { return { archivo: archivo, nombre: nombreDelArchivo(disposicion) }; });
            })
            .then(function (bajado) {
                enCurso = null;
                guardar(bajado.archivo, bajado.nombre);
                cerrarVentana();
                if (typeof showToast === 'function') showToast('Listo: la planilla está en tus descargas.', 'success');
            })
            .catch(function (error) {
                dejarDePreguntar(esta);
                if (enCurso !== esta) return;   // la canceló
                enCurso = null;
                mostrarError(error.message === 'sesion'
                    ? 'Se cerró tu sesión. Volvé a entrar y exportá de nuevo.'
                    : 'No se pudo armar la planilla. Revisá la conexión y probá de nuevo.');
            });
    }

    document.addEventListener('click', function (e) {
        var enlace = e.target.closest ? e.target.closest('a[data-exportar]') : null;
        // Con Ctrl o la rueda (abrir en otra pestaña) se deja como enlace común.
        if (!enlace || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (!enCurso) exportar(enlace.href);
    });

    // Cancelar corta el pedido; "Cerrar" (después de un error) sólo cierra.
    botonCancelar.addEventListener('click', function () {
        if (enCurso) {
            var esta = enCurso;
            enCurso = null;
            dejarDePreguntar(esta);
            esta.corte.abort();
        }
        cerrarVentana();
    });
})();
</script>
