<?php

use App\Models\Ejercicio;
use App\Models\Hueco;
use App\Models\HuecoEjercicio;
use App\Models\Planificacion;
use App\Services\RepartoPlanificacion;
use App\Support\LineaSesion;
use App\Support\SesionPlanificada;
use Illuminate\Database\Eloquent\Collection;

// Tests unitarios: los modelos se construyen en memoria (sin base de datos), porque el reparto es solo cálculo.

function planificacionEnMemoria(array $huecos, int $inicio = 8, int $semanas = 6, int $porSemana = 2): Planificacion
{
    $planificacion = new Planificacion(['semana_inicio' => $inicio, 'num_semanas' => $semanas, 'sesiones_por_semana' => $porSemana]);

    return $planificacion->setRelation('huecos', new Collection($huecos));
}

/** @param list<array{0: string, 1?: string|null, 2?: bool}> $lista [nombre, detalle, negrita] */
function huecoDeEjercicios(string $parte, int $posicion, array $lista): Hueco
{
    $items = [];
    foreach ($lista as $i => $item) {
        $hueco_ejercicio = new HuecoEjercicio(['orden' => $i + 1, 'detalle' => $item[1] ?? null, 'negrita' => $item[2] ?? false]);
        $items[] = $hueco_ejercicio->setRelation('ejercicio', new Ejercicio(['nombre' => $item[0]]));
    }

    return (new Hueco(['parte' => $parte, 'posicion' => $posicion, 'tipo' => 'ejercicios']))
        ->setRelation('ejercicios', new Collection($items));
}

function huecoDeTexto(string $parte, int $posicion, string $texto, bool $negrita = false): Hueco
{
    return (new Hueco(['parte' => $parte, 'posicion' => $posicion, 'tipo' => 'texto', 'texto' => $texto, 'negrita' => $negrita]))
        ->setRelation('ejercicios', new Collection);
}

function huecoEnBlanco(string $parte, int $posicion): Hueco
{
    return (new Hueco(['parte' => $parte, 'posicion' => $posicion, 'tipo' => 'blanco']))
        ->setRelation('ejercicios', new Collection);
}

/** Textos de una parte de cada sesión, para comparar de un vistazo. */
function textos(array $sesiones, string $parte): array
{
    return array_map(fn (SesionPlanificada $s) => array_values(array_map(fn (LineaSesion $l) => $l->texto, $s->{$parte})), $sesiones);
}

test('numera las sesiones por semana a partir de la semana de inicio', function () {
    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([], inicio: 8, semanas: 6, porSemana: 2));

    expect($sesiones)->toHaveCount(12)
        ->and(array_map(fn ($s) => [$s->semana, $s->sesion], $sesiones))->toBe([
            [8, 1], [8, 2], [9, 1], [9, 2], [10, 1], [10, 2], [11, 1], [11, 2], [12, 1], [12, 2], [13, 1], [13, 2],
        ]);
});

test('admite de 1 a 5 sesiones por semana', function (int $porSemana) {
    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([], inicio: 1, semanas: 2, porSemana: $porSemana));

    expect($sesiones)->toHaveCount(2 * $porSemana)
        ->and(end($sesiones)->semana)->toBe(2)
        ->and(end($sesiones)->sesion)->toBe($porSemana);
})->with([1, 2, 3, 4, 5]);

test('los ejercicios de un hueco rotan y al acabarse vuelven a empezar', function () {
    $hueco = huecoDeEjercicios('principal', 1, [['A'], ['B'], ['C'], ['D'], ['E']]);

    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([$hueco]));

    // 5 ejercicios en 12 sesiones (el caso de los "5 ejercicios de rodilla")
    expect(array_merge(...textos($sesiones, 'principal')))->toBe(['A', 'B', 'C', 'D', 'E', 'A', 'B', 'C', 'D', 'E', 'A', 'B']);
});

