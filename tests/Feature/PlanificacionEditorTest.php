<?php

use App\Models\Alumno;
use App\Models\Ejercicio;
use App\Models\Planificacion;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    // Al abrir la primera planificación de un alumno se lee su Excel: aquí kDrive simulado con la carpeta vacía
    // (la lectura real del Excel se prueba en PlanificacionEscrituraTest)
    config(['services.kdrive.base_url' => 'https://kdrive.test/3/drive', 'services.kdrive.token' => 'token-de-prueba',
        'services.kdrive.drive_id' => '1', 'services.kdrive.root_folder_id' => 'raiz']);
    Http::fake(['kdrive.test/*' => Http::response(['data' => [], 'has_more' => false])]);

    $this->ana = User::factory()->create(['name' => 'Ana', 'rol' => 'entrenador']);
    $this->zoe = User::factory()->create(['name' => 'Zoe', 'rol' => 'entrenador']);
    $this->lucia = Alumno::create(['nombre' => 'Lucía Martín', 'entrenador_id' => $this->ana->id, 'kdrive_folder_id' => '100']);
    $this->sentadilla = Ejercicio::create(['nombre' => 'Sentadilla goblet']);
});

/** Datos que la página entrega al JavaScript del editor en el bloque JSON "datos-editor". */
function datosDelEditor($respuesta): array
{
    preg_match('#<script type="application/json" id="datos-editor">(.*?)</script>#s', $respuesta->getContent(), $coincidencia);

    return json_decode($coincidencia[1], true);
}

// --- Nueva planificación ---

test('los invitados no pueden abrir el editor', function () {
    $this->get(route('planificaciones.create', $this->lucia))->assertRedirect('/login');
});

test('la primera planificacion de un alumno empieza en la semana 1 con 6 semanas y 2 sesiones', function () {
    $respuesta = $this->actingAs($this->ana)->get(route('planificaciones.create', $this->lucia));

    $respuesta->assertOk()
        ->assertSee('Nueva planificación')
        ->assertSee('Lucía Martín')
        ->assertSee('Es su primera planificación en PlaniFix')
        // Sin Excel que leer, se propone la 1 y se explica (el editor se abre igual)
        ->assertSee('No se ha podido leer su Excel (No hay ningún Excel')
        ->assertSee('name="semana_inicio"', false)
        ->assertSee(route('planificaciones.store', $this->lucia), false);

    expect($respuesta->viewData('planificacion')->only(['semana_inicio', 'num_semanas', 'sesiones_por_semana']))
        ->toBe(['semana_inicio' => 1, 'num_semanas' => 6, 'sesiones_por_semana' => 2]);
});

test('una planificacion nueva propone la semana siguiente a la ultima y sus mismas sesiones', function () {
    Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 3]);

    $respuesta = $this->actingAs($this->zoe)->get(route('planificaciones.create', $this->lucia));

    $respuesta->assertOk()->assertSee('Planificación anterior: semanas 8 a 13');
    expect($respuesta->viewData('planificacion')->only(['semana_inicio', 'sesiones_por_semana']))
        ->toBe(['semana_inicio' => 14, 'sesiones_por_semana' => 3]);
});

test('el editor recibe el catalogo de ejercicios y los limites del excel', function () {
    Ejercicio::create(['nombre' => 'Rotación torácica']);

    $datos = datosDelEditor($this->actingAs($this->ana)->get(route('planificaciones.create', $this->lucia)));

    expect(array_column($datos['catalogo'], 'nombre'))->toBe(['Rotación torácica', 'Sentadilla goblet'])
        ->and($datos['catalogo'][1]['id'])->toBe($this->sentadilla->id)
        ->and($datos['huecos'])->toBe(['activacion' => [], 'principal' => []])
        ->and($datos['ultimaSemana'])->toBe(58)
        ->and($datos['lineasPorSesion'])->toBe(21);
});

