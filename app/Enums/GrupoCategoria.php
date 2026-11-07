<?php

namespace App\Enums;

/**
 * Grupo al que pertenece una categoría (columna "grupo" de categorias).
 */
enum GrupoCategoria: string
{
    case Region = 'region';
    case Movimiento = 'movimiento';
    case Otros = 'otros';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Region => 'Región anatómica',
            self::Movimiento => 'Movimiento',
            self::Otros => 'Otros',
        };
    }
}
