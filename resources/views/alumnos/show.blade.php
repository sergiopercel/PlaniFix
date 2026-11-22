@use('App\Enums\ParteSesion')
@use('App\Enums\TipoHueco')
@use('App\Services\RepartoPlanificacion')

<x-app-layout>
    <x-slot name="header">
        {{-- Vuelve a la pestaña del listado donde está el alumno (activos o archivados) --}}
        <a href="{{ route('alumnos.index', $alumno->activo ? [] : ['estado' => 'archivados']) }}" class="small text-decoration-none">← Alumnos</a>

        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
            <h1 class="h4 mb-0">{{ $alumno->nombre }}</h1>
            @unless ($alumno->activo)
                <span class="badge text-bg-secondary">Ya no entrena</span>
            @endunless
        </div>
        <div class="text-body-secondary">
            {{ $alumno->entrenador ? "Entrenador: {$alumno->entrenador->name}" : 'Sin entrenador vinculado' }}
        </div>
    </x-slot>

    @unless ($alumno->activo)
        <div class="alert alert-secondary" role="alert">
            Este alumno está archivado: puedes consultar su historial, pero no planificarle.
            Para volver a planificarle, mueve su carpeta a la de su entrenador en kDrive y sincroniza los alumnos.
        </div>
    @endunless

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h5 mb-0">Planificaciones</h2>
        @if ($alumno->activo)
            <a href="{{ route('planificaciones.create', $alumno) }}" class="btn btn-primary">+ Nueva planificación</a>
        @endif
    </div>

    @if ($alumno->planificaciones->isEmpty())
        <div class="card card-body text-center text-body-secondary">
            Aún no tiene planificaciones hechas con PlaniFix.
        </div>
    @else
        <div class="accordion shadow-sm" id="planificaciones">
            @foreach ($alumno->planificaciones as $planificacion)
                @php
                    $huecos = $planificacion->huecos->groupBy(fn ($hueco) => $hueco->parte->value);
                @endphp
                <div class="accordion-item">
                    <h3 class="accordion-header">
                        {{-- La más reciente (la primera) se muestra desplegada --}}
                        <button class="accordion-button {{ $loop->first ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#planificacion-{{ $planificacion->id }}" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="planificacion-{{ $planificacion->id }}">
                            <span class="d-flex flex-wrap align-items-center gap-2">
                                <strong>Semanas {{ $planificacion->semana_inicio }} a {{ $planificacion->semanaFin() }}</strong>
                                <span class="text-body-secondary small">
                                    {{ $planificacion->sesiones_por_semana }} {{ $planificacion->sesiones_por_semana === 1 ? 'sesión' : 'sesiones' }} por semana
                                </span>
                                @if ($planificacion->esBorrador())
                                    <span class="badge text-bg-warning">Borrador</span>
                                @else
                                    <span class="badge text-bg-success">Escrita en el Excel el {{ $planificacion->escrita_at->format('d/m/Y') }}</span>
                                @endif
                            </span>
                        </button>
                    </h3>
                    <div id="planificacion-{{ $planificacion->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}" data-bs-parent="#planificaciones">
                        <div class="accordion-body">
                            {{-- Solo se edita la última planificación; cualquiera sirve de base para una nueva --}}
                            @if ($alumno->activo)
                                <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
                                    <a href="{{ route('planificaciones.create', [$alumno, 'base' => $planificacion->id]) }}" class="btn btn-sm btn-outline-secondary" title="Crea una planificación nueva con estas líneas ya copiadas">Usar como base</a>
                                    @if ($loop->first)
                                        <a href="{{ route('planificaciones.edit', $planificacion) }}" class="btn btn-sm btn-outline-primary">Editar</a>
                                        <a href="{{ route('planificaciones.vista-previa', $planificacion) }}" class="btn btn-sm btn-primary">Vista previa y escribir en el Excel</a>
                                    @endif
                                </div>
                            @endif

                            <p class="small text-body-secondary">
                                Creada el {{ $planificacion->created_at->format('d/m/Y') }}{{ $planificacion->entrenador ? " por {$planificacion->entrenador->name}" : '' }}.
                                Cada bloque es una línea de la sesión: si tiene varios ejercicios, van rotando de una sesión a la siguiente.
                            </p>

                            <div class="row g-4">
                                @foreach (ParteSesion::cases() as $parte)
                                    <div class="col-lg-6">
                                        <h4 class="h6 border-bottom pb-2">{{ $parte->etiqueta() }}</h4>

                                        {{-- Sin números, como en el Excel: cada bloque es una línea de la sesión (una celda) --}}
                                        @forelse ($huecos[$parte->value] ?? [] as $hueco)
                                            <div class="linea-sesion border-bottom py-2">
                                                @if ($hueco->tipo === TipoHueco::Texto)
                                                    <div class="{{ $hueco->negrita ? 'fw-bold' : '' }}">{{ $hueco->texto }}</div>
                                                @elseif ($hueco->tipo === TipoHueco::Ejercicios)
                                                    @foreach ($hueco->ejercicios as $item)
                                                        <div class="{{ $item->negrita ? 'fw-bold' : '' }}">{{ RepartoPlanificacion::textoCelda($item->ejercicio->nombre, $item->detalle) }}</div>
                                                    @endforeach
                                                @endif
                                                {{-- La línea en blanco (o un hueco sin ejercicios) queda vacía, con la altura de una línea --}}
                                            </div>
                                        @empty
                                            <p class="text-body-secondary fst-italic mb-0">Sin ejercicios en esta parte.</p>
                                        @endforelse
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-app-layout>
