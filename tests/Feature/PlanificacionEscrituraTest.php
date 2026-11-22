<?php

use App\Models\Alumno;
use App\Models\Ejercicio;
use App\Models\Planificacion;
use App\Models\User;
use App\Services\ExcelPlanificacion;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/*
 * kDrive simulado (Http::fake): nunca se llama a la API real.
 *
 *   Carpeta del alumno = 100 → un único Excel (id 601, modificado en el instante 1000) con las hojas Semana 1, 2 y 3.
 *
 * Planificación de Lucía: semanas 1 y 2, 2 sesiones por semana (4 sesiones).
 *   Activación, línea 1: rotan "Cat camel. 1x12" y "Clam".
 *   Principal, línea 1: texto fijo "CIRCUITO" en negrita; línea 2: "Sentadilla goblet. 3x10".
 */
const MODIFICADO = 1000;

/**
 * Contenido de un Excel de alumno. $celdas: ['Semana 1' => ['A6' => 'texto', ...]]; $marcadas: hojas con la pestaña coloreada.
 *
 * @param  list<string>  $hojas
 */
function excelDelAlumnoDePrueba(array $celdas = [], array $marcadas = [], array $hojas = ['Semana 1', 'Semana 2', 'Semana 3']): string
{
    $libro = new Spreadsheet;
    $libro->getActiveSheet()->setTitle('Datos');

    foreach ($hojas as $nombre) {
        $hoja = $libro->createSheet()->setTitle($nombre);
        $hoja->setCellValue('A5', 'FECHA');
        if (in_array($nombre, $marcadas, true)) {
            $hoja->getTabColor()->setRGB('FFC000');
        }
        foreach ($celdas[$nombre] ?? [] as $celda => $texto) {
            $hoja->setCellValue($celda, $texto);
        }
    }

    $ruta = tempnam(sys_get_temp_dir(), 'pft');
    IOFactory::createWriter($libro, 'Xlsx')->save($ruta);
    $contenido = file_get_contents($ruta);
    unlink($ruta);

    return $contenido;
}

/**
 * kDrive con el Excel dado. $modificadoAlSubir permite simular que alguien lo guarda durante la escritura,
 * y $bloqueo, que alguien lo tiene abierto (formato de kDrive: locked_at / unlocked_at).
 */
function simularKdriveConExcel(string $excel, int $modificadoAlSubir = MODIFICADO, ?array $bloqueo = null): void
{
    $archivo = fn (int $modificado) => ['id' => 601, 'name' => 'Planificación Lucía.xlsx', 'type' => 'file', 'last_modified_at' => $modificado, 'parent_id' => 100];
    $sinBloqueo = ['locked_at' => null, 'unlocked_at' => null, 'description' => null, 'token' => null];

    Http::fake([
        'kdrive.test/3/drive/1/files/100/files*' => Http::response(['data' => [$archivo(MODIFICADO)], 'has_more' => false]),
        'kdrive.test/2/drive/1/files/601/download' => Http::response($excel),
        'kdrive.test/3/drive/1/files/601?with=lock' => Http::response(['data' => $archivo(MODIFICADO) + ['lock' => $bloqueo ?? $sinBloqueo]]),
        'kdrive.test/3/drive/1/files/601' => Http::response(['data' => $archivo($modificadoAlSubir)]),
        'kdrive.test/3/drive/1/upload*' => Http::response(['data' => $archivo(MODIFICADO + 50)]),
    ]);
}

/** Abre el Excel que PlaniFix ha subido a kDrive (el cuerpo de la petición de subida). */
function excelSubido(): ExcelPlanificacion
{
    $subida = Http::recorded(fn (Request $peticion) => $peticion->method() === 'POST')->first();
    expect($subida)->not->toBeNull('No se ha subido ningún archivo a kDrive');

    test()->subido = tempnam(sys_get_temp_dir(), 'pfs');
    file_put_contents(test()->subido, $subida[0]->body());

    return new ExcelPlanificacion(test()->subido);
}

function nadaSubido(): void
{
    Http::assertNotSent(fn (Request $peticion) => $peticion->method() === 'POST');
}

