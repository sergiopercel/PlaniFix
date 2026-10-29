<?php

namespace App\Services;

use App\Exceptions\KdriveException;
use App\Models\Alumno;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Vuelca en la base de datos los alumnos que hay en las carpetas de kDrive.
 *
 * kDrive es la fuente de verdad: cada carpeta de alumno es un registro (identificado por su ID de carpeta),
 * su entrenador es el usuario vinculado a la carpeta "SESIONES ..." que la contiene y está inactivo
 * si se encuentra en la carpeta de "ya no entrenan". Los alumnos que dejan de aparecer no se borran.
 */
class SincronizadorAlumnos
{
    public function __construct(private KdriveService $kdrive) {}

    /**
     * @return array{nuevos: int, actualizados: int, sin_cambios: int, sin_entrenador: int}
     *
     * @throws KdriveException si falla la lectura de kDrive (en ese caso no se modifica nada)
     */
    public function sincronizar(): array
    {
        // Se lee todo de kDrive antes de escribir: si la API falla, la base de datos queda intacta.
        $carpetas = $this->kdrive->obtenerAlumnos();

        // carpeta "SESIONES ..." => id del entrenador vinculado
        $entrenadorPorCarpeta = User::where('rol', 'entrenador')
            ->whereNotNull('kdrive_folder_id')
            ->pluck('id', 'kdrive_folder_id');

        // Una sola consulta para todos los alumnos existentes, indexados por su carpeta.
        $existentes = Alumno::all()->keyBy('kdrive_folder_id');

        $resumen = ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'sin_entrenador' => 0];

        DB::transaction(function () use ($carpetas, $entrenadorPorCarpeta, $existentes, &$resumen) {
            foreach ($carpetas as $carpeta) {
                $folderId = (string) $carpeta['kdrive_folder_id'];
                $alumno = $existentes->get($folderId) ?? new Alumno(['kdrive_folder_id' => $folderId]);

                $alumno->fill([
                    'nombre' => $carpeta['nombre'],
                    'activo' => $carpeta['activo'],
                    'entrenador_id' => $entrenadorPorCarpeta->get((string) $carpeta['carpeta_entrenador_id']),
                ]);

                if (! $alumno->exists) {
                    $resumen['nuevos']++;
                } elseif ($alumno->isDirty()) {
                    $resumen['actualizados']++;
                } else {
                    $resumen['sin_cambios']++;
                }

                if ($alumno->entrenador_id === null) {
                    $resumen['sin_entrenador']++;
                }

                $alumno->save();
            }
        });

        return $resumen;
    }
}
