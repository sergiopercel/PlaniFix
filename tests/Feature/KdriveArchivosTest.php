<?php

use App\Exceptions\KdriveException;
use App\Services\KdriveService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * kDrive simulado (Http::fake): nunca se llama a la API real.
 * Carpeta del alumno = 500, dentro de la carpeta del entrenador = 50.
 */
beforeEach(function () {
    config([
        'services.kdrive.base_url' => 'https://kdrive.test/3/drive',
        'services.kdrive.token' => 'token-de-prueba',
        'services.kdrive.drive_id' => '1',
        'services.kdrive.root_folder_id' => 'raiz',
        'services.kdrive.carpeta_pruebas' => null,
    ]);

    Http::preventStrayRequests();

    $this->temporal = sys_get_temp_dir().DIRECTORY_SEPARATOR.'planifix-kdrive-'.uniqid().'.xlsx';
});

afterEach(function () {
    @unlink($this->temporal);
});

function archivoKdrive(int $id, string $nombre, string $tipo = 'file', int $modificado = 1000): array
{
    return ['id' => $id, 'name' => $nombre, 'type' => $tipo, 'last_modified_at' => $modificado, 'parent_id' => 500];
}

function contenidoDeCarpeta(array $elementos): void
{
    Http::fake(['kdrive.test/3/drive/1/files/500/files*' => Http::response(['data' => $elementos, 'has_more' => false])]);
}

// --- Localizar el Excel del alumno ---

test('encuentra el unico excel de la carpeta del alumno', function () {
    contenidoDeCarpeta([
        archivoKdrive(600, 'Planificaciones antiguas', 'dir'),
        archivoKdrive(601, 'Planificación Lucía.XLSX', modificado: 1234),
        archivoKdrive(602, 'Informe.pdf'),
        archivoKdrive(603, '~$Planificación Lucía.xlsx'),   // temporal de Excel: se ignora
    ]);

    expect((new KdriveService)->excelDelAlumno(500))->toBe(['id' => 601, 'nombre' => 'Planificación Lucía.XLSX', 'modificado' => 1234]);
});

test('si no hay ningun excel lo indica', function () {
    contenidoDeCarpeta([archivoKdrive(600, 'Planificaciones antiguas', 'dir'), archivoKdrive(602, 'Informe.pdf')]);

    expect(fn () => (new KdriveService)->excelDelAlumno(500))->toThrow(KdriveException::class, 'No hay ningún Excel');
});

test('si hay varios excel no elige ninguno y dice cuales son', function () {
    contenidoDeCarpeta([archivoKdrive(601, 'Planificación.xlsx'), archivoKdrive(604, 'Copia de Planificación.xlsx')]);

    expect(fn () => (new KdriveService)->excelDelAlumno(500))
        ->toThrow(KdriveException::class, 'Planificación.xlsx, Copia de Planificación.xlsx');
});

// --- Descargar ---

test('descarga un archivo con la version 2 de la api y lo guarda', function () {
    Http::fake(['kdrive.test/2/drive/1/files/601/download' => Http::response('contenido-del-excel')]);

    (new KdriveService)->descargar(601, $this->temporal);

    expect(file_get_contents($this->temporal))->toBe('contenido-del-excel');
    Http::assertSent(fn (Request $peticion) => $peticion->hasHeader('Authorization', 'Bearer token-de-prueba'));
});

test('si la descarga falla no se crea el archivo', function () {
    Http::fake(['*' => Http::response(['result' => 'error'], 404)]);

    expect(fn () => (new KdriveService)->descargar(601, $this->temporal))->toThrow(KdriveException::class);
    expect(file_exists($this->temporal))->toBeFalse();
});

test('consulta los datos actuales de un archivo', function () {
    Http::fake(['kdrive.test/3/drive/1/files/601' => Http::response(['data' => archivoKdrive(601, 'Planificación.xlsx', modificado: 2222)])]);

    expect((new KdriveService)->archivo(601))->toBe(['id' => 601, 'nombre' => 'Planificación.xlsx', 'modificado' => 2222]);
});

// --- Subir una nueva versión ---

test('sube el archivo como nueva version del mismo nombre', function () {
    file_put_contents($this->temporal, 'excel-modificado');
    Http::fake(['kdrive.test/3/drive/1/upload*' => Http::response(['data' => archivoKdrive(601, 'Planificación.xlsx', modificado: 3333)])]);

    $resultado = (new KdriveService)->subirVersion(500, 'Planificación.xlsx', $this->temporal);

    expect($resultado)->toBe(['id' => 601, 'nombre' => 'Planificación.xlsx', 'modificado' => 3333]);

    Http::assertSentCount(1);   // sin salvaguarda configurada no se hace ninguna petición más
    Http::assertSent(function (Request $peticion) {
        parse_str(parse_url($peticion->url(), PHP_URL_QUERY), $parametros);

        return $peticion->method() === 'POST'
            && $peticion->body() === 'excel-modificado'
            && $parametros === ['directory_id' => '500', 'file_name' => 'Planificación.xlsx', 'total_size' => '16', 'conflict' => 'version'];
    });
});

// --- Salvaguarda de la carpeta de pruebas ---

test('con la carpeta de pruebas configurada no escribe fuera de ella', function () {
    config(['services.kdrive.carpeta_pruebas' => '99']);
    file_put_contents($this->temporal, 'excel-modificado');
    // La carpeta del alumno (500) está dentro de la 50, que no es la de pruebas (99)
    Http::fake(['kdrive.test/3/drive/1/files/500' => Http::response(['data' => ['id' => 500, 'type' => 'dir', 'parent_id' => 50]])]);

    expect(fn () => (new KdriveService)->subirVersion(500, 'Planificación.xlsx', $this->temporal))
        ->toThrow(KdriveException::class, 'carpeta de pruebas');

    Http::assertNotSent(fn (Request $peticion) => $peticion->method() === 'POST');
});

test('con la carpeta de pruebas configurada si escribe dentro de ella', function () {
    config(['services.kdrive.carpeta_pruebas' => '50']);
    file_put_contents($this->temporal, 'excel-modificado');
    Http::fake([
        'kdrive.test/3/drive/1/files/500' => Http::response(['data' => ['id' => 500, 'type' => 'dir', 'parent_id' => 50]]),
        'kdrive.test/3/drive/1/upload*' => Http::response(['data' => archivoKdrive(601, 'Planificación.xlsx')]),
    ]);

    (new KdriveService)->subirVersion(500, 'Planificación.xlsx', $this->temporal);

    Http::assertSent(fn (Request $peticion) => $peticion->method() === 'POST');
});

test('si la subida falla lanza un error para el usuario', function () {
    file_put_contents($this->temporal, 'excel-modificado');
    Http::fake(['*' => Http::response(['result' => 'error'], 403)]);

    expect(fn () => (new KdriveService)->subirVersion(500, 'Planificación.xlsx', $this->temporal))
        ->toThrow(KdriveException::class, 'no tiene permiso');
});