beforeEach(function () {
    config([
        'services.kdrive.base_url' => 'https://kdrive.test/3/drive',
        'services.kdrive.token' => 'token-de-prueba',
        'services.kdrive.drive_id' => '1',
        'services.kdrive.root_folder_id' => 'raiz',
        'services.kdrive.carpeta_pruebas' => null,
    ]);
    Http::preventStrayRequests();

    $this->ana = User::factory()->create(['name' => 'Ana', 'rol' => 'entrenador']);
    $this->lucia = Alumno::create(['nombre' => 'Lucía Martín', 'entrenador_id' => $this->ana->id, 'kdrive_folder_id' => '100']);

    $this->planificacion = Planificacion::create(['alumno_id' => $this->lucia->id, 'entrenador_id' => $this->ana->id, 'semana_inicio' => 1, 'num_semanas' => 2, 'sesiones_por_semana' => 2]);

    $activacion = $this->planificacion->huecos()->create(['parte' => 'activacion', 'posicion' => 1, 'tipo' => 'ejercicios']);
    $activacion->ejercicios()->createMany([
        ['orden' => 1, 'ejercicio_id' => Ejercicio::create(['nombre' => 'Cat camel'])->id, 'detalle' => '1x12'],
        ['orden' => 2, 'ejercicio_id' => Ejercicio::create(['nombre' => 'Clam'])->id],
    ]);
    $this->planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 1, 'tipo' => 'texto', 'texto' => 'CIRCUITO', 'negrita' => true]);
    $principal = $this->planificacion->huecos()->create(['parte' => 'principal', 'posicion' => 2, 'tipo' => 'ejercicios']);
    $principal->ejercicios()->create(['orden' => 1, 'ejercicio_id' => Ejercicio::create(['nombre' => 'Sentadilla goblet'])->id, 'detalle' => '3x10']);

    $this->vistaPrevia = route('planificaciones.vista-previa', $this->planificacion);
    $this->escribir = route('planificaciones.escribir', $this->planificacion);
});

afterEach(function () {
    if (isset($this->subido)) {
        @unlink($this->subido);
    }
});

// --- Vista previa ---

test('los invitados no pueden ver la vista previa ni escribir', function () {
    $this->get($this->vistaPrevia)->assertRedirect('/login');
    $this->post($this->escribir, ['modificado' => MODIFICADO])->assertRedirect('/login');
});

test('la vista previa muestra las sesiones repartidas y no escribe nada', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba());

    $this->actingAs($this->ana)->get($this->vistaPrevia)
        ->assertOk()
        ->assertSee('Vista previa: semanas 1 a 2')
        ->assertSee('Planificación Lucía.xlsx')
        ->assertSeeInOrder(['Semana 1 · Sesión 1', 'Cat camel. 1x12', 'CIRCUITO', 'Sentadilla goblet. 3x10', 'Semana 1 · Sesión 2', 'Clam', 'Semana 2 · Sesión 1', 'Cat camel. 1x12'])
        ->assertDontSee('otro contenido')
        ->assertDontSee('está abierto en kDrive')
        ->assertDontSee('name="sustituir"', false)
        ->assertSee('name="modificado" value="1000"', false);

    nadaSubido();
    expect($this->planificacion->fresh()->esBorrador())->toBeTrue();
});

test('la vista previa resalta las celdas que ya tienen otro contenido', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba(['Semana 1' => [
        'A6' => 'Cat camel. 1x12',          // igual que lo que se va a escribir: no es un conflicto
        'A7' => 'Resto de otra planificación',   // se vaciará
        'E7' => 'Peso muerto. 3x8',         // se sustituirá
        'H6' => 'Anotación del entrenador', // otra columna: no cuenta
        'A52' => 'Sesión 3 que no se planifica',
    ]]));

    $this->actingAs($this->ana)->get($this->vistaPrevia)
        ->assertOk()
        ->assertSee('Hay 2 celdas que ya tienen')
        ->assertSee('Ahora: «Resto de otra planificación»')
        ->assertSee('Ahora: «Peso muerto. 3x8»')
        ->assertDontSee('Anotación del entrenador')
        ->assertDontSee('Sesión 3 que no se planifica')
        ->assertSee('name="sustituir"', false);
});

test('la vista previa avisa si el excel esta abierto en kdrive', function () {
    $this->travelTo(now()->setTime(23, 0));
    simularKdriveConExcel(excelDelAlumnoDePrueba(), bloqueo: ['locked_at' => now()->setTime(20, 0)->getTimestamp(), 'unlocked_at' => now()->setTime(22, 0)->getTimestamp(), 'description' => 'onlyoffice']);
    $this->actingAs($this->ana)->get($this->vistaPrevia)->assertDontSee('está abierto en kDrive');   // a las 23:00 ya caducó

    $this->travelTo(now()->setTime(20, 30));   // a las 20:30, el bloqueo de 20:00 a 22:00 está vigente
    simularKdriveConExcel(excelDelAlumnoDePrueba(), bloqueo: ['locked_at' => now()->setTime(20, 0)->getTimestamp(), 'unlocked_at' => now()->setTime(22, 0)->getTimestamp(), 'description' => 'onlyoffice']);

    $this->actingAs($this->ana)->get($this->vistaPrevia)
        ->assertOk()
        ->assertSee('El Excel está abierto en kDrive desde las 20:00')
        ->assertSee('kDrive lo libera solo a las 22:00')
        ->assertSee('Escribir en el Excel');   // el botón sigue: el bloqueo puede soltarse en un momento
});

