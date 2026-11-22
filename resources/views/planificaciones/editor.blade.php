@use('App\Models\Planificacion')

@php
    $editando = $planificacion->exists;

    $datosEditor = [
        'catalogo' => $catalogo,
        // Si la validación del servidor falló, se recupera lo que el entrenador había escrito (para no perder su trabajo)
        'huecos' => old('huecos') ? (json_decode(old('huecos'), true) ?? $huecos) : $huecos,
        'ultimaSemana' => Planificacion::ULTIMA_SEMANA,
        'lineasPorSesion' => Planificacion::LINEAS_POR_SESION,
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('alumnos.show', $alumno) }}" class="small text-decoration-none">← {{ $alumno->nombre }}</a>
        <h1 class="h4 mb-0 mt-1">{{ $editando ? 'Editar planificación' : 'Nueva planificación' }}</h1>
        <div class="text-body-secondary">
            {{ $anterior ? "Planificación anterior: semanas {$anterior->semana_inicio} a {$anterior->semanaFin()}" : 'Es su primera planificación en PlaniFix' }}
        </div>
        @if ($segunElExcel)
            {{-- Para que el entrenador vea de dónde sale la semana propuesta y detecte restos sueltos --}}
            <div class="small text-body-secondary">{{ $segunElExcel }}</div>
        @endif
    </x-slot>

    @if ($base)
        <div class="alert alert-info" role="alert">
            Las líneas están copiadas de la planificación de las <strong>semanas {{ $base->semana_inicio }} a {{ $base->semanaFin() }}</strong>.
            Cambia lo que necesites: esa planificación no se modifica, y no se guarda nada hasta que pulses Guardar.
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>No se ha podido guardar:</strong>
            <ul class="mb-0">
                @foreach (array_unique($errors->all()) as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" id="editor" action="{{ $editando ? route('planificaciones.update', $planificacion) : route('planificaciones.store', $alumno) }}">
        @csrf
        @if ($editando)
            @method('PUT')
        @endif

        {{-- Los huecos viajan en este campo en formato JSON: lo rellena el JavaScript del editor al enviar --}}
        <input type="hidden" name="huecos" id="campo-huecos">

        {{-- Datos generales --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-6 col-md-3 col-xl-2">
                        <label for="num_semanas" class="form-label">Nº de semanas</label>
                        <input type="number" name="num_semanas" id="num_semanas" class="form-control @error('num_semanas') is-invalid @enderror" min="1" max="{{ Planificacion::ULTIMA_SEMANA }}" value="{{ old('num_semanas', $planificacion->num_semanas) }}" required>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label for="sesiones_por_semana" class="form-label">Sesiones por semana</label>
                        <select name="sesiones_por_semana" id="sesiones_por_semana" class="form-select @error('sesiones_por_semana') is-invalid @enderror">
                            @for ($n = 1; $n <= Planificacion::MAX_SESIONES_SEMANA; $n++)
                                <option value="{{ $n }}" @selected((int) old('sesiones_por_semana', $planificacion->sesiones_por_semana) === $n)>{{ $n }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-xl-2">
                        <label for="semana_inicio" class="form-label">Semana de inicio</label>
                        <input type="number" name="semana_inicio" id="semana_inicio" class="form-control @error('semana_inicio') is-invalid @enderror" min="1" max="{{ Planificacion::ULTIMA_SEMANA }}" value="{{ old('semana_inicio', $planificacion->semana_inicio) }}" required>
                    </div>
                    <div class="col-12 col-md-3 col-xl-6">
                        <div class="alert alert-info mb-0 py-2" id="resumen"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            {{-- Editor de huecos --}}
            <div class="col-xl-7">
                <ul class="nav nav-tabs" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-parte="activacion" type="button">Activación <span class="badge text-bg-secondary" data-contador="activacion"></span></button></li>
                    <li class="nav-item"><button class="nav-link" data-parte="principal" type="button">Parte principal <span class="badge text-bg-secondary" data-contador="principal"></span></button></li>
                    {{-- En pantallas anchas el resultado está siempre a la vista, a la derecha --}}
                    <li class="nav-item d-xl-none"><button class="nav-link" data-parte="resultado" type="button">Resultado</button></li>
                </ul>
                <div class="card border-top-0 rounded-top-0 shadow-sm">
                    <div class="card-body" id="panel-editor">
                        <p class="text-body-secondary small mb-3">
                            Cada <strong>línea</strong> de la sesión puede llevar varios ejercicios, que <strong>van rotando</strong>:
                            sesión 1 → el 1.º, sesión 2 → el 2.º… y al acabarse la lista vuelve a empezar.
                            Escribe y pulsa <kbd>Enter</kbd> para pasar al siguiente campo.
                        </p>
                        <div id="huecos"></div>
                        <div class="d-flex flex-wrap gap-2 mt-3" id="botones-anadir">
                            <button type="button" class="btn btn-primary" data-anadir="ejercicios">+ Línea de ejercicios</button>
                            <button type="button" class="btn btn-outline-secondary" data-anadir="texto">+ Texto fijo</button>
                            <button type="button" class="btn btn-outline-secondary" data-anadir="blanco">+ Línea en blanco</button>
                        </div>
                        <div class="form-text" id="aviso-limite" hidden>Has llegado a las {{ Planificacion::LINEAS_POR_SESION }} líneas que caben en la hoja del Excel.</div>
                    </div>
                    <div class="card-body d-none" id="panel-resultado-movil"></div>
                </div>
            </div>

            {{-- Resultado repartido sesión a sesión --}}
            <div class="col-xl-5 d-none d-xl-block">
                <div class="card shadow-sm resultado-lateral">
                    <div class="card-header bg-body"><strong>Resultado: así quedará en el Excel</strong></div>
                    <div class="card-body" id="panel-resultado"></div>
                </div>
            </div>
        </div>

        <div class="alert alert-danger mt-3 mb-0" id="aviso-envio" role="alert" hidden></div>

        {{-- Qué hacer tras guardar. Lo rellena el JavaScript con el botón pulsado (un botón desactivado no envía su valor) --}}
        <input type="hidden" name="despues" id="campo-despues">

        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-3">
            <a href="{{ route('alumnos.show', $alumno) }}" class="btn btn-outline-secondary">Cancelar</a>
            <button type="submit" class="btn btn-outline-primary" value="">Guardar borrador</button>
            <button type="submit" class="btn btn-primary" value="vista-previa">Guardar y ver vista previa →</button>
        </div>
    </form>

    <noscript>
        <div class="alert alert-warning mt-3">El editor de planificaciones necesita JavaScript activado en el navegador.</div>
    </noscript>

    {{-- Datos para el JavaScript del editor, en un bloque JSON que el script lee al arrancar.
         @json escapa <, >, & y las comillas, así que un nombre de ejercicio no puede "romper" la página ni inyectar HTML. --}}
    <script type="application/json" id="datos-editor">@json($datosEditor)</script>
    @vite('resources/js/editor-planificacion.js')
</x-app-layout>
