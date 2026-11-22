@use('App\Enums\GrupoCategoria')

<x-app-layout>
    <x-slot name="header">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="h4 mb-0">Catálogo de ejercicios</h1>
            @can('administrar')
                <a href="{{ route('ejercicios.create') }}" class="btn btn-primary">+ Añadir ejercicio</a>
            @endcan
        </div>
    </x-slot>

    {{-- Búsqueda y filtros (sin JavaScript funcionan con el botón Filtrar; con JavaScript, en directo) --}}
    <form method="GET" action="{{ route('ejercicios.index') }}" id="filtros" class="card card-body shadow-sm mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md">
                <label for="buscar" class="form-label">Buscar</label>
                <input type="search" name="buscar" id="buscar" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Nombre del ejercicio" autocomplete="off" class="form-control">
            </div>
            <div class="col-sm-6 col-md-auto">
                <label for="categoria" class="form-label">Categoría</label>
                <select name="categoria" id="categoria" class="form-select">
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
            <div class="col-sm-6 col-md-auto">
                <label for="tipo" class="form-label">Tipo de trabajo</label>
                <select name="tipo" id="tipo" class="form-select">
                    <option value="">Todos</option>
                    @foreach ($tipos as $tipo)
                        <option value="{{ $tipo->value }}" @selected(($filtros['tipo'] ?? '') === $tipo->value)>{{ $tipo->etiqueta() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-md-auto">
                <label for="estado" class="form-label">Estado</label>
                {{-- "Activos" va vacío: es lo normal y así no aparece en la URL --}}
                <select name="estado" id="estado" class="form-select">
                    <option value="">Activos</option>
                    <option value="desactivados" @selected(($filtros['estado'] ?? '') === 'desactivados')>Desactivados</option>
                </select>
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" id="boton-filtrar" class="btn btn-primary">Filtrar</button>
                <a href="{{ route('ejercicios.index') }}" id="limpiar" class="btn btn-outline-secondary" @if (array_filter($filtros) === []) hidden @endif>Limpiar</a>
            </div>
        </div>
    </form>

    <div id="resultados" aria-live="polite">
        @include('ejercicios._resultados')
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
            formulario.estado.addEventListener('change', filtrar);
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
