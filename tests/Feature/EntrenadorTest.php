<?php

use App\Models\Alumno;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

/*
 * kDrive simulado (Http::fake): nunca se llama a la API real.
 *
 *   raiz → SESIONES ANA (10)  → Lucía Martín (100), Pablo Ruiz (101)
 *        → SESIONES LUIS (20) → Marta Gil (200)
 *        → BIBLIOGRAFÍA (30)
 */
function kdriveConDosEntrenadores(): void
{
    $carpeta = fn (int $id, string $nombre) => ['id' => $id, 'name' => $nombre, 'type' => 'dir'];

    Http::fake([
        '*/files/raiz/files*' => Http::response(['data' => [$carpeta(10, 'SESIONES ANA'), $carpeta(20, 'SESIONES LUIS'), $carpeta(30, 'BIBLIOGRAFÍA')], 'has_more' => false]),
        '*/files/10/files*' => Http::response(['data' => [$carpeta(100, 'Lucía Martín'), $carpeta(101, 'Pablo Ruiz')], 'has_more' => false]),
        '*/files/20/files*' => Http::response(['data' => [$carpeta(200, 'Marta Gil')], 'has_more' => false]),
    ]);
}

function datosEntrenador(array $cambios = []): array
{
    return [
        'name' => 'Ana López',
        'email' => 'ana@example.com',
        'password' => 'contraseña1',
        'password_confirmation' => 'contraseña1',
        'kdrive_folder_id' => '10',
        ...$cambios,
    ];
}

beforeEach(function () {
    config([
        'services.kdrive.base_url' => 'https://kdrive.test/3/drive',
        'services.kdrive.token' => 'token-de-prueba',
        'services.kdrive.drive_id' => '1',
        'services.kdrive.root_folder_id' => 'raiz',
    ]);

    // Cualquier petición HTTP no simulada hace fallar el test: nunca se sale a internet.
    // Cada test simula kDrive con Http::fake() según lo necesite (las simulaciones se acumulan
    // y gana la primera que coincide, por eso no se registra ninguna aquí).
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['rol' => 'admin']);
});

// --- Permisos ---

test('un entrenador no puede gestionar entrenadores ni ve el enlace del menu', function () {
    $entrenador = User::factory()->create(['rol' => 'entrenador']);

    $this->actingAs($entrenador)->get('/entrenadores')->assertForbidden();
    $this->actingAs($entrenador)->get('/entrenadores/create')->assertForbidden();
    $this->actingAs($entrenador)->post('/entrenadores', datosEntrenador())->assertForbidden();
    $this->actingAs($entrenador)->get('/alumnos')->assertDontSee('Entrenadores');

    expect(User::where('rol', 'entrenador')->count())->toBe(1);
});

test('el administrador ve el listado con el nombre de la carpeta', function () {
    kdriveConDosEntrenadores();
    User::factory()->create(['name' => 'Ana López', 'rol' => 'entrenador', 'kdrive_folder_id' => '10']);

    $this->actingAs($this->admin)->get('/entrenadores')
        ->assertOk()
        ->assertSee('Ana López')
        ->assertSee('SESIONES ANA');
});

test('no se puede editar ni borrar al administrador desde la gestion de entrenadores', function () {
    $this->actingAs($this->admin)->get("/entrenadores/{$this->admin->id}/edit")->assertNotFound();
    $this->actingAs($this->admin)->delete("/entrenadores/{$this->admin->id}")->assertNotFound();

    expect(User::find($this->admin->id))->not->toBeNull();
});

// --- Alta ---

test('el alta crea un entrenador con la contraseña cifrada y le asigna sus alumnos', function () {
    kdriveConDosEntrenadores();

    $this->actingAs($this->admin)->post('/entrenadores', datosEntrenador())
        ->assertRedirect('/entrenadores')
        ->assertSessionHas('success', fn ($mensaje) => str_contains($mensaje, 'alumnos ya están asignados'));

    $ana = User::where('email', 'ana@example.com')->first();

    expect($ana->rol)->toBe('entrenador')
        ->and(Hash::check('contraseña1', $ana->password))->toBeTrue()
        ->and($ana->alumnos()->count())->toBe(2)
        ->and(Alumno::where('kdrive_folder_id', '200')->first()->entrenador_id)->toBeNull();
});

