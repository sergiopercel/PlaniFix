<?php

namespace App\Http\Controllers;

use App\Exceptions\KdriveException;
use App\Models\User;
use App\Services\KdriveService;
use App\Services\SincronizadorAlumnos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Alta, edición y baja de entrenadores. Solo para el administrador (ver rutas: can:administrar).
 *
 * Cada entrenador se vincula a su carpeta "SESIONES ..." de kDrive por el ID de la carpeta;
 * al cambiar ese vínculo se sincronizan los alumnos para asignárselos.
 */
class EntrenadorController extends Controller
{
    public function index(KdriveService $kdrive): View
    {
        $entrenadores = User::where('rol', 'entrenador')
            ->withCount(['alumnos as alumnos_activos_count' => fn ($query) => $query->where('activo', true)])
            ->orderBy('name')
            ->get();

        // ID de carpeta => nombre ("SESIONES GABI"), para no mostrar solo el número.
        $nombresCarpetas = [];
        $avisoKdrive = null;

        try {
            $nombresCarpetas = collect($kdrive->obtenerCarpetasEntrenadores())->pluck('nombre', 'id')->all();
        } catch (KdriveException $e) {
            $avisoKdrive = $e->getMessage();
        }

        return view('entrenadores.index', compact('entrenadores', 'nombresCarpetas', 'avisoKdrive'));
    }

    public function create(KdriveService $kdrive): View
    {
        return view('entrenadores.create', $this->datosFormulario($kdrive));
    }

    public function store(Request $request, SincronizadorAlumnos $sincronizador): RedirectResponse
    {
        // Solo se guardan los campos validados; el rol lo fija el código (nunca llega del formulario).
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'kdrive_folder_id' => ['nullable', 'string', 'unique:users,kdrive_folder_id'],
        ]);

        $entrenador = User::create([...$datos, 'rol' => 'entrenador']);

        return $this->redirigirTrasGuardar(
            "Entrenador {$entrenador->name} dado de alta.",
            $entrenador->kdrive_folder_id !== null,
            $sincronizador
        );
    }

    public function edit(User $entrenador, KdriveService $kdrive): View
    {
        $this->comprobarEsEntrenador($entrenador);

        return view('entrenadores.edit', ['entrenador' => $entrenador, ...$this->datosFormulario($kdrive, $entrenador)]);
    }

    public function update(Request $request, User $entrenador, SincronizadorAlumnos $sincronizador): RedirectResponse
    {
        $this->comprobarEsEntrenador($entrenador);

        // La contraseña es opcional: si se deja vacía se mantiene la actual.
        // Si kDrive no estaba disponible, el formulario no envía la carpeta y se conserva la actual.
        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($entrenador)],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'kdrive_folder_id' => ['nullable', 'string', Rule::unique('users')->ignore($entrenador)],
        ]);

        if (empty($datos['password'])) {
            unset($datos['password']);
        }

        $entrenador->fill($datos);
        $cambiaCarpeta = $entrenador->isDirty('kdrive_folder_id');
        $entrenador->save();

        return $this->redirigirTrasGuardar("Entrenador {$entrenador->name} actualizado.", $cambiaCarpeta, $sincronizador);
    }

    public function destroy(User $entrenador): RedirectResponse
    {
        $this->comprobarEsEntrenador($entrenador);

        // Sus alumnos no se borran: quedan sin entrenador (nullOnDelete en la clave foránea).
        $entrenador->delete();

        return redirect()->route('entrenadores.index')
            ->with('success', "Entrenador {$entrenador->name} eliminado. Sus alumnos se conservan sin entrenador asignado.");
    }

    /**
     * Las rutas reciben cualquier usuario por su ID: se impide editar o borrar al administrador desde aquí.
     */
    private function comprobarEsEntrenador(User $usuario): void
    {
        abort_unless($usuario->rol === 'entrenador', 404);
    }

    /**
     * Carpetas que se pueden elegir: las de kDrive que no están vinculadas a otro entrenador.
     */
    private function datosFormulario(KdriveService $kdrive, ?User $entrenador = null): array
    {
        $ocupadas = User::whereNotNull('kdrive_folder_id')
            ->when($entrenador, fn ($query) => $query->whereKeyNot($entrenador->id))
            ->pluck('kdrive_folder_id')
            ->all();

        try {
            $carpetas = array_values(array_filter(
                $kdrive->obtenerCarpetasEntrenadores(),
                fn (array $carpeta) => ! in_array((string) $carpeta['id'], $ocupadas, true)
            ));

            return ['carpetas' => $carpetas, 'avisoKdrive' => null];
        } catch (KdriveException $e) {
            return ['carpetas' => null, 'avisoKdrive' => $e->getMessage()];
        }
    }

    private function redirigirTrasGuardar(string $mensaje, bool $sincronizar, SincronizadorAlumnos $sincronizador): RedirectResponse
    {
        $redireccion = redirect()->route('entrenadores.index');

        if (! $sincronizar) {
            return $redireccion->with('success', $mensaje);
        }

        try {
            $sincronizador->sincronizar();
        } catch (KdriveException $e) {
            return $redireccion->with('success', $mensaje)
                ->with('error', "No se han podido asignar sus alumnos: {$e->getMessage()} Pulsa «Sincronizar con kDrive» en Alumnos más tarde.");
        }

        return $redireccion->with('success', "{$mensaje} Sus alumnos ya están asignados.");
    }
}
