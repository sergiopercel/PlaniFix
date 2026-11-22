@use('App\Enums\ParteSesion')
@use('Illuminate\Support\Carbon')

@php
    // Fondo de la cabecera de cada sesión: color de la marca, negro y blanco (y dos grises si hay 4 o 5), como en el editor
    $colores = ['text-bg-primary', 'text-bg-dark', 'bg-white text-dark', 'text-bg-secondary', 'text-bg-light'];

    $porSemana = collect($sesiones)->groupBy(fn (array $item) => $item['sesion']->semana);
@endphp

<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('alumnos.show', $alumno) }}" class="small text-decoration-none">← {{ $alumno->nombre }}</a>
        <h1 class="h4 mb-0 mt-1">Vista previa: semanas {{ $planificacion->semana_inicio }} a {{ $planificacion->semanaFin() }}</h1>
        <div class="text-body-secondary">Así quedará el Excel. Todavía no se ha escrito nada.</div>
    </x-slot>

    <div class="alert alert-info" role="alert">
        <strong>{{ $archivo['nombre'] }}</strong>
        · última modificación en kDrive: {{ Carbon::createFromTimestamp($archivo['modificado'], config('app.timezone'))->format('d/m/Y H:i') }}
        <div class="small mt-1">
            Solo se escriben las columnas de la activación y de la parte principal de estas sesiones. El resto del Excel
            (anotaciones, otras sesiones, macros) no se toca. Si alguien tiene el Excel abierto en kDrive, que lo cierre antes de escribir.
        </div>
    </div>

    @if ($bloqueo)
        @php
            $hora = fn (int $instante) => Carbon::createFromTimestamp($instante, config('app.timezone'))->format('H:i');
        @endphp
        <div class="alert alert-danger" role="alert">
            <strong>El Excel está abierto en kDrive desde las {{ $hora($bloqueo['desde']) }}</strong> y mientras siga abierto no se podrá escribir.
            Cierra todas las pestañas o dispositivos donde esté abierto, espera un par de minutos y recarga esta página.
            @if ($bloqueo['hasta'])
                Si sigue bloqueado, kDrive lo libera solo a las {{ $hora($bloqueo['hasta']) }}.
            @endif
        </div>
    @endif

    @if ($conflictos > 0)
        <div class="alert alert-warning" role="alert">
            <strong>{{ $conflictos === 1 ? 'Hay 1 celda que ya tiene' : "Hay {$conflictos} celdas que ya tienen" }} otro contenido</strong>
            (resaltadas en amarillo, con lo que hay ahora). Al escribir, se sustituirá por lo de esta planificación.
        </div>
    @endif

    @foreach ($porSemana as $semana => $items)
        <h2 class="h6 text-body-secondary text-uppercase mt-4 mb-2">Semana {{ $semana }}</h2>

        <div class="row g-3">
            @foreach ($items as $item)
                @php
                    $sesion = $item['sesion'];
                @endphp
                <div class="col-xl-6">
                    <div class="card shadow-sm sesion h-100">
                        <div class="card-header py-1 {{ $colores[$sesion->sesion - 1] }}"><strong>Semana {{ $sesion->semana }} · Sesión {{ $sesion->sesion }}</strong></div>
                        <div class="card-body py-2">
                            <div class="row g-2">
                                @foreach (ParteSesion::cases() as $parte)
                                    @php
                                        $nuevas = $parte === ParteSesion::Activacion ? $sesion->activacion : $sesion->principal;
                                        $actuales = $item['actual'][$parte->value];
                                        $ultima = max(array_key_last($nuevas) ?? 0, array_key_last($actuales) ?? 0);
                                    @endphp
                                    <div class="col-md-6">
                                        <div class="small fw-semibold text-body-secondary mb-1">{{ $parte->etiqueta() }}</div>

                                        @if ($ultima === 0)
                                            <div class="small text-body-secondary fst-italic">(vacía)</div>
                                        @else
                                            <ul class="list-unstyled mb-0">
                                                @for ($linea = 1; $linea <= $ultima; $linea++)
                                                    @php
                                                        $nueva = $nuevas[$linea] ?? null;
                                                        $texto = $nueva->texto ?? '';
                                                        $actual = $actuales[$linea] ?? '';
                                                        $conflicto = $actual !== '' && $actual !== $texto;
                                                    @endphp
                                                    <li class="{{ $conflicto ? 'bg-warning-subtle px-1' : '' }}">
                                                        <span class="{{ $nueva?->negrita ? 'fw-bold' : '' }}">{!! $texto === '' ? '&nbsp;' : e($texto) !!}</span>
                                                        @if ($conflicto)
                                                            <div class="small text-body-secondary">Ahora: «{{ $actual }}»</div>
                                                        @endif
                                                    </li>
                                                @endfor
                                            </ul>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach

    <form method="POST" action="{{ route('planificaciones.escribir', $planificacion) }}" class="card card-body shadow-sm mt-4"
          onsubmit="const b = this.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'Escribiendo en el Excel...';">
        @csrf
        {{-- Fecha del Excel que se está viendo: si al escribir ha cambiado, se avisa en lugar de escribir --}}
        <input type="hidden" name="modificado" value="{{ $archivo['modificado'] }}">

        @if ($conflictos > 0)
            <div class="form-check mb-3">
                <input type="checkbox" name="sustituir" value="1" id="sustituir" class="form-check-input" required>
                <label for="sustituir" class="form-check-label">
                    He revisado las celdas resaltadas y quiero sustituir su contenido.
                </label>
            </div>
        @endif

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="small text-body-secondary">
                Se marcará la pestaña de la <strong>Semana {{ $planificacion->semanaFin() }}</strong> para la siguiente planificación.
                Si te equivocas, la versión anterior del Excel queda en el historial de kDrive.
            </span>
            <span class="d-flex gap-2">
                <a href="{{ route('planificaciones.edit', $planificacion) }}" class="btn btn-outline-secondary">← Volver al editor</a>
                <button type="submit" class="btn btn-primary">Escribir en el Excel</button>
            </span>
        </div>
    </form>
</x-app-layout>
