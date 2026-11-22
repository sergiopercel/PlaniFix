<?php

use App\Enums\ParteSesion;
use App\Enums\TipoHueco;
use App\Models\Alumno;
use App\Models\Ejercicio;
use App\Models\Hueco;
use App\Models\HuecoEjercicio;
use App\Models\Planificacion;
use App\Models\User;
use App\Services\RepartoPlanificacion;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->entrenador = User::factory()->create(['rol' => 'entrenador']);
    $this->alumno = Alumno::create(['nombre' => 'Alumno de prueba', 'entrenador_id' => $this->entrenador->id, 'kdrive_folder_id' => '1001']);
    $this->sentadilla = Ejercicio::create(['nombre' => 'Sentadilla goblet']);
    $this->zancada = Ejercicio::create(['nombre' => 'Zancada inversa']);

    $this->planificacion = Planificacion::create([
        'alumno_id' => $this->alumno->id,
        'entrenador_id' => $this->entrenador->id,
        'semana_inicio' => 8,
        'sesiones_por_semana' => 2,
    ]);

    // Parte principal: un hueco de ejercicios (2 que rotan) y una línea en blanco; activación: un texto fijo
    $this->huecoEjercicios = $this->planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 1, 'tipo' => 'ejercicios']);
    $this->huecoEjercicios->ejercicios()->createMany([
        ['orden' => 1, 'ejercicio_id' => $this->sentadilla->id, 'detalle' => '3x10 x KB 12kg'],
        ['orden' => 2, 'ejercicio_id' => $this->zancada->id, 'negrita' => true],
    ]);
    $this->planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 2, 'tipo' => 'blanco']);
    $this->planificacion->huecos()->create(['parte' => 'activacion', 'posicion' => 1, 'tipo' => 'texto', 'texto' => 'Circuito', 'negrita' => true]);
});

test('una planificacion nueva es un borrador de 6 semanas', function () {
    $planificacion = $this->planificacion->fresh();

    expect($planificacion->num_semanas)->toBe(6)
        ->and($planificacion->esBorrador())->toBeTrue()
        ->and($planificacion->semanaFin())->toBe(13)
        ->and($planificacion->totalSesiones())->toBe(12);

    $planificacion->update(['escrita_at' => now()]);
    expect($planificacion->esBorrador())->toBeFalse();
});

test('relaciones entre alumno, planificacion, huecos y ejercicios', function () {
    $planificacion = $this->alumno->planificaciones()->first();

    expect($planificacion->entrenador->is($this->entrenador))->toBeTrue()
        ->and($planificacion->alumno->is($this->alumno))->toBeTrue();

    // Primero la activación y luego la parte principal, cada una por posición
    expect($planificacion->huecos->map(fn (Hueco $h) => [$h->parte, $h->posicion, $h->tipo])->all())->toBe([
        [ParteSesion::Activacion, 1, TipoHueco::Texto],
        [ParteSesion::Principal, 1, TipoHueco::Ejercicios],
        [ParteSesion::Principal, 2, TipoHueco::Blanco],
    ]);

    $lista = $planificacion->huecos[1]->ejercicios;
    expect($lista->pluck('ejercicio.nombre')->all())->toBe(['Sentadilla goblet', 'Zancada inversa'])
        ->and($lista[0]->detalle)->toBe('3x10 x KB 12kg')
        ->and($lista[1]->negrita)->toBeTrue();
});

test('las planificaciones del alumno van de la mas reciente a la mas antigua', function () {
    Planificacion::create(['alumno_id' => $this->alumno->id, 'semana_inicio' => 14, 'sesiones_por_semana' => 2]);
    Planificacion::create(['alumno_id' => $this->alumno->id, 'semana_inicio' => 2, 'sesiones_por_semana' => 3]);

    expect($this->alumno->planificaciones->pluck('semana_inicio')->all())->toBe([14, 8, 2]);
});

test('borrar una planificacion borra sus huecos y sus listas de ejercicios', function () {
    $this->planificacion->delete();

    expect(Hueco::count())->toBe(0)
        ->and(HuecoEjercicio::count())->toBe(0)
        ->and(Ejercicio::count())->toBe(2); // el catálogo no se toca
});

test('no se puede borrar un alumno con planificaciones', function () {
    expect(fn () => $this->alumno->delete())->toThrow(QueryException::class);
    expect(Alumno::count())->toBe(1);
});

test('no se puede borrar del catalogo un ejercicio usado en una planificacion', function () {
    expect(fn () => $this->sentadilla->delete())->toThrow(QueryException::class);
    expect(Ejercicio::find($this->sentadilla->id))->not->toBeNull();
});

test('al eliminar al entrenador la planificacion se conserva sin autor', function () {
    $this->entrenador->delete();

    expect($this->planificacion->fresh())->not->toBeNull()
        ->and($this->planificacion->fresh()->entrenador_id)->toBeNull();
});

test('el reparto carga los huecos y sus ejercicios desde la base de datos', function () {
    $sesiones = (new RepartoPlanificacion)->sesiones(Planificacion::find($this->planificacion->id));

    expect($sesiones)->toHaveCount(12)
        ->and($sesiones[0]->activacion[1]->texto)->toBe('Circuito')
        ->and($sesiones[0]->principal[1]->texto)->toBe('Sentadilla goblet. 3x10 x KB 12kg')
        ->and($sesiones[1]->principal[1]->texto)->toBe('Zancada inversa')
        ->and($sesiones[1]->principal[1]->negrita)->toBeTrue()
        ->and($sesiones[2]->principal[1]->texto)->toBe('Sentadilla goblet. 3x10 x KB 12kg')
        ->and($sesiones[0]->principal[2]->esBlanca())->toBeTrue();
});

test('dos huecos no pueden ocupar la misma linea de la misma parte', function () {
    expect(fn () => $this->planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 1, 'tipo' => 'blanco']))
        ->toThrow(QueryException::class);

    // En la otra parte, la misma posición sí está libre
    $this->planificacion->huecos()->create(['parte' => 'activacion', 'posicion' => 2, 'tipo' => 'blanco']);
    expect($this->planificacion->huecos()->count())->toBe(4);
});
