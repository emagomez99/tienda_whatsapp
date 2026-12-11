@extends('layouts.admin')

@section('title', 'Características')

@section('content')
@php $puedeEditar = auth()->user()->puede('etiquetas.editar'); @endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h3 class="mb-0"><i class="bi bi-ui-checks"></i> Características</h3>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <x-ayuda id="ayuda-caracteristicas" titulo="Cómo funcionan las características">
            @include('admin.ayudas.caracteristicas')
        </x-ayuda>
        @if(auth()->user()->puede('etiquetas.crear'))
        <a href="{{ route('admin.etiquetas.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Crear característica
        </a>
        @endif
        @if(auth()->user()->puede('categorias.ver'))
        <a href="{{ route('admin.categorias.index') }}" class="btn btn-outline-secondary" title="Volver a Categorías">
            <i class="bi bi-arrow-left"></i><span class="d-none d-sm-inline"> Volver</span>
        </a>
        @endif
    </div>
</div>

<p class="text-muted mb-4">Marca, Sabor, Contenido… y lo que se escribió en cada una. Acá corregís algo mal escrito, juntás repetidos o las ocultás en la tienda. Cuáles lleva cada producto se elige en su <a href="{{ route('admin.categorias.index') }}">categoría</a>.</p>

@include('admin.etiquetas.partials.fusion-propuesta')

<x-filtros :url="route('admin.etiquetas.index')" buscar="Buscar característica o valor (ej.: Marca, Arcor)" titulo="Filtrar características"
           :campos="[
               ['nombre' => 'global', 'titulo' => 'Se pide en', 'todos' => 'Todas', 'opciones' => ['1' => 'Todos los productos', '0' => 'Algunas categorías']],
               ['nombre' => 'visible', 'titulo' => 'En la tienda', 'todos' => 'Todas', 'opciones' => ['1' => 'Se muestra', '0' => 'Oculta']],
               ['nombre' => 'varios', 'titulo' => 'Un producto puede tener más de un valor', 'ficha' => 'Varios valores', 'todos' => 'Todas', 'opciones' => ['1' => 'Sí', '0' => 'No']],
           ]" />

@if($etiquetas->isEmpty())
    @include('admin.partials.vacio', ['icono' => 'bi-ui-checks', 'filtrado' => 'Ninguna característica coincide con lo que buscás', 'nada' => 'Todavía no cargaste ninguna característica', 'url' => route('admin.etiquetas.index'), 'crear' => auth()->user()->puede('etiquetas.crear') ? route('admin.etiquetas.create') : null, 'crearTexto' => 'Crear la primera característica'])