test('el catalogo del editor marca los ejercicios desactivados', function () {
    // Van también los desactivados para ver su nombre en las líneas que ya los tienen; el buscador solo propone los activos.
    Ejercicio::create(['nombre' => 'Rotación torácica', 'activo' => false]);

    $datos = datosDelEditor($this->actingAs($this->ana)->get(route('planificaciones.create', $this->lucia)));

    expect(array_column($datos['catalogo'], 'activo', 'nombre'))->toBe(['Rotación torácica' => false, 'Sentadilla goblet' => true]);
});

test('se puede guardar una planificacion que conserva un ejercicio desactivado', function () {
    $this->sentadilla->update(['activo' => false]);
    $huecos = json_encode(['principal' => [['tipo' => 'ejercicios', 'ejercicios' => [['ejercicio_id' => $this->sentadilla->id, 'detalle' => '3x10', 'negrita' => false]]]]]);

    $this->actingAs($this->ana)
        ->post(route('planificaciones.store', $this->lucia), ['semana_inicio' => 8, 'num_semanas' => 6, 'sesiones_por_semana' => 2, 'huecos' => $huecos])
        ->assertSessionHasNoErrors();

    expect($this->lucia->planificaciones()->first()->huecos->first()->ejercicios->first()->ejercicio_id)->toBe($this->sentadilla->id);
});

test('no se abre el editor para un alumno archivado', function () {
    $this->lucia->update(['activo' => false]);

    $this->actingAs($this->ana)->get(route('planificaciones.create', $this->lucia))
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('error');
});

// --- Editar ---

test('el editor de la ultima planificacion carga sus huecos', function () {
    $planificacion = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 2]);
    $hueco = $planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 1, 'tipo' => 'ejercicios']);
    $hueco->ejercicios()->create(['orden' => 1, 'ejercicio_id' => $this->sentadilla->id, 'detalle' => '3x10', 'negrita' => true]);
    $planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 2, 'tipo' => 'blanco']);
    $planificacion->huecos()->create(['parte' => 'activacion', 'posicion' => 1, 'tipo' => 'texto', 'texto' => 'Circuito', 'negrita' => true]);

    $respuesta = $this->actingAs($this->zoe)->get(route('planificaciones.edit', $planificacion));

    $respuesta->assertOk()
        ->assertSee('Editar planificación')
        ->assertSee(route('planificaciones.update', $planificacion), false)
        ->assertSee('name="_method" value="PUT"', false);

    expect(datosDelEditor($respuesta)['huecos'])->toBe([
        'activacion' => [
            ['tipo' => 'texto', 'texto' => 'Circuito', 'negrita' => true, 'ejercicios' => []],
        ],
        'principal' => [
            ['tipo' => 'ejercicios', 'texto' => null, 'negrita' => false, 'ejercicios' => [['ejercicio_id' => $this->sentadilla->id, 'detalle' => '3x10', 'negrita' => true]]],
            ['tipo' => 'blanco', 'texto' => null, 'negrita' => false, 'ejercicios' => []],
        ],
    ]);
});

test('no se abre el editor de una planificacion que no es la ultima', function () {
    $antigua = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 2, 'sesiones_por_semana' => 2]);
    Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 2]);

    $this->actingAs($this->ana)->get(route('planificaciones.edit', $antigua))
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('error');
});

test('si el servidor rechaza los datos el editor conserva lo escrito', function () {
    $huecos = json_encode(['principal' => [['tipo' => 'texto', 'texto' => 'Mi circuito', 'negrita' => false, 'ejercicios' => []]]]);

    $respuesta = $this->actingAs($this->ana)
        ->from(route('planificaciones.create', $this->lucia))
        ->followingRedirects()
        ->post(route('planificaciones.store', $this->lucia), ['semana_inicio' => 8, 'num_semanas' => 6, 'sesiones_por_semana' => 9, 'huecos' => $huecos]);

    $respuesta->assertOk()->assertSee('No se ha podido guardar');
    expect(datosDelEditor($respuesta)['huecos']['principal'][0]['texto'])->toBe('Mi circuito');
});

