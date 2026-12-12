{{--
    Campos de números (input type="number") sin letras ni signos que no van.

    El navegador deja escribir "e" (notación científica: 1e3 = 1000), "+", "-" y el
    punto en cualquier campo de números. Al guardar el servidor lo rechaza, pero en una
    cantidad o un stock no tiene sentido ni dejar escribirlos. Para todos los campos
    del panel y de la tienda, sin marcar nada en cada uno:
      - nunca "e", "E" ni "+";
      - "-" sólo si el campo admite negativos (sin min, o con min < 0);
      - punto o coma sólo si admite decimales (step con decimales, o "any").
    Pegar texto se limpia con las mismas reglas.

    Lo usan layouts/admin y layouts/app.
--}}
<script id="numeros-sin-letras">
(function () {
    function esNumero(el) {
        return el && el.tagName === 'INPUT' && el.type === 'number';
    }
    function admiteNegativos(el) {
        var min = el.getAttribute('min');
        return min === null || min === '' || parseFloat(min) < 0;
    }
    function admiteDecimales(el) {
        var paso = el.getAttribute('step');
        return paso === 'any' || (paso !== null && paso !== '' && !Number.isInteger(parseFloat(paso)));
    }
    function sobra(el, tecla) {
        if (tecla === 'e' || tecla === 'E' || tecla === '+') return true;
        if (tecla === '-') return !admiteNegativos(el);
        if (tecla === '.' || tecla === ',') return !admiteDecimales(el);
        return false;
    }

    document.addEventListener('keydown', function (e) {
        if (!esNumero(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
        if (sobra(e.target, e.key)) e.preventDefault();
    }, true);

    document.addEventListener('paste', function (e) {
        var el = e.target;
        if (!esNumero(el)) return;
        var texto = (e.clipboardData || window.clipboardData).getData('text');
        var limpio = texto.split('').filter(function (c) { return !sobra(el, c) && c.trim() !== ''; }).join('');
        if (limpio === texto) return;
        e.preventDefault();
        el.value = limpio;
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }, true);
})();
</script>
