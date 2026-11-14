<?php

namespace App\Enums;

/**
 * Tipo de hueco (columna "tipo" de huecos).
 */
enum TipoHueco: string
{
    /** Lista de ejercicios del catálogo que rotan por las sesiones. */
    case Ejercicios = 'ejercicios';

    /** El mismo texto libre en todas las sesiones (p. ej. "Circuito: todos los ejercicios seguidos"). */
    case Texto = 'texto';

    /** Línea vacía en todas las sesiones (parejas, tríos, separar un circuito...). */
    case Blanco = 'blanco';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Ejercicios => 'Ejercicios',
            self::Texto => 'Texto fijo',
            self::Blanco => 'Línea en blanco',
        };
    }
}
