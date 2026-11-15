<x-app-layout>
    <x-slot name="header">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="h4 mb-0">Alumnos</h1>

            {{-- La sincronización tarda unos segundos: se desactiva el botón para evitar envíos repetidos --}}
            <form action="{{ route('alumnos.sincronizar') }}" method="POST"
                  onsubmit="const b = this.querySelector('button'); b.disabled = true; b.textContent = 'Sincronizando...';">
                @csrf
                <button type="submit" class="btn btn-primary">Sincronizar con kDrive</button>
            </form>
        </div>
    </x-slot>

    <ul class="nav nav-pills mb-4">
        <li class="nav-item">
            <a href="{{ route('alumnos.index') }}" class="nav-link {{ $verArchivados ? '' : 'active' }}" @unless ($verArchivados) aria-current="page" @endunless>
                Activos ({{ $totales['activos'] }})
            </a>
        </li>
        <li class="nav-item">
            <a href="{{ route('alumnos.index', ['estado' => 'archivados']) }}" class="nav-link {{ $verArchivados ? 'active' : '' }}" @if ($verArchivados) aria-current="page" @endif>
                Ya no entrenan ({{ $totales['archivados'] }})
            </a>
        </li>
    </ul>

    @if ($totales['activos'] + $totales['archivados'] === 0)
        <div class="card card-body text-center text-body-secondary">
            Aún no hay alumnos. Pulsa «Sincronizar con kDrive» para importarlos.
        </div>
    @endif

    {{-- Dos columnas en pantallas anchas: con ~35 alumnos por entrenador, una sola columna obliga a mucho scroll --}}
    <div class="row g-4">
        @foreach ($entrenadores as $entrenador)
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2 class="h5 mb-0">{{ $entrenador->name }}</h2>
                        <span class="badge text-bg-primary rounded-pill">{{ $entrenador->alumnos->count() }} alumnos</span>
                    </div>

                    @if ($entrenador->alumnos->isEmpty())
                        <div class="card-body text-body-secondary fst-italic">No hay alumnos en esta lista.</div>
                    @else
                        {{-- Cada alumno enlaza a su ficha (toda la fila es pulsable: cómodo en tablet) --}}
                        <div class="list-group list-group-flush">
                            @foreach ($entrenador->alumnos as $alumno)
                                <a href="{{ route('alumnos.show', $alumno) }}" class="list-group-item list-group-item-action">{{ $alumno->nombre }}</a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endforeach

        @if ($sinEntrenador->isNotEmpty())
            <div class="col-lg-6">
                <div class="card border-warning shadow-sm h-100">
                    <div class="card-header bg-warning-subtle d-flex justify-content-between align-items-center">
                        <h2 class="h5 mb-0">Sin entrenador vinculado</h2>
                        <span class="badge text-bg-warning rounded-pill">{{ $sinEntrenador->count() }} alumnos</span>
                    </div>
                    <div class="card-body small">
                        Están en carpetas de kDrive que aún no se han vinculado a ningún entrenador de la aplicación.
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach ($sinEntrenador as $alumno)
                            <a href="{{ route('alumnos.show', $alumno) }}" class="list-group-item list-group-item-action">{{ $alumno->nombre }}</a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
