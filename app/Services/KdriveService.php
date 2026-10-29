<?php

namespace App\Services;

use App\Exceptions\KdriveException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Lectura de la estructura de carpetas de kDrive (API v3 de Infomaniak):
 *
 *   Raíz → "SESIONES <ENTRENADOR>" → carpeta de cada alumno
 *                                  → carpeta de inactivos → carpeta de cada alumno archivado
 *
 * Solo lee: no modifica nada en kDrive ni en la base de datos.
 */
class KdriveService
{
    /** La API devuelve 10 elementos por página si no se indica otra cosa. */
    private const LIMITE_POR_PAGINA = 1000;

    private const TIMEOUT_SEGUNDOS = 15;

    private ?string $baseUrl;

    private ?string $token;

    private ?string $driveId;

    private ?string $carpetaRaizId;

    private string $marcaCarpetaEntrenador;

    /** @var list<string> en minúsculas */
    private array $carpetasInactivos;

    public function __construct()
    {
        $config = config('services.kdrive');

        $this->baseUrl = $config['base_url'] ?? null;
        $this->token = $config['token'] ?? null;
        $this->driveId = $config['drive_id'] ?? null;
        $this->carpetaRaizId = $config['root_folder_id'] ?? null;
        $this->marcaCarpetaEntrenador = $config['marca_carpeta_entrenador'] ?? 'SESIONES';
        $this->carpetasInactivos = array_map(
            fn (string $nombre) => mb_strtolower(trim($nombre)),
            $config['carpetas_inactivos'] ?? []
        );
    }

    /**
     * Carpetas de entrenadores de la raíz (las que contienen la marca, p. ej. "SESIONES").
     *
     * @return list<array{id: int, nombre: string}>
     */
    public function obtenerCarpetasEntrenadores(): array
    {
        $carpetas = [];

        foreach ($this->listarSubcarpetas($this->carpetaRaizId) as $carpeta) {
            if (mb_stripos($carpeta['name'], $this->marcaCarpetaEntrenador) !== false) {
                $carpetas[] = ['id' => $carpeta['id'], 'nombre' => trim($carpeta['name'])];
            }
        }

        return $carpetas;
    }

    /**
     * Todos los alumnos de todos los entrenadores, incluidos los archivados (activo = false).
     *
     * @return list<array{kdrive_folder_id: int, nombre: string, carpeta_entrenador_id: int, activo: bool}>
     */
    public function obtenerAlumnos(): array
    {
        $alumnos = [];

        foreach ($this->obtenerCarpetasEntrenadores() as $entrenador) {
            foreach ($this->listarSubcarpetas($entrenador['id']) as $carpeta) {
                if (! $this->esCarpetaInactivos($carpeta['name'])) {
                    $alumnos[] = $this->formatearAlumno($carpeta, $entrenador['id'], true);

                    continue;
                }

                foreach ($this->listarSubcarpetas($carpeta['id']) as $archivado) {
                    $alumnos[] = $this->formatearAlumno($archivado, $entrenador['id'], false);
                }
            }
        }

        return $alumnos;
    }

    private function esCarpetaInactivos(string $nombre): bool
    {
        return in_array(mb_strtolower(trim($nombre)), $this->carpetasInactivos, true);
    }

    private function formatearAlumno(array $carpeta, int $carpetaEntrenadorId, bool $activo): array
    {
        return [
            'kdrive_folder_id' => $carpeta['id'],
            'nombre' => trim($carpeta['name']),
            'carpeta_entrenador_id' => $carpetaEntrenadorId,
            'activo' => $activo,
        ];
    }

    /**
     * Subcarpetas directas de una carpeta (ignora archivos), recorriendo todas las páginas.
     * La API pagina con un cursor: mientras "has_more" sea true, se pide la página siguiente.
     *
     * @throws KdriveException
     */
    private function listarSubcarpetas(int|string|null $carpetaId): array
    {
        $this->comprobarConfiguracion();

        $subcarpetas = [];
        $cursor = null;

        do {
            $parametros = ['limit' => self::LIMITE_POR_PAGINA];
            if ($cursor) {
                $parametros['cursor'] = $cursor;
            }

            try {
                $respuesta = Http::withToken($this->token)
                    ->timeout(self::TIMEOUT_SEGUNDOS)
                    ->get("{$this->baseUrl}/{$this->driveId}/files/{$carpetaId}/files", $parametros);
            } catch (ConnectionException $e) {
                Log::error('kDrive: sin conexión', ['carpeta' => $carpetaId, 'error' => $e->getMessage()]);
                throw KdriveException::sinConexion($e);
            }

            if ($respuesta->failed()) {
                Log::error('kDrive: respuesta con error', ['carpeta' => $carpetaId, 'estado' => $respuesta->status(), 'cuerpo' => $respuesta->body()]);
                throw KdriveException::respuestaFallida($respuesta->status());
            }

            foreach ($respuesta->json('data') ?? [] as $elemento) {
                if (($elemento['type'] ?? null) === 'dir') {
                    $subcarpetas[] = $elemento;
                }
            }

            $cursor = $respuesta->json('cursor');
        } while ($respuesta->json('has_more') && $cursor);

        return $subcarpetas;
    }

    /**
     * @throws KdriveException
     */
    private function comprobarConfiguracion(): void
    {
        if (empty($this->baseUrl) || empty($this->token) || empty($this->driveId) || empty($this->carpetaRaizId)) {
            throw KdriveException::sinConfigurar();
        }
    }
}
