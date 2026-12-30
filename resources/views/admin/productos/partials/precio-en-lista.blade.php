{{-- El precio en las listas del panel. "A consultar" muestra también el que quedó guardado. Recibe $producto. --}}
@if($producto->precio_consultar)
Consultar @if($producto->precioGuardado() > 0)<small class="d-block text-muted text-nowrap" title="Tu precio guardado: en la tienda no se ve">{{ $producto->formatearPrecio($producto->precioGuardado()) }}</small>@endif
@else
{{ $producto->precio_con_moneda }}
@endif
