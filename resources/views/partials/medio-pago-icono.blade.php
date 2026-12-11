{{--
    Cómo se ve un medio de pago, en todos lados (checkout, ficha, panel, pedido): sus
    logos si tiene (Visa, Mastercard…) y si no, su dibujo de Bootstrap Icons.

    Recibe: $medio (MedioDePago o null), $alto (alto de los logos en px, 22 por
    defecto) y $claseIcono (clases extra para el dibujo, ej. "fs-4 text-primary").
    El aspecto de los logos, en .logo-pago (admin.css y tienda.css).
--}}
@php
    $logosDelMedio = $medio ? $medio->listaDeLogos() : [];
@endphp
@if($logosDelMedio)
    <span class="logos-pago">
        @foreach($logosDelMedio as $clave => $nombreLogo)
            <img src="{{ App\Models\MedioDePago::urlDelLogo($clave) }}" alt="{{ $nombreLogo }}" title="{{ $nombreLogo }}"
                 class="logo-pago" height="{{ $alto ?? 22 }}" style="height: {{ $alto ?? 22 }}px" loading="lazy">
        @endforeach
    </span>
@else
    <i class="bi {{ App\Models\MedioDePago::iconoValido($medio ? $medio->icono : null) }} {{ $claseIcono ?? '' }}" aria-hidden="true"></i>
@endif
