<?php

namespace App\Support;

/**
 * Una sesión ya repartida, tal como se escribirá en la hoja "Semana N" del Excel del alumno.
 */
final readonly class SesionPlanificada
{
    /**
     * @param  int  $semana  número de la hoja "Semana N"
     * @param  int  $sesion  bloque de la hoja (1-5)
     * @param  array<int, LineaSesion>  $activacion  líneas de la columna A, indexadas por línea (desde 1)
     * @param  array<int, LineaSesion>  $principal  líneas de la columna E, indexadas por línea (desde 1)
     */
    public function __construct(
        public int $semana,
        public int $sesion,
        public array $activacion,
        public array $principal,
    ) {}
}
