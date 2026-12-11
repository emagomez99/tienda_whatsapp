{{--
    showToast(mensaje, tipo): un aviso corto abajo a la derecha, desde JavaScript.
    Lo usan la tienda (layouts/app) y el panel (layouts/admin); los dos tienen el
    contenedor #toast-container.

    El mensaje se escribe como TEXTO (textContent), nunca como HTML: llegan mensajes
    con nombres de productos, variantes o características ("No queda stock de …",
    "La cantidad de «…» fue ajustada"), y un nombre con <img onerror=…> no tiene que
    ejecutarse en el navegador de un cliente. Si alguna vez hace falta un ícono o
    negrita, se arma con nodos, no concatenando.
--}}
<script>
    function showToast(message, type) {
        var icons = { success: 'bi-check-circle', danger: 'bi-x-circle', warning: 'bi-exclamation-triangle', info: 'bi-info-circle' };
        type = icons.hasOwnProperty(type) ? type : 'success';   // también va en una clase: sólo los conocidos

        var el = document.createElement('div');
        el.className = 'toast align-items-center text-bg-' + type + ' border-0';
        el.setAttribute('role', 'alert');
        el.setAttribute('data-bs-autohide', 'true');
        el.setAttribute('data-bs-delay', '4000');

        var fila = document.createElement('div');
        fila.className = 'd-flex';

        var cuerpo = document.createElement('div');
        cuerpo.className = 'toast-body';
        var icono = document.createElement('i');
        icono.className = 'bi ' + icons[type] + ' me-1';
        cuerpo.appendChild(icono);
        cuerpo.appendChild(document.createTextNode(' ' + (message === null || message === undefined ? '' : String(message))));

        var cerrar = document.createElement('button');
        cerrar.type = 'button';
        // Sobre amarillo la cruz blanca no se ve.
        cerrar.className = 'btn-close me-2 m-auto' + (type === 'warning' ? '' : ' btn-close-white');
        cerrar.setAttribute('data-bs-dismiss', 'toast');
        cerrar.setAttribute('aria-label', 'Cerrar');

        fila.appendChild(cuerpo);
        fila.appendChild(cerrar);
        el.appendChild(fila);

        document.getElementById('toast-container').appendChild(el);
        new bootstrap.Toast(el).show();
        el.addEventListener('hidden.bs.toast', function () { el.remove(); });
    }
</script>
