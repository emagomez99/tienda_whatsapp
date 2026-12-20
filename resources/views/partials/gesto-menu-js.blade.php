{{--
    En el celular, deslizar de izquierda a derecha abre el menú lateral, y con el menú
    abierto, de derecha a izquierda lo cierra. Lo usan la tienda (#menuDrawer, layouts/app)
    y el panel (#adminDrawer, layouts/admin): los dos son un offcanvas de Bootstrap.

    Parámetro: $menu — el id del menú (por defecto, el de la tienda).

    - Arranca en el tercio izquierdo de la pantalla y no hace falta empezar en el borde:
      en los celulares con gestos, deslizar desde el borde mismo es "Atrás" del sistema
      (y en el iPhone, de Safari), y esa zona no se puede tomar.
    - Tiene que ser claramente horizontal (más de 60 px y el doble que lo vertical) y
      rápido, para no confundirse con bajar la página.
    - No arranca sobre lo que ya se desliza de costado (las fotos del producto, una fila
      que se desplaza), sobre un campo de texto ni con otro panel o ventana abiertos.
--}}
<script>
(function () {
    var drawer = document.getElementById(@json($menu ?? 'menuDrawer'));
    if (!drawer || !window.bootstrap) return;

    var DISTANCIA = 60, DURACION = 600, ESCRITORIO = 992;
    var inicio = null;

    function seDesplazaDeCostado(el) {
        for (; el && el !== document.body; el = el.parentElement) {
            if (el.matches('.carousel, input, textarea, select, [contenteditable="true"]')) return true;
            var estilo = getComputedStyle(el);
            if ((estilo.overflowX === 'auto' || estilo.overflowX === 'scroll') && el.scrollWidth > el.clientWidth) return true;
        }
        return false;
    }

    function hayOtroAbierto() {
        return Array.prototype.some.call(document.querySelectorAll('.offcanvas.show, .modal.show'), function (el) {
            return el !== drawer;
        });
    }

    document.addEventListener('touchstart', function (e) {
        inicio = null;
        if (e.touches.length !== 1 || window.innerWidth >= ESCRITORIO) return;

        var dedo = e.touches[0];
        var abierto = drawer.classList.contains('show');
        if (!abierto && (dedo.clientX > window.innerWidth / 3 || seDesplazaDeCostado(e.target) || hayOtroAbierto())) return;

        inicio = { x: dedo.clientX, y: dedo.clientY, cuando: Date.now(), abierto: abierto };
    }, { passive: true });

    document.addEventListener('touchend', function (e) {
        if (!inicio) return;
        var dedo = e.changedTouches[0];
        var dx = dedo.clientX - inicio.x;
        var dy = dedo.clientY - inicio.y;
        var esGesto = Math.abs(dx) > DISTANCIA && Math.abs(dx) > 2 * Math.abs(dy) && Date.now() - inicio.cuando < DURACION;

        if (esGesto) {
            var menu = bootstrap.Offcanvas.getOrCreateInstance(drawer);
            if (!inicio.abierto && dx > 0) menu.show();
            else if (inicio.abierto && dx < 0) menu.hide();
        }
        inicio = null;
    }, { passive: true });

    document.addEventListener('touchcancel', function () { inicio = null; }, { passive: true });
})();
</script>
