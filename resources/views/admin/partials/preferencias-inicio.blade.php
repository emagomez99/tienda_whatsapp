{{--
    Preferencias de quien usa el panel, guardadas en su navegador (localStorage):
      panel-tema = "oscuro"  → modo oscuro (data-bs-theme="dark" en <html>)
      panel-menu = "plegado" → menú lateral achicado a los íconos (clase menu-plegado)

    Va en el <head>, antes de los estilos: se aplican antes de dibujar la página, así
    no parpadea en claro ni se mueve el menú al cargar. Los botones que las cambian
    están en la barra de arriba (layouts/admin). Los estilos, en public/css/admin.css.
--}}
<script>
    (function () {
        try {
            var raiz = document.documentElement;
            if (localStorage.getItem('panel-tema') === 'oscuro') raiz.setAttribute('data-bs-theme', 'dark');
            if (localStorage.getItem('panel-menu') === 'plegado') raiz.classList.add('menu-plegado');
        } catch (e) { /* sin localStorage (modo privado estricto): queda claro y con el menú abierto */ }
    })();
</script>
