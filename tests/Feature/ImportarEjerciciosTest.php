<?php

use App\Models\Categoria;
use App\Models\Ejercicio;
use Database\Seeders\CategoriaSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Crea un Excel con el mismo formato que el de revisión.
 *
 * @param  list<array{0: int, 1: string, 2: string, 3: string}>  $ejercicios  [Nº, nombre original, nombre final, ¿Incluir?]
 * @param  list<array{0: int, 1: string, 2: string}>  $clasificacion  [Nº, categoría, tipo]
 */
function excelDeEjercicios(array $ejercicios, array $clasificacion): string
{
    $libro = new Spreadsheet;
    $hoja = $libro->getActiveSheet()->setTitle('Ejercicios');
    $hoja->fromArray([['Nº', 'Nombre en el Excel original', 'Nombre final', '¿Incluir?'], ...$ejercicios]);

    $hoja = $libro->createSheet()->setTitle('Clasificación');
    $hoja->fromArray(['Nº', 'Ejercicio', 'Categoría', 'Tipo de trabajo']);
    foreach ($clasificacion as $i => [$n, $categoria, $tipo]) {
        $hoja->fromArray([$n, '', $categoria, $tipo], null, 'A'.($i + 2));
    }

    $ruta = test()->carpetaTemporal.DIRECTORY_SEPARATOR.uniqid('ejercicios_').'.xlsx';
    (new Xlsx($libro))->save($ruta);

    return $ruta;
}

beforeEach(function () {
    $this->seed(CategoriaSeeder::class);

    // Carpeta propia de cada test para sus Excel; se borra entera al terminar.
    $this->carpetaTemporal = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('planifix_test_');
    File::ensureDirectoryExists($this->carpetaTemporal);

    $this->excelCorrecto = fn () => excelDeEjercicios([
        [1, 'Bird-dog', 'Bird-dog', 'Sí'],
        [2, 'Globet squat', 'Goblet squat', 'Sí'],       // corrección de errata: se usa el nombre final
        [3, 'Squat con cinturon ruso', 'Squat con cinturón ruso', 'No'],
        [4, 'Pallof press', 'Pallof press', 'Sí'],
    ], [
        [1, 'Lumbopélvica', 'Estabilidad'],
        [1, 'CORE', 'Estabilidad'],
        [2, 'Rodilla', 'Fuerza'],
        [2, 'Dominantes rodilla', 'Fuerza'],
        [3, 'Rodilla', 'Fuerza'],                       // del descartado: se ignora
        [4, 'CORE', 'Fuerza'],                          // sin región: solo aviso
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->carpetaTemporal);
});

test('importa los ejercicios con su clasificacion y descarta los marcados como No', function () {
    $this->artisan('ejercicios:importar', ['archivo' => ($this->excelCorrecto)()])
        ->expectsOutputToContain('Importación completada')
        ->assertSuccessful();

    expect(Ejercicio::orderBy('nombre')->pluck('nombre')->all())->toBe(['Bird-dog', 'Goblet squat', 'Pallof press'])
        ->and(Ejercicio::firstWhere('nombre', 'Bird-dog')->categorias->pluck('pivot.tipo', 'nombre')->all())
        ->toEqualCanonicalizing(['Lumbopélvica' => 'estabilidad', 'CORE' => 'estabilidad'])
        ->and(DB::table('categoria_ejercicio')->count())->toBe(5);
});

test('avisa de los ejercicios sin region anatomica pero los importa', function () {
    $this->artisan('ejercicios:importar', ['archivo' => ($this->excelCorrecto)()])
        ->expectsOutputToContain('1 ejercicio(s) sin región anatómica')
        ->expectsOutputToContain('Pallof press')
        ->assertSuccessful();

    expect(Ejercicio::where('nombre', 'Pallof press')->exists())->toBeTrue();
});

test('con --simular muestra el resultado pero no guarda nada', function () {
    $this->artisan('ejercicios:importar', ['archivo' => ($this->excelCorrecto)(), '--simular' => true])
        ->expectsOutputToContain('Simulación: no se ha guardado nada')
        ->assertSuccessful();

    expect(Ejercicio::count())->toBe(0);
});

test('si se ejecuta otra vez no duplica ni modifica lo que se cambio en la aplicacion', function () {
    $excel = ($this->excelCorrecto)();
    $this->artisan('ejercicios:importar', ['archivo' => $excel])->assertSuccessful();

    // El admin corrige la clasificación desde la app...
    $bird = Ejercicio::firstWhere('nombre', 'Bird-dog');
    $bird->categorias()->sync([Categoria::firstWhere('nombre', 'Cadera')->id => ['tipo' => 'movilidad']]);

    // ...y alguien vuelve a ejecutar la importación.
    $this->artisan('ejercicios:importar', ['archivo' => $excel])
        ->expectsOutputToContain('Ya existían')
        ->assertSuccessful();

    expect(Ejercicio::count())->toBe(3)
        ->and($bird->fresh()->categorias->pluck('nombre')->all())->toBe(['Cadera']);
});

test('si el archivo tiene errores los muestra todos y no importa nada', function () {
    $excel = excelDeEjercicios([
        [1, 'Bird-dog', 'Bird-dog', 'Sí'],
        [2, 'Bird dog', 'Bird-dog', 'Sí'],               // nombre final repetido
        [3, 'Plank', 'Plank', 'Sí'],
    ], [
        [1, 'Lumbopelvicaa', 'Estabilidad'],            // categoría mal escrita
        [3, 'CORE', 'Resistencia'],                     // tipo que no existe
        [9, 'CORE', 'Fuerza'],                          // Nº que no está en Ejercicios
        [3, 'Hombros', 'Fuerza'],
        [3, 'Hombros', 'Movilidad'],                    // misma categoría con otro tipo
    ]);

    $this->artisan('ejercicios:importar', ['archivo' => $excel])
        ->expectsOutputToContain('NO se ha importado nada')
        ->expectsOutputToContain('el nombre "Bird-dog" ya lo tiene el Nº 1')
        ->expectsOutputToContain('la categoría "Lumbopelvicaa" no existe')
        ->expectsOutputToContain('el tipo de trabajo "Resistencia" no existe')
        ->expectsOutputToContain('el Nº 9 no existe en la hoja Ejercicios')
        ->expectsOutputToContain('ya está en Hombros con otro tipo de trabajo')
        ->assertFailed();

    expect(Ejercicio::count())->toBe(0);
});

test('reconoce el tipo sin distinguir mayusculas', function () {
    $excel = excelDeEjercicios([[1, 'Wall slide', 'Wall slide', 'Sí']], [[1, 'Hombros', 'MOVILIDAD ESCAPULAR']]);

    $this->artisan('ejercicios:importar', ['archivo' => $excel])->assertSuccessful();

    expect(Ejercicio::first()->categorias->first()->pivot->tipo)->toBe('movilidad_escapular');
});

test('falla si el archivo no existe', function () {
    $this->artisan('ejercicios:importar', ['archivo' => 'no-existe.xlsx'])
        ->expectsOutputToContain('No existe el archivo')
        ->assertFailed();
});
