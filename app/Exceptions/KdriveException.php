<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Error al comunicarse con la API de kDrive. Su mensaje está pensado para mostrarse al usuario.
 */
class KdriveException extends RuntimeException
{
    public static function sinConfigurar(): self
    {
        return new self('kDrive no está configurado: revisa KDRIVE_API_TOKEN, KDRIVE_ID y KDRIVE_ALUMNOS_FOLDER_ID en el archivo .env.');
    }

    public static function sinConexion(Throwable $previa): self
    {
        return new self('No se ha podido conectar con kDrive. Comprueba la conexión a internet e inténtalo de nuevo.', 0, $previa);
    }

    public static function respuestaFallida(int $estado): self
    {
        $mensaje = match ($estado) {
            401 => 'kDrive ha rechazado el token de acceso: revisa KDRIVE_API_TOKEN en el archivo .env.',
            403 => 'El token de kDrive no tiene permiso para hacer esta operación.',
            404 => 'No se encuentra el drive, la carpeta o el archivo en kDrive: revisa KDRIVE_ID y KDRIVE_ALUMNOS_FOLDER_ID.',
            429 => 'Se han hecho demasiadas peticiones a kDrive. Espera un momento e inténtalo de nuevo.',
            default => "kDrive ha respondido con un error ({$estado}). Inténtalo de nuevo más tarde.",
        };

        return new self($mensaje, $estado);
    }

    /**
     * kDrive responde 403 tanto si falta permiso como si el archivo está bloqueado: este caso se distingue
     * por el código "lock_error" del cuerpo. OnlyOffice bloquea el Excel mientras está abierto (hasta 2 horas
     * si no se entera de que se ha cerrado).
     */
    public static function excelBloqueado(): self
    {
        return new self('El Excel está abierto en kDrive (OnlyOffice) y no se puede escribir. Cierra todas las pestañas o dispositivos donde esté abierto, espera un par de minutos y vuelve a intentarlo. Si sigue bloqueado, kDrive lo libera solo como mucho en 2 horas.', 403);
    }

    public static function alumnoSinCarpeta(): self
    {
        return new self('El alumno no tiene una carpeta de kDrive asociada: sincroniza los alumnos.');
    }

    public static function sinExcel(): self
    {
        return new self('No hay ningún Excel (.xlsx) en la carpeta del alumno en kDrive.');
    }

    /**
     * @param  list<string>  $nombres
     */
    public static function variosExcel(array $nombres): self
    {
        return new self('Hay varios Excel en la carpeta del alumno en kDrive ('.implode(', ', $nombres).'): deja solo el de planificación.');
    }

    public static function escrituraFueraDePruebas(): self
    {
        return new self('La aplicación está configurada para escribir solo en la carpeta de pruebas de kDrive (KDRIVE_CARPETA_PRUEBAS) y este alumno no está en ella.');
    }
}
