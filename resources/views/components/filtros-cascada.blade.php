{{-- Los filtros por característica de un menú o de una categoría (App\Support\FiltrosDelCatalogo). --}}
@if($filtrosDelCatalogo->hay())
    @php
        $etiquetasFiltro = $filtrosDelCatalogo->etiquetas();
        $filtrosRequeridos = $filtrosDelCatalogo->requeridos();
        $filtrosConfig = $filtrosDelCatalogo->config();
    @endphp

    @php $hayFiltrosActivos = !empty($filtrosAplicados); @endphp
    {{-- Obligatorios: a la vista (sin elegirlos no se ve nada). Opcionales: en el panel
         "Filtrar" de tienda/partials/barra-refinar, que trae los mismos selects. --}}
    @if($filtrosRequeridos)
    <div class="card mb-4" id="filtros-cascada">
        <div class="card-header py-2"
             id="filtros-toggle-header"
             role="button"
             onclick="toggleFiltrosMobile(this)">
            <div class="d-flex justify-content-between align-items-center">
                <span><i class="bi bi-funnel"></i> Filtrar productos</span>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-secondary" id="contador-resultados" style="display: none;">
                        <i class="bi bi-box"></i> <span id="total-productos">0</span> productos
                    </span>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-limpiar"
                            style="display: none;"
                            onclick="event.stopPropagation();">
                        <i class="bi bi-x-circle"></i> Limpiar
                    </button>
                    <i class="bi bi-chevron-down d-lg-none" id="filtros-chevron"></i>
                </div>
            </div>
        </div>
        <div id="filtros-body-collapse">
        <div class="card-body py-3">
            @include('tienda.partials.selects-cascada')
        </div>
        </div>
    </div>
    @endif

    {{-- El plegado en el celular (.filtros-collapsed/.filtros-expanded) está en tienda.css. --}}
    @push('scripts')
    <script>
    function toggleFiltrosMobile(header) {
        if (window.innerWidth >= 992) return;
        var body = document.getElementById('filtros-body-collapse');
        var chevron = document.getElementById('filtros-chevron');
        if (body.classList.contains('filtros-collapsed')) {
            body.classList.remove('filtros-collapsed');
            body.classList.add('filtros-expanded');
            chevron.classList.add('rotado');
        } else {
            body.classList.remove('filtros-expanded');
            body.classList.add('filtros-collapsed');
            chevron.classList.remove('rotado');
        }
    }
    document.addEventListener('DOMContentLoaded', function() {
        var body = document.getElementById('filtros-body-collapse');
        var chevron = document.getElementById('filtros-chevron');
        if (!body) return;
        if (window.innerWidth < 992) {
            var hayFiltros = {{ $hayFiltrosActivos ? 'true' : 'false' }};
            if (hayFiltros) {
                body.classList.add('filtros-expanded');
                if (chevron) chevron.classList.add('rotado');
            } else {
                body.classList.add('filtros-collapsed');
            }
        }
    });
    </script>
    @endpush

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Qué página es, para los pedidos por AJAX ({menu_id: 5} o {categoria_id: 3}),
            // y lo que la dirección tiene que conservar al filtrar (?menu= en un menú sin slug).
            const contexto = @json((object) $filtrosDelCatalogo->contexto());
            const enLaDireccion = @json((object) $filtrosDelCatalogo->enLaDireccion());
            const filtrosAplicados = @json($filtrosAplicados ?? []);
            const selectores = document.querySelectorAll('.filtro-select');
            const ordenEtiquetas = @json($etiquetasFiltro->pluck('id')->toArray());
            const filtrosRequeridos = {{ $filtrosRequeridos ? 'true' : 'false' }};
            const filtrosConfig = @json($filtrosConfig);
            const productosContainer = document.getElementById('productos-container');
            const contadorResultados = document.getElementById('contador-resultados');
            const totalProductos = document.getElementById('total-productos');
            const btnLimpiar = document.getElementById('btn-limpiar');
            const textoOpcionVacia = filtrosRequeridos ? 'Seleccionar...' : 'Todos';

            // Elementos de búsqueda
            const inputBuscar = document.getElementById('buscar-productos');
            const btnBuscar = document.getElementById('btn-buscar');
            const btnLimpiarBusqueda = document.getElementById('btn-limpiar-busqueda');
            const busquedaContexto = document.getElementById('busqueda-contexto');

            let cargaInicial = true;
            const cacheValores = {};
            let cargandoProductos = false;
            let debounceTimer = null;

            // Obtener término de búsqueda
            // Texto que va dentro de un HTML armado a mano (innerHTML).
            function escaparHtml(texto) {
                const nodo = document.createElement('span');
                nodo.textContent = texto;
                return nodo.innerHTML;
            }

            function obtenerBusqueda() {
                return inputBuscar ? inputBuscar.value.trim() : '';
            }

            // Actualizar UI de búsqueda
            function actualizarUIBusqueda() {
                const termino = obtenerBusqueda();
                if (btnLimpiarBusqueda) {
                    btnLimpiarBusqueda.style.display = termino ? 'block' : 'none';
                }
                if (busquedaContexto) {
                    busquedaContexto.style.display = (termino && hayFiltrosSeleccionados()) ? 'block' : 'none';
                }
            }

            // Un filtro está "completo" si tiene valor, o si su etiqueta permite Todos (vacío = Todos)
            function esFiltroCompleto(select) {
                if (select.value) return true;
                const etiquetaId = String(select.dataset.etiquetaId);
                return filtrosConfig.hasOwnProperty(etiquetaId) ? filtrosConfig[etiquetaId] : true;
            }

            // Actualizar estado habilitado/deshabilitado de filtros (modo compuesto)
            function actualizarEstadoFiltros() {
                if (!filtrosRequeridos) return;

                let habilitarSiguiente = true;
                selectores.forEach((select, index) => {
                    if (index === 0) {
                        select.disabled = false;
                    } else {
                        select.disabled = !habilitarSiguiente;
                    }
                    if (!esFiltroCompleto(select)) {
                        habilitarSiguiente = false;
                    }
                });
            }

            // Verificar si todos los filtros están completos
            function todosLosFiltrosCompletos() {
                for (const select of selectores) {
                    if (!esFiltroCompleto(select)) return false;
                }
                return true;
            }

            // Verificar si hay algún filtro seleccionado
            function hayFiltrosSeleccionados() {
                for (const select of selectores) {
                    if (select.value) return true;
                }
                return false;
            }

            // Obtener filtros actuales como objeto
            function obtenerFiltrosActuales() {
                const filtros = {};
                selectores.forEach(select => {
                    if (select.value) {
                        filtros[select.dataset.etiquetaId] = select.value;
                    }
                });
                return filtros;
            }

            // Cargar productos via AJAX
            async function cargarProductos(pagina = 1) {
                if (cargandoProductos) return;

                const busqueda = obtenerBusqueda();

                // En modo compuesto, solo cargar si todos están completos
                if (filtrosRequeridos && !todosLosFiltrosCompletos()) {
                    productosContainer.innerHTML = `
                        <div class="alert alert-info">
                            <i class="bi bi-hand-index"></i> <strong>Selecciona los filtros</strong> para ver los productos disponibles.
                        </div>
                    `;
                    contadorResultados.style.display = 'none';
                    btnLimpiar.style.display = hayFiltrosSeleccionados() ? 'inline-block' : 'none';
                    actualizarUIBusqueda();
                    return;
                }

                cargandoProductos = true;
                // El botón del panel "Filtrar" muestra cuántos va a ver (tienda/partials/barra-refinar).
                document.dispatchEvent(new CustomEvent('catalogo:productos', { detail: { cargando: true } }));

                // Mostrar loading
                // Lo que escribió el visitante va escapado: se arma como HTML.
                const mensajeCarga = busqueda
                    ? `Buscando "<strong>${escaparHtml(busqueda)}</strong>" en productos filtrados...`
                    : 'Buscando productos...';

                productosContainer.innerHTML = `
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2 text-muted">${mensajeCarga}</p>
                    </div>
                `;

                try {
                    const params = new URLSearchParams(Object.assign({}, contexto, { page: pagina }));
                    const filtros = obtenerFiltrosActuales();

                    Object.entries(filtros).forEach(([key, value]) => {
                        params.append(`filtros[${key}]`, value);
                    });

                    // Agregar término de búsqueda
                    if (busqueda) {
                        params.append('buscar', busqueda);
                    }

                    // Lo de la barra "Filtrar / Ordenar por" (está en la dirección).
                    const actual = new URLSearchParams(window.location.search);
                    ['orden', 'precio_desde', 'precio_hasta', 'con_stock'].forEach(function (clave) {
                        if (actual.get(clave)) params.append(clave, actual.get(clave));
                    });

                    const response = await fetch(`/productos/ajax?${params.toString()}`);
                    const data = await response.json();

                    productosContainer.innerHTML = data.html;
                    totalProductos.textContent = data.total;
                    document.dispatchEvent(new CustomEvent('catalogo:productos', { detail: { total: data.total } }));
                    contadorResultados.style.display = 'inline-block';
                    btnLimpiar.style.display = 'inline-block';

                    // Actualizar URL sin recargar (para que el usuario pueda compartir/refrescar)
                    actualizarURL(filtros, pagina, busqueda);

                    // Actualizar UI de búsqueda
                    actualizarUIBusqueda();

                    // Scroll al inicio del contenedor de productos
                    if (pagina > 1) {
                        productosContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }

                } catch (error) {
                    console.error('Error cargando productos:', error);
                    document.dispatchEvent(new CustomEvent('catalogo:productos', { detail: { total: null } }));
                    productosContainer.innerHTML = `
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle"></i> Error al cargar productos. Intenta nuevamente.
                        </div>
                    `;
                } finally {
                    cargandoProductos = false;
                }
            }

            // Interceptar clics en paginación (event delegation)
            productosContainer.addEventListener('click', function(e) {
                const link = e.target.closest('.pagination a.page-link');
                if (link) {
                    e.preventDefault();
                    const url = new URL(link.href);
                    const pagina = url.searchParams.get('page') || 1;
                    cargarProductos(parseInt(pagina));
                }
            });

            // Actualizar URL con los filtros actuales
            function actualizarURL(filtros, pagina = 1, busqueda = '') {
                const url = new URL(window.location);

                // En URL de slug (/catalogo/xxx, /categoria/xxx) no hace falta: ya está en el path
                Object.keys(enLaDireccion).forEach(function (clave) {
                    url.searchParams.set(clave, enLaDireccion[clave]);
                });

                // Limpiar filtros anteriores, página y búsqueda
                ordenEtiquetas.forEach(id => {
                    url.searchParams.delete('f' + id);
                });
                url.searchParams.delete('page');
                url.searchParams.delete('buscar');

                // Agregar filtros actuales
                Object.entries(filtros).forEach(([key, value]) => {
                    url.searchParams.set('f' + key, value);
                });

                // Agregar página si no es la primera
                if (pagina > 1) {
                    url.searchParams.set('page', pagina);
                }

                // Agregar búsqueda si existe
                if (busqueda) {
                    url.searchParams.set('buscar', busqueda);
                }

                window.history.replaceState({}, '', url);
            }

            // Generar clave de caché
            function generarClaveCache(etiquetaId, filtros) {
                return etiquetaId + ':' + JSON.stringify(filtros);
            }

            // Obtener filtros anteriores (para carga inicial)
            function obtenerFiltrosAnterioresInicial(etiquetaIdActual) {
                const filtros = {};
                const indexActual = ordenEtiquetas.indexOf(parseInt(etiquetaIdActual));
                ordenEtiquetas.forEach((etiquetaId, orden) => {
                    if (orden < indexActual && filtrosAplicados[etiquetaId]) {
                        filtros[etiquetaId] = filtrosAplicados[etiquetaId];
                    }
                });
                return filtros;
            }

            // Obtener filtros anteriores (para cambios del usuario)
            function obtenerFiltrosAnteriores(etiquetaIdActual) {
                const filtros = {};
                const indexActual = ordenEtiquetas.indexOf(parseInt(etiquetaIdActual));
                selectores.forEach(select => {
                    const orden = parseInt(select.dataset.orden);
                    if (orden < indexActual && select.value) {
                        filtros[select.dataset.etiquetaId] = select.value;
                    }
                });
                return filtros;
            }

            // Poblar select con valores
            function poblarSelect(selectElement, valores, valorActual) {
                const nombre = selectElement.dataset.nombre;
                const etiquetaId = String(selectElement.dataset.etiquetaId);
                const mostrarTodosEsta = filtrosConfig.hasOwnProperty(etiquetaId) ? filtrosConfig[etiquetaId] : true;
                // "Todos" aparece si está permitido (independiente del modo).
                // En Individual sin Todos → disabled para que no sea seleccionable.
                // En Compuesto sin Todos → no disabled (el select mismo puede estar disabled).
                // Con nodos y textContent: el nombre de la característica lo escribe alguien
                // del equipo de la tienda y no tiene que poder meter HTML acá.
                const opcionVacia = document.createElement('option');
                opcionVacia.value = '';
                if (mostrarTodosEsta) {
                    opcionVacia.textContent = 'Todos';
                } else {
                    opcionVacia.textContent = 'Seleccionar ' + nombre + '...';
                    opcionVacia.disabled = !filtrosRequeridos;
                }
                selectElement.innerHTML = '';
                selectElement.appendChild(opcionVacia);
                valores.forEach(valor => {
                    const option = document.createElement('option');
                    option.value = valor;
                    option.textContent = valor;
                    if (valor === valorActual) option.selected = true;
                    selectElement.appendChild(option);
                });
            }

            // Cargar valores de un filtro
            async function cargarValoresFiltro(etiquetaId, selectElement, soloSiCambia = false, forzarRecarga = false) {
                if (!etiquetaId || etiquetaId === 'undefined') return;
                const filtros = cargaInicial ? obtenerFiltrosAnterioresInicial(etiquetaId) : obtenerFiltrosAnteriores(etiquetaId);
                const valorAplicado = filtrosAplicados[etiquetaId] || '';
                const claveCache = generarClaveCache(etiquetaId, filtros);

                // Mostrar valor aplicado inmediatamente
                if (cargaInicial && valorAplicado) {
                    poblarSelect(selectElement, [valorAplicado], valorAplicado);
                    selectElement.dataset.cargado = 'parcial';
                    selectElement.dataset.claveCache = claveCache;
                }

                if (soloSiCambia && cargaInicial && valorAplicado) return;

                // Usar caché si existe
                if (!forzarRecarga && cacheValores[claveCache]) {
                    poblarSelect(selectElement, cacheValores[claveCache], valorAplicado || selectElement.value || '');
                    selectElement.dataset.cargado = 'completo';
                    selectElement.dataset.claveCache = claveCache;
                    return;
                }

                try {
                    const params = new URLSearchParams(Object.assign({}, contexto, { etiqueta_id: etiquetaId }));
                    Object.entries(filtros).forEach(([key, value]) => {
                        params.append(`filtros[${key}]`, value);
                    });

                    const response = await fetch(`/filtros/valores?${params.toString()}`);
                    const valores = await response.json();

                    cacheValores[claveCache] = valores;
                    poblarSelect(selectElement, valores, valorAplicado || selectElement.value || '');
                    selectElement.dataset.cargado = 'completo';
                    selectElement.dataset.claveCache = claveCache;

                    if (filtrosRequeridos) {
                        actualizarEstadoFiltros();
                    }
                } catch (error) {
                    console.error('Error cargando filtros:', error);
                }
            }

            // Manejar cambio de filtro
            async function onFiltroChange(e) {
                const selectCambiado = e.target;
                const ordenCambiado = parseInt(selectCambiado.dataset.orden);

                if (filtrosRequeridos) {
                    // Modo compuesto: limpiar filtros siguientes y solo cargar el inmediato siguiente
                    let siguienteCargado = false;
                    const cambiadoCompleto = esFiltroCompleto(selectCambiado);

                    for (const select of selectores) {
                        const orden = parseInt(select.dataset.orden);
                        if (orden > ordenCambiado) {
                            select.value = '';
                            select.dataset.cargado = '';

                            if (!cambiadoCompleto) {
                                // Filtro sin valor y sin Todos → deshabilitar los siguientes
                                select.disabled = true;
                            } else if (!siguienteCargado) {
                                // Solo cargar el siguiente filtro inmediato
                                select.disabled = false;
                                await cargarValoresFiltro(select.dataset.etiquetaId, select, false, true);
                                siguienteCargado = true;
                            } else {
                                // Los demás quedan deshabilitados hasta que se seleccione el anterior
                                select.disabled = true;
                            }
                        }
                    }

                    actualizarEstadoFiltros();
                } else {
                    // Modo individual: cargar todos los filtros siguientes
                    for (const select of selectores) {
                        const orden = parseInt(select.dataset.orden);
                        if (orden > ordenCambiado) {
                            select.value = '';
                            select.dataset.cargado = '';
                            await cargarValoresFiltro(select.dataset.etiquetaId, select, false, true);
                        }
                    }
                }

                // Cargar productos automáticamente
                cargarProductos();
            }

            // Cargar opciones al hacer foco
            async function onFiltroFocus(e) {
                const select = e.currentTarget;
                if (select.dataset.cargado !== 'completo' && !select.disabled) {
                    await cargarValoresFiltro(select.dataset.etiquetaId, select, false, false);
                }
            }

            // Agregar listeners
            selectores.forEach(select => {
                select.addEventListener('change', onFiltroChange);
                select.addEventListener('focus', onFiltroFocus);
                select.addEventListener('mousedown', onFiltroFocus);
            });

            // Manejar clic en botón Limpiar
            btnLimpiar.addEventListener('click', async function() {
                // Limpiar todos los selects
                selectores.forEach((select, index) => {
                    select.value = '';
                    select.dataset.cargado = '';

                    if (filtrosRequeridos) {
                        // Modo compuesto: deshabilitar todos excepto el primero
                        select.disabled = index > 0;
                    }
                });

                // Limpiar búsqueda
                if (inputBuscar) {
                    inputBuscar.value = '';
                }
                actualizarUIBusqueda();

                // Limpiar URL
                const url = new URL(window.location);
                ordenEtiquetas.forEach(id => {
                    url.searchParams.delete('f' + id);
                });
                url.searchParams.delete('buscar');
                window.history.replaceState({}, '', url);

                // Ocultar contador y botón limpiar
                contadorResultados.style.display = 'none';
                btnLimpiar.style.display = 'none';

                if (filtrosRequeridos) {
                    // Modo compuesto: mostrar mensaje y recargar primer filtro
                    productosContainer.innerHTML = `
                        <div class="alert alert-info">
                            <i class="bi bi-hand-index"></i> <strong>Selecciona los filtros</strong> para ver los productos disponibles.
                        </div>
                    `;
                    const primerSelect = selectores[0];
                    if (primerSelect) {
                        await cargarValoresFiltro(primerSelect.dataset.etiquetaId, primerSelect, false, true);
                    }
                } else {
                    // Modo individual: recargar todos los filtros y productos sin filtros
                    for (const select of selectores) {
                        await cargarValoresFiltro(select.dataset.etiquetaId, select, false, true);
                    }
                    cargarProductos();
                }
            });

            // ===== BÚSQUEDA =====
            if (inputBuscar) {
                // Búsqueda con debounce al escribir
                inputBuscar.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        cargarProductos(1);
                    }, 400);
                });

                // Búsqueda al presionar Enter
                inputBuscar.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        clearTimeout(debounceTimer);
                        cargarProductos(1);
                    }
                });

                // Botón buscar
                if (btnBuscar) {
                    btnBuscar.addEventListener('click', function() {
                        clearTimeout(debounceTimer);
                        cargarProductos(1);
                    });
                }

                // Botón limpiar búsqueda
                if (btnLimpiarBusqueda) {
                    btnLimpiarBusqueda.addEventListener('click', function() {
                        inputBuscar.value = '';
                        actualizarUIBusqueda();
                        cargarProductos(1);
                    });
                }
            }

            // La página trae las opciones de cada filtro ya cargadas (FiltrosDelCatalogo::opciones):
            // quedan como caché, con la misma clave que usaría el pedido por AJAX, y no se
            // vuelven a pedir ni se redibuja el select al abrirlo.
            function usarOpcionesDeLaPagina(select) {
                if (select.dataset.cargado !== 'completo') return false;
                const etiquetaId = select.dataset.etiquetaId;
                const clave = generarClaveCache(etiquetaId, obtenerFiltrosAnterioresInicial(etiquetaId));
                cacheValores[clave] = Array.from(select.options).filter(o => o.value !== '').map(o => o.value);
                select.dataset.claveCache = clave;
                return true;
            }

            // Inicialización
            async function inicializar() {
                const hayFiltrosURL = Object.keys(filtrosAplicados).length > 0;
                const yaCargados = new Set(Array.from(selectores).filter(usarOpcionesDeLaPagina));

                if (filtrosRequeridos) {
                    // Modo compuesto: deshabilitar todos excepto el primero
                    selectores.forEach((select, index) => {
                        if (index > 0) select.disabled = true;
                    });

                    if (hayFiltrosURL) {
                        // Si hay filtros en URL, cargar solo los valores aplicados (sin AJAX extra)
                        for (const select of selectores) {
                            const etiquetaId = select.dataset.etiquetaId;
                            if (filtrosAplicados[etiquetaId] && !yaCargados.has(select)) {
                                poblarSelect(select, [filtrosAplicados[etiquetaId]], filtrosAplicados[etiquetaId]);
                                select.dataset.cargado = 'parcial';
                            }
                        }
                        btnLimpiar.style.display = 'inline-block';
                    } else {
                        // Sin filtros: solo cargar el primer filtro
                        const primerSelect = selectores[0];
                        if (primerSelect) {
                            await cargarValoresFiltro(primerSelect.dataset.etiquetaId, primerSelect, false, false);
                        }
                    }

                    actualizarEstadoFiltros();
                } else {
                    // Modo individual: cargar los filtros que no vinieron con la página
                    for (const select of selectores) {
                        if (yaCargados.has(select)) continue;
                        await cargarValoresFiltro(select.dataset.etiquetaId, select, hayFiltrosURL);
                    }

                    if (hayFiltrosURL) {
                        btnLimpiar.style.display = 'inline-block';
                    }
                }

                cargaInicial = false;
            }

            inicializar();
        });
    </script>
    @endpush
@endif
