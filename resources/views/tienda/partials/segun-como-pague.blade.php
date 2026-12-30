{{--
    "Medios de pago" debajo del precio de la ficha: todos los que acepta la tienda, no
    sólo los que tienen descuento (Producto::preciosSegunMedioDePago).

    Un renglón por medio: su dibujo a la izquierda, el nombre con sus logos debajo
    (Visa, Mastercard…) y el precio a la derecha; con descuento, en verde y diciendo
    cuánto. Si ninguno cambia el precio no se repite el mismo número en cada renglón:
    va una sola línea con los medios. Con variantes de precios distintos no hay un
    precio para mostrar: sólo el descuento o recargo.
--}}
@if(!empty($segunComoPague))
    @php
        $cambianElPrecio = collect($segunComoPague)->contains('cambia', true);
        $conRango = (bool) $producto->rangoDePrecios();
    @endphp
    <div class="medios-ficha mt-3">
        <div class="medios-ficha-titulo">Medios de pago</div>
        @if($cambianElPrecio)
            <ul class="list-unstyled mb-0">
                @foreach($segunComoPague as $opcion)
                    @php $medio = $opcion['medio']; @endphp
                    <li class="medios-ficha-fila">
                        <i class="bi {{ App\Models\MedioDePago::iconoValido($medio->icono) }} medios-ficha-icono" aria-hidden="true"></i>
                        <span class="flex-grow-1 min-w-0">
                            <span class="medios-ficha-nombre">{{ $medio->nombre }}</span>
                            @if($opcion['cambia'] && $opcion['texto'] !== '')
                                <span class="medios-ficha-ajuste d-block small {{ $opcion['descuento'] ? 'text-success' : 'text-muted' }}">{{ $opcion['texto'] }}</span>
                            @endif
                            @if($medio->listaDeLogos())
                                <span class="d-block mt-1">@include('partials.medio-pago-icono', ['medio' => $medio, 'alto' => 18])</span>
                            @endif
                        </span>
                        @if($opcion['precio'] !== null && !$conRango)
                            <strong class="medios-ficha-precio {{ $opcion['descuento'] ? 'text-success' : '' }}">{{ $opcion['precio'] }}</strong>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <div class="d-flex flex-wrap align-items-center gap-3 small">
                @foreach($segunComoPague as $opcion)
                    <span class="d-inline-flex flex-wrap align-items-center gap-1">
                        @include('partials.medio-pago-icono', ['medio' => $opcion['medio'], 'alto' => 18, 'claseIcono' => 'medios-ficha-icono'])
                        <span>{{ $opcion['medio']->nombre }}</span>
                    </span>
                @endforeach
            </div>
        @endif
    </div>
@endif
