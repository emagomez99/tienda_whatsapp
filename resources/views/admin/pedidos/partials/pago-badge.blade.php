{{-- Si ya pagó o falta cobrarlo (como "Por cobrar" de Tiendanube). Uno cancelado y sin
     pagar no dice nada: ya no hay nada que cobrar. --}}
@if($pedido->estaPagado())
    <x-insignia icono="bi-check-circle" variante="pagado" title="Pagado el {{ $pedido->pagado_at->format('d/m/Y') }}">Pagado</x-insignia>
@elseif(!$pedido->esCancelado())
    <x-insignia icono="bi-currency-dollar" variante="por-cobrar">Por cobrar</x-insignia>
@endif
