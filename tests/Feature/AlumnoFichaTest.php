<?php

use App\Models\Alumno;
use App\Models\Ejercicio;
use App\Models\Planificacion;
use App\Models\User;

beforeEach(function () {
    $this->ana = User::factory()->create(['name' => 'Ana', 'rol' => 'entrenador']);
    $this->zoe = User::factory()->create(['name' => 'Zoe', 'rol' => 'entrenador']);
    $this->admin = User::factory()->create(['name' => 'Coordinador', 'rol' => 'admin']);

    $this->lucia = Alumno::create(['nombre' => 'Lucía Martín', 'entrenador_id' => $this->ana->id, 'kdrive_folder_id' => '100']);
    $this->pablo = Alumno::create(['nombre' => 'Pablo Ruiz', 'entrenador_id' => $this->zoe->id, 'kdrive_folder_id' => '101']);
});

function planificacionDe(Alumno $alumno, int $semanaInicio, array $datos = []): Planificacion
{
    return Planificacion::create(['alumno_id' => $alumno->id, 'semana_inicio' => $semanaInicio, 'sesiones_por_semana' => 2, ...$datos]);
}

// --- Listado ---

test('en el listado cada alumno enlaza a su ficha', function () {
    $this->actingAs($this->ana)->get('/alumnos')
        ->assertOk()
        ->assertSee(route('alumnos.show', $this->lucia), false)
        ->assertSee(route('alumnos.show', $this->pablo), false);
});

test('el entrenador ve primero sus alumnos y despues los del resto', function () {
    // Alfabéticamente Ana va antes que Zoe, pero Zoe ve primero su tarjeta
    $this->actingAs($this->zoe)->get('/alumnos')->assertSeeInOrder(['Pablo Ruiz', 'Lucía Martín']);
    $this->actingAs($this->ana)->get('/alumnos')->assertSeeInOrder(['Lucía Martín', 'Pablo Ruiz']);
});

test('el administrador ve los entrenadores por orden alfabetico', function () {
    $this->actingAs($this->admin)->get('/alumnos')->assertSeeInOrder(['Lucía Martín', 'Pablo Ruiz']);
});

// --- Ficha ---

test('los invitados no pueden ver la ficha', function () {
    $this->get(route('alumnos.show', $this->lucia))->assertRedirect('/login');
});

test('la ficha de un alumno que no existe da 404', function () {
    $this->actingAs($this->ana)->get('/alumnos/999999')->assertNotFound();
});

test('cualquier entrenador puede ver la ficha de un alumno de otro', function () {
    $this->actingAs($this->zoe)->get(route('alumnos.show', $this->lucia))
        ->assertOk()
        ->assertSee('Lucía Martín')
        ->assertSee('Entrenador: Ana');
});

test('la ficha sin planificaciones lo indica', function () {
    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertSee('Aún no tiene planificaciones hechas con PlaniFix');
});

test('la ficha muestra las planificaciones con sus huecos y ejercicios', function () {
    $planificacion = planificacionDe($this->lucia, 8, ['entrenador_id' => $this->zoe->id]);

    $hueco = $planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 1, 'tipo' => 'ejercicios']);
    $hueco->ejercicios()->createMany([
        ['orden' => 1, 'ejercicio_id' => Ejercicio::create(['nombre' => 'Sentadilla goblet'])->id, 'detalle' => '3x10 x KB 12kg'],
        ['orden' => 2, 'ejercicio_id' => Ejercicio::create(['nombre' => 'Zancada inversa'])->id],
    ]);
    $planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 2, 'tipo' => 'blanco']);
    $planificacion->huecos()->create(['parte' => 'activacion', 'posicion' => 1, 'tipo' => 'texto', 'texto' => 'Circuito de movilidad', 'negrita' => true]);

    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertOk()
        ->assertSee('Semanas 8 a 13')
        ->assertSee('2 sesiones por semana')
        ->assertSee('Borrador')
        ->assertSee('por Zoe')
        ->assertSeeInOrder(['Activación', 'Circuito de movilidad', 'Parte principal', 'Sentadilla goblet. 3x10 x KB 12kg', 'Zancada inversa'])
        // Como en el Excel: ni números de línea ni texto en la línea en blanco
        ->assertDontSee('Línea en blanco')
        ->assertDontSee('<ol', false);
});

test('una planificacion ya escrita muestra la fecha en lugar de borrador', function () {
    planificacionDe($this->lucia, 8, ['escrita_at' => '2026-11-11 10:00:00']);

    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertSee('Escrita en el Excel el 11/11/2026')
        ->assertDontSee('Borrador');
});

test('las planificaciones van de la mas reciente a la mas antigua', function () {
    planificacionDe($this->lucia, 2);
    planificacionDe($this->lucia, 14);
    planificacionDe($this->lucia, 8);

    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertSeeInOrder(['Semanas 14 a 19', 'Semanas 8 a 13', 'Semanas 2 a 7']);
});

test('la ficha de un alumno archivado avisa de que no se le puede planificar', function () {
    $this->lucia->update(['activo' => false]);

    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertSee('Ya no entrena')
        ->assertSee('Este alumno está archivado')
        ->assertSee('estado=archivados', false); // el enlace de vuelta lleva a la pestaña de archivados
});
