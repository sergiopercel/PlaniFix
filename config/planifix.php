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

    /*
    |--------------------------------------------------------------------------
    | Imagen del centro
    |--------------------------------------------------------------------------
    |
    | Rutas relativas a public/. Los archivos del centro van en public/marca/,
    | que NO se sube al repositorio (confidencialidad). Si no se configuran o el
    | archivo no existe, se usa la imagen neutra de PlaniFix (public/img/).
    | El color principal se configura con VITE_MARCA_COLOR_PRIMARIO (se aplica al compilar).
    |
    */

    'marca' => [
        'nombre' => env('MARCA_NOMBRE', 'PlaniFix'),
        'logo' => env('MARCA_LOGO'),                 // barra de navegación (horizontal, fondo transparente)
        'logo_acceso' => env('MARCA_LOGO_ACCESO'),   // pantalla de inicio de sesión
        'favicon' => env('MARCA_FAVICON'),           // icono de la pestaña (32x32)
        'icono_app' => env('MARCA_ICONO_APP'),       // icono al añadir a la pantalla de inicio de una tablet (180x180)
    ],

];
