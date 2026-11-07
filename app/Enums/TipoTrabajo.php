<?php

namespace App\Enums;

/**
 * Tipo de trabajo de un ejercicio dentro de una categoría (columna "tipo" de categoria_ejercicio).
 */
enum TipoTrabajo: string
{
    case Movilidad = 'movilidad';
    case Estabilidad = 'estabilidad';
    case Fuerza = 'fuerza';
    case MovilidadEscapular = 'movilidad_escapular';
    case EstabilidadEscapular = 'estabilidad_escapular';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Movilidad => 'Movilidad',
            self::Estabilidad => 'Estabilidad',
            self::Fuerza => 'Fuerza',
            self::MovilidadEscapular => 'Movilidad escapular',
            self::EstabilidadEscapular => 'Estabilidad escapular',
        };
    }
}
