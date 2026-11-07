{{-- Campos comunes a alta y edición. Variables: $ejercicio (null en el alta), $categorias (agrupadas), $tipos --}}
@use('App\Enums\GrupoCategoria')

@php
    // Clasificación actual del ejercicio: [id_categoria => tipo]
    $asignadas = $ejercicio?->categorias->pluck('pivot.tipo', 'id')->all() ?? [];
@endphp

<!-- Nombre -->
<div class="mb-4">
    <label for="nombre" class="block font-medium text-sm text-gray-700">Nombre del Ejercicio</label>
    <input type="text" name="nombre" id="nombre" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full" value="{{ old('nombre', $ejercicio?->nombre) }}" required autofocus>
    @error('nombre')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>

<!-- Descripción -->
<div class="mb-4">
    <label for="descripcion" class="block font-medium text-sm text-gray-700">Descripción / Indicaciones</label>
    <textarea name="descripcion" id="descripcion" rows="3" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full">{{ old('descripcion', $ejercicio?->descripcion) }}</textarea>
    @error('descripcion')
        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
    @enderror
</div>

<!-- Clasificación -->
<fieldset class="mb-4">
    <legend class="block font-medium text-sm text-gray-700">Clasificación</legend>
    <p class="text-gray-500 text-xs mb-3">Marca las categorías del ejercicio y elige el tipo de trabajo en cada una. Puede estar a la vez en una región y en un movimiento.</p>

    <div class="grid gap-4 md:grid-cols-2">
        @foreach ($categorias as $grupo => $lista)
        <div class="border border-gray-200 rounded-md p-3 {{ $grupo === 'region' ? 'md:col-span-2' : '' }}">
            <h3 class="font-semibold text-sm text-gray-800 mb-2">{{ GrupoCategoria::from($grupo)->etiqueta() }}</h3>

            <div class="grid gap-2 {{ $grupo === 'region' ? 'sm:grid-cols-2' : '' }}">
                @foreach ($lista as $categoria)
                @php
                    $marcada = (bool) old("categorias.{$categoria->id}.activa", array_key_exists($categoria->id, $asignadas));
                    $tipoActual = old("categorias.{$categoria->id}.tipo", $asignadas[$categoria->id] ?? '');
                @endphp
                <div>
                    <div class="flex items-center gap-2">
                        <label class="flex items-center gap-2 grow text-sm text-gray-700">
                            <input type="checkbox" name="categorias[{{ $categoria->id }}][activa]" value="1" data-tipo="tipo-{{ $categoria->id }}" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" @checked($marcada)>
                            {{ $categoria->nombre }}
                        </label>
                        <select name="categorias[{{ $categoria->id }}][tipo]" id="tipo-{{ $categoria->id }}" aria-label="Tipo de trabajo en {{ $categoria->nombre }}" class="text-sm py-1 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm disabled:bg-gray-100 disabled:text-gray-400">
                            <option value="">—</option>
                            @foreach ($tipos as $tipo)
                            <option value="{{ $tipo->value }}" @selected($tipoActual === $tipo->value)>{{ $tipo->etiqueta() }}</option>
                            @endforeach
                        </select>
                    </div>
                    @error("categorias.{$categoria->id}.tipo")
                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>
                @endforeach
            </div>
        </div>
        @endforeach
    </div>
</fieldset>

<!-- Botones -->
<div class="flex items-center justify-end mt-4 gap-4">
    <a href="{{ route('ejercicios.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm rounded-md shadow-sm transition-colors duration-150">
        Guardar Ejercicio
    </button>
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
