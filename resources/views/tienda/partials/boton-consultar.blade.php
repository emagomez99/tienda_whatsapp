{{-- Sin precio, en lugar de "Agregar al carrito" (ver App\Support\PrecioAConsultar). Con
     variantes, el script lo muestra al elegir una que no tiene precio. --}}
@if($consulta || ($selector && $selector->algunaSeConsulta()))
    <a href="{{ $consulta }}" target="_blank" rel="noopener"
       class="btn btn-success btn-lg w-100 btn-consultar-precio {{ $clase ?? '' }} {{ $consulta ? '' : 'd-none' }}">
        <i class="bi bi-whatsapp me-1"></i> Consultar por WhatsApp
    </a>
@endif
