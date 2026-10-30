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

        $entrenadores = User::where('rol', 'entrenador')
            ->with(['alumnos' => $filtro])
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
