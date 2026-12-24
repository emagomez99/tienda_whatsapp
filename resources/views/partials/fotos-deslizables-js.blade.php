{{--
    Fotos que se deslizan dentro de una tarjeta: las del listado de la tienda
    (tienda/partials/productos-grid) y la vista previa del panel (vista-previa).

    Con el dedo se desliza la tira (scroll nativo con scroll-snap, en el CSS de cada
    una); con el mouse, las flechas. Los puntitos dicen en cuál está. Escucha en el
    documento, así anda también con las tarjetas que llegan después (la grilla por
    AJAX, la vista previa que se rearma).

    Estructura:
      [data-fotos]
        .fotos-lista       la tira que se desliza, una .fotos-foto por foto
        .fotos-flecha.anterior / .fotos-flecha.siguiente
        .fotos-puntos      un <span> por foto
--}}
<script>
(function () {
    if (window.fotosDeslizables) return;

    function cual(lista) {
        return lista.clientWidth ? Math.round(lista.scrollLeft / lista.clientWidth) : 0;
    }

    // Puntito activo y flechas: sin "anterior" en la primera ni "siguiente" en la última.
    function pintar(contenedor) {
        var lista = contenedor && contenedor.querySelector('.fotos-lista');
        if (!lista) return;
        var actual = cual(lista), total = lista.children.length;
        contenedor.querySelectorAll('.fotos-puntos span').forEach(function (punto, i) {
            punto.classList.toggle('activo', i === actual);
        });
        var anterior = contenedor.querySelector('.fotos-flecha.anterior');
        var siguiente = contenedor.querySelector('.fotos-flecha.siguiente');
        if (anterior) anterior.disabled = actual <= 0;
        if (siguiente) siguiente.disabled = actual >= total - 1;
    }

    document.addEventListener('click', function (e) {
        var flecha = e.target.closest('.fotos-flecha');
        if (!flecha) return;
        e.preventDefault();
        var lista = flecha.closest('[data-fotos]').querySelector('.fotos-lista');
        var paso = flecha.classList.contains('anterior') ? -1 : 1;
        lista.scrollTo({ left: (cual(lista) + paso) * lista.clientWidth, behavior: 'smooth' });
    });

    // El scroll de un elemento no sube al documento: se escucha en la captura.
    document.addEventListener('scroll', function (e) {
        var lista = e.target;
        if (lista.classList && lista.classList.contains('fotos-lista')) {
            pintar(lista.closest('[data-fotos]'));
        }
    }, true);

    window.fotosDeslizables = { pintar: pintar };
})();
</script>
