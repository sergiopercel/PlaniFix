@use('App\Enums\GrupoCategoria')
@use('App\Enums\TipoTrabajo')

@php
    // Color de la etiqueta según el grupo de la categoría
    $colores = [
        'region' => 'bg-blue-100 text-blue-800',
        'movimiento' => 'bg-green-100 text-green-800',
        'otros' => 'bg-gray-200 text-gray-700',
    ];
    $hayFiltros = array_filter($filtros) !== [];
@endphp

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

            <!-- Búsqueda y filtros -->
            <form method="GET" action="{{ route('ejercicios.index') }}" class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-end gap-4">
                <div class="grow">
                    <label for="buscar" class="block font-medium text-sm text-gray-700">Buscar</label>
                    <input type="search" name="buscar" id="buscar" value="{{ $filtros['buscar'] ?? '' }}" placeholder="Nombre del ejercicio" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm mt-1 block w-full">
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
                    <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-sm rounded-md shadow-sm">Filtrar</button>
                    @if ($hayFiltros)
                    <a href="{{ route('ejercicios.index') }}" class="px-4 py-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 font-semibold text-sm rounded-md shadow-sm">Limpiar</a>
                    @endif
                </div>
            </form>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    @if ($ejercicios->isEmpty())
                    <p class="text-gray-500 text-center py-4">
                        {{ $hayFiltros ? 'No hay ejercicios que coincidan con la búsqueda.' : 'No hay ejercicios registrados en el catálogo aún.' }}
                    </p>
                    @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nombre</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Clasificación</th>
                                    @can('administrar')
                                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @foreach ($ejercicios as $ejercicio)
                                <tr>
                                    <td class="px-6 py-4 font-medium text-gray-900">
                                        {{ $ejercicio->nombre }}
                                        @if ($ejercicio->descripcion)
                                        <p class="text-sm font-normal text-gray-500">{{ $ejercicio->descripcion }}</p>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap gap-1">
                                            @forelse ($ejercicio->categorias as $categoria)
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full {{ $colores[$categoria->grupo->value] }}">
                                                {{ $categoria->nombre }} · {{ TipoTrabajo::from($categoria->pivot->tipo)->etiqueta() }}
                                            </span>
                                            @empty
                                            <span class="text-sm text-gray-400 italic">Sin clasificar</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    @can('administrar')
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <a href="{{ route('ejercicios.edit', $ejercicio) }}" class="text-indigo-600 hover:text-indigo-900 mr-3">Editar</a>

                                        <form action="{{ route('ejercicios.destroy', $ejercicio) }}" method="POST" class="inline" onsubmit="return confirm(@js("¿Seguro que quieres eliminar «{$ejercicio->nombre}» del catálogo?"));">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-900">Eliminar</button>
                                        </form>
                                    </td>
                                    @endcan
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4">
                        {{ $ejercicios->links() }}
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
