<?php

use App\Http\Controllers\AlumnoController;
use App\Http\Controllers\EjercicioController;
use App\Http\Controllers\EntrenadorController;
use App\Http\Controllers\PlanificacionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// La aplicación no tiene portada: se entra al panel (el middleware auth envía al login a quien no ha iniciado sesión).
Route::redirect('/', '/dashboard');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware('auth')->name('dashboard');

Route::middleware('auth')->group(function () {
    // Rutas de Perfil (sin borrar la propia cuenta: las bajas las da el coordinador)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Catálogo de Ejercicios: todos lo consultan; crearlos, editarlos o borrarlos es solo del administrador (más abajo)
    Route::get('/ejercicios', [EjercicioController::class, 'index'])->name('ejercicios.index');

    // Rutas de Alumnos (los datos vienen de kDrive: no se crean ni editan desde la app)
    Route::get('/alumnos', [AlumnoController::class, 'index'])->name('alumnos.index');
    Route::post('/alumnos/sincronizar', [AlumnoController::class, 'sincronizar'])->name('alumnos.sincronizar');
    Route::get('/alumnos/{alumno}', [AlumnoController::class, 'show'])->name('alumnos.show');

    // Planificaciones: se crean desde la ficha de un alumno; cualquier entrenador puede planificar a cualquier alumno
    Route::get('/alumnos/{alumno}/planificaciones/crear', [PlanificacionController::class, 'create'])->name('planificaciones.create');
    Route::post('/alumnos/{alumno}/planificaciones', [PlanificacionController::class, 'store'])->name('planificaciones.store');
    Route::get('/planificaciones/{planificacion}/editar', [PlanificacionController::class, 'edit'])->name('planificaciones.edit');
    Route::put('/planificaciones/{planificacion}', [PlanificacionController::class, 'update'])->name('planificaciones.update');
    // Llevar la planificación al Excel del alumno en kDrive: primero se revisa (solo lectura) y después se escribe
    Route::get('/planificaciones/{planificacion}/vista-previa', [PlanificacionController::class, 'vistaPrevia'])->name('planificaciones.vista-previa');
    Route::post('/planificaciones/{planificacion}/escribir', [PlanificacionController::class, 'escribir'])->name('planificaciones.escribir');

    // Rutas solo para el administrador
    Route::middleware('can:administrar')->group(function () {
        Route::resource('ejercicios', EjercicioController::class)->except(['index', 'show']);
        // Un ejercicio usado en planificaciones no se borra: se desactiva (deja de salir en el buscador del editor)
        Route::patch('/ejercicios/{ejercicio}/desactivar', [EjercicioController::class, 'desactivar'])->name('ejercicios.desactivar');
        Route::patch('/ejercicios/{ejercicio}/reactivar', [EjercicioController::class, 'reactivar'])->name('ejercicios.reactivar');

        Route::resource('entrenadores', EntrenadorController::class)
            ->except('show')
            ->parameters(['entrenadores' => 'entrenador']);
    });
});

require __DIR__.'/auth.php';
