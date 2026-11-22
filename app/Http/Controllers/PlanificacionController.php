<?php

namespace App\Http\Controllers;

use App\Exceptions\ExcelPlanificacionException;
use App\Exceptions\KdriveException;
use App\Http\Requests\PlanificacionRequest;
use App\Models\Alumno;
use App\Models\Ejercicio;
use App\Models\Planificacion;
use App\Services\EscrituraPlanificacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PlanificacionController extends Controller
{
    /**
     * Editor para una planificación nueva. Propone empezar en la semana siguiente a la última planificación
     * del alumno y repetir sus sesiones por semana (el entrenador puede cambiarlo).
     *
     * Con ?base={id}, "Usar como base": el editor se abre con las líneas de esa planificación del alumno ya copiadas.
     * No se guarda nada hasta que el entrenador pulsa Guardar, y la planificación original no se toca.
     */
    public function create(Request $request, Alumno $alumno, EscrituraPlanificacion $escritura): View|RedirectResponse
    {
        if ($aviso = $this->motivoParaNoPlanificar($alumno)) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $aviso);
        }

        // Solo del mismo alumno: buscar dentro de sus planificaciones evita copiar la de otro cambiando el número de la URL
        $base = $request->filled('base')
            ? $alumno->planificaciones()->with('huecos.ejercicios')->findOrFail($request->integer('base'))
            : null;

        $ultima = $alumno->planificaciones()->first();

        // Primera planificación en PlaniFix: la semana se deduce de lo que ya hay en su Excel
        [$semanaInicio, $segunElExcel] = $ultima
            ? [min($ultima->semanaFin() + 1, Planificacion::ULTIMA_SEMANA), null]
            : $this->semanaSegunElExcel($alumno, $escritura);

        $planificacion = new Planificacion([
            'semana_inicio' => $semanaInicio,
            'num_semanas' => $base->num_semanas ?? 6,
            'sesiones_por_semana' => $base->sesiones_por_semana ?? $ultima->sesiones_por_semana ?? 2,
        ]);

        return $this->editor($alumno, $planificacion, $ultima, $base, $segunElExcel);
    }

    /**
     * Semana de inicio propuesta para la primera planificación de un alumno, y la explicación para el entrenador.
     *
     *   1. La pestaña coloreada más alta (la macro antigua y PlaniFix marcan la última semana planificada), y desde
     *      ella se avanza mientras las semanas siguientes tengan ejercicios sin interrupción: si alguien escribió
     *      más semanas sin mover la marca, la marca está desfasada.
     *   2. Si no hay ninguna, la última semana con algo escrito.
     *
     * Se muestran también todas las semanas con contenido: así salta a la vista un resto suelto (p. ej. "1-13, 46"
     * en un Excel reutilizado) y el entrenador corrige la semana. Si el Excel no se puede leer, se propone la 1.
     *
     * @return array{0: int, 1: string}
     */
    private function semanaSegunElExcel(Alumno $alumno, EscrituraPlanificacion $escritura): array
    {
        try {
            ['marcadas' => $marcadas, 'conContenido' => $conContenido] = $escritura->semanasDelExcel($alumno);
        } catch (KdriveException|ExcelPlanificacionException $e) {
            return [1, "No se ha podido leer su Excel ({$e->getMessage()}): se propone la semana 1."];
        }

        $conEjercicios = $conContenido === [] ? 'ninguna' : self::rangos($conContenido);

        if ($marcadas !== []) {
            $marcada = max($marcadas);

            // Un resto suelto más adelante (separado por semanas vacías) no cuenta: solo las semanas seguidas
            $ultima = $marcada;
            while (in_array($ultima + 1, $conContenido, true)) {
                $ultima++;
            }

            $explicacion = $ultima === $marcada
                ? "pestaña marcada en la semana {$marcada}"
                : "pestaña marcada en la semana {$marcada}, pero hay ejercicios seguidos hasta la {$ultima}";

            return [min($ultima + 1, Planificacion::ULTIMA_SEMANA), "Según su Excel: {$explicacion} · semanas con ejercicios: {$conEjercicios}."];
        }

        if ($conContenido !== []) {
            return [min(max($conContenido) + 1, Planificacion::ULTIMA_SEMANA), "Según su Excel: sin pestaña marcada · semanas con ejercicios: {$conEjercicios}."];
        }

        return [1, 'Según su Excel: todavía no tiene ninguna semana planificada.'];
    }

    /**
     * [1, 2, 3, 7, 9, 10] → "1-3, 7, 9-10"
     *
     * @param  list<int>  $semanas  ordenadas
     */
    private static function rangos(array $semanas): string
    {
        $tramos = [];
        $inicio = $fin = array_shift($semanas);

        foreach ($semanas as $semana) {
            if ($semana === $fin + 1) {
                $fin = $semana;

                continue;
            }
            $tramos[] = $inicio === $fin ? "{$inicio}" : "{$inicio}-{$fin}";
            $inicio = $fin = $semana;
        }
        $tramos[] = $inicio === $fin ? "{$inicio}" : "{$inicio}-{$fin}";

        return implode(', ', $tramos);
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

        return $this->trasGuardar($request, $planificacion);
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

        return $this->trasGuardar($request, $planificacion);
    }

    /**
     * Tras guardar el borrador: a la vista previa si se pulsó "Guardar y ver vista previa", o a la ficha del alumno.
     */
    private function trasGuardar(PlanificacionRequest $request, Planificacion $planificacion): RedirectResponse
    {
        $destino = $request->input('despues') === 'vista-previa'
            ? redirect()->route('planificaciones.vista-previa', $planificacion)
            : redirect()->route('alumnos.show', $planificacion->alumno_id);

        return $destino->with('success', 'Planificación guardada como borrador.');
    }

    /**
     * Vista previa: descarga el Excel del alumno (solo lo lee) y muestra cómo quedará cada sesión,
     * resaltando las celdas que ya tienen otro contenido.
     */
    public function vistaPrevia(Planificacion $planificacion, EscrituraPlanificacion $escritura): View|RedirectResponse
    {
        $alumno = $planificacion->alumno;

        if ($aviso = $this->motivoParaNoPlanificar($alumno, $planificacion)) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $aviso);
        }

        try {
            $vista = $escritura->vistaPrevia($planificacion);
        } catch (KdriveException|ExcelPlanificacionException $e) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $e->getMessage());
        }

        return view('planificaciones.vista-previa', ['alumno' => $alumno, 'planificacion' => $planificacion, ...$vista]);
    }

    /**
     * Escribe la planificación en el Excel del alumno en kDrive (como una nueva versión del archivo).
     */
    public function escribir(Request $request, Planificacion $planificacion, EscrituraPlanificacion $escritura): RedirectResponse
    {
        $alumno = $planificacion->alumno;

        if ($aviso = $this->motivoParaNoPlanificar($alumno, $planificacion)) {
            return redirect()->route('alumnos.show', $alumno)->with('error', $aviso);
        }

        $datos = $request->validate([
            'modificado' => ['required', 'integer'],   // fecha del Excel que vio el entrenador en la vista previa
            'sustituir' => ['sometimes', 'accepted'],
        ]);

        try {
            $escritura->escribir($planificacion, (int) $datos['modificado'], isset($datos['sustituir']));
        } catch (KdriveException|ExcelPlanificacionException $e) {
            // Se vuelve a la vista previa, que se calcula de nuevo con el estado actual del Excel
            return redirect()->route('planificaciones.vista-previa', $planificacion)->with('error', $e->getMessage());
        }

        return redirect()->route('alumnos.show', $alumno)
            ->with('success', "Planificación escrita en el Excel de {$alumno->nombre} (semanas {$planificacion->semana_inicio} a {$planificacion->semanaFin()}).");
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
    /**
     * @param  Planificacion|null  $base  planificación de la que se copian las líneas ("Usar como base")
     * @param  string|null  $segunElExcel  de dónde sale la semana propuesta (primera planificación)
     */
    private function editor(Alumno $alumno, Planificacion $planificacion, ?Planificacion $anterior, ?Planificacion $base = null, ?string $segunElExcel = null): View
    {
        // Las líneas salen de la base si se copia, de la propia planificación si se edita, o de ninguna si es nueva
        $origen = $base ?? ($planificacion->exists ? $planificacion : null);

        // Huecos en el mismo formato JSON que envía el editor al guardar (ver PlanificacionRequest)
        $huecos = ['activacion' => [], 'principal' => []];
        foreach ($origen?->huecos ?? [] as $hueco) {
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
            'base' => $base,
            'segunElExcel' => $segunElExcel,
            'huecos' => $huecos,
            // Catálogo completo: el buscador del editor filtra en el navegador, sin peticiones.
            // También van los desactivados: el buscador no los propone, pero se ven en las líneas que ya los tienen.
            'catalogo' => Ejercicio::orderBy('nombre')->get(['id', 'nombre', 'activo']),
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
