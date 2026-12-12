{{--
    Elegir un ícono viéndolo (un <select> sólo muestra texto): un botón con el ícono
    elegido que abre una grilla para tocar el que se quiere. Cada ícono es un radio,
    así viaja en el formulario como cualquier campo.

        <x-selector-icono name="icono" id="nuevo-icono" :opciones="App\Models\PedidoEstado::ICONOS" :valor="$icono" />

    opciones: [clase de Bootstrap Icons => nombre en palabras]. Los demás atributos van
    a cada radio (ej. data-icono, para que la pantalla siga el cambio).
--}}
@props(['name', 'id', 'opciones', 'valor' => null, 'etiqueta' => 'Ícono'])
@php $valor = isset($opciones[$valor]) ? $valor : array_key_first($opciones); @endphp
<div class="dropdown selector-icono" data-selector-icono>
    <button type="button" class="btn btn-outline-secondary dropdown-toggle selector-icono-boton" id="{{ $id }}"
            data-bs-toggle="dropdown" aria-expanded="false" data-etiqueta="{{ $etiqueta }}"
            title="{{ $etiqueta }}: {{ $opciones[$valor] }}" aria-label="{{ $etiqueta }}: {{ $opciones[$valor] }}">
        <i class="bi {{ $valor }}" data-selector-icono-actual></i>
    </button>
    <div class="dropdown-menu p-2" aria-labelledby="{{ $id }}">
        <div class="selector-icono-grilla" role="radiogroup" aria-label="{{ $etiqueta }}">
            @foreach($opciones as $clase => $nombre)
                <input type="radio" class="btn-check" name="{{ $name }}" id="{{ $id }}-{{ $loop->index }}" value="{{ $clase }}"
                       autocomplete="off" {{ $clase === $valor ? 'checked' : '' }} {{ $attributes }}>
                <label class="btn btn-outline-secondary" for="{{ $id }}-{{ $loop->index }}" title="{{ $nombre }}">
                    <i class="bi {{ $clase }}"></i><span class="visually-hidden">{{ $nombre }}</span>
                </label>
            @endforeach
        </div>
    </div>
</div>

@once
    @push('scripts')
    <script>
        // Al elegir un ícono, el botón lo muestra (con su nombre para el lector de pantalla) y la grilla se cierra.
        document.addEventListener('change', function (e) {
            var radio = e.target;
            if (!radio.matches || !radio.matches('[data-selector-icono] input[type="radio"]')) return;
            var selector = radio.closest('[data-selector-icono]');
            var boton = selector.querySelector('.selector-icono-boton');
            var nombre = selector.querySelector('label[for="' + radio.id + '"]').getAttribute('title');
            selector.querySelector('[data-selector-icono-actual]').className = 'bi ' + radio.value;
            boton.title = boton.getAttribute('data-etiqueta') + ': ' + nombre;
            boton.setAttribute('aria-label', boton.title);
            if (window.bootstrap) bootstrap.Dropdown.getOrCreateInstance(boton).hide();
        });
    </script>
    @endpush
@endonce
