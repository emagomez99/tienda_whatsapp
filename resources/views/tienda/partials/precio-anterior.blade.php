{{--
    El precio de lista tachado y cuánto se ahorra, arriba del precio de la ficha.
    Siempre está en la página (oculto si no hay oferta): con variantes, el selector lo
    muestra u oculta según la opción elegida (una con precio propio no tiene oferta).
--}}
<div class="ficha-precio-anterior {{ $clase ?? '' }} {{ $producto->muestraOferta() ? '' : 'd-none' }}">
    <del class="text-muted">{{ $producto->precioAnteriorConMoneda() }}</del>
    <span class="badge text-bg-success ms-1">{{ $producto->porcentajeDeOferta() ? '-' . $producto->porcentajeDeOferta() . '%' : '' }}</span>
</div>