test('no se puede colar el rol de administrador desde el formulario', function () {
    kdriveConDosEntrenadores();

    $this->actingAs($this->admin)->post('/entrenadores', datosEntrenador(['rol' => 'admin']));

    expect(User::where('email', 'ana@example.com')->first()->rol)->toBe('entrenador');
});

test('la contraseña debe tener al menos 8 caracteres y coincidir con la confirmacion', function () {
    $this->actingAs($this->admin)
        ->post('/entrenadores', datosEntrenador(['password' => 'corta', 'password_confirmation' => 'corta']))
        ->assertSessionHasErrors('password');

    $this->actingAs($this->admin)
        ->post('/entrenadores', datosEntrenador(['password_confirmation' => 'otra-distinta']))
        ->assertSessionHasErrors('password');

    expect(User::where('rol', 'entrenador')->count())->toBe(0);
});

test('una carpeta ya vinculada no se ofrece ni se puede repetir', function () {
    kdriveConDosEntrenadores();
    User::factory()->create(['rol' => 'entrenador', 'kdrive_folder_id' => '10']);

    $this->actingAs($this->admin)->get('/entrenadores/create')
        ->assertOk()
        ->assertDontSee('SESIONES ANA')
        ->assertSee('SESIONES LUIS')
        ->assertDontSee('BIBLIOGRAFÍA');

    $this->actingAs($this->admin)
        ->post('/entrenadores', datosEntrenador())
        ->assertSessionHasErrors('kdrive_folder_id');
});

test('si kdrive no responde se avisa y se puede dar de alta sin carpeta', function () {
    Http::fake(['*' => Http::response([], 500)]);

    $this->actingAs($this->admin)->get('/entrenadores/create')
        ->assertOk()
        ->assertSee('No se ha podido cargar la lista de carpetas');

    $this->actingAs($this->admin)
        ->post('/entrenadores', datosEntrenador(['kdrive_folder_id' => null]))
        ->assertRedirect('/entrenadores')
        ->assertSessionHas('success');

    expect(User::where('email', 'ana@example.com')->first()->kdrive_folder_id)->toBeNull();
});

// --- Edición ---

test('editar sin escribir contraseña mantiene la anterior y no sincroniza si no cambia la carpeta', function () {
    $ana = User::factory()->create(['rol' => 'entrenador', 'kdrive_folder_id' => '10', 'password' => 'contraseña1']);
    Http::fake();

    $this->actingAs($this->admin)->put("/entrenadores/{$ana->id}", [
        'name' => 'Ana López García',
        'email' => $ana->email,
        'password' => '',
        'password_confirmation' => '',
        'kdrive_folder_id' => '10',
    ])->assertRedirect('/entrenadores');

    $ana->refresh();
    expect($ana->name)->toBe('Ana López García')
        ->and(Hash::check('contraseña1', $ana->password))->toBeTrue();

    Http::assertNothingSent();
});

test('cambiar la carpeta reasigna los alumnos', function () {
    kdriveConDosEntrenadores();
    $ana = User::factory()->create(['rol' => 'entrenador', 'kdrive_folder_id' => '10']);
    $this->actingAs($this->admin)->post('/alumnos/sincronizar');
    expect($ana->alumnos()->count())->toBe(2);

    $this->actingAs($this->admin)->put("/entrenadores/{$ana->id}", [
        'name' => $ana->name,
        'email' => $ana->email,
        'kdrive_folder_id' => '20',
    ])->assertRedirect('/entrenadores');

    expect($ana->alumnos()->pluck('kdrive_folder_id')->all())->toBe(['200']);
});

// --- Baja ---

test('eliminar un entrenador conserva sus alumnos sin entrenador', function () {
    kdriveConDosEntrenadores();
    $ana = User::factory()->create(['rol' => 'entrenador', 'kdrive_folder_id' => '10']);
    $this->actingAs($this->admin)->post('/alumnos/sincronizar');

    $this->actingAs($this->admin)->delete("/entrenadores/{$ana->id}")
        ->assertRedirect('/entrenadores')
        ->assertSessionHas('success');

    expect(User::find($ana->id))->toBeNull()
        ->and(Alumno::count())->toBe(3)
        ->and(Alumno::whereNotNull('entrenador_id')->count())->toBe(0);
});
