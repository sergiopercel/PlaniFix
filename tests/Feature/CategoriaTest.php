<?php

use App\Enums\GrupoCategoria;
use App\Enums\TipoTrabajo;
use App\Models\Categoria;
use App\Models\Ejercicio;
use Database\Seeders\CategoriaSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(CategoriaSeeder::class);
    $this->ejercicio = Ejercicio::create(['nombre' => 'Bird-dog', 'zona_articular' => 'lumbopelvico']);
});

test('el seeder crea las 23 categorias y no las duplica si se ejecuta otra vez', function () {
    $this->seed(CategoriaSeeder::class);

    expect(Categoria::count())->toBe(23)
        ->and(Categoria::where('grupo', GrupoCategoria::Region)->count())->toBe(12)
        ->and(Categoria::where('grupo', GrupoCategoria::Movimiento)->count())->toBe(5)
        ->and(Categoria::where('grupo', GrupoCategoria::Otros)->count())->toBe(6)
        ->and(Categoria::firstWhere('nombre', 'Hombros')->grupo)->toBe(GrupoCategoria::Region);
});

test('un ejercicio puede estar en una region y en un movimiento a la vez, cada una con su tipo', function () {
    $lumbopelvica = Categoria::firstWhere('nombre', 'Lumbopélvica');
    $core = Categoria::firstWhere('nombre', 'CORE');

    $this->ejercicio->categorias()->attach([
        $lumbopelvica->id => ['tipo' => TipoTrabajo::Estabilidad->value],
        $core->id => ['tipo' => TipoTrabajo::Estabilidad->value],
    ]);

    $categorias = $this->ejercicio->fresh()->categorias;
    expect($categorias->pluck('nombre')->sort()->values()->all())->toBe(['CORE', 'Lumbopélvica'])
        ->and(TipoTrabajo::from($categorias->first()->pivot->tipo)->etiqueta())->toBe('Estabilidad')
        ->and($core->ejercicios()->count())->toBe(1);
});

test('un ejercicio no puede estar dos veces en la misma categoria', function () {
    $hombros = Categoria::firstWhere('nombre', 'Hombros');
    $this->ejercicio->categorias()->attach($hombros->id, ['tipo' => 'movilidad']);

    expect(fn () => $this->ejercicio->categorias()->attach($hombros->id, ['tipo' => 'fuerza']))
        ->toThrow(QueryException::class);
});

test('borrar un ejercicio borra sus clasificaciones pero no las categorias', function () {
    $this->ejercicio->categorias()->attach(Categoria::firstWhere('nombre', 'CORE')->id, ['tipo' => 'fuerza']);

    $this->ejercicio->delete();

    expect(DB::table('categoria_ejercicio')->count())->toBe(0)
        ->and(Categoria::count())->toBe(23);
});

test('no se puede borrar una categoria que esta clasificando ejercicios', function () {
    $core = Categoria::firstWhere('nombre', 'CORE');
    $this->ejercicio->categorias()->attach($core->id, ['tipo' => 'fuerza']);

    expect(fn () => $core->delete())->toThrow(QueryException::class);
    expect(Categoria::find($core->id))->not->toBeNull();
});

test('el tipo de trabajo solo admite los valores definidos', function () {
    expect(fn () => $this->ejercicio->categorias()->attach(Categoria::first()->id, ['tipo' => 'inventado']))
        ->toThrow(QueryException::class);
});
