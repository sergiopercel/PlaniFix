<?php

use App\Models\Categoria;
use App\Models\Ejercicio;
use App\Models\User;
use Database\Seeders\CategoriaSeeder;

function idCategoria(string $nombre): int
{
    return Categoria::firstWhere('nombre', $nombre)->id;
}

/** Datos del formulario: categorias[ID][activa] y categorias[ID][tipo]. */
function datosEjercicio(array $cambios = []): array
{
    return [
        'nombre' => 'Puente de glúteo',
        'descripcion' => 'Elevar la pelvis',
        'categorias' => [
            idCategoria('Cadera') => ['activa' => '1', 'tipo' => 'fuerza'],
            idCategoria('Dominantes cadera') => ['activa' => '1', 'tipo' => 'fuerza'],
        ],
        ...$cambios,
    ];
}

beforeEach(function () {
    $this->seed(CategoriaSeeder::class);
    $this->admin = User::factory()->create(['rol' => 'admin']);
    $this->entrenador = User::factory()->create(['rol' => 'entrenador']);

    $this->ejercicio = Ejercicio::create(['nombre' => 'Sentadilla goblet']);
    $this->ejercicio->categorias()->attach([
        idCategoria('Rodilla') => ['tipo' => 'fuerza'],
        idCategoria('Dominantes rodilla') => ['tipo' => 'fuerza'],
    ]);
});

// --- Permisos ---

