{{-- Tabla de resultados del catálogo. Se usa en la página completa y como respuesta de la búsqueda en directo (fetch). --}}
@use('App\Enums\TipoTrabajo')

<div class="card shadow-sm">
    @if ($ejercicios->isEmpty())
        <div class="card-body text-center text-body-secondary">
            {{ array_filter($filtros) !== [] ? 'No hay ejercicios que coincidan con la búsqueda.' : 'No hay ejercicios registrados en el catálogo aún.' }}
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Nombre</th>
                        <th scope="col">Clasificación</th>
                        @can('administrar')
                            <th scope="col" class="text-end">Acciones</th>
                        @endcan
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ejercicios as $ejercicio)
                        <tr>
                            <td>
                                <span class="fw-semibold">{{ $ejercicio->nombre }}</span>
                                @if ($ejercicio->descripcion)
                                    <div class="small text-body-secondary">{{ $ejercicio->descripcion }}</div>
                                @endif
                            </td>
                            <td>
                                {{-- Color según el grupo de la categoría: clases .etiqueta-region / -movimiento / -otros de app.scss --}}
                                <div class="d-flex flex-wrap gap-1">
                                    @forelse ($ejercicio->categorias as $categoria)
                                        <span class="badge rounded-pill etiqueta-{{ $categoria->grupo->value }}">
                                            {{ $categoria->nombre }} · {{ TipoTrabajo::from($categoria->pivot->tipo)->etiqueta() }}
                                        </span>
                                    @empty
                                        <span class="small text-body-secondary fst-italic">Sin clasificar</span>
                                    @endforelse
                                </div>
                            </td>
                            @can('administrar')
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('ejercicios.edit', $ejercicio) }}" class="btn btn-sm btn-outline-primary">Editar</a>

                                    <form action="{{ route('ejercicios.destroy', $ejercicio) }}" method="POST" class="d-inline" onsubmit="return confirm(@js("¿Seguro que quieres eliminar «{$ejercicio->nombre}» del catálogo?"));">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                                    </form>
                                </td>
                            @endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($ejercicios->hasPages())
            <div class="card-footer bg-body pt-3">
                {{ $ejercicios->links() }}
            </div>
        @endif
    @endif
</div>