test('un bloqueo ya caducado no se avisa', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba(), bloqueo: ['locked_at' => time() - 7200, 'unlocked_at' => time() - 60, 'description' => 'onlyoffice']);

    $this->actingAs($this->ana)->get($this->vistaPrevia)
        ->assertOk()
        ->assertDontSee('está abierto en kDrive');
});

test('si kdrive falla la vista previa vuelve a la ficha con el error', function () {
    Http::fake(['*' => Http::response(['result' => 'error'], 401)]);

    $this->actingAs($this->ana)->get($this->vistaPrevia)
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'token'));
});

test('si en la carpeta no hay un unico excel no se sigue', function () {
    Http::fake(['kdrive.test/3/drive/1/files/100/files*' => Http::response(['data' => [], 'has_more' => false])]);

    $this->actingAs($this->ana)->get($this->vistaPrevia)
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'No hay ningún Excel'));
});

test('si al excel le falta una semana se avisa', function () {
    $this->planificacion->update(['num_semanas' => 6]);   // semanas 1 a 6, y el Excel solo tiene hasta la 3
    simularKdriveConExcel(excelDelAlumnoDePrueba());

    $this->actingAs($this->ana)->get($this->vistaPrevia)
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'Semana 4'));
});

// --- Semana de inicio de la primera planificación (se lee el Excel) ---

/** Editor de una planificación nueva de Lucía, sin planificaciones en PlaniFix, con este Excel. */
function primeraPlanificacionCon(string $excel)
{
    test()->planificacion->delete();
    simularKdriveConExcel($excel);

    return test()->actingAs(test()->ana)->get(route('planificaciones.create', test()->lucia))->assertOk();
}

$semanas = array_map(fn ($n) => "Semana {$n}", range(0, 20));

test('la primera planificacion empieza tras la pestaña marcada', function () use ($semanas) {
    // Marcadas la 7 y la 13 (como hacía la macro); con ejercicios de la 1 a la 13 y un resto suelto en la 18
    $celdas = [];
    foreach ([...range(1, 13), 18] as $n) {
        $celdas["Semana {$n}"] = ['E6' => 'Sentadilla goblet. 3x10'];
    }

    $respuesta = primeraPlanificacionCon(excelDelAlumnoDePrueba($celdas, marcadas: ['Semana 7', 'Semana 13'], hojas: $semanas));

    $respuesta->assertSee('Según su Excel: pestaña marcada en la semana 13 · semanas con ejercicios: 1-13, 18.');
    expect($respuesta->viewData('planificacion')->semana_inicio)->toBe(14);
});

test('si hay ejercicios seguidos despues de la pestaña marcada la marca esta desfasada', function () use ($semanas) {
    // Caso real: marcada la 10, pero con ejercicios de la 0 a la 12 (y un resto suelto en la 18, que no cuenta)
    $celdas = [];
    foreach ([...range(0, 12), 18] as $n) {
        $celdas["Semana {$n}"] = ['A6' => 'Cat camel'];
    }

    $respuesta = primeraPlanificacionCon(excelDelAlumnoDePrueba($celdas, marcadas: ['Semana 10'], hojas: $semanas));

    $respuesta->assertSee('Según su Excel: pestaña marcada en la semana 10, pero hay ejercicios seguidos hasta la 12 · semanas con ejercicios: 0-12, 18.');
    expect($respuesta->viewData('planificacion')->semana_inicio)->toBe(13);
});

test('sin pestaña marcada la primera planificacion empieza tras la ultima semana con ejercicios', function () use ($semanas) {
    $respuesta = primeraPlanificacionCon(excelDelAlumnoDePrueba([
        'Semana 3' => ['A6' => 'Cat camel'],
        'Semana 4' => ['A52' => 'Clam'],   // en la sesión 3 también cuenta
        'Semana 5' => ['H6' => 'Anotación'],   // otra columna: no cuenta
    ], hojas: $semanas));

    $respuesta->assertSee('Según su Excel: sin pestaña marcada · semanas con ejercicios: 3-4.');
    expect($respuesta->viewData('planificacion')->semana_inicio)->toBe(5);
});

