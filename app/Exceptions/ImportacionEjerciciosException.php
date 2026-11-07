<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * El Excel de ejercicios tiene errores: no se ha importado nada. Contiene todos los errores encontrados.
 */
class ImportacionEjerciciosException extends RuntimeException
{
    /**
     * @param  list<string>  $errores
     */
    public function __construct(public readonly array $errores)
    {
        parent::__construct('El Excel de ejercicios tiene '.count($errores).' error(es).');
    }
}
