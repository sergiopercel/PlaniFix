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
            403 => 'El token de kDrive no tiene permiso para leer esta carpeta.',
            404 => 'No se encuentra el drive o la carpeta en kDrive: revisa KDRIVE_ID y KDRIVE_ALUMNOS_FOLDER_ID.',
            429 => 'Se han hecho demasiadas peticiones a kDrive. Espera un momento e inténtalo de nuevo.',
            default => "kDrive ha respondido con un error ({$estado}). Inténtalo de nuevo más tarde.",
        };

        return new self($mensaje, $estado);
    }
}
