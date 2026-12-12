{{-- Al lado del estado, en la lista: le falta algo que no había en stock (los ítems
     vienen cargados del listado). --}}
@if($pedido->esConfirmado() && $pedido->items->where('por_encargar', '>', 0)->isNotEmpty())
    <x-insignia icono="bi-hourglass-split" variante="aviso" title="Le faltan productos que no había en stock">Por encargar</x-insignia>
@endif
