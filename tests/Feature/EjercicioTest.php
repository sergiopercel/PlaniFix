<?php

use App\Models\Ejercicio;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['rol' => 'admin']);
    $this->entrenador = User::factory()->create(['rol' => 'entrenador']);
    $this->ejercicio = Ejercicio::create(['nombre' => 'Sentadilla goblet', 'zona_articular' => 'rodilla']);
});

function datosEjercicio(array $cambios = []): array
{
    return ['nombre' => 'Puente de glúteo', 'zona_articular' => 'cadera', 'descripcion' => 'Elevar la pelvis', ...$cambios];
}

// --- Entrenadores: solo consulta ---

test('un entrenador ve el catalogo pero no los botones de edicion', function () {
    $this->actingAs($this->entrenador)->get('/ejercicios')
        ->assertOk()
        ->assertSee('Sentadilla goblet')
        ->assertDontSee('Añadir Ejercicio')
        ->assertDontSee('Eliminar');
});

test('un entrenador no puede crear, editar ni borrar ejercicios aunque use la url', function () {
    $id = $this->ejercicio->id;

    $this->actingAs($this->entrenador)->get('/ejercicios/create')->assertForbidden();
    $this->actingAs($this->entrenador)->post('/ejercicios', datosEjercicio())->assertForbidden();
    $this->actingAs($this->entrenador)->get("/ejercicios/{$id}/edit")->assertForbidden();
    $this->actingAs($this->entrenador)->put("/ejercicios/{$id}", datosEjercicio())->assertForbidden();
    $this->actingAs($this->entrenador)->delete("/ejercicios/{$id}")->assertForbidden();

    expect(Ejercicio::count())->toBe(1)
        ->and($this->ejercicio->fresh()->nombre)->toBe('Sentadilla goblet');
});

// --- Administrador: gestión completa ---

test('el administrador ve los botones de edicion', function () {
    $this->actingAs($this->admin)->get('/ejercicios')
        ->assertOk()
        ->assertSee('Añadir Ejercicio')
        ->assertSee('Eliminar');
});

test('el administrador puede crear, editar y borrar ejercicios', function () {
    $this->actingAs($this->admin)->post('/ejercicios', datosEjercicio())
        ->assertRedirect('/ejercicios');
    expect(Ejercicio::where('nombre', 'Puente de glúteo')->exists())->toBeTrue();

    $this->actingAs($this->admin)->put("/ejercicios/{$this->ejercicio->id}", datosEjercicio(['nombre' => 'Sentadilla búlgara', 'zona_articular' => 'rodilla']))
        ->assertRedirect('/ejercicios');
    expect($this->ejercicio->fresh()->nombre)->toBe('Sentadilla búlgara');

    $this->actingAs($this->admin)->delete("/ejercicios/{$this->ejercicio->id}")
        ->assertRedirect('/ejercicios');
    expect(Ejercicio::find($this->ejercicio->id))->toBeNull();
});

test('no existe la pagina de detalle de un ejercicio', function () {
    // Solo existen PUT y DELETE para /ejercicios/{id}; un GET devuelve 405 (método no permitido).
    $this->actingAs($this->admin)->get("/ejercicios/{$this->ejercicio->id}")->assertStatus(405);
});