test('un entrenador ve el catalogo con su clasificacion pero no los botones de edicion', function () {
    $this->actingAs($this->entrenador)->get('/ejercicios')
        ->assertOk()
        ->assertSee('Sentadilla goblet')
        ->assertSee('Rodilla · Fuerza')
        ->assertSee('Dominantes rodilla · Fuerza')
        ->assertDontSee('Añadir ejercicio')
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

test('el administrador ve los botones de edicion', function () {
    $this->actingAs($this->admin)->get('/ejercicios')
        ->assertOk()
        ->assertSee('Añadir ejercicio')
        ->assertSee('Eliminar');
});

test('no existe la pagina de detalle de un ejercicio', function () {
    // Solo existen PUT y DELETE para /ejercicios/{id}; un GET devuelve 405 (método no permitido).
    $this->actingAs($this->admin)->get("/ejercicios/{$this->ejercicio->id}")->assertStatus(405);
});

// --- Alta y edición con categorías ---

test('el formulario muestra las categorias agrupadas', function () {
    $this->actingAs($this->admin)->get('/ejercicios/create')
        ->assertOk()
        ->assertSeeInOrder(['Región anatómica', 'Cabeza - Cuello', 'Pie (Core-foot)', 'Movimiento', 'CORE', 'Otros', 'HIIT - Metabólicos']);
});

test('el administrador crea un ejercicio con varias categorias y su tipo', function () {
    $this->actingAs($this->admin)->post('/ejercicios', datosEjercicio())
        ->assertRedirect('/ejercicios')
        ->assertSessionHas('success');

    $puente = Ejercicio::firstWhere('nombre', 'Puente de glúteo');
    expect($puente->categorias->pluck('pivot.tipo', 'nombre')->all())
        ->toEqualCanonicalizing(['Cadera' => 'fuerza', 'Dominantes cadera' => 'fuerza']);
});

test('al editar se quitan las desmarcadas, se cambia el tipo y se añaden las nuevas', function () {
    $this->actingAs($this->admin)->put("/ejercicios/{$this->ejercicio->id}", [
        'nombre' => 'Goblet squat',
        'categorias' => [
            idCategoria('Rodilla') => ['activa' => '1', 'tipo' => 'estabilidad'],   // cambia el tipo
            idCategoria('Dominantes rodilla') => ['tipo' => 'fuerza'],              // desmarcada: se quita
            idCategoria('Cadera') => ['activa' => '1', 'tipo' => 'fuerza'],         // nueva
        ],
    ])->assertRedirect('/ejercicios');

    $ejercicio = $this->ejercicio->fresh();
    expect($ejercicio->nombre)->toBe('Goblet squat')
        ->and($ejercicio->categorias->pluck('pivot.tipo', 'nombre')->all())
        ->toEqualCanonicalizing(['Rodilla' => 'estabilidad', 'Cadera' => 'fuerza']);
});

test('una categoria marcada sin tipo de trabajo da error y no se guarda nada', function () {
    $hombros = idCategoria('Hombros');

    $this->actingAs($this->admin)
        ->post('/ejercicios', datosEjercicio(['categorias' => [$hombros => ['activa' => '1', 'tipo' => '']]]))
        ->assertSessionHasErrors("categorias.{$hombros}.tipo");

    expect(Ejercicio::where('nombre', 'Puente de glúteo')->exists())->toBeFalse();
});

test('no puede haber dos ejercicios con el mismo nombre', function () {
    $this->actingAs($this->admin)
        ->post('/ejercicios', datosEjercicio(['nombre' => 'Sentadilla goblet']))
        ->assertSessionHasErrors('nombre');

    expect(Ejercicio::count())->toBe(1);
});

test('se ignoran categorias que no existen', function () {
    $this->actingAs($this->admin)->post('/ejercicios', datosEjercicio([
        'categorias' => [99999 => ['activa' => '1', 'tipo' => 'fuerza']],
    ]))->assertRedirect('/ejercicios');

    expect(Ejercicio::firstWhere('nombre', 'Puente de glúteo')->categorias)->toHaveCount(0);
});

// --- Búsqueda, filtros y paginación ---

test('se puede buscar por nombre', function () {
    Ejercicio::create(['nombre' => 'Bird-dog']);

    $this->actingAs($this->entrenador)->get('/ejercicios?buscar=bird')
        ->assertSee('Bird-dog')
        ->assertDontSee('Sentadilla goblet');
});

test('el filtro de categoria y tipo se aplica a la misma clasificacion', function () {
    // Hombros es de Fuerza y CORE de Movilidad: NO debe salir al filtrar "Hombros + Movilidad".
    $mezcla = Ejercicio::create(['nombre' => 'Ejercicio mixto']);
    $mezcla->categorias()->attach([
        idCategoria('Hombros') => ['tipo' => 'fuerza'],
        idCategoria('CORE') => ['tipo' => 'movilidad'],
    ]);
    $movilidad = Ejercicio::create(['nombre' => 'Wall slide']);
    $movilidad->categorias()->attach(idCategoria('Hombros'), ['tipo' => 'movilidad']);

    $hombros = idCategoria('Hombros');

    $this->actingAs($this->entrenador)->get("/ejercicios?categoria={$hombros}&tipo=movilidad")
        ->assertSee('Wall slide')
        ->assertDontSee('Ejercicio mixto')
        ->assertDontSee('Sentadilla goblet');

    $this->actingAs($this->entrenador)->get("/ejercicios?categoria={$hombros}")
        ->assertSee('Wall slide')
        ->assertSee('Ejercicio mixto');
});

test('el listado se pagina de 50 en 50 y conserva los filtros al cambiar de pagina', function () {
    foreach (range(1, 60) as $i) {
        Ejercicio::create(['nombre' => sprintf('Plank variante %02d', $i)]);
    }

    $respuesta = $this->actingAs($this->entrenador)->get('/ejercicios?buscar=plank');

    expect($respuesta->viewData('ejercicios')->count())->toBe(50)
        ->and($respuesta->viewData('ejercicios')->total())->toBe(60);
    $respuesta->assertSee('buscar=plank&amp;page=2', false);
});

// --- Búsqueda en directo (fetch) ---

test('la busqueda en directo devuelve solo la tabla de resultados', function () {
    Ejercicio::create(['nombre' => 'Bird-dog']);

    $respuesta = $this->actingAs($this->entrenador)
        ->get('/ejercicios?buscar=bird', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertHeader('Vary', 'X-Requested-With')
        ->assertSee('Bird-dog')
        ->assertDontSee('Sentadilla goblet');

    // Sin layout ni formulario de filtros: solo el trozo que sustituye el JavaScript.
    expect($respuesta->getContent())->not->toContain('<html')
        ->and($respuesta->getContent())->not->toContain('id="filtros"');
});

test('sin javascript la busqueda devuelve la pagina completa', function () {
    $this->actingAs($this->entrenador)->get('/ejercicios?buscar=goblet')
        ->assertOk()
        ->assertSee('<html', false)
        ->assertSee('id="filtros"', false)
        ->assertSee('id="resultados"', false)
        ->assertSee('Sentadilla goblet');
});
