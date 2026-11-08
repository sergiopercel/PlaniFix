<x-app-layout>
    <x-slot name="header">
        <h1 class="h4 mb-0">Editar ejercicio</h1>
    </x-slot>

    <div class="row">
        <div class="col-xl-10">
            <div class="card shadow-sm">
                <div class="card-body">
                    <form action="{{ route('ejercicios.update', $ejercicio) }}" method="POST">
                        @csrf
                        @method('PUT')
                        @include('ejercicios._formulario')
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
