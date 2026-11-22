<?php

use App\Exceptions\ExcelPlanificacionException;
use App\Services\ExcelPlanificacion;
use App\Support\LineaSesion;
use App\Support\SesionPlanificada;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/*
 * Los tests trabajan con un Excel de prueba que se genera aquí mismo (sin datos del centro):
 *
 *   Hojas: "Datos", "Semana 1", "Semana 2" y "Semana 47 " (con un espacio final, como en los Excel reales).
 *   Semana 1: contenido antiguo en el bloque 1 (A6, A7 en negrita, A8, E6), una anotación del entrenador en H6
 *             y un ejercicio en el bloque 3 (A52).
 *   Además se le añade xl/jsaProject.bin, el archivo donde OnlyOffice guarda las macros.
 */
const MACROS_DE_PRUEBA = 'contenido-de-las-macros-de-onlyoffice';

function crearExcelDePrueba(): string
{
    $libro = new Spreadsheet;
    $libro->getActiveSheet()->setTitle('Datos')->setCellValue('A1', 'PACIENTE');

    foreach (['Semana 1', 'Semana 2', 'Semana 47 '] as $nombre) {
        $hoja = $libro->createSheet()->setTitle($nombre);
        $hoja->setCellValue('A5', 'FECHA');
        $hoja->getStyle('A6:G26')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $hoja->getColumnDimension('D')->setWidth(20);
    }

    $semana1 = $libro->getSheetByName('Semana 1');
    $semana1->setCellValue('A6', 'Ejercicio antiguo');
    $semana1->setCellValue('A7', 'Antiguo en negrita');
    $semana1->getStyle('A7')->getFont()->setBold(true);
    $semana1->setCellValue('A8', 'Resto de la planificación anterior');
    $semana1->setCellValue('E6', 'Principal antiguo');
    $semana1->setCellValue('H6', 'Anotación del entrenador');
    $semana1->setCellValue('A52', 'Ejercicio del bloque 3');

    $ruta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'planifix-test-'.uniqid().'.xlsx';
    IOFactory::createWriter($libro, 'Xlsx')->save($ruta);

    $zip = new ZipArchive;
    $zip->open($ruta);
    $zip->addFromString('xl/jsaProject.bin', MACROS_DE_PRUEBA);
    $zip->close();

    return $ruta;
}

function hojaDe(string $ruta, string $nombre): Worksheet
{
    return IOFactory::load($ruta)->getSheetByName($nombre);
}

/** Texto plano de una celda (PhpSpreadsheet devuelve como RichText los textos guardados en la propia celda). */
function valor(Worksheet $hoja, string $celda): ?string
{
    $valor = $hoja->getCell($celda)->getValue();

    return $valor instanceof RichText ? $valor->getPlainText() : $valor;
}

/** @param array<int, array{0: string, 1?: bool}|string> $lineas línea → texto o [texto, negrita] */
function lineas(array $lineas): array
{
    return array_map(fn ($l) => is_array($l) ? new LineaSesion($l[0], $l[1] ?? false) : new LineaSesion($l), $lineas);
}

function partesDelZip(string $ruta): array
{
    $zip = new ZipArchive;
    $zip->open($ruta);
    $partes = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $partes[$zip->getNameIndex($i)] = md5($zip->getFromIndex($i));
    }
    $zip->close();
    ksort($partes);

    return $partes;
}

beforeEach(function () {
    $this->ruta = crearExcelDePrueba();
});

afterEach(function () {
    @unlink($this->ruta);
});

test('localiza las hojas de semana por su nombre aunque tenga espacios de mas', function () {
    expect((new ExcelPlanificacion($this->ruta))->semanas())->toBe([1, 2, 47]);
});

test('lee el contenido actual del bloque de una sesion', function () {
    $excel = new ExcelPlanificacion($this->ruta);

    expect($excel->contenido(1, 1))->toBe([
        'activacion' => [1 => 'Ejercicio antiguo', 2 => 'Antiguo en negrita', 3 => 'Resto de la planificación anterior'],
        'principal' => [1 => 'Principal antiguo'],
    ])
        ->and($excel->contenido(1, 3))->toBe(['activacion' => [1 => 'Ejercicio del bloque 3'], 'principal' => []])
        ->and($excel->contenido(2, 1))->toBe(['activacion' => [], 'principal' => []]);
});

