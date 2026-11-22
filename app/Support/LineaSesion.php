<?php

namespace App\Support;

/**
 * Una línea de una sesión ya repartida: lo que irá en una celda del Excel (columna A o E).
 * Inmutable (readonly): se calcula a partir de los huecos y no se modifica después.
 */
final readonly class LineaSesion
{
    public function __construct(
        public string $texto,
        public bool $negrita = false,
    ) {}

    public static function blanca(): self
    {
        return new self('');
    }

    public function esBlanca(): bool
    {
        return $this->texto === '';
    }
}
