<?php

namespace App\Support;

/**
 * Imagen del centro (config/planifix.php → marca). Si un archivo no está configurado o no existe,
 * devuelve el de la imagen neutra de PlaniFix, que sí está en el repositorio.
 */
class Marca
{
    private const POR_DEFECTO = [
        'logo' => 'img/planifix-logo.svg',
        'logo_acceso' => 'img/planifix-logo.svg',
        'favicon' => 'img/planifix-icono.svg',
        'icono_app' => 'img/planifix-icono.svg',
    ];

    public static function nombre(): string
    {
        return config('planifix.marca.nombre') ?: 'PlaniFix';
    }

    /**
     * URL pública de un archivo de la marca: 'logo', 'logo_acceso', 'favicon' o 'icono_app'.
     */
    public static function url(string $archivo): string
    {
        $ruta = config("planifix.marca.{$archivo}");

        if (! $ruta || ! is_file(public_path($ruta))) {
            $ruta = self::POR_DEFECTO[$archivo];
        }

        return asset($ruta);
    }
}