test('cada hueco rota a su ritmo segun su numero de ejercicios', function () {
    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([
        huecoDeEjercicios('principal', 1, [['A1'], ['A2']]),
        huecoDeEjercicios('principal', 2, [['B1'], ['B2'], ['B3']]),
        huecoDeEjercicios('principal', 3, [['C']]),          // un solo ejercicio: el mismo en todas
    ], semanas: 2, porSemana: 2));

    expect(textos($sesiones, 'principal'))->toBe([
        ['A1', 'B1', 'C'],
        ['A2', 'B2', 'C'],
        ['A1', 'B3', 'C'],
        ['A2', 'B1', 'C'],
    ]);
});

test('el texto fijo se repite en todas las sesiones con su negrita', function () {
    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([
        huecoDeTexto('activacion', 1, '  CIRCUITO: todos seguidos  ', negrita: true),
    ], semanas: 3, porSemana: 1));

    foreach ($sesiones as $sesion) {
        expect($sesion->activacion[1]->texto)->toBe('CIRCUITO: todos seguidos')
            ->and($sesion->activacion[1]->negrita)->toBeTrue();
    }
});

test('la linea en blanco y las posiciones sin hueco quedan vacias', function () {
    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([
        huecoDeEjercicios('principal', 1, [['A']]),
        huecoEnBlanco('principal', 2),
        huecoDeEjercicios('principal', 4, [['D']]),       // la posición 3 no tiene hueco
        huecoDeEjercicios('principal', 5, []),            // hueco de ejercicios sin ejercicios
    ], semanas: 1, porSemana: 1));

    $principal = $sesiones[0]->principal;
    expect(array_keys($principal))->toBe([1, 2, 3, 4, 5])
        ->and($principal[1]->texto)->toBe('A')
        ->and($principal[2]->esBlanca())->toBeTrue()
        ->and($principal[3]->esBlanca())->toBeTrue()
        ->and($principal[4]->texto)->toBe('D')
        ->and($principal[5]->esBlanca())->toBeTrue();
});

test('activacion y parte principal se reparten por separado', function () {
    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([
        huecoDeEjercicios('activacion', 1, [['Cat camel', '1x12']]),
        huecoDeEjercicios('principal', 1, [['Sentadilla goblet', '3x10'], ['Zancada inversa', '3x8', true]]),
    ], semanas: 1, porSemana: 2));

    expect(textos($sesiones, 'activacion'))->toBe([['Cat camel. 1x12'], ['Cat camel. 1x12']])
        ->and(textos($sesiones, 'principal'))->toBe([['Sentadilla goblet. 3x10'], ['Zancada inversa. 3x8']])
        ->and($sesiones[0]->principal[1]->negrita)->toBeFalse()
        ->and($sesiones[1]->principal[1]->negrita)->toBeTrue();
});

test('una parte sin huecos no tiene lineas', function () {
    $sesiones = (new RepartoPlanificacion)->sesiones(planificacionEnMemoria([huecoEnBlanco('principal', 1)], semanas: 1, porSemana: 1));

    expect($sesiones[0]->activacion)->toBe([]);
});

test('el texto de la celda es "Nombre. detalle"', function (string $nombre, ?string $detalle, string $esperado) {
    expect(RepartoPlanificacion::textoCelda($nombre, $detalle))->toBe($esperado);
})->with([
    'con detalle' => ['Jalón al pecho', '3x 8-10 x 35kg (que vaya "fácil")', 'Jalón al pecho. 3x 8-10 x 35kg (que vaya "fácil")'],
    'sin detalle' => ['Clam inverso', null, 'Clam inverso'],
    'detalle vacío' => ['Clam inverso', '   ', 'Clam inverso'],
    'nombre acabado en punto' => ['Remo TRX W.', '3x15', 'Remo TRX W. 3x15'],
    'espacios de más' => ['  Remo TRX  ', '  3x15  ', 'Remo TRX. 3x15'],
]);
