@use('App\Enums\GrupoCategoria')

<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Catálogo de Ejercicios') }}
            </h2>
            @can('administrar')
            <a href="{{ route('ejercicios.create') }}" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm rounded-md shadow-sm transition-colors duration-150">
                + Añadir Ejercicio
            </a>
            @endcan
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @if (session('success'))
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded" role="alert">
                {{ session('success') }}
            </div>
            @endif

            <!-- Búsqueda y filtros (sin JavaScript funcionan con el botón Filtrar; con JavaScript, en directo) -->
            <form method="GET" action="{{ route('ejercicios.index') }}" id="filtros" class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-end gap-4">
                <div class="grow">
                    <label for="buscar" class="block font-medium text-sm text-gray-700">Buscar</label>
                    <input type="search" name="buscar" id="buscar" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Nombre del ejercicio" autocomplete="off" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full">
                </div>
                <div>
                    <label for="categoria" class="block font-medium text-sm text-gray-700">Categoría</label>
                    <select name="categoria" id="categoria" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block">
                        <option value="">Todas</option>
                        @foreach ($categorias as $grupo => $lista)
                        <optgroup label="{{ GrupoCategoria::from($grupo)->etiqueta() }}">
                            @foreach ($lista as $categoria)
                            <option value="{{ $categoria->id }}" @selected((string) ($filtros['categoria'] ?? '') === (string) $categoria->id)>{{ $categoria->nombre }}</option>
                            @endforeach
                        </optgroup>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="tipo" class="block font-medium text-sm text-gray-700">Tipo de trabajo</label>
                    <select name="tipo" id="tipo" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block">
                        <option value="">Todos</option>
                        @foreach ($tipos as $tipo)
                        <option value="{{ $tipo->value }}" @selected(($filtros['tipo'] ?? '') === $tipo->value)>{{ $tipo->etiqueta() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" id="boton-filtrar" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm rounded-md shadow-sm">Filtrar</button>
                    <a href="{{ route('ejercicios.index') }}" id="limpiar" class="px-4 py-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 font-semibold text-sm rounded-md shadow-sm" @if (array_filter($filtros) === []) hidden @endif>Limpiar</a>
                </div>
            </form>

            <div id="resultados" aria-live="polite">
                @include('ejercicios._resultados')
            </div>
        </div>
    </div>

    <script>
        // Búsqueda en directo con la Fetch API: pide al servidor solo la tabla de resultados y la sustituye sin recargar la página.
        (function () {
            const formulario = document.getElementById('filtros');
            const resultados = document.getElementById('resultados');
            const limpiar = document.getElementById('limpiar');
            let temporizador = null;
            let peticionEnCurso = null;

            async function cargar(url) {
                peticionEnCurso?.abort(); // si había una búsqueda anterior sin terminar, se cancela
                peticionEnCurso = new AbortController();

                try {
                    const respuesta = await fetch(url, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }, // así Laravel sabe que es una petición de fetch ($request->ajax())
                        signal: peticionEnCurso.signal,
                    });
                    if (! respuesta.ok) {
                        return;
                    }
                    resultados.innerHTML = await respuesta.text();
                    // La URL refleja la búsqueda: se puede recargar o compartir sin perderla.
                    history.replaceState(null, '', url);
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        throw error;
                    }
                }
            }

            function filtrar() {
                const parametros = new URLSearchParams(new FormData(formulario));
                for (const [clave, valor] of [...parametros]) {
                    if (valor === '') {
                        parametros.delete(clave);
                    }
                }
                const consulta = parametros.toString();
                limpiar.hidden = consulta === '';
                cargar(formulario.action + (consulta ? '?' + consulta : ''));
            }

            // Debounce: se espera a que el usuario deje de escribir 300 ms para hacer una sola búsqueda.
            formulario.buscar.addEventListener('input', () => {
                clearTimeout(temporizador);
                temporizador = setTimeout(filtrar, 300);
            });
            formulario.categoria.addEventListener('change', filtrar);
            formulario.tipo.addEventListener('change', filtrar);
            formulario.addEventListener('submit', (evento) => {
                evento.preventDefault();
                filtrar();
            });

            // La paginación también se carga sin recargar la página.
            resultados.addEventListener('click', (evento) => {
                const enlace = evento.target.closest('a[href*="page="]');
                if (enlace) {
                    evento.preventDefault();
                    cargar(enlace.href).then(() => resultados.scrollIntoView({ behavior: 'smooth' }));
                }
            });

            // Con JavaScript activo el botón Filtrar sobra: todo se aplica al momento.
            document.getElementById('boton-filtrar').hidden = true;
        })();
    </script>
</x-app-layout>
