<x-app-layout>
    <x-slot name="header">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="h4 mb-0">Entrenadores</h1>
            <a href="{{ route('entrenadores.create') }}" class="btn btn-primary">+ Añadir entrenador</a>
        </div>
    </x-slot>

    @if ($avisoKdrive)
        <div class="alert alert-warning" role="alert">
            No se han podido cargar los nombres de las carpetas: {{ $avisoKdrive }}
        </div>
    @endif

    <div class="card shadow-sm">
        @if ($entrenadores->isEmpty())
            <div class="card-body text-center text-body-secondary">Aún no hay entrenadores dados de alta.</div>
        @else
            {{-- table-responsive: en pantallas estrechas la tabla se desplaza dentro de su caja, no la página entera --}}
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Nombre</th>
                            <th scope="col">Email</th>
                            <th scope="col">Carpeta kDrive</th>
                            <th scope="col">Alumnos activos</th>
                            <th scope="col" class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entrenadores as $entrenador)
                            <tr>
                                <td class="fw-semibold text-nowrap">{{ $entrenador->name }}</td>
                                <td class="text-body-secondary">{{ $entrenador->email }}</td>
                                <td class="text-nowrap">
                                    @if ($entrenador->kdrive_folder_id)
                                        {{ $nombresCarpetas[$entrenador->kdrive_folder_id] ?? "Carpeta {$entrenador->kdrive_folder_id}" }}
                                    @else
                                        <span class="badge text-bg-warning">Sin carpeta</span>
                                    @endif
                                </td>
                                <td>{{ $entrenador->alumnos_activos_count }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('entrenadores.edit', $entrenador) }}" class="btn btn-sm btn-outline-primary">Editar</a>

                                    <form action="{{ route('entrenadores.destroy', $entrenador) }}" method="POST" class="d-inline"
                                          onsubmit="return confirm(@js("¿Seguro que quieres eliminar a {$entrenador->name}? Sus alumnos se conservarán sin entrenador asignado."));">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