test('con el excel vacio la primera planificacion empieza en la semana 1', function () use ($semanas) {
    $respuesta = primeraPlanificacionCon(excelDelAlumnoDePrueba(hojas: $semanas));

    $respuesta->assertSee('todavía no tiene ninguna semana planificada');
    expect($respuesta->viewData('planificacion')->semana_inicio)->toBe(1);
});

test('si el alumno ya tiene planificaciones no se lee el excel', function () {
    $this->actingAs($this->ana)->get(route('planificaciones.create', $this->lucia))
        ->assertOk()
        ->assertDontSee('Según su Excel');

    Http::assertNothingSent();
});

// --- Escribir ---

test('escribe la planificacion en el excel y lo sube como nueva version', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba(['Semana 1' => ['H6' => 'Anotación del entrenador']]));

    $this->actingAs($this->ana)->post($this->escribir, ['modificado' => MODIFICADO])
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('success', fn ($mensaje) => str_contains($mensaje, 'Lucía Martín'));

    Http::assertSent(function (Request $peticion) {
        parse_str((string) parse_url($peticion->url(), PHP_URL_QUERY), $parametros);

        return $peticion->method() === 'POST'
            && $parametros['directory_id'] === '100'
            && $parametros['file_name'] === 'Planificación Lucía.xlsx'
            && $parametros['conflict'] === 'version';
    });

    $excel = excelSubido();
    expect($excel->contenido(1, 1))->toBe(['activacion' => [1 => 'Cat camel. 1x12'], 'principal' => [1 => 'CIRCUITO', 2 => 'Sentadilla goblet. 3x10']])
        ->and($excel->contenido(1, 2)['activacion'])->toBe([1 => 'Clam'])
        ->and($excel->contenido(2, 1)['activacion'])->toBe([1 => 'Cat camel. 1x12'])
        ->and($excel->contenido(2, 2)['activacion'])->toBe([1 => 'Clam'])
        ->and($excel->contenido(3, 1))->toBe(['activacion' => [], 'principal' => []]);   // la semana 3 no se planifica
    $excel->cerrar();

    $hoja = IOFactory::load($this->subido);
    expect($hoja->getSheetByName('Semana 1')->getCell('H6')->getValue())->toBe('Anotación del entrenador')
        ->and($hoja->getSheetByName('Semana 1')->getStyle('E6')->getFont()->getBold())->toBeTrue()
        // La pestaña de la última semana planificada queda marcada para la siguiente planificación
        ->and($hoja->getSheetByName('Semana 2')->getTabColor()->getARGB())->toBe(ExcelPlanificacion::COLOR_MARCA);

    expect($this->planificacion->fresh()->esBorrador())->toBeFalse();
});

test('con celdas ocupadas no escribe si no se confirma', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba(['Semana 1' => ['E7' => 'Peso muerto. 3x8']]));

    $this->actingAs($this->ana)->post($this->escribir, ['modificado' => MODIFICADO])
        ->assertRedirect($this->vistaPrevia)
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'casilla de confirmación'));

    nadaSubido();
    expect($this->planificacion->fresh()->esBorrador())->toBeTrue();
});

test('con celdas ocupadas y la confirmacion marcada las sustituye', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba(['Semana 1' => ['E7' => 'Peso muerto. 3x8', 'A9' => 'Resto antiguo']]));

    $this->actingAs($this->ana)->post($this->escribir, ['modificado' => MODIFICADO, 'sustituir' => '1'])
        ->assertRedirect(route('alumnos.show', $this->lucia))
        ->assertSessionHas('success');

    $excel = excelSubido();
    expect($excel->contenido(1, 1))->toBe(['activacion' => [1 => 'Cat camel. 1x12'], 'principal' => [1 => 'CIRCUITO', 2 => 'Sentadilla goblet. 3x10']]);
    $excel->cerrar();
});

test('si el excel ha cambiado desde la vista previa no escribe', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba());

    // El entrenador vio una versión anterior del Excel (modificada en el instante 900)
    $this->actingAs($this->ana)->post($this->escribir, ['modificado' => 900])
        ->assertRedirect($this->vistaPrevia)
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'ha cambiado'));

    nadaSubido();
    expect($this->planificacion->fresh()->esBorrador())->toBeTrue();
});

