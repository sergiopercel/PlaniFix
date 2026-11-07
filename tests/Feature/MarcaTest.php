<?php

use App\Support\Marca;
use Illuminate\Support\Facades\File;

afterEach(function () {
    File::delete(public_path('logo-de-prueba.png'));
});

test('sin configurar se usa la imagen neutra de planifix', function () {
    config(['planifix.marca' => []]);

    expect(Marca::nombre())->toBe('PlaniFix')
        ->and(Marca::url('logo'))->toEndWith('img/planifix-logo.svg')
        ->and(Marca::url('favicon'))->toEndWith('img/planifix-icono.svg');
});

test('si el archivo configurado no existe se usa la imagen neutra', function () {
    config(['planifix.marca.logo' => 'marca/no-existe.png']);

    expect(Marca::url('logo'))->toEndWith('img/planifix-logo.svg');
});

test('si el archivo configurado existe se usa el del centro', function () {
    File::put(public_path('logo-de-prueba.png'), 'imagen');
    config(['planifix.marca.logo' => 'logo-de-prueba.png', 'planifix.marca.nombre' => 'Centro de prueba']);

    expect(Marca::url('logo'))->toEndWith('logo-de-prueba.png')
        ->and(Marca::nombre())->toBe('Centro de prueba');
});

test('las paginas usan el nombre y el favicon de la marca', function () {
    config(['planifix.marca.nombre' => 'Centro de prueba']);

    $this->get('/login')
        ->assertSee('<title>Centro de prueba</title>', false)
        ->assertSee('img/planifix-icono.svg', false);
});
