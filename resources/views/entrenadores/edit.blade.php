<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Editar Entrenador') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form action="{{ route('entrenadores.update', $entrenador) }}" method="POST" onsubmit="avisarGuardando(this)">
                        @csrf
                        @method('PUT')
                        @include('entrenadores._formulario')
                    </form>
                </div>
            </div>
        </div>
    </div>

    @include('entrenadores._aviso-guardando')
</x-app-layout>
