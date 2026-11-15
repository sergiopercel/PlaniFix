<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'kdrive' => [
        'base_url' => env('KDRIVE_BASE_URL', 'https://api.infomaniak.com/3/drive'),
        'token' => env('KDRIVE_API_TOKEN'),
        'drive_id' => env('KDRIVE_ID'),
        'root_folder_id' => env('KDRIVE_ALUMNOS_FOLDER_ID'),

        // Salvaguarda para el desarrollo: si se indica la carpeta de un entrenador de pruebas, la aplicación
        // solo escribe en los Excel de los alumnos de esa carpeta. Vacía = se puede escribir en cualquiera.
        'carpeta_pruebas' => env('KDRIVE_CARPETA_PRUEBAS'),

        // Solo las carpetas de la raíz cuyo nombre contiene este texto son de entrenadores
        // (así se ignoran otras como "BIBLIOGRAFÍA").
        'marca_carpeta_entrenador' => 'SESIONES',

        // Carpetas (dentro de cada entrenador) donde se archivan los alumnos que ya no entrenan.
        // Cada entrenador la nombra a su manera; la comparación no distingue mayúsculas.
        'carpetas_inactivos' => [
            '_NO ENTRENAN',
            '_YA NO ENTRENAN',
            'ZPROGRAMACIONES ANTIGUAS',
            'A Ya no entrenan',
        ],
    ],

];