test('si alguien guarda el excel durante la escritura no se sube', function () {
    simularKdriveConExcel(excelDelAlumnoDePrueba(), modificadoAlSubir: MODIFICADO + 5);

    $this->actingAs($this->ana)->post($this->escribir, ['modificado' => MODIFICADO])
        ->assertRedirect($this->vistaPrevia)
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'ha cambiado'));

    nadaSubido();
    expect($this->planificacion->fresh()->esBorrador())->toBeTrue();
});

test('si la subida falla la planificacion sigue siendo un borrador', function () {
    $archivo = ['id' => 601, 'name' => 'Planificación Lucía.xlsx', 'type' => 'file', 'last_modified_at' => MODIFICADO];
    Http::fake([
        'kdrive.test/3/drive/1/files/100/files*' => Http::response(['data' => [$archivo], 'has_more' => false]),
        'kdrive.test/2/drive/1/files/601/download' => Http::response(excelDelAlumnoDePrueba()),
        'kdrive.test/3/drive/1/files/601' => Http::response(['data' => $archivo]),
        'kdrive.test/3/drive/1/upload*' => Http::response(['result' => 'error'], 500),
    ]);

    $this->actingAs($this->ana)->post($this->escribir, ['modificado' => MODIFICADO])
        ->assertRedirect($this->vistaPrevia)
        ->assertSessionHas('error');

    expect($this->planificacion->fresh()->esBorrador())->toBeTrue();
});

test('si el excel esta abierto en kdrive se explica en vez de hablar de permisos', function () {
    // Respuesta real de kDrive cuando OnlyOffice tiene el archivo abierto: 403, como la de falta de permiso
    $archivo = ['id' => 601, 'name' => 'Planificación Lucía.xlsx', 'type' => 'file', 'last_modified_at' => MODIFICADO];
    Http::fake([
        'kdrive.test/3/drive/1/files/100/files*' => Http::response(['data' => [$archivo], 'has_more' => false]),
        'kdrive.test/2/drive/1/files/601/download' => Http::response(excelDelAlumnoDePrueba()),
        'kdrive.test/3/drive/1/files/601' => Http::response(['data' => $archivo]),
        'kdrive.test/3/drive/1/upload*' => Http::response(['result' => 'error', 'error' => [
            'code' => 'lock_error', 'description' => 'There is a lock on this file, locked by onlyoffice',
        ]], 403),
    ]);

    $this->actingAs($this->ana)->post($this->escribir, ['modificado' => MODIFICADO])
        ->assertRedirect($this->vistaPrevia)
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'El Excel está abierto en kDrive') && ! str_contains($mensaje, 'token'));

    expect($this->planificacion->fresh()->esBorrador())->toBeTrue();
});

test('no se escribe una planificacion que no es la ultima ni la de un alumno archivado', function () {
    Http::fake();
    Planificacion::create(['alumno_id' => $this->lucia->id, 'semana_inicio' => 3, 'sesiones_por_semana' => 2]);   // más reciente

    $this->actingAs($this->ana)->get($this->vistaPrevia)->assertRedirect(route('alumnos.show', $this->lucia))->assertSessionHas('error');
    $this->post($this->escribir, ['modificado' => MODIFICADO])->assertRedirect(route('alumnos.show', $this->lucia))->assertSessionHas('error');

    Planificacion::where('semana_inicio', 3)->delete();
    $this->lucia->update(['activo' => false]);

    $this->get($this->vistaPrevia)->assertRedirect(route('alumnos.show', $this->lucia))->assertSessionHas('error');
    $this->post($this->escribir, ['modificado' => MODIFICADO])->assertRedirect(route('alumnos.show', $this->lucia))->assertSessionHas('error');

    Http::assertNothingSent();
});

// --- Enlaces ---

test('la ficha enlaza a la vista previa de la ultima planificacion', function () {
    $this->actingAs($this->ana)->get(route('alumnos.show', $this->lucia))->assertSee($this->vistaPrevia, false);
});

test('desde el editor se puede guardar y pasar a la vista previa', function () {
    $datos = [
        'semana_inicio' => 1, 'num_semanas' => 2, 'sesiones_por_semana' => 2,
        'huecos' => json_encode(['principal' => [['tipo' => 'texto', 'texto' => 'Circuito']]]),
    ];

    $this->actingAs($this->ana)->put(route('planificaciones.update', $this->planificacion), [...$datos, 'despues' => 'vista-previa'])
        ->assertRedirect($this->vistaPrevia)
        ->assertSessionHas('success');

    $this->put(route('planificaciones.update', $this->planificacion), $datos)
        ->assertRedirect(route('alumnos.show', $this->lucia));
});
