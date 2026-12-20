{{--
    Los selects de los filtros del menú (Año, Forma, Marca…). Los obligatorios van a la
    vista (components/filtros-cascada); los opcionales, en el panel "Filtrar"
    (tienda/partials/barra-refinar). El script de components/filtros-cascada los
    maneja igual en los dos lugares: los busca por .filtro-select.

    Llegan con sus opciones (FiltrosDelCatalogo::opciones) y el elegido marcado: el
    script no las vuelve a pedir al abrirlos (data-cargado="completo"), así no se redibujan.
--}}
            @php $opcionesFiltro = $filtrosDelCatalogo->opciones($filtrosAplicados ?? []); @endphp
            <div class="row g-2 align-items-end">
                @foreach($etiquetasFiltro as $index => $etiqueta)
                    <div class="{{ ($enPanel ?? false) ? 'col-12' : 'col-6 col-md-4' }}">
                        <label for="filtro_{{ $etiqueta->id }}" class="form-label small fw-bold mb-1">
                            {{ $etiqueta->nombre }}
                            @if($filtrosRequeridos)
                                <span class="text-danger">*</span>
                            @endif
                        </label>
                        @php
                            $mostrarTodosEst = $filtrosConfig[(string)$etiqueta->id] ?? true;
                            $opcionTexto = $mostrarTodosEst ? 'Todos' : 'Seleccionar ' . $etiqueta->nombre . '...';
                            $opcionDisabled = !$mostrarTodosEst && !$filtrosRequeridos;
                            $tieneOpciones = array_key_exists($etiqueta->id, $opcionesFiltro);
                            $valores = $opcionesFiltro[$etiqueta->id] ?? [];
                            // El elegido, aunque venga en otras mayúsculas (?f3=mujer) o ya no lo tenga ningún producto.
                            $aplicado = (string) ($filtrosAplicados[$etiqueta->id] ?? '');
                            $elegido = null;
                            foreach ($valores as $valor) {
                                if ($aplicado !== '' && mb_strtolower($valor, 'UTF-8') === mb_strtolower($aplicado, 'UTF-8')) {
                                    $elegido = $valor;
                                }
                            }
                            if ($aplicado !== '' && $elegido === null) {
                                $valores[] = $elegido = $aplicado;
                            }
                        @endphp
                        <select class="form-select form-select-sm filtro-select"
                                id="filtro_{{ $etiqueta->id }}"
                                data-etiqueta-id="{{ $etiqueta->id }}"
                                data-orden="{{ $index }}"
                                data-nombre="{{ $etiqueta->nombre }}"
                                @if($tieneOpciones) data-cargado="completo" @endif>
                            <option value="" {{ $opcionDisabled ? 'disabled' : '' }}>{{ $opcionTexto }}</option>
                            @foreach($valores as $valor)
                                <option value="{{ $valor }}" {{ $valor === $elegido ? 'selected' : '' }}>{{ $valor }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
