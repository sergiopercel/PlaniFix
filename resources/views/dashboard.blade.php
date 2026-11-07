<x-app-layout>
    <x-slot name="header">
        <h1 class="h4 mb-0">Panel</h1>
    </x-slot>

    <p class="lead">Hola, {{ Auth::user()->name }}.</p>

    {{-- Accesos directos a las secciones (en una tablet son más cómodos que el menú) --}}
    <div class="row g-3">
        <div class="col-sm-6 col-lg-4">
            <a href="{{ route('ejercicios.index') }}" class="card h-100 text-decoration-none shadow-sm">
                <div class="card-body">
                    <h2 class="h5 card-title text-primary">Ejercicios</h2>
                    <p class="card-text text-body-secondary">Catálogo común de ejercicios con su clasificación.</p>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-4">
            <a href="{{ route('alumnos.index') }}" class="card h-100 text-decoration-none shadow-sm">
                <div class="card-body">
                    <h2 class="h5 card-title text-primary">Alumnos</h2>
                    <p class="card-text text-body-secondary">Alumnos de cada entrenador, sincronizados con kDrive.</p>
                </div>
            </a>
        </div>
        @can('administrar')
        <div class="col-sm-6 col-lg-4">
            <a href="{{ route('entrenadores.index') }}" class="card h-100 text-decoration-none shadow-sm">
                <div class="card-body">
                    <h2 class="h5 card-title text-primary">Entrenadores</h2>
                    <p class="card-text text-body-secondary">Alta de entrenadores y su carpeta de kDrive.</p>
                </div>
            </a>
        </div>
        @endcan
    </div>
</x-app-layout>
