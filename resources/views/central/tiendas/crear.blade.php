{{--
    Crear una tienda (Central\TenantController@create/store). Del nombre salen solos
    el identificador y el subdominio (nombre.tiendawa.com.ar), y se pueden cambiar; o
    se elige "Dominio propio" y se escribe la dirección completa.
    También se eligen las imágenes de sus productos (cómo se cargan, si llevan fotos
    adicionales y cuántas), igual que en Ajustes › Avanzada de la tienda.

    Crearla tarda unos segundos (se arma su base entera): al enviar, el formulario deja
    lugar al avance, en dos pedidos (la base; los datos iniciales), y cada paso se
    tilda cuando termina de verdad. Sin JavaScript se envía de la forma común.
    Variables: $sufijo (dominio de la plataforma para sugerir la dirección, o null).
--}}
@extends('layouts.plataforma')

@section('title', 'Nueva tienda')
@section('migas')
    <li><a href="{{ route('plataforma.panel') }}">Tiendas</a></li>
    <li aria-current="page">Nueva tienda</li>
@endsection

@push('styles')
<style>
    /* Cada paso: gris si falta, ruedita si está andando, tilde verde si terminó. */
    .creando-estado { width: 20px; height: 20px; flex-shrink: 0; border-radius: 50%; border: 2px solid var(--panel-borde-fuerte); display: inline-flex; align-items: center; justify-content: center; }
    [data-estado="andando"] .creando-estado { border: 2px solid #198754; border-right-color: transparent; animation: creando-gira .8s linear infinite; }
    [data-estado="listo"] .creando-estado { border-color: #198754; background: #198754; }
    [data-estado="listo"] .creando-estado::after { content: '✓'; color: #fff; font-size: 12px; font-weight: 700; }
    [data-estado="salteado"] { display: none !important; }
    [data-estado="andando"] { font-weight: 600; }
    /* La ayuda de la dirección, según sea subdominio o dominio propio. */
    #direccion[data-tipo="propio"] [data-ayuda="subdominio"],
    #direccion[data-tipo="subdominio"] [data-ayuda="propio"] { display: none; }
    @keyframes creando-gira { to { transform: rotate(360deg); } }
</style>
@endpush

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8 col-xl-7">
        <h3 class="mb-1"><i class="bi bi-plus-circle"></i> Nueva tienda</h3>
        <p class="text-muted mb-4">Se arma su base completa y su dueño ya puede entrar al panel.</p>

        <div class="card">
            {{-- El avance, mientras se crea. --}}
            <div id="creando" class="card-body p-4 d-none" aria-live="polite">
                <h5 class="mb-1">Creando «<span id="creando-nombre"></span>»</h5>
                <p class="text-muted small mb-3">Tarda unos segundos: se arma su base de datos completa. No cierres esta página.</p>
                <div class="progress" style="height: 12px;" role="progressbar" aria-label="Avance" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-success" id="creando-barra" style="width: 0%"></div>
                </div>
                <ul class="list-unstyled mt-3 mb-2" id="creando-pasos">
                    <li class="d-flex align-items-center gap-2 py-1" data-paso="base"><span class="creando-estado"></span> Creando la tienda y su base de datos</li>
                    <li class="d-flex align-items-center gap-2 py-1" data-paso="datos"><span class="creando-estado"></span> Cargando los datos iniciales (usuario, monedas y permisos)</li>
                    <li class="d-flex align-items-center gap-2 py-1" data-paso="listo"><span class="creando-estado"></span> ¡Lista!</li>
                </ul>
                <small class="text-muted" id="creando-tiempo"></small>
                <div class="alert alert-danger mt-3 mb-0 d-none" id="creando-error"></div>
                <div class="text-end mt-3 d-none" id="creando-cerrar">
                    <a href="{{ route('plataforma.panel') }}" class="btn btn-secondary">Volver a la lista</a>
                </div>
            </div>

            <form method="POST" action="{{ route('plataforma.tiendas.store') }}" id="form-crear" class="card-body p-4" novalidate>
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="nombre">Nombre de la tienda</label>
                    <input type="text" name="nombre" id="nombre" class="form-control @error('nombre') is-invalid @enderror"
                           value="{{ old('nombre') }}" placeholder="Rincón Deportivo" required autofocus>
                    @error('nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                {{-- Con subdominio se escribe sólo el nombre (sale solo del de la tienda) y el
                     dominio de la plataforma va pegado; con dominio propio, la dirección completa.
                     Sin dominio de plataforma (CENTRAL_DOMAIN) no hay subdominio: sólo completa. --}}
                @php $tipoDireccion = $sufijo ? old('tipo_direccion', 'subdominio') : 'propio'; @endphp
                <div class="mb-3" id="direccion" data-tipo="{{ $tipoDireccion }}">
                    <label class="form-label" for="dominio">Dirección</label>
                    @if($sufijo)
                        <div class="btn-group w-100 mb-2" role="group" aria-label="Tipo de dirección">
                            <input type="radio" class="btn-check" name="tipo_direccion" id="tipo_subdominio" value="subdominio" autocomplete="off" {{ $tipoDireccion === 'subdominio' ? 'checked' : '' }}>
                            <label class="btn btn-outline-primary" for="tipo_subdominio"><i class="bi bi-link-45deg"></i> Subdominio</label>
                            <input type="radio" class="btn-check" name="tipo_direccion" id="tipo_propio" value="propio" autocomplete="off" {{ $tipoDireccion === 'propio' ? 'checked' : '' }}>
                            <label class="btn btn-outline-primary" for="tipo_propio"><i class="bi bi-globe2"></i> Dominio propio</label>
                        </div>
                    @endif
                    <div class="input-group">
                        <input type="text" name="dominio" id="dominio" class="form-control @error('dominio') is-invalid @enderror"
                               value="{{ old('dominio') }}" placeholder="{{ $tipoDireccion === 'subdominio' ? 'rincon-deportivo' : 'mitienda.com' }}" required
                               autocapitalize="off" spellcheck="false" @if($sufijo) data-sufijo="{{ $sufijo }}" @endif>
                        @if($sufijo)<span class="input-group-text" id="dominio-sufijo">.{{ $sufijo }}</span>@endif
                    </div>
                    @error('dominio')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    @if($sufijo)
                        <div class="form-text" data-ayuda="subdominio">
                            La tienda abre en <strong id="dominio-completo">{{ old('dominio') ?: 'nombre' }}.{{ $sufijo }}</strong>.
                            Sale sola del nombre; va con letras, números y guiones.
                        </div>
                    @endif
                    <div class="form-text" data-ayuda="propio">El dominio de la tienda, completo y tal cual, sin http:// ni www (ej. farmaciasol.com.ar).</div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="email">Email del dueño</label>
                        <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror"
                               value="{{ old('email') }}" placeholder="duenio@mitienda.com" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="plan">Plan</label>
                        <select name="plan" id="plan" class="form-select">
                            @foreach(['free' => 'Gratis', 'basic' => 'Básico', 'pro' => 'Pro'] as $valor => $texto)
                                <option value="{{ $valor }}" {{ old('plan', 'free') === $valor ? 'selected' : '' }}>{{ $texto }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="slug">Identificador</label>
                    <input type="text" name="slug" id="slug" class="form-control font-monospace @error('slug') is-invalid @enderror"
                           value="{{ old('slug') }}" placeholder="rincon_deportivo" required autocapitalize="off" spellcheck="false">
                    @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Nombre interno de su base de datos. Sale solo del nombre y no se puede cambiar después.</div>
                </div>

                {{-- Igual que en Ajustes › Avanzada de la tienda, donde se cambia después. --}}
                @php
                    $modoImagen = old('modo_imagen_producto', 'solo_url');
                    $modosImagen = [
                        'ambos'        => ['bi-images', 'Ambos', 'Subir un archivo o pegar una URL externa.', null, null],
                        'solo_url'     => ['bi-link-45deg', 'Solo URL', 'Solo una URL externa.', 'No usa espacio en el servidor.', 'text-success'],
                        'solo_archivo' => ['bi-upload', 'Solo archivo', 'Solo subir al servidor.', 'Consume espacio.', 'text-danger'],
                    ];
                @endphp
                <fieldset class="mb-4">
                    <legend class="ajuste-seccion">Imágenes de productos</legend>
                    <div class="ajuste-tarjeta mb-3">
                        <div class="fw-semibold">Cómo se cargan</div>
                        <div class="small text-muted">Qué opciones tienen los usuarios al crear o editar un producto.</div>
                        <div class="row g-2 mt-1">
                            @foreach($modosImagen as $valor => [$icono, $titulo, $detalle, $nota, $notaClase])
                                <div class="col-md-4">
                                    <input type="radio" class="btn-check" name="modo_imagen_producto" id="modo_{{ $valor }}" value="{{ $valor }}" autocomplete="off" {{ $modoImagen === $valor ? 'checked' : '' }}>
                                    <label class="ajuste-opcion h-100" for="modo_{{ $valor }}">
                                        <span class="fw-semibold d-block"><i class="bi {{ $icono }}"></i> {{ $titulo }}</span>
                                        <span class="small text-muted">{{ $detalle }} @if($nota)<span class="{{ $notaClase }}">{{ $nota }}</span>@endif</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @error('modo_imagen_producto')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                    </div>

                    <div class="row g-3">
                        <div class="col-md-7">
                            @include('admin.configuraciones.partials.interruptor', [
                                'nombre' => 'imagenes_adicionales_activas',
                                'titulo' => 'Imágenes adicionales por producto',
                                'ayuda'  => 'Fotos extra además de la portada, en un carrusel en la ficha.',
                                'activo' => true,
                            ])
                        </div>
                        <div class="col-md-5">
                            <div class="ajuste-tarjeta h-100">
                                <label for="max_imagenes_adicionales" class="fw-semibold d-block">Máximo por producto</label>
                                <div class="small text-muted">Sin contar la portada. Entre 1 y 20.</div>
                                <div class="input-group mt-2" style="max-width: 160px;">
                                    <input type="number" class="form-control @error('max_imagenes_adicionales') is-invalid @enderror"
                                           id="max_imagenes_adicionales" name="max_imagenes_adicionales"
                                           value="{{ old('max_imagenes_adicionales', 3) }}" min="1" max="20">
                                    <span class="input-group-text">fotos</span>
                                </div>
                                @error('max_imagenes_adicionales')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>
                </fieldset>

                <div class="form-check mb-4">
                    <input type="checkbox" name="seed" value="1" class="form-check-input" id="seed" {{ old('seed', !old('_token')) ? 'checked' : '' }}>
                    <label class="form-check-label" for="seed">
                        Cargar los datos iniciales
                        <span class="d-block small text-muted">El usuario tredevs@gmail.com para entrar a su panel, las monedas y los permisos.</span>
                    </label>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('plataforma.panel') }}" class="btn btn-outline-secondary">Cancelar</a>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Crear tienda</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('form-crear');
    var nombre = document.getElementById('nombre');
    var slug = document.getElementById('slug');
    var dominio = document.getElementById('dominio');
    var sufijo = dominio.getAttribute('data-sufijo');
    var direccion = document.getElementById('direccion');
    var sufijoVisible = document.getElementById('dominio-sufijo');
    var completo = document.getElementById('dominio-completo');

    // Del nombre salen el identificador y el subdominio, hasta que alguien los toque a mano.
    function plano(texto, separador) {
        return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, separador).replace(new RegExp('^' + separador + '+|' + separador + '+$', 'g'), '').slice(0, 40);
    }
    function tipo() {
        var elegido = form.querySelector('[name="tipo_direccion"]:checked');
        return elegido ? elegido.value : 'propio';
    }
    function mostrarCompleto() {
        if (completo) completo.textContent = (dominio.value || 'nombre') + '.' + sufijo;
    }
    // Subdominio: el dominio de la plataforma pegado al campo. Dominio propio: sin él.
    function aplicarTipo() {
        var t = tipo();
        direccion.setAttribute('data-tipo', t);
        if (sufijoVisible) {
            if (t === 'subdominio') dominio.insertAdjacentElement('afterend', sufijoVisible); else sufijoVisible.remove();
        }
        dominio.placeholder = t === 'subdominio' ? 'rincon-deportivo' : 'mitienda.com';
        mostrarCompleto();
    }

    [slug, dominio].forEach(function (campo) {
        campo.addEventListener('input', function () { campo.dataset.tocado = campo.value ? '1' : ''; });
    });
    dominio.addEventListener('input', mostrarCompleto);
    nombre.addEventListener('input', function () {
        if (!slug.dataset.tocado) slug.value = plano(nombre.value, '_').replace(/^[0-9_]+/, '');
        if (tipo() === 'subdominio' && !dominio.dataset.tocado) {
            dominio.value = plano(nombre.value, '-');
            mostrarCompleto();
        }
    });

    // Al cambiar de tipo, lo escrito en el otro queda guardado por si vuelve.
    var delOtroTipo = { valor: '', tocado: '' };
    form.querySelectorAll('[name="tipo_direccion"]').forEach(function (opcion) {
        opcion.addEventListener('change', function () {
            var guardado = delOtroTipo;
            delOtroTipo = { valor: dominio.value, tocado: dominio.dataset.tocado || '' };
            dominio.dataset.tocado = guardado.tocado;
            dominio.value = tipo() === 'subdominio' && !guardado.tocado ? plano(nombre.value, '-') : guardado.valor;
            dominio.classList.remove('is-invalid');
            direccion.querySelectorAll('.invalid-feedback').forEach(function (d) { d.remove(); });
            aplicarTipo();
            dominio.focus();
        });
    });
    aplicarTipo();

    var panel = document.getElementById('creando');
    var barra = document.getElementById('creando-barra');
    var tiempo = document.getElementById('creando-tiempo');
    var error = document.getElementById('creando-error');

    function paso(cual, estado) { panel.querySelector('[data-paso="' + cual + '"]').setAttribute('data-estado', estado); }

    // La barra: dentro de cada paso avanza según lo que suele tardar (se acerca al tope
    // sin llegar) y salta cuando el paso termina de verdad.
    var desde = 0, hasta = 0, segundos = 1, inicioPaso = 0, inicio = 0, reloj = null;
    function tramo(a, b, duracion) { desde = a; hasta = b; segundos = duracion; inicioPaso = Date.now(); }
    function avanzar(p) { barra.style.width = p + '%'; barra.parentNode.setAttribute('aria-valuenow', Math.round(p)); }
    function latir() {
        var t = (Date.now() - inicioPaso) / 1000;
        avanzar(desde + (hasta - desde) * (1 - Math.exp(-t / segundos)));
        var total = Math.round((Date.now() - inicio) / 1000);
        tiempo.textContent = total > 0 ? 'Van ' + total + (total === 1 ? ' segundo' : ' segundos') + '…' : '';
    }

    function limpiarErrores() {
        form.querySelectorAll('.is-invalid').forEach(function (c) { c.classList.remove('is-invalid'); });
        form.querySelectorAll('.invalid-feedback').forEach(function (d) { d.remove(); });
    }
    function mostrarErrores(errores) {
        Object.keys(errores).forEach(function (campo) {
            var control = form.querySelector('[name="' + campo + '"]');
            if (!control) return;
            var aviso = document.createElement('div');
            aviso.className = 'invalid-feedback d-block';
            aviso.textContent = errores[campo][0];
            if (control.type === 'radio') {   // un grupo de opciones: el aviso va debajo de todas
                control.closest('.ajuste-tarjeta').appendChild(aviso);
                return;
            }
            control.classList.add('is-invalid');
            // Debajo del campo, o de su grupo si lleva un agregado al lado ("fotos").
            (control.closest('.input-group') || control).insertAdjacentElement('afterend', aviso);
        });
        var primero = form.querySelector('.is-invalid');
        if (primero) primero.focus();
    }
    function volverAlFormulario() {
        clearInterval(reloj);
        panel.classList.add('d-none');
        form.classList.remove('d-none');
        form.querySelector('[type=submit]').disabled = false;
    }
    function fallo(mensaje) {
        clearInterval(reloj);
        barra.classList.remove('progress-bar-animated');
        barra.classList.replace('bg-success', 'bg-danger');
        error.textContent = mensaje;
        error.classList.remove('d-none');
        document.getElementById('creando-cerrar').classList.remove('d-none');
    }
    function mensajeDe(r) {
        if (r.status === 404 || r.status === 419) return 'Se cerró la sesión de la consola. Volvé a entrar y fijate en la lista si la tienda llegó a crearse.';
        return 'No se pudo terminar (error ' + r.status + '). Fijate en la lista si la tienda llegó a crearse.';
    }
    function pedir(url, datos) {
        return fetch(url, { method: 'POST', body: datos, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    }
    function terminar(listo) {
        clearInterval(reloj);
        avanzar(100);
        barra.classList.remove('progress-bar-animated');
        paso('listo', 'listo');
        tiempo.textContent = 'Lista en ' + Math.max(1, Math.round((Date.now() - inicio) / 1000)) + ' segundos.';
        setTimeout(function () { window.location.href = listo; }, 900);
    }

    form.addEventListener('submit', function (e) {
        if (!window.fetch) return;   // sin fetch, el envío común (crea todo de una vez)
        e.preventDefault();
        limpiarErrores();

        var datos = new FormData(form);
        var conDatos = document.getElementById('seed').checked;
        form.querySelector('[type=submit]').disabled = true;
        document.getElementById('creando-nombre').textContent = datos.get('nombre') || datos.get('slug');
        error.classList.add('d-none');
        barra.classList.add('progress-bar-animated');
        barra.classList.replace('bg-danger', 'bg-success');
        paso('base', 'andando');
        paso('datos', conDatos ? 'pendiente' : 'salteado');
        paso('listo', 'pendiente');
        form.classList.add('d-none');
        panel.classList.remove('d-none');

        inicio = Date.now();
        // Medido en local: la base tarda 6 a 12 s; a los 6 s la barra anda por el 60 %.
        tramo(0, conDatos ? 78 : 92, 4);
        avanzar(0);
        reloj = setInterval(latir, 200);

        pedir(form.action, datos).then(function (r) {
            if (r.status === 422) {
                return r.json().then(function (j) { volverAlFormulario(); mostrarErrores(j.errors || {}); });
            }
            if (!r.ok) return fallo(mensajeDe(r));

            return r.json().then(function (j) {
                paso('base', 'listo');
                if (!j.datosIniciales) return terminar(j.listo);

                paso('datos', 'andando');
                tramo(80, 97, 1.5);
                var token = new FormData();
                token.append('_token', datos.get('_token'));
                return pedir(j.datosIniciales, token).then(function (r2) {
                    if (!r2.ok) return fallo(mensajeDe(r2));
                    return r2.json().then(function (j2) { paso('datos', 'listo'); terminar(j2.listo); });
                });
            });
        }).catch(function () {
            fallo('Se cortó la conexión. Fijate en la lista si la tienda llegó a crearse.');
        });
    });
})();
</script>
@endpush
