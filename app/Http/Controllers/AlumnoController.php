<?php

namespace App\Http\Controllers;

use App\Exceptions\KdriveException;
use App\Models\Alumno;
use App\Models\User;
use App\Services\SincronizadorAlumnos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlumnoController extends Controller
{
    /**
     * Listado de alumnos agrupados por entrenador. Solo lee la base de datos:
     * la sincronización con kDrive se lanza a mano con el botón.
     */
    public function index(Request $request): View
    {
        $verArchivados = $request->query('estado') === 'archivados';

        $filtro = fn ($query) => $query->where('activo', ! $verArchivados)->orderBy('nombre');

        // Primero el entrenador que ha iniciado sesión (sus alumnos son los que más consulta) y después el resto por nombre.
        // Con el administrador la condición no coincide con ningún entrenador: queda el orden alfabético.
        $entrenadores = User::where('rol', 'entrenador')
            ->with(['alumnos' => $filtro])
            ->orderByRaw('id = ? desc', [$request->user()->id])
            ->orderBy('name')
            ->get();

        $sinEntrenador = $filtro(Alumno::whereNull('entrenador_id'))->get();

        $totales = [
            'activos' => Alumno::where('activo', true)->count(),
            'archivados' => Alumno::where('activo', false)->count(),
        ];

        return view('alumnos.index', compact('entrenadores', 'sinEntrenador', 'verArchivados', 'totales'));
    }

    /**
     * Ficha de un alumno con el historial de sus planificaciones (de la más reciente a la más antigua).
     * Cualquier entrenador puede ver la de cualquier alumno: los alumnos rotan entre entrenadores.
     */
    public function show(Alumno $alumno): View
    {
        // Todo de una vez (eager loading) para no hacer una consulta por cada hueco de cada planificación.
        $alumno->load(['entrenador', 'planificaciones.entrenador', 'planificaciones.huecos.ejercicios.ejercicio']);

        return view('alumnos.show', compact('alumno'));
    }

    /**
     * Actualiza los alumnos con lo que hay en kDrive.
     * El sincronizador se inyecta en el método (no en el constructor) para crearlo solo cuando se usa.
     */
    public function sincronizar(SincronizadorAlumnos $sincronizador): RedirectResponse
    {
        try {
            $resumen = $sincronizador->sincronizar();
        } catch (KdriveException $e) {
            return back()->with('error', $e->getMessage());
        }

        $mensaje = "Sincronización completada: {$resumen['nuevos']} nuevos, {$resumen['actualizados']} actualizados y {$resumen['sin_cambios']} sin cambios.";

        if ($resumen['sin_entrenador'] > 0) {
            $mensaje .= " {$resumen['sin_entrenador']} alumnos están en carpetas sin entrenador vinculado.";
        }

        return back()->with('success', $mensaje);
    }
}
