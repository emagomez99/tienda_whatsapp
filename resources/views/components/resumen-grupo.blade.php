{{--
    Un tema del resumen de Inicio (productos, pedidos, ventas): su nombre arriba y
    sus números al lado, cada uno con la cifra grande y debajo qué es ("21 /
    pendientes"). Va dentro de una .resumen; el aspecto está en public/css/admin.css.

        <x-resumen-grupo titulo="Pedidos" icono="bi-bag-check">
            <a href="..." class="resumen-dato">
                <span class="resumen-valor">21</span>
                <span class="resumen-rotulo">pendientes</span>
            </a>
        </x-resumen-grupo>

    nota: un dato chico a la derecha del nombre ("30913 disponibles").
--}}
@props(['titulo', 'icono'])
<section class="resumen-grupo" aria-label="{{ $titulo }}">
    <div class="resumen-titulo">
        <i class="bi {{ $icono }}" aria-hidden="true"></i> {{ $titulo }}
        @isset($nota)<span class="resumen-titulo-nota">{{ $nota }}</span>@endisset
    </div>
    <div class="resumen-datos">{{ $slot }}</div>
</section>
