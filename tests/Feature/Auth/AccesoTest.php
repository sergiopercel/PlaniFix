<?php

use App\Models\User;

// Sin recuperación de contraseña por email ni verificación de email: no hay servidor de correo en la red local
// del centro, y es el administrador quien da de alta a los usuarios y restablece su contraseña.

test('no existe la recuperacion de contrasena por email', function () {
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password', ['email' => 'alguien@example.com'])->assertNotFound();
    $this->get('/reset-password/token-cualquiera')->assertNotFound();
    $this->post('/reset-password', [])->assertNotFound();
});

test('no existe la verificacion de email', function () {
    $usuario = User::factory()->unverified()->create();

    $this->actingAs($usuario)->get('/verify-email')->assertNotFound();
    $this->actingAs($usuario)->post('/email/verification-notification')->assertNotFound();
});

test('un usuario sin email verificado puede usar la aplicacion', function () {
    $usuario = User::factory()->unverified()->create();

    $this->actingAs($usuario)->get('/dashboard')->assertOk();
});

test('el login explica a quien pedir una contrasena olvidada', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Pídele al coordinador que te la restablezca')
        ->assertDontSee('forgot-password');
});

test('la raiz lleva al panel y sin sesion acaba en el login', function () {
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect('/login');
});
