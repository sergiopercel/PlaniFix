<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cuenta de administrador inicial
    |--------------------------------------------------------------------------
    |
    | Datos con los que el seeder crea al administrador (coordinador). El resto
    | de usuarios (entrenadores) los da de alta el administrador desde la app.
    |
    */

    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrador'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