test('escribe cada sesion en las filas de su bloque', function () {
    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([
        new SesionPlanificada(2, 1, lineas([1 => 'Cat camel. 1x12', 2 => 'Clam. 1x12']), lineas([1 => 'Sentadilla goblet. 3x10'])),
        new SesionPlanificada(2, 2, lineas([1 => 'Bird dog']), lineas([1 => 'Remo TRX. 3x12', 2 => '', 3 => 'Plancha lateral'])),
        new SesionPlanificada(2, 5, [], lineas([1 => 'Quinta sesión'])),
        new SesionPlanificada(47, 1, lineas([1 => 'En la hoja con espacio']), []),
    ]);
    $excel->guardar();

    $semana2 = hojaDe($this->ruta, 'Semana 2');
    expect(valor($semana2, 'A6'))->toBe('Cat camel. 1x12')
        ->and(valor($semana2, 'A7'))->toBe('Clam. 1x12')
        ->and(valor($semana2, 'E6'))->toBe('Sentadilla goblet. 3x10')
        ->and(valor($semana2, 'A29'))->toBe('Bird dog')
        ->and(valor($semana2, 'E29'))->toBe('Remo TRX. 3x12')
        ->and(valor($semana2, 'E30'))->toBeNull()          // línea en blanco
        ->and(valor($semana2, 'E31'))->toBe('Plancha lateral')
        ->and(valor($semana2, 'E100'))->toBe('Quinta sesión')   // el bloque 5 empieza en la fila 100
        ->and(valor($semana2, 'A5'))->toBe('FECHA')
        ->and(valor(hojaDe($this->ruta, 'Semana 47 '), 'A6'))->toBe('En la hoja con espacio');
});

test('vacia el resto del bloque y no toca otras columnas ni otros bloques', function () {
    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(1, 1, lineas([1 => 'Nuevo ejercicio']), [])]);
    $excel->guardar();

    $hoja = hojaDe($this->ruta, 'Semana 1');
    expect(valor($hoja, 'A6'))->toBe('Nuevo ejercicio')
        ->and(valor($hoja, 'A7'))->toBeNull()                       // restos de la anterior
        ->and(valor($hoja, 'A8'))->toBeNull()
        ->and(valor($hoja, 'E6'))->toBeNull()                       // parte principal vacía
        ->and(valor($hoja, 'H6'))->toBe('Anotación del entrenador')   // otra columna: intacta
        ->and(valor($hoja, 'A52'))->toBe('Ejercicio del bloque 3')    // otro bloque: intacto
        ->and($hoja->getStyle('A6')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_THIN);   // conserva el borde
});

test('aplica y quita la negrita conservando el resto del estilo', function () {
    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(1, 1, lineas([1 => ['En negrita', true], 2 => 'Sin negrita', 3 => ['Otra en negrita', true]]), [])]);
    $excel->guardar();

    $hoja = hojaDe($this->ruta, 'Semana 1');
    expect($hoja->getStyle('A6')->getFont()->getBold())->toBeTrue()
        ->and($hoja->getStyle('A7')->getFont()->getBold())->toBeFalse()     // antes estaba en negrita
        ->and($hoja->getStyle('A8')->getFont()->getBold())->toBeTrue()
        ->and($hoja->getStyle('A6')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_THIN)
        ->and($hoja->getStyle('A7')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_THIN);
});

test('escribir varias veces no hace crecer la lista de estilos', function () {
    $sesiones = [new SesionPlanificada(1, 1, lineas([1 => ['En negrita', true], 2 => 'Sin negrita']), lineas([1 => ['Principal', true]]))];

    $contarEstilos = function (): int {
        $zip = new ZipArchive;
        $zip->open($this->ruta);
        $estilos = $zip->getFromName('xl/styles.xml');
        $zip->close();

        return substr_count($estilos, '<xf ') + substr_count($estilos, '<font>') + substr_count($estilos, '<font ');
    };

    foreach ([1, 2, 3] as $vez) {
        $excel = new ExcelPlanificacion($this->ruta);
        $excel->escribir($sesiones);
        $excel->guardar();
        $estilos[$vez] = $contarEstilos();
    }

    expect($estilos[2])->toBe($estilos[1])->and($estilos[3])->toBe($estilos[1]);
});

test('conserva las macros y el resto de partes del archivo', function () {
    $antes = partesDelZip($this->ruta);

    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(2, 1, lineas([1 => ['Con negrita', true]]), [])]);
    $excel->guardar();

    $despues = partesDelZip($this->ruta);
    $cambiadas = array_keys(array_diff_assoc($despues, $antes));
    sort($cambiadas);

    $zip = new ZipArchive;
    $zip->open($this->ruta);
    $macros = $zip->getFromName('xl/jsaProject.bin');
    $zip->close();

    expect($macros)->toBe(MACROS_DE_PRUEBA)
        ->and(array_keys($despues))->toBe(array_keys($antes))                       // ni sobran ni faltan partes
        ->and($cambiadas)->toHaveCount(2)                                             // solo la hoja escrita y los estilos
        ->and($cambiadas)->toContain('xl/styles.xml');
});

