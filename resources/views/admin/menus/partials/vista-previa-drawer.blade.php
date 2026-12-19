{{-- Una opción de la vista previa del menú lateral (celular), con sus submenús. Como en
     la tienda: si muestra productos, su nombre lleva a ellos (por eso lleva la cantidad). --}}
@php
    $hijos    = $activos($menu->children);
    $cantidad = $productosPorMenu[$menu->id] ?? null;
@endphp
@if($hijos->isNotEmpty())
    <details>
        <summary>
            <span>{{ $menu->nombre }}</span>
            <span class="d-inline-flex align-items-center gap-2">
                @if($cantidad !== null)<span class="vp-cuenta">{{ $cantidad }}</span>@endif
                <i class="bi bi-chevron-down"></i>
            </span>
        </summary>
        <div class="vp-sub">
            @foreach($hijos as $hijo)
                @include('admin.menus.partials.vista-previa-drawer', ['menu' => $hijo, 'nivel' => $nivel + 1])
            @endforeach
        </div>
    </details>
@else
    <a class="vp-drawer-item" href="#menu-{{ $menu->id }}">
        <span>{{ $menu->nombre }}</span>
        @if($cantidad !== null)
            <span class="vp-cuenta">@if($cantidad === 0)<i class="bi bi-exclamation-triangle"></i>@endif {{ $cantidad }}</span>
        @endif
    </a>
@endif
