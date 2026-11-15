<?php

use App\Models\Alumno;
use App\Models\Ejercicio;
use App\Models\Hueco;
use App\Models\HuecoEjercicio;
use App\Models\Planificacion;
use App\Models\User;

beforeEach(function () {
    $this->ana = User::factory()->create(['name' => 'Ana', 'rol' => 'entrenador']);
    $this->zoe = User::factory()->create(['name' => 'Zoe', 'rol' => 'entrenador']);
    $this->lucia = Alumno::create(['nombre' => 'Lucía Martín', 'entrenador_id' => $this->ana->id, 'kdrive_folder_id' => '100']);

    $this->sentadilla = Ejercicio::create(['nombre' => 'Sentadilla goblet']);
    $this->zancada = Ejercicio::create(['nombre' => 'Zancada inversa']);
    $this->clam = Ejercicio::create(['nombre' => 'Clam']);
});

/** Datos tal como los envía el editor: los huecos van en un campo JSON. */
function datosPlanificacion(array $huecos, array $cambios = []): array
{
    return ['semana_inicio' => 8, 'num_semanas' => 6, 'sesiones_por_semana' => 2, 'huecos' => json_encode($huecos), ...$cambios];
}

function huecosDeEjemplo(): array
{
    $t = test();

    return [
        'activacion' => [
            ['tipo' => 'ejercicios', 'ejercicios' => [['ejercicio_id' => $t->clam->id, 'detalle' => '1x12', 'negrita' => false]]],
        ],
        'principal' => [
            ['tipo' => 'texto', 'texto' => '  CIRCUITO: todos seguidos  ', 'negrita' => true],
            ['tipo' => 'ejercicios', 'ejercicios' => [
                ['ejercicio_id' => $t->sentadilla->id, 'detalle' => ' 3x10 x KB 12kg ', 'negrita' => false],
                ['ejercicio_id' => $t->zancada->id, 'detalle' => '', 'negrita' => true],
            ]],
            ['tipo' => 'blanco'],
        ],
    ];
}

function rutaGuardar(): string
{
    return route('planificaciones.store', test()->lucia);
}

// --- Crear ---

test('los invitados no pueden guardar planificaciones', function () {
    $this->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo()))->assertRedirect('/login');
    expect(Planificacion::count())->toBe(0);
});

test('se guarda la planificacion como borrador con sus huecos en orden', function () {
    $this->actingAs($this->ana)
        ->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo()))
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('success');

    $planificacion = $this->lucia->planificaciones()->first();
    expect($planificacion->entrenador_id)->toBe($this->ana->id)
        ->and($planificacion->semana_inicio)->toBe(8)
        ->and($planificacion->num_semanas)->toBe(6)
        ->and($planificacion->sesiones_por_semana)->toBe(2)
        ->and($planificacion->esBorrador())->toBeTrue();

    expect($planificacion->huecos->map(fn (Hueco $h) => [$h->parte->value, $h->posicion, $h->tipo->value, $h->texto, $h->negrita])->all())->toBe([
        ['activacion', 1, 'ejercicios', null, false],
        ['principal', 1, 'texto', 'CIRCUITO: todos seguidos', true],   // sin los espacios de alrededor
        ['principal', 2, 'ejercicios', null, false],
        ['principal', 3, 'blanco', null, false],
    ]);

    $lista = $planificacion->huecos[2]->ejercicios;
    expect($lista->map(fn (HuecoEjercicio $i) => [$i->orden, $i->ejercicio_id, $i->detalle, $i->negrita])->all())->toBe([
        [1, $this->sentadilla->id, '3x10 x KB 12kg', false],
        [2, $this->zancada->id, null, true],                           // detalle vacío → null
    ]);
});

test('cualquier entrenador puede planificar a un alumno de otro', function () {
    $this->actingAs($this->zoe)->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo()))->assertSessionHas('success');

    expect($this->lucia->planificaciones()->first()->entrenador_id)->toBe($this->zoe->id);
});

test('no se puede planificar a un alumno archivado', function () {
    $this->lucia->update(['activo' => false]);

    $this->actingAs($this->ana)->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo()))
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('error');

    expect(Planificacion::count())->toBe(0);
});

// --- Validación ---

test('rechaza datos generales fuera de los limites del excel', function (array $cambios, string $campo) {
    $this->actingAs($this->ana)->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo(), $cambios))
        ->assertSessionHasErrors($campo);

    expect(Planificacion::count())->toBe(0);
})->with([
    '6 sesiones por semana' => [['sesiones_por_semana' => 6], 'sesiones_por_semana'],
    '0 sesiones por semana' => [['sesiones_por_semana' => 0], 'sesiones_por_semana'],
    'semana de inicio 0' => [['semana_inicio' => 0], 'semana_inicio'],
    'sin semanas' => [['num_semanas' => 0], 'num_semanas'],
    'se pasa de la semana 58' => [['semana_inicio' => 55, 'num_semanas' => 6], 'num_semanas'],
]);

