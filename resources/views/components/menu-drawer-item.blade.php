{{--
    Una opción del menú lateral (celular), con sus submenús a cualquier profundidad.
    El primer nivel usa .drawer-item; los de adentro, .drawer-subitem, con más
    sangría en cada nivel: la calcula tienda.css a partir de --nivel.

    Como el menú al costado y la barra de escritorio: si la opción muestra productos,
    el nombre lleva a su página y la flechita abre lo de adentro. Una que sólo agrupa
    abre lo de adentro con toda la fila.
--}}
@php
    $clase = $nivel === 0 ? 'drawer-item' : 'drawer-subitem';
@endphp
@if($menu->tieneHijos())
    <div>
        @if($menu->esContenedor())
            <button class="{{ $clase }} w-100 d-flex justify-content-between align-items-center border-0 text-start"
                    style="--nivel: {{ $nivel }};"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#drawer-sub-{{ $menu->clave() }}"
                    aria-expanded="false">
                <span>{{ $menu->nombre() }}</span>
                <i class="bi bi-chevron-down drawer-chevron"></i>
            </button>
        @else
            <div class="drawer-fila">
                <a class="{{ $clase }}" href="{{ $menu->url() }}" style="--nivel: {{ $nivel }};">{{ $menu->nombre() }}</a>
                <button class="drawer-flecha" type="button" data-bs-toggle="collapse" data-bs-target="#drawer-sub-{{ $menu->clave() }}"
                        aria-expanded="false" aria-controls="drawer-sub-{{ $menu->clave() }}" aria-label="Ver lo que hay en {{ $menu->nombre() }}">
                    <i class="bi bi-chevron-down drawer-chevron"></i>
                </button>
            </div>
        @endif
        <div class="collapse" id="drawer-sub-{{ $menu->clave() }}">
            @foreach($menu->hijos() as $child)
                @include('components.menu-drawer-item', ['menu' => $child, 'nivel' => $nivel + 1])
            @endforeach
        </div>
    </div>
@else
    <a class="{{ $clase }}" href="{{ $menu->url() }}" style="--nivel: {{ $nivel }};">{{ $menu->nombre() }}</a>
@endif
