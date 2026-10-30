<?php

use App\Models\User;

// El registro público está desactivado: los entrenadores los da de alta el administrador.

test('la pantalla de registro no existe', function () {
    $this->get('/register')->assertNotFound();
});

test('no se pueden crear cuentas desde fuera de la aplicacion', function () {
    $this->post('/register', [
        'name' => 'Intruso',
        'email' => 'intruso@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::count())->toBe(0);
});
