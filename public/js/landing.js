/* TiendaWA — landing de la plataforma. Sin librerías. */
(function () {
    var header = document.getElementById('tw-header');
    var progreso = document.getElementById('tw-progreso');
    var boton = document.getElementById('tw-burger');
    var ultimoY = window.scrollY;

    // Al bajar, el encabezado se corre para dejar ver; al subir, vuelve. La barra
    // de arriba muestra cuánto falta.
    function alMoverse() {
        var y = window.scrollY;
        var alto = document.documentElement.scrollHeight - window.innerHeight;
        progreso.style.transform = 'scaleX(' + (alto > 0 ? Math.min(y / alto, 1) : 0) + ')';
        header.classList.toggle('is-solid', y > 40);
        if (!document.body.classList.contains('tw-menu-abierto')) {
            header.classList.toggle('is-hidden', y > 320 && y > ultimoY + 4);
            if (y < ultimoY - 4) header.classList.remove('is-hidden');
        }
        ultimoY = y;
    }
    var pedido = false;
    window.addEventListener('scroll', function () {
        if (pedido) return;
        pedido = true;
        window.requestAnimationFrame(function () { alMoverse(); pedido = false; });
    }, { passive: true });
    alMoverse();

    // Menú del celular.
    function cerrarMenu() {
        document.body.classList.remove('tw-menu-abierto');
        boton.setAttribute('aria-expanded', 'false');
    }
    boton.addEventListener('click', function () {
        var abierto = document.body.classList.toggle('tw-menu-abierto');
        boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    });
    document.querySelectorAll('.tw-menu-movil a').forEach(function (a) { a.addEventListener('click', cerrarMenu); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarMenu(); });

    // Lo de más abajo aparece al llegar (con una pequeña demora entre hermanos).
    var aparecen = document.querySelectorAll('.tw-revela');
    if (!('IntersectionObserver' in window)) {
        aparecen.forEach(function (el) { el.classList.add('is-visible'); });
        return;
    }
    document.querySelectorAll('[data-escalonado]').forEach(function (grupo) {
        var paso = parseFloat(grupo.getAttribute('data-escalonado')) || 0.08;
        grupo.querySelectorAll('.tw-revela').forEach(function (el, i) { el.style.setProperty('--d', (i * paso) + 's'); });
    });
    var observador = new IntersectionObserver(function (entradas) {
        entradas.forEach(function (entrada) {
            if (entrada.isIntersecting) {
                entrada.target.classList.add('is-visible');
                observador.unobserve(entrada.target);
            }
        });
    }, { rootMargin: '0px 0px -10% 0px', threshold: 0.12 });
    aparecen.forEach(function (el) { observador.observe(el); });
})();
