<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Problemas al leer o escribir el Excel de planificación de un alumno.
 * El mensaje está pensado para mostrarse al entrenador.
 */
class ExcelPlanificacionException extends RuntimeException
{
    public static function noSePuedeAbrir(): self
    {
        return new self('No se ha podido abrir el Excel de planificación: el archivo no es un .xlsx válido.');
    }

    public static function faltaLaSemana(int $semana): self
    {
        return new self("El Excel no tiene la hoja «Semana {$semana}».");
    }

    public static function sesionFueraDeLaHoja(int $sesion): self
    {
        return new self("La hoja de cada semana no tiene sitio para una sesión {$sesion}.");
    }

    public static function noSePuedeGuardar(): self
    {
        return new self('No se han podido guardar los cambios en el Excel de planificación.');
    }
}
