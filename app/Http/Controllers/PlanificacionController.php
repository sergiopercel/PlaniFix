<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlanificacionRequest;
use App\Models\Alumno;
use App\Models\Ejercicio;
use App\Models\Planificacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PlanificacionController extends Controller
{
    /**
     * Editor para una planificación nueva. Propone empezar en la semana siguiente a la última planificación
     * del alumno y repetir sus sesiones por semana (el entrenador puede cambiarlo).
     */
    public function create(Alumno $alumno): View|RedirectResponse
    {
        if ($aviso = $this->motivoParaNoPlanificar($alumno)) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $aviso);
        }

        $ultima = $alumno->planificaciones()->first();

        $planificacion = new Planificacion([
            'semana_inicio' => $ultima ? min($ultima->semanaFin() + 1, Planificacion::ULTIMA_SEMANA) : 1,
            'num_semanas' => 6,
            'sesiones_por_semana' => $ultima->sesiones_por_semana ?? 2,
        ]);

        return $this->editor($alumno, $planificacion, $ultima);
    }

    /**
     * Editor de la última planificación del alumno.
     */
    public function edit(Planificacion $planificacion): View|RedirectResponse
    {
        $alumno = $planificacion->alumno;

        if ($aviso = $this->motivoParaNoPlanificar($alumno, $planificacion)) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $aviso);
        }

        $planificacion->load('huecos.ejercicios');

        // La planificación anterior a esta (para indicar en pantalla de dónde sale la semana de inicio)
        $anterior = $alumno->planificaciones()->whereKeyNot($planificacion->id)->first();

        return $this->editor($alumno, $planificacion, $anterior);
    }

    /**
     * Guarda una planificación nueva como borrador (todavía no se escribe en el Excel).
     */
    public function store(PlanificacionRequest $request, Alumno $alumno): RedirectResponse
    {
        if ($aviso = $this->motivoParaNoPlanificar($alumno)) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $aviso);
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

        if ($aviso = $this->motivoParaNoPlanificar($alumno, $planificacion)) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $aviso);
        }

        $this->guardar($planificacion, $request);

        return redirect()->route('alumnos.show', $alumno)->with('success', 'Planificación guardada como borrador.');
    }

    /**
     * Reglas comunes a ver el editor y a guardar. Devuelve el aviso para el usuario, o null si se puede planificar.
     * Con $planificacion se comprueba además que sea la última del alumno (las anteriores son solo de consulta).
     */
    private function motivoParaNoPlanificar(Alumno $alumno, ?Planificacion $planificacion = null): ?string
    {
        if (! $alumno->activo) {
            return 'No se puede planificar a un alumno archivado.';
        }

        if ($planificacion && ! $alumno->planificaciones()->first()->is($planificacion)) {
            return 'Solo se puede editar la última planificación del alumno.';
        }

        return null;
    }

    /**
     * Vista del editor (la misma para crear y editar) con los datos que necesita su JavaScript.
     */
    private function editor(Alumno $alumno, Planificacion $planificacion, ?Planificacion $anterior): View
    {
        // Huecos en el mismo formato JSON que envía el editor al guardar (ver PlanificacionRequest)
        $huecos = ['activacion' => [], 'principal' => []];
        foreach ($planificacion->exists ? $planificacion->huecos : [] as $hueco) {
            $huecos[$hueco->parte->value][] = [
                'tipo' => $hueco->tipo->value,
                'texto' => $hueco->texto,
                'negrita' => $hueco->negrita,
                'ejercicios' => $hueco->ejercicios->map->only(['ejercicio_id', 'detalle', 'negrita'])->all(),
            ];
        }

        return view('planificaciones.editor', [
            'alumno' => $alumno,
            'planificacion' => $planificacion,
            'anterior' => $anterior,
            'huecos' => $huecos,
            // Catálogo completo (id y nombre): el buscador del editor filtra en el navegador, sin peticiones
            'catalogo' => Ejercicio::orderBy('nombre')->get(['id', 'nombre']),
        ]);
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
