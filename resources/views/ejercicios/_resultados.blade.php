{{-- Tabla de resultados del catálogo. Se usa en la página completa y como respuesta de la búsqueda en directo (fetch). --}}
@use('App\Enums\TipoTrabajo')

@php
    // Color de la etiqueta según el grupo de la categoría
    $colores = [
        'region' => 'bg-blue-100 text-blue-800',
        'movimiento' => 'bg-green-100 text-green-800',
        'otros' => 'bg-gray-200 text-gray-700',
    ];
@endphp

<div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
    <div class="p-6 text-gray-900">
        @if ($ejercicios->isEmpty())
        <p class="text-gray-500 text-center py-4">
            {{ array_filter($filtros) !== [] ? 'No hay ejercicios que coincidan con la búsqueda.' : 'No hay ejercicios registrados en el catálogo aún.' }}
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
