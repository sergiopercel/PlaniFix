<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlanificacionRequest;
use App\Models\Alumno;
use App\Models\Planificacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PlanificacionController extends Controller
{
    /**
     * Guarda una planificación nueva como borrador (todavía no se escribe en el Excel).
     */
    public function store(PlanificacionRequest $request, Alumno $alumno): RedirectResponse
    {
        if (! $alumno->activo) {
            return redirect()->route('alumnos.show', $alumno)
                ->with('error', 'No se puede planificar a un alumno archivado.');
        }

        $planificacion = new Planificacion(['alumno_id' => $alumno->id, 'entrenador_id' => $request->user()->id]);
        $this->guardar($planificacion, $request);

        return redirect()->route('alumnos.show', $alumno)->with('success', 'Planificación guardada como borrador.');
    }

    /**
     * Modifica la última planificación del alumno. Las anteriores son solo de consulta.
     */
    public function update(PlanificacionRequest $request, Planificacion $planificacion): RedirectResponse
    {
        $alumno = $planificacion->alumno;

        if (! $alumno->activo) {
            return redirect()->route('alumnos.show', $alumno)
                ->with('error', 'No se puede planificar a un alumno archivado.');
        }

        if (! $alumno->planificaciones()->first()->is($planificacion)) {
            return redirect()->route('alumnos.show', $alumno)
                ->with('error', 'Solo se puede editar la última planificación del alumno.');
        }

        $this->guardar($planificacion, $request);

        return redirect()->route('alumnos.show', $alumno)->with('success', 'Planificación guardada como borrador.');
    }

    /**
     * Guarda los datos generales y rehace los huecos. Todo en una transacción: o se guarda entero o nada.
     */
    private function guardar(Planificacion $planificacion, PlanificacionRequest $request): void
    {
        DB::transaction(function () use ($planificacion, $request) {
            $planificacion->fill($request->safe()->only(['semana_inicio', 'num_semanas', 'sesiones_por_semana']));
            // Tras un cambio, lo guardado ya no coincide con el Excel: vuelve a ser un borrador hasta que se escriba de nuevo.
            $planificacion->escrita_at = null;
            $planificacion->save();

            // Se borran los huecos anteriores (y sus listas, por el borrado en cascada) y se crean los nuevos:
            // más sencillo y seguro que comparar uno a uno qué ha cambiado.
            $planificacion->huecos()->delete();

            foreach ($request->huecos() as $datos) {
                $hueco = $planificacion->huecos()->create($datos);
                $hueco->ejercicios()->createMany($datos['ejercicios']);
            }
        });
    }
}
