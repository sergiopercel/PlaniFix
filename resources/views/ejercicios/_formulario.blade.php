{{-- Campos comunes a alta y edición. Variables: $ejercicio (null en el alta), $categorias (agrupadas), $tipos --}}
@use('App\Enums\GrupoCategoria')

@php
    // Clasificación actual del ejercicio: [id_categoria => tipo]
    $asignadas = $ejercicio?->categorias->pluck('pivot.tipo', 'id')->all() ?? [];
@endphp

<div class="mb-3">
    <label for="nombre" class="form-label">Nombre del ejercicio</label>
    <input type="text" name="nombre" id="nombre" value="{{ old('nombre', $ejercicio?->nombre) }}" class="form-control @error('nombre') is-invalid @enderror" required autofocus>
    @error('nombre')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="mb-3">
    <label for="descripcion" class="form-label">Descripción / Indicaciones</label>
    <textarea name="descripcion" id="descripcion" rows="3" class="form-control @error('descripcion') is-invalid @enderror">{{ old('descripcion', $ejercicio?->descripcion) }}</textarea>
    @error('descripcion')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<fieldset class="mb-4">
    <legend class="form-label fs-6 mb-1">Clasificación</legend>
    <p class="form-text mt-0 mb-3">Marca las categorías del ejercicio y elige el tipo de trabajo en cada una. Puede estar a la vez en una región y en un movimiento.</p>

    {{-- Región ocupa todo el ancho (es el grupo más largo, a dos columnas); Movimiento y Otros, uno al lado del otro --}}
    <div class="row g-3">
        @foreach ($categorias as $grupo => $lista)
            <div class="{{ $grupo === 'region' ? 'col-12' : 'col-md-6' }}">
                <div class="border rounded p-3 h-100">
                    <h3 class="h6 mb-3">{{ GrupoCategoria::from($grupo)->etiqueta() }}</h3>

                    <div class="row g-2">
                        @foreach ($lista as $categoria)
                            @php
                                $marcada = (bool) old("categorias.{$categoria->id}.activa", array_key_exists($categoria->id, $asignadas));
                                $tipoActual = old("categorias.{$categoria->id}.tipo", $asignadas[$categoria->id] ?? '');
                            @endphp
                            <div class="{{ $grupo === 'region' ? 'col-sm-6' : 'col-12' }}">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="form-check flex-grow-1 mb-0">
                                        <input type="checkbox" name="categorias[{{ $categoria->id }}][activa]" value="1" id="categoria-{{ $categoria->id }}" data-tipo="tipo-{{ $categoria->id }}" class="form-check-input" @checked($marcada)>
                                        <label for="categoria-{{ $categoria->id }}" class="form-check-label">{{ $categoria->nombre }}</label>
                                    </div>
                                    <select name="categorias[{{ $categoria->id }}][tipo]" id="tipo-{{ $categoria->id }}" aria-label="Tipo de trabajo en {{ $categoria->nombre }}" class="form-select form-select-sm w-auto @error("categorias.{$categoria->id}.tipo") is-invalid @enderror">
                                        <option value="">—</option>
                                        @foreach ($tipos as $tipo)
                                            <option value="{{ $tipo->value }}" @selected($tipoActual === $tipo->value)>{{ $tipo->etiqueta() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                {{-- d-block: el mensaje no es hermano directo del select (está fuera de su fila) --}}
                                @error("categorias.{$categoria->id}.tipo")
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</fieldset>

<div class="d-flex justify-content-end align-items-center gap-2">
    <a href="{{ route('ejercicios.index') }}" class="btn btn-outline-secondary">Cancelar</a>
    <button type="submit" class="btn btn-primary">Guardar ejercicio</button>
</div>

<script>
    // El desplegable de tipo solo se puede usar si su categoría está marcada.
    // (Un campo desactivado no se envía, así que el servidor no recibe tipos de categorías no marcadas.)
    document.querySelectorAll('input[data-tipo]').forEach(function (casilla) {
        const tipo = document.getElementById(casilla.dataset.tipo);
        const actualizar = () => { tipo.disabled = ! casilla.checked; };
        casilla.addEventListener('change', actualizar);
        actualizar();
    });
</script>
