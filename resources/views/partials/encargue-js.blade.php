{{--
    "2 en stock · 1 por encargue" debajo de la cantidad, mientras el cliente la elige.

    Un producto que se puede pedir sin stock no tiene tope: si hay 2 y el cliente
    elige 3, uno se encarga, y sin este aviso no se enteraba. Va en la tarjeta del
    listado, en la ficha y en el carrito, sin marcar nada en cada script: basta que el
    campo de cantidad tenga
        data-encargue="1"     el producto (o la variante) se puede pedir sin stock
        data-en-stock="2"     cuántas hay
        data-aviso-siempre    (carrito) con 0 en stock dice "Por encargue"
    y que en su formulario (o fila del carrito) haya un .aviso-encargue. El mismo
    texto lo arma LineaDeCarrito::avisoDeEncargue() del lado del servidor.

    Lo usa layouts/app.
--}}
<script id="aviso-encargue">
(function () {
    function texto(cantidad, enStock, siempre) {
        if (cantidad <= enStock) return '';
        if (enStock <= 0) return siempre ? 'Por encargue' : '';
        return enStock + ' en stock · ' + (cantidad - enStock) + ' por encargue';
    }

    function aviso(input) {
        var caja = input.closest('.form-agregar, .card-body');
        return caja ? caja.querySelector('.aviso-encargue') : null;
    }

    window.avisarEncargue = function (input) {
        var donde = aviso(input);
        if (!donde) return;
        var mensaje = input.dataset.encargue === '1'
            ? texto(parseInt(input.value, 10) || 1, parseInt(input.dataset.enStock, 10) || 0, input.hasAttribute('data-aviso-siempre'))
            : '';
        donde.textContent = mensaje;
        donde.classList.toggle('d-none', !mensaje);
    };

    function siEsCantidad(e) {
        if (e.target.matches && e.target.matches('input[data-encargue]')) window.avisarEncargue(e.target);
    }
    document.addEventListener('input', siEsCantidad);
    document.addEventListener('change', siEsCantidad);

    // Los botones − y + cambian el número por script (sin evento): se mira después.
    document.addEventListener('click', function (e) {
        var boton = e.target.closest('.btn-inc, .btn-dec, .btn-increment, .btn-decrement');
        var caja = boton && boton.closest('.form-agregar, .card-body');
        var input = caja && caja.querySelector('input[data-encargue]');
        if (input) setTimeout(function () { window.avisarEncargue(input); }, 0);
    });
})();
</script>