@else
    <div class="card">
        <ul class="list-group list-group-flush">
            @foreach($etiquetas as $etiqueta)
                @php
                    $valores = $valoresPorEtiqueta[$etiqueta->id];
                    $abierta = $buscar !== '';
                    // Dónde se pide: en todos los productos, o en qué categorías (hasta 3 a la vista).
                    $categorias = $categoriasQuePiden[$etiqueta->id] ?? [];
                    $seVeEn = implode(', ', array_slice($categorias, 0, 3)) . (count($categorias) > 3 ? ' y ' . (count($categorias) - 3) . ' más' : '');
                @endphp
                <li class="list-group-item p-0">
                    <div class="d-flex align-items-center gap-2 px-3 py-2">
                        <button type="button" class="btn btn-sm btn-link text-secondary p-0 etiqueta-toggle {{ $abierta ? '' : 'collapsed' }}"
                                data-bs-toggle="collapse" data-bs-target="#valores-{{ $etiqueta->id }}"
                                aria-expanded="{{ $abierta ? 'true' : 'false' }}" title="Ver lo que se escribió en los productos">
                            <i class="bi bi-chevron-right"></i>
                        </button>

                        @if($puedeEditar)
                            <form action="{{ route('admin.etiquetas.visibilidad', $etiqueta) }}" method="POST" class="m-0" data-mantener-lugar>
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-link p-0 {{ $etiqueta->visible_usuarios ? 'text-success' : 'text-muted' }}"
                                        title="{{ $etiqueta->visible_usuarios ? 'Se muestra en la tienda. Tocá para ocultarla.' : 'Oculta en la tienda. Tocá para mostrarla.' }}">
                                    <i class="bi {{ $etiqueta->visible_usuarios ? 'bi-eye' : 'bi-eye-slash' }}"></i>
                                </button>
                            </form>
                        @endif

                        <div class="flex-grow-1 texto-largo" role="button" data-bs-toggle="collapse" data-bs-target="#valores-{{ $etiqueta->id }}">
                            <strong class="{{ $etiqueta->visible_usuarios ? '' : 'text-muted' }}">{{ $etiqueta->nombre }}</strong>
                            <span class="text-muted small ms-2">
                                {{ $etiqueta->valores_count }} {{ $etiqueta->valores_count === 1 ? 'valor' : 'valores' }}
                                · {{ $etiqueta->productos_count }} {{ $etiqueta->productos_count === 1 ? 'producto' : 'productos' }}
                            </span>
                            @if($etiqueta->global)
                                <div class="small text-muted"><i class="bi bi-globe"></i> Se pide en todos los productos{{ $etiqueta->obligatoria_global ? ' (obligatoria)' : '' }}</div>
                            @elseif($seVeEn !== '')
                                <div class="small text-muted"><i class="bi bi-bookshelf"></i> La {{ count($categorias) === 1 ? 'pide' : 'piden' }}: {{ $seVeEn }}</div>
                            @endif
                        </div>

                        <div class="btn-group">
                            @if(auth()->user()->puede('etiquetas.editar'))
                            <a href="{{ route('admin.etiquetas.edit', $etiqueta) }}" class="btn btn-sm btn-outline-primary" title="Editar característica">
                                <i class="bi bi-pencil"></i>
                            </a>
                            @endif
                            @if(auth()->user()->puede('etiquetas.eliminar'))
                            <form action="{{ route('admin.etiquetas.destroy', $etiqueta) }}" method="POST"
                                  data-confirmar="¿Eliminar la característica «{{ $etiqueta->nombre }}»?"
                                  data-confirmar-detalle="{{ $etiqueta->valores_count === 0
                                      ? 'No tiene valores: ningún producto la usa.'
                                      : 'Se ' . ($etiqueta->valores_count === 1 ? 'borra también su único valor' : 'borran también sus ' . $etiqueta->valores_count . ' valores')
                                        . ($etiqueta->productos_count === 0 ? ', que ningún producto usa.' : ' y se quita de ' . $etiqueta->productos_count . ($etiqueta->productos_count === 1 ? ' producto.' : ' productos.'))
                                      . (count($categorias) ? ' Además, ' . (count($categorias) === 1 ? 'la categoría ' : 'las categorías ') . $seVeEn . ' ya no la ' . (count($categorias) === 1 ? 'va' : 'van') . ' a pedir.' : '') }}"
                                  data-confirmar-boton="Sí, eliminar">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar característica">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </div>

                    <div class="collapse {{ $abierta ? 'show' : '' }}" id="valores-{{ $etiqueta->id }}">
                        <div class="ps-5 pe-3 pb-2">
                            @forelse($valores as $valor)
                                @include('admin.etiquetas.partials.valor-fila', ['valor' => $valor, 'puedeEditar' => $puedeEditar])
                            @empty
                                <div class="text-muted small py-1">Todavía no hay productos con esta característica.</div>
                            @endforelse

                            @if($etiqueta->valores_count > $valores->count())
                                <a href="{{ route('admin.etiquetas.show', ['etiqueta' => $etiqueta, 'buscar' => $buscar ?: null]) }}" class="small d-inline-block mt-1 ms-2">
                                    Ver los {{ number_format($etiqueta->valores_count, 0, ',', '.') }} valores <i class="bi bi-arrow-right"></i>
                                </a>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="d-flex justify-content-center mt-3">
        {{ $etiquetas->withQueryString()->links() }}
    </div>
@endif

<p class="text-muted small mt-3">
    El ojito <i class="bi bi-eye"></i> dice si tus clientes lo ven en la tienda. Ocultar no borra nada: tus productos lo siguen
    teniendo, y un menú armado con ese valor sigue mostrando esos productos.
</p>
@endsection

@push('styles')
<style>
    .etiqueta-toggle i { display: inline-block; transition: transform .2s; }
    .etiqueta-toggle:not(.collapsed) i { transform: rotate(90deg); }
</style>
@endpush

@push('scripts')
    @include('admin.etiquetas.partials.valores-scripts')
@endpush
