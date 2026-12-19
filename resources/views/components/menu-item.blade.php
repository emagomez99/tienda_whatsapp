{{--
    Una opción de la barra de la tienda (escritorio), con sus submenús.

    Como en Tiendanube: si la opción muestra productos, su nombre es un enlace a su
    página ("Paletas" lleva a todas las paletas) y lo de adentro se abre al pasar el
    mouse. La flechita de al lado lo abre con un clic, para el teclado y las
    pantallas táctiles. Una opción que sólo agrupa no lleva a ningún lado: su nombre
    abre lo de adentro. Antes el nombre sólo abría el desplegable y había que buscar
    "Ver todos" adentro.
--}}
@if($menu->tieneHijos())
    @if($nivel === 0)
        <li class="nav-item dropdown menu-desplegable {{ $menu->esContenedor() ? '' : 'con-enlace' }}">
            @if($menu->esContenedor())
                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                    {{ $menu->nombre() }}
                </a>
            @else
                <a class="nav-link" href="{{ $menu->url() }}">{{ $menu->nombre() }}</a>
                {{-- Justo antes del panel: Bootstrap lo busca al lado del botón. --}}
                <button type="button" class="nav-link dropdown-toggle menu-desplegable-flecha" data-bs-toggle="dropdown" aria-expanded="false"
                        aria-label="Ver lo que hay en {{ $menu->nombre() }}"></button>
            @endif
            <ul class="dropdown-menu">
                @foreach($menu->hijos() as $child)
                    @include('components.menu-item', ['menu' => $child, 'nivel' => 1])
                @endforeach
            </ul>
        </li>
    @else
        {{-- Niveles de adentro: se abren al costado al pasar el mouse (tienda.css). --}}
        <li class="dropend">
            @if($menu->esContenedor())
                <a class="dropdown-item dropdown-toggle" href="#" data-bs-toggle="dropdown">{{ $menu->nombre() }}</a>
            @else
                <a class="dropdown-item dropdown-toggle" href="{{ $menu->url() }}">{{ $menu->nombre() }}</a>
            @endif
            <ul class="dropdown-menu">
                @foreach($menu->hijos() as $child)
                    @include('components.menu-item', ['menu' => $child, 'nivel' => $nivel + 1])
                @endforeach
            </ul>
        </li>
    @endif
@else
    {{-- Menú sin submenús --}}
    @if($nivel === 0)
        <li class="nav-item">
            <a class="nav-link" href="{{ $menu->url() }}">
                {{ $menu->nombre() }}
            </a>
        </li>
    @else
        <li>
            <a class="dropdown-item" href="{{ $menu->url() }}">
                {{ $menu->nombre() }}
            </a>
        </li>
    @endif
@endif
