<?php

namespace App\Services;

use App\Enums\ParteSesion;
use App\Exceptions\ExcelPlanificacionException;
use App\Exceptions\KdriveException;
use App\Models\Alumno;
use App\Models\Planificacion;
use App\Support\SesionPlanificada;

/**
 * Lleva una planificación al Excel del alumno en kDrive. Coordina los tres servicios:
 *
 *   RepartoPlanificacion → qué va en cada sesión
 *   KdriveService        → descargar el Excel y subirlo como nueva versión
 *   ExcelPlanificacion   → leer y escribir las celdas de la copia descargada
 *
 * Tiene dos pasos, y los dos trabajan sobre una copia temporal que se borra al terminar:
 *
 *   1. vistaPrevia(): solo lee. Muestra cómo quedará cada sesión y qué celdas tienen ya otro contenido.
 *   2. escribir(): comprueba que el Excel no ha cambiado desde la vista previa, escribe y sube la nueva versión.
 */
class EscrituraPlanificacion
{
    public function __construct(
        private KdriveService $kdrive,
        private RepartoPlanificacion $reparto,
    ) {}

    /**
     * @return array{
     *     archivo: array{id: int, nombre: string, modificado: int},
     *     bloqueo: array{desde: int, hasta: int}|null,
     *     sesiones: list<array{sesion: SesionPlanificada, actual: array{activacion: array<int, string>, principal: array<int, string>}}>,
     *     conflictos: int
     * }
     *
     * @throws KdriveException|ExcelPlanificacionException
     */
    public function vistaPrevia(Planificacion $planificacion): array
    {
        $archivo = $this->excelDe($planificacion);

        // Se avisa ya en la vista previa: con el Excel abierto en kDrive, la escritura fallaría
        return ['archivo' => $archivo, 'bloqueo' => $this->kdrive->bloqueo($archivo['id'])]
            + $this->conCopiaLocal($archivo, fn (ExcelPlanificacion $excel) => $this->comparar($excel, $planificacion));
    }

    /**
     * @param  int  $modificadoVisto  fecha de modificación del Excel cuando se mostró la vista previa
     * @param  bool  $sustituir  el entrenador ha confirmado que se sustituya el contenido que ya hay en las celdas
     *
     * @throws KdriveException|ExcelPlanificacionException
     */
    public function escribir(Planificacion $planificacion, int $modificadoVisto, bool $sustituir): void
    {
        $archivo = $this->excelDe($planificacion);

        // Si alguien ha guardado el Excel después de la vista previa, lo que vio el entrenador ya no es lo que hay.
        if ($archivo['modificado'] !== $modificadoVisto) {
            throw ExcelPlanificacionException::haCambiado();
        }

        $this->conCopiaLocal($archivo, function (ExcelPlanificacion $excel, string $ruta) use ($planificacion, $archivo, $sustituir) {
            $comparacion = $this->comparar($excel, $planificacion);

            if ($comparacion['conflictos'] > 0 && ! $sustituir) {
                throw ExcelPlanificacionException::faltaConfirmar();
            }

            $excel->escribir(array_column($comparacion['sesiones'], 'sesion'));
            $excel->marcarSiguientePlanificacion($planificacion->semanaFin());
            $excel->guardar();

            // Última comprobación justo antes de subir, por si se ha guardado el Excel durante la escritura.
            if ($this->kdrive->archivo($archivo['id'])['modificado'] !== $archivo['modificado']) {
                throw ExcelPlanificacionException::haCambiado();
            }

            $this->kdrive->subirVersion($planificacion->alumno->kdrive_folder_id, $archivo['nombre'], $ruta);
        });

        $planificacion->update(['escrita_at' => now()]);
    }

    /**
     * Qué semanas del Excel del alumno están ya planificadas: las de pestaña coloreada y las que tienen algo
     * escrito. Sirve para proponer la semana de inicio de su primera planificación en PlaniFix. Solo lee.
     *
     * @return array{marcadas: list<int>, conContenido: list<int>}
     *
     * @throws KdriveException|ExcelPlanificacionException
     */
    public function semanasDelExcel(Alumno $alumno): array
    {
        $archivo = $this->excelDelAlumno($alumno);

        return $this->conCopiaLocal($archivo, fn (ExcelPlanificacion $excel) => [
            'marcadas' => $excel->semanasMarcadas(),
            'conContenido' => $excel->semanasConContenido(),
        ]);
    }

    /**
     * @return array{id: int, nombre: string, modificado: int}
     */
    private function excelDe(Planificacion $planificacion): array
    {
        return $this->excelDelAlumno($planificacion->alumno);
    }

    /**
     * @return array{id: int, nombre: string, modificado: int}
     */
    private function excelDelAlumno(Alumno $alumno): array
    {
        $carpeta = $alumno->kdrive_folder_id;

        if (empty($carpeta)) {
            throw KdriveException::alumnoSinCarpeta();
        }

        return $this->kdrive->excelDelAlumno($carpeta);
    }

    /**
     * Descarga el Excel a un archivo temporal, ejecuta $accion con él y lo borra siempre al terminar
     * (también si algo falla): en el servidor no quedan copias de los Excel de los alumnos.
     *
     * @template T
     *
     * @param  callable(ExcelPlanificacion, string): T  $accion
     * @return T
     */
    private function conCopiaLocal(array $archivo, callable $accion): mixed
    {
        $ruta = tempnam(sys_get_temp_dir(), 'planifix');
        $excel = null;

        try {
            $this->kdrive->descargar($archivo['id'], $ruta);
            $excel = new ExcelPlanificacion($ruta);

            return $accion($excel, $ruta);
        } finally {
            $excel?->cerrar();   // en Windows un archivo abierto no se puede borrar
            @unlink($ruta);
        }
    }

    /**
     * Sesiones que se van a escribir junto con lo que hay ahora en sus celdas, y cuántas celdas tienen
     * un contenido distinto del que se va a escribir (se sustituirá o se vaciará).
     *
     * @return array{sesiones: list<array{sesion: SesionPlanificada, actual: array}>, conflictos: int}
     */
    private function comparar(ExcelPlanificacion $excel, Planificacion $planificacion): array
    {
        $sesiones = [];
        $conflictos = 0;

        foreach ($this->reparto->sesiones($planificacion) as $sesion) {
            $actual = $excel->contenido($sesion->semana, $sesion->sesion);

            foreach (ParteSesion::cases() as $parte) {
                $nuevas = $parte === ParteSesion::Activacion ? $sesion->activacion : $sesion->principal;

                foreach ($actual[$parte->value] as $linea => $texto) {
                    if ($texto !== ($nuevas[$linea]->texto ?? '')) {
                        $conflictos++;
                    }
                }
            }

            $sesiones[] = ['sesion' => $sesion, 'actual' => $actual];
        }

        return ['sesiones' => $sesiones, 'conflictos' => $conflictos];
    }
}
