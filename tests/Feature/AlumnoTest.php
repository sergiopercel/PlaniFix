<?php

use App\Models\Alumno;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/*
 * kDrive simulado (Http::fake): nunca se llama a la API real.
 *
 *   raiz → SESIONES ANA (10) → Lucía Martín (100), Pablo Ruiz (101)
 *                            → _YA NO ENTRENAN (102) → Marta Gil (103)
 *        → BIBLIOGRAFÍA (11)   (se ignora: no es carpeta de entrenador)
 */
function carpeta(int $id, string $nombre): array
{
    return ['id' => $id, 'name' => $nombre, 'type' => 'dir'];
}

function simularKdrive(): void
{
    Http::fake([
        '*/files/raiz/files*' => Http::response(['data' => [carpeta(10, 'SESIONES ANA'), carpeta(11, 'BIBLIOGRAFÍA')], 'has_more' => false]),
        '*/files/10/files*' => Http::response(['data' => [carpeta(100, 'Lucía Martín'), carpeta(101, 'Pablo Ruiz'), carpeta(102, '_YA NO ENTRENAN')], 'has_more' => false]),
        '*/files/102/files*' => Http::response(['data' => [carpeta(103, 'Marta Gil')], 'has_more' => false]),
    ]);
}

beforeEach(function () {
    config([
        'services.kdrive.base_url' => 'https://kdrive.test/3/drive',
        'services.kdrive.token' => 'token-de-prueba',
        'services.kdrive.drive_id' => '1',
        'services.kdrive.root_folder_id' => 'raiz',
    ]);

    $this->usuario = User::factory()->create();
});

test('los invitados no pueden ver los alumnos', function () {
    $this->get('/alumnos')->assertRedirect('/login');
});

test('el listado no llama a kdrive', function () {
    Http::fake();

    $this->actingAs($this->usuario)->get('/alumnos')->assertOk();

    Http::assertNothingSent();
});

test('la sincronizacion importa los alumnos y asigna el entrenador por su carpeta', function () {
    simularKdrive();
    $ana = User::factory()->create(['name' => 'Ana', 'rol' => 'entrenador', 'kdrive_folder_id' => '10']);

    $this->actingAs($this->usuario)
        ->from('/alumnos')
        ->post('/alumnos/sincronizar')
        ->assertRedirect('/alumnos')
        ->assertSessionHas('success');

    expect(Alumno::count())->toBe(3)
        ->and(Alumno::where('entrenador_id', $ana->id)->count())->toBe(3)
        ->and(Alumno::where('kdrive_folder_id', '103')->first()->activo)->toBeFalse()
        ->and(Alumno::where('kdrive_folder_id', '102')->exists())->toBeFalse();
});

test('el listado muestra los activos por defecto y los archivados en su pestaña', function () {
    simularKdrive();
    User::factory()->create(['name' => 'Ana', 'rol' => 'entrenador', 'kdrive_folder_id' => '10']);
    $this->actingAs($this->usuario)->post('/alumnos/sincronizar');

    $this->get('/alumnos')
        ->assertSee('Lucía Martín')
        ->assertSee('Pablo Ruiz')
        ->assertDontSee('Marta Gil');

    $this->get('/alumnos?estado=archivados')
        ->assertSee('Marta Gil')
        ->assertDontSee('Lucía Martín');
});

test('los alumnos de carpetas sin entrenador vinculado aparecen aparte', function () {
    simularKdrive();

    $this->actingAs($this->usuario)->post('/alumnos/sincronizar');

    expect(Alumno::whereNull('entrenador_id')->count())->toBe(3);
    $this->get('/alumnos')->assertSee('Sin entrenador vinculado');
});

test('si kdrive falla se muestra el error y no se modifica nada', function () {
    Http::fake(['*' => Http::response(['result' => 'error'], 401)]);

    $this->actingAs($this->usuario)
        ->from('/alumnos')
        ->post('/alumnos/sincronizar')
        ->assertRedirect('/alumnos')
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'token'));

    expect(Alumno::count())->toBe(0);
});
