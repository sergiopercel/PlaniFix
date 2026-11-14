<?php

namespace App\Enums;

/**
 * Parte de la sesión a la que pertenece un hueco (columna "parte" de huecos).
 */
enum ParteSesion: string
{
    case Activacion = 'activacion';
    case Principal = 'principal';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Activacion => 'Activación',
            self::Principal => 'Parte principal',
        };
    }
}
