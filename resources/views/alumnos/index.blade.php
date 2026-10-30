<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Alumnos') }}
            </h2>

            {{-- La sincronización tarda unos segundos: se desactiva el botón para evitar envíos repetidos --}}
            <form action="{{ route('alumnos.sincronizar') }}" method="POST"
                  onsubmit="const b = this.querySelector('button'); b.disabled = true; b.textContent = 'Sincronizando...';">
                @csrf
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-semibold text-sm rounded-md shadow-sm transition-colors duration-150">
                    Sincronizar con kDrive
                </button>
            </form>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded" role="alert">
                {{ session('success') }}
            </div>
            @endif

            @if (session('error'))
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded" role="alert">
                {{ session('error') }}
            </div>
            @endif

            <nav class="flex gap-2">
                <a href="{{ route('alumnos.index') }}"
                   class="px-4 py-2 rounded-md text-sm font-semibold {{ $verArchivados ? 'bg-white text-gray-600 hover:bg-gray-100' : 'bg-indigo-600 text-white' }}">
                    Activos ({{ $totales['activos'] }})
                </a>
                <a href="{{ route('alumnos.index', ['estado' => 'archivados']) }}"
                   class="px-4 py-2 rounded-md text-sm font-semibold {{ $verArchivados ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600 hover:bg-gray-100' }}">
                    Ya no entrenan ({{ $totales['archivados'] }})
                </a>
            </nav>

            @if ($totales['activos'] + $totales['archivados'] === 0)
            <div class="bg-white shadow-sm sm:rounded-lg p-6 text-gray-500 text-center">
                Aún no hay alumnos. Pulsa «Sincronizar con kDrive» para importarlos.
            </div>
            @endif

            @foreach ($entrenadores as $entrenador)
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <div class="flex items-center justify-between border-b border-gray-200 pb-3 mb-4">
                        <h3 class="text-lg font-bold text-gray-800">{{ $entrenador->name }}</h3>
                        <span class="bg-indigo-100 text-indigo-800 text-xs font-semibold px-2.5 py-1 rounded-full">
                            {{ $entrenador->alumnos->count() }} alumnos
                        </span>
                    </div>

                    @if ($entrenador->alumnos->isEmpty())
                    <p class="text-gray-500 text-sm italic">No hay alumnos en esta lista.</p>
                    @else
                    <ul class="divide-y divide-gray-100">
                        @foreach ($entrenador->alumnos as $alumno)
                        <li class="py-2 text-sm">{{ $alumno->nombre }}</li>
                        @endforeach
                    </ul>
                    @endif
                </div>
            </div>
            @endforeach

            @if ($sinEntrenador->isNotEmpty())
            <div class="bg-yellow-50 overflow-hidden shadow-sm sm:rounded-lg border border-yellow-200">
                <div class="p-6 text-yellow-900">
                    <div class="flex items-center justify-between border-b border-yellow-200 pb-3 mb-4">
                        <h3 class="text-lg font-bold">Sin entrenador vinculado</h3>
                        <span class="bg-yellow-200 text-yellow-800 text-xs font-semibold px-2.5 py-1 rounded-full">
                            {{ $sinEntrenador->count() }} alumnos
                        </span>
                    </div>
                    <p class="text-sm mb-4">
                        Están en carpetas de kDrive que aún no se han vinculado a ningún entrenador de la aplicación.
                    </p>
                    <ul class="divide-y divide-yellow-100">
                        @foreach ($sinEntrenador as $alumno)
                        <li class="py-2 text-sm text-gray-900">{{ $alumno->nombre }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
            @endif
        </div>
    </div>
</x-app-layout>
