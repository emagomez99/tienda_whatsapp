{{--
    Un cartelito del panel (el estado de un pedido, "Por cobrar", "Por encargar"):
    todos con la misma medida y el ícono alineado con el texto, para que uno al lado
    del otro queden parejos. La medida y los colores están en public/css/admin.css (.insignia).

        <x-insignia icono="bi-check-circle" :estilo="$estado->estilo()">Confirmado</x-insignia>
        <x-insignia icono="bi-currency-dollar" variante="por-cobrar">Por cobrar</x-insignia>

    variante: por-cobrar, pagado o aviso (amarillo). estilo: colores propios (los de
    cada estado de la lista).
--}}
@props(['icono' => null, 'variante' => null, 'estilo' => null])
<span {{ $attributes->merge(['class' => 'insignia' . ($variante ? ' insignia-' . $variante : '')]) }} @if($estilo) style="{{ $estilo }}" @endif>@if($icono)<i class="bi {{ $icono }}" aria-hidden="true"></i>@endif<span>{{ $slot }}</span></span>
