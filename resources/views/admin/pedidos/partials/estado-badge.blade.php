{{-- El estado del pedido, con el nombre, el color y el ícono de la lista (Estados de los pedidos). --}}
@php $estadoDelPedido = $pedido->pedidoEstado; @endphp
@if($estadoDelPedido)
    <x-insignia :icono="App\Models\PedidoEstado::iconoValido($estadoDelPedido->icono)" :estilo="$estadoDelPedido->estilo()">{{ $estadoDelPedido->nombre }}</x-insignia>
@endif