test('acepta una planificacion que acaba justo en la ultima semana', function () {
    $this->actingAs($this->ana)->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo(), ['semana_inicio' => 53, 'num_semanas' => 6]))
        ->assertSessionHasNoErrors();

    expect(Planificacion::first()->semanaFin())->toBe(58);
});

test('rechaza huecos no validos', function (Closure $huecos, string $campo) {
    $this->actingAs($this->ana)->post(rutaGuardar(), ['semana_inicio' => 8, 'num_semanas' => 6, 'sesiones_por_semana' => 2, 'huecos' => $huecos()])
        ->assertSessionHasErrors($campo);

    expect(Planificacion::count())->toBe(0)->and(Hueco::count())->toBe(0);
})->with([
    'json mal formado' => [fn () => '{esto no es json', 'huecos'],
    'sin huecos' => [fn () => json_encode(['activacion' => [], 'principal' => []]), 'huecos'],
    'parte desconocida' => [fn () => json_encode(['calentamiento' => [['tipo' => 'blanco']]]), 'huecos'],
    'tipo desconocido' => [fn () => json_encode(['principal' => [['tipo' => 'inventado']]]), 'huecos.principal.0.tipo'],
    'texto fijo vacio' => [fn () => json_encode(['principal' => [['tipo' => 'texto', 'texto' => '   ']]]), 'huecos.principal.0.texto'],
    'linea de ejercicios vacia' => [fn () => json_encode(['principal' => [['tipo' => 'ejercicios', 'ejercicios' => []]]]), 'huecos.principal.0.ejercicios'],
    'ejercicio fuera del catalogo' => [fn () => json_encode(['principal' => [['tipo' => 'ejercicios', 'ejercicios' => [['ejercicio_id' => 999999]]]]]), 'huecos.principal.0.ejercicios.0.ejercicio_id'],
    'detalle demasiado largo' => [fn () => json_encode(['principal' => [['tipo' => 'ejercicios', 'ejercicios' => [['ejercicio_id' => test()->clam->id, 'detalle' => str_repeat('a', 501)]]]]]), 'huecos.principal.0.ejercicios.0.detalle'],
    'mas de 21 lineas' => [fn () => json_encode(['principal' => array_fill(0, 22, ['tipo' => 'blanco'])]), 'huecos.principal'],
]);

test('acepta 21 lineas en una parte', function () {
    $this->actingAs($this->ana)->post(rutaGuardar(), datosPlanificacion(['principal' => array_fill(0, 21, ['tipo' => 'blanco'])]))
        ->assertSessionHasNoErrors();

    expect(Hueco::count())->toBe(21);
});

// --- Editar ---

test('editar rehace los huecos y la planificacion vuelve a ser borrador', function () {
    $this->actingAs($this->ana)->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo()));
    $planificacion = Planificacion::first();
    $planificacion->update(['escrita_at' => now()]);

    $this->actingAs($this->zoe)
        ->put(route('planificaciones.update', $planificacion), datosPlanificacion(
            ['principal' => [['tipo' => 'ejercicios', 'ejercicios' => [['ejercicio_id' => $this->clam->id, 'detalle' => '2x15']]]]],
            ['sesiones_por_semana' => 3],
        ))
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('success');

    $planificacion->refresh();
    expect(Planificacion::count())->toBe(1)
        ->and($planificacion->sesiones_por_semana)->toBe(3)
        ->and($planificacion->esBorrador())->toBeTrue()
        ->and($planificacion->entrenador_id)->toBe($this->ana->id)      // el autor no cambia
        ->and(Hueco::count())->toBe(1)
        ->and(HuecoEjercicio::count())->toBe(1)
        ->and(HuecoEjercicio::first()->detalle)->toBe('2x15');
});

test('si la edicion no es valida no se pierde lo que habia', function () {
    $this->actingAs($this->ana)->post(rutaGuardar(), datosPlanificacion(huecosDeEjemplo()));

    $this->put(route('planificaciones.update', Planificacion::first()), datosPlanificacion(['principal' => [['tipo' => 'inventado']]]))
        ->assertSessionHasErrors();

    expect(Hueco::count())->toBe(4)->and(HuecoEjercicio::count())->toBe(3);
});

test('solo se puede editar la ultima planificacion del alumno', function () {
    $antigua = Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 2, 'sesiones_por_semana' => 2]);
    Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 8, 'sesiones_por_semana' => 2]);

    $this->actingAs($this->ana)
        ->put(route('planificaciones.update', $antigua), datosPlanificacion(huecosDeEjemplo()))
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('error');

    expect($antigua->huecos()->count())->toBe(0);
});