test('lee lo que ha escrito y respeta los caracteres especiales', function () {
    $texto = 'Jalón al pecho. 3x 8-10 x 35kg (que vaya "fácil") <rápido> & 5\'\' 🏋';

    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(2, 1, [], lineas([1 => $texto]))]);
    $excel->guardar();

    expect(valor(hojaDe($this->ruta, 'Semana 2'), 'E6'))->toBe($texto)
        ->and((new ExcelPlanificacion($this->ruta))->contenido(2, 1)['principal'])->toBe([1 => $texto]);
});

test('ensancha la columna para el texto mas largo y nunca la estrecha', function () {
    $largo = str_repeat('Ejercicio con indicaciones largas. ', 4);   // 140 caracteres

    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(2, 1, lineas([1 => $largo]), lineas([1 => 'Corto']))]);
    $excel->guardar();

    $hoja = hojaDe($this->ruta, 'Semana 2');
    $anchoCombinada = array_sum(array_map(fn ($c) => $hoja->getColumnDimension($c)->getWidth() > 0 ? $hoja->getColumnDimension($c)->getWidth() : 8.43, ['A', 'B', 'C', 'D']));
    // La plantilla usa Poppins, más ancha que la fuente con la que Excel mide las columnas: un 25 % más por letra
    expect($anchoCombinada)->toBeGreaterThanOrEqual(mb_strlen($largo) * 1.25);

    // Una escritura posterior con textos cortos no la estrecha
    $anchoD = $hoja->getColumnDimension('D')->getWidth();
    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(2, 1, lineas([1 => 'Corto']), [])]);
    $excel->guardar();

    expect(hojaDe($this->ruta, 'Semana 2')->getColumnDimension('D')->getWidth())->toBe($anchoD);
});

test('si falta una semana o la sesion no cabe no escribe nada', function (SesionPlanificada $imposible) {
    $antes = partesDelZip($this->ruta);

    $excel = new ExcelPlanificacion($this->ruta);
    expect(fn () => $excel->escribir([new SesionPlanificada(1, 1, lineas([1 => 'Sí cabe']), []), $imposible]))
        ->toThrow(ExcelPlanificacionException::class);
    $excel->guardar();

    expect(partesDelZip($this->ruta))->toBe($antes);
})->with([
    'semana que no existe' => [fn () => new SesionPlanificada(30, 1, [], [])],
    'sesion 6' => [fn () => new SesionPlanificada(1, 6, [], [])],
]);

test('marca la pestaña de la siguiente planificacion y quita su marca anterior', function () {
    $color = fn (string $hoja) => hojaDe($this->ruta, $hoja)->getTabColor()->getARGB();

    // Un entrenador ha coloreado a mano la pestaña de la semana 1 con otro color
    $libro = IOFactory::load($this->ruta);
    $libro->getSheetByName('Semana 1')->getTabColor()->setARGB('FF00B050');
    IOFactory::createWriter($libro, 'Xlsx')->save($this->ruta);

    $excel = new ExcelPlanificacion($this->ruta);
    $excel->marcarSiguientePlanificacion(2);
    $excel->guardar();

    expect($color('Semana 2'))->toBe(ExcelPlanificacion::COLOR_MARCA);

    // Al replanificar, la marca pasa a otra semana; la pestaña coloreada a mano no se toca
    $excel = new ExcelPlanificacion($this->ruta);
    $excel->marcarSiguientePlanificacion(47);
    $excel->guardar();

    expect($color('Semana 47 '))->toBe(ExcelPlanificacion::COLOR_MARCA)
        ->and($color('Semana 2'))->not->toBe(ExcelPlanificacion::COLOR_MARCA)
        ->and($color('Semana 1'))->toBe('FF00B050');
});

test('despues de leer el archivo se puede volver a escribir en el', function () {
    // Leer deja el archivo abierto; en Windows un archivo abierto no se puede sobrescribir
    $lectura = new ExcelPlanificacion($this->ruta);
    $lectura->contenido(1, 1);
    $lectura->cerrar();

    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(1, 1, lineas([1 => 'Tras la lectura']), [])]);
    $excel->guardar();

    expect(valor(hojaDe($this->ruta, 'Semana 1'), 'A6'))->toBe('Tras la lectura');
});

test('lo escrito y no guardado se descarta al cerrar', function () {
    $antes = partesDelZip($this->ruta);

    $excel = new ExcelPlanificacion($this->ruta);
    $excel->escribir([new SesionPlanificada(1, 1, lineas([1 => 'No se guarda']), [])]);
    $excel->cerrar();

    expect(partesDelZip($this->ruta))->toBe($antes);
});

test('un archivo que no es un excel se rechaza', function () {
    file_put_contents($this->ruta, 'esto no es un xlsx');

    expect(fn () => new ExcelPlanificacion($this->ruta))->toThrow(ExcelPlanificacionException::class);
});