// --- Usar como base ---

test('usar como base abre una planificacion nueva con las lineas copiadas', function () {
    // Base: una planificación antigua (no la última), con 3 sesiones por semana y 4 semanas
    $base = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 2, 'num_semanas' => 4, 'sesiones_por_semana' => 3]);
    $hueco = $base->huecos()->create(['parte' => 'principal', 'posicion' => 1, 'tipo' => 'ejercicios']);
    $hueco->ejercicios()->create(['orden' => 1, 'ejercicio_id' => $this->sentadilla->id, 'detalle' => '3x10 M 12kg', 'negrita' => true]);
    $base->huecos()->create(['parte' => 'activacion', 'posicion' => 1, 'tipo' => 'texto', 'texto' => 'Circuito', 'negrita' => false]);
    Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 2]);   // la última

    $respuesta = $this->actingAs($this->ana)->get(route('planificaciones.create', [$this->lucia, 'base' => $base->id]));

    $respuesta->assertOk()
        ->assertSee('Nueva planificación')
        ->assertSee('copiadas de la planificación de las', false)
        ->assertSee(route('planificaciones.store', $this->lucia), false);   // se guarda como NUEVA

    // Empieza tras la última (semana 14) y conserva la forma de la base
    expect($respuesta->viewData('planificacion')->only(['semana_inicio', 'num_semanas', 'sesiones_por_semana']))
        ->toBe(['semana_inicio' => 14, 'num_semanas' => 4, 'sesiones_por_semana' => 3])
        ->and(datosDelEditor($respuesta)['huecos'])->toBe([
            'activacion' => [['tipo' => 'texto', 'texto' => 'Circuito', 'negrita' => false, 'ejercicios' => []]],
            'principal' => [['tipo' => 'ejercicios', 'texto' => null, 'negrita' => false, 'ejercicios' => [['ejercicio_id' => $this->sentadilla->id, 'detalle' => '3x10 M 12kg', 'negrita' => true]]]],
        ]);
});

test('no se puede usar como base la planificacion de otro alumno', function () {
    $otro = Alumno::create(['nombre' => 'Otro alumno', 'kdrive_folder_id' => '200']);
    $ajena = Planificacion::create(['alumno_id' => $otro->id, 'semana_inicio' => 2, 'sesiones_por_semana' => 2]);

    $this->actingAs($this->ana)->get(route('planificaciones.create', [$this->lucia, 'base' => $ajena->id]))->assertNotFound();
});

test('la ficha ofrece usar como base cualquier planificacion', function () {
    $antigua = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 2, 'sesiones_por_semana' => 2]);
    $ultima = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 2]);

    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertSee(route('planificaciones.create', [$this->lucia, 'base' => $antigua->id]), false)
        ->assertSee(route('planificaciones.create', [$this->lucia, 'base' => $ultima->id]), false);

    $this->lucia->update(['activo' => false]);
    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))->assertDontSee('Usar como base');
});

// --- Ficha del alumno ---

test('la ficha ofrece crear una planificacion y editar solo la ultima', function () {
    $antigua = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 2, 'sesiones_por_semana' => 2]);
    $ultima = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 2]);

    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertSee(route('planificaciones.create', $this->lucia), false)
        ->assertSee(route('planificaciones.edit', $ultima), false)
        ->assertDontSee(route('planificaciones.edit', $antigua), false);
});

test('la ficha de un alumno archivado no ofrece crear ni editar', function () {
    $planificacion = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 2]);
    $this->lucia->update(['activo' => false]);

    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))
        ->assertDontSee(route('planificaciones.create', $this->lucia), false)
        ->assertDontSee(route('planificaciones.edit', $planificacion), false);
});
