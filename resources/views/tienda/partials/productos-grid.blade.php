@if($productos->isEmpty())
    <div class="text-center py-5 text-muted tienda-sin-resultados">
        <i class="bi bi-search"></i>
        <p class="mt-3 mb-1 fs-6">No encontramos productos con lo que elegiste.</p>
        {{-- Con filtros, búsqueda o precio puestos, la salida es sacarlos. --}}
        @php $hayAlgoElegido = collect(request()->query())->keys()->contains(function ($k) { return in_array($k, ['buscar', 'precio_desde', 'precio_hasta', 'con_stock', 'filtros'], true) || preg_match('/^f\d+$/', $k); }); @endphp
        @if($hayAlgoElegido)
            <p class="small mb-0">Probá sacando algún filtro, o
                <a href="{{ request()->is('productos/ajax') ? strtok(url()->previous(), '?') : url()->current() }}" class="link-primary">ver todos los de esta página</a>.</p>
        @endif
    </div>
@else
    <div class="row row-cols-1 row-cols-md-2 {{ $menuEnSidebar ? 'row-cols-lg-2 row-cols-xl-3' : 'row-cols-lg-3 row-cols-xl-4' }} g-3 g-md-4">
        @foreach($productos as $producto)
            <div class="col">
                <div class="card h-100 producto-card">

                    {{-- Imagen. Con varias fotos se deslizan (partials/fotos-deslizables-js);
                         cada una lleva a la ficha. Las que no se ven cargan al llegar. --}}
                    @php $fotos = $producto->galeria(); @endphp
                    <div class="producto-img-wrap position-relative" @if($fotos->count() > 1) data-fotos @endif>
                        @if($fotos->count() > 1)
                            <div class="fotos-lista">
                                @foreach($fotos as $i => $foto)
                                    <a href="{{ $producto->url() }}" class="fotos-foto" @if($i > 0) tabindex="-1" aria-hidden="true" @endif>
                                        <img src="{{ $foto->imagen_url }}"
                                             class="card-img-top img-aparece"
                                             alt="{{ $producto->descripcion }}"
                                             @if($i > 0) loading="lazy" @endif
                                             onload="this.style.opacity=1"
                                             onerror="this.onerror=null;this.src='/img/no-image.svg';this.style.opacity=1;">
                                    </a>
                                @endforeach
                            </div>
                            <button type="button" class="fotos-flecha anterior" aria-label="Foto anterior" disabled><i class="bi bi-chevron-left"></i></button>
                            <button type="button" class="fotos-flecha siguiente" aria-label="Foto siguiente"><i class="bi bi-chevron-right"></i></button>
                            <div class="fotos-puntos" aria-hidden="true">
                                @foreach($fotos as $i => $foto)
                                    <span class="{{ $i === 0 ? 'activo' : '' }}"></span>
                                @endforeach
                            </div>
                        @else
                            <a href="{{ $producto->url() }}" class="d-block h-100">
                                <img src="{{ $producto->imagen_url ?? '/img/no-image.svg' }}"
                                     class="card-img-top img-aparece"
                                     alt="{{ $producto->descripcion }}"
                                     onload="this.style.opacity=1"
                                     onerror="this.onerror=null;this.src='/img/no-image.svg';this.style.opacity=1;">
                            </a>
                        @endif

                        @if($producto->stock > 0)
                            {{-- En stock: sin badge --}}
                        @elseif($producto->por_encargue)
                            <span class="badge bg-warning text-dark producto-badge">
                                <i class="bi bi-clock"></i> Por encargue
                            </span>
                        @else
                            <div class="producto-sin-stock-overlay">
                                <span>Sin stock</span>
                            </div>
                        @endif
                    </div>

                    {{-- Cuerpo --}}
                    <div class="card-body d-flex flex-column">
                        <h6 class="producto-nombre mb-2">
                            <a href="{{ $producto->url() }}" class="text-decoration-none">
                                {{ $producto->descripcion }}
                            </a>
                        </h6>

                        @if($producto->etiquetasPublicas->isNotEmpty())
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                @foreach(App\Models\Producto::agruparCaracteristicas($producto->etiquetasPublicas) as $caracteristica)
                                    <span class="tienda-chip">
                                        {{ $caracteristica['etiqueta']->nombre }}: {{ $caracteristica['texto'] }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        @if($producto->especificaciones->count() > 0)
                            <div class="text-muted mb-2 producto-especificaciones">
                                @foreach($producto->especificaciones as $espec)
                                    {{ $espec->clave }}: <strong>{{ $espec->valor }}</strong><br>
                                @endforeach
                            </div>
                        @endif

                        @php $aConsultar = $mostrarPrecios && $producto->sinPrecio(); @endphp
                        @if($mostrarPrecios)
                            <div class="mt-auto pt-1">
                                @if($producto->muestraOferta())
                                    <div class="small lh-1">
                                        <del class="text-muted producto-precio-anterior">{{ $producto->precioAnteriorConMoneda() }}</del>
                                        <span class="badge text-bg-success ms-1">-{{ $producto->porcentajeDeOferta() }}%</span>
                                    </div>
                                @endif
                                <span class="producto-precio {{ $aConsultar ? 'precio-a-consultar' : 'text-primary' }}">{{ $producto->precioParaMostrar() }}</span>
                                {{-- El mejor precio según cómo pague, como en Tiendanube: sólo si
                                     algún medio lo baja (ver Producto::mejorPrecioSegunComoPague). --}}
                                @php $mejorPrecio = $producto->mejorPrecioSegunComoPague(); @endphp
                                @if($mejorPrecio)
                                    <div class="producto-mejor-precio">
                                        <span class="producto-mejor-precio-monto">{{ $mejorPrecio['texto'] }}</span>
                                        <span class="producto-mejor-precio-medio">con {{ $mejorPrecio['medio'] }}</span>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- Footer --}}
                    <div class="card-footer border-0 bg-transparent">
                        @php $consulta = $aConsultar ? App\Support\PrecioAConsultar::enlace($producto->descripcion, $producto->url()) : null; @endphp
                        @if($producto->estaDisponible() && ($producto->variantes_activas ?? 0) > 0)
                            {{-- Con variantes hay que elegir (Talle M): se hace en la ficha. --}}
                            <a href="{{ $producto->url() }}" class="btn btn-outline-primary btn-sm w-100">
                                <i class="bi bi-ui-radios-grid"></i> Elegir opciones
                            </a>
                        @elseif($producto->estaDisponible() && $consulta)
                            {{-- Sin precio no se agrega al carrito: se pregunta (ver PrecioAConsultar). --}}
                            <a href="{{ $consulta }}" target="_blank" rel="noopener" class="btn btn-success btn-sm w-100">
                                <i class="bi bi-whatsapp"></i> Consultar por WhatsApp
                            </a>
                        @elseif($producto->estaDisponible())
                            @php $maxGrid = $producto->stockMaximo(); @endphp
                            <form class="form-agregar" data-url="{{ route('carrito.agregar', $producto) }}">
                                @csrf
                                <div class="selector-cantidad selector-cantidad-chico d-flex gap-1 align-items-center">
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-dec" disabled>
                                        <i class="bi bi-dash"></i>
                                    </button>
                                    <input type="number" name="cantidad" value="1" min="1"
                                           @if($maxGrid !== null) max="{{ $maxGrid }}" @endif
                                           data-encargue="{{ $producto->por_encargue ? 1 : 0 }}" data-en-stock="{{ max(0, (int) $producto->stock) }}"
                                           class="form-control form-control-sm text-center qty-grid">
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-inc" {{ $maxGrid === 1 ? 'disabled' : '' }}>
                                        <i class="bi bi-plus"></i>
                                    </button>
                                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                                        <i class="bi bi-cart-plus"></i> Agregar
                                    </button>
                                </div>
                                {{-- "2 en stock · 1 por encargue" (partials/encargue-js). --}}
                                <div class="aviso-encargue d-none" aria-live="polite"></div>
                            </form>
                        @else
                            <button class="btn btn-light btn-sm w-100 text-muted producto-sin-stock-boton" disabled>
                                <i class="bi bi-x-circle me-1"></i> Sin stock
                            </button>
                        @endif
                    </div>

                </div>
            </div>
        @endforeach
    </div>

    @if($productos->hasPages())
        <div class="mt-4">
            {{ $productos->withQueryString()->links('vendor.pagination.tienda') }}
        </div>
    @endif
@endif
