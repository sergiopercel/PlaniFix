<x-app-layout>
    <x-slot name="header">
        <h1 class="h4 mb-0">Añadir entrenador</h1>
    </x-slot>

    <div class="row">
        <div class="col-lg-8 col-xl-6">
            <div class="card shadow-sm">
                <div class="card-body">
                    <form action="{{ route('entrenadores.store') }}" method="POST" onsubmit="avisarGuardando(this)">
                        @csrf
                        @include('entrenadores._formulario', ['entrenador' => null])
                    </form>
                </div>
            </div>
        </div>
    </div>

    @include('entrenadores._aviso-guardando')
</x-app-layout>
