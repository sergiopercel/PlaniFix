<?php

namespace App\Services;

use App\Exceptions\KdriveException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Comunicación con kDrive (API de Infomaniak).
 *
 * Estructura de carpetas:
 *
 *   Raíz → "SESIONES <ENTRENADOR>" → carpeta de cada alumno → su Excel de planificación
 *                                  → carpeta de inactivos → carpeta de cada alumno archivado
 *
 * Lectura: carpetas de entrenadores y alumnos, Excel de un alumno y descarga de archivos.
 * Escritura: SOLO subirVersion(), que sube una nueva versión de un archivo (kDrive conserva las anteriores).
 */
class KdriveService
{
    /** La API devuelve 10 elementos por página si no se indica otra cosa. */
    private const LIMITE_POR_PAGINA = 1000;

    private const TIMEOUT_SEGUNDOS = 15;

    /** Descargar o subir un Excel tarda más que pedir una lista. */
    private const TIMEOUT_ARCHIVOS = 60;

    private ?string $baseUrl;

    private ?string $token;

    private ?string $driveId;

    private ?string $carpetaRaizId;

    private ?string $carpetaPruebas;

    private string $marcaCarpetaEntrenador;

    /** @var list<string> en minúsculas */
    private array $carpetasInactivos;

    public function __construct()
    {
        $config = config('services.kdrive');

        $this->baseUrl = isset($config['base_url']) ? rtrim($config['base_url'], '/') : null;
        $this->token = $config['token'] ?? null;
        $this->driveId = $config['drive_id'] ?? null;
        $this->carpetaRaizId = $config['root_folder_id'] ?? null;
        $this->carpetaPruebas = ($config['carpeta_pruebas'] ?? null) ?: null;
        $this->marcaCarpetaEntrenador = $config['marca_carpeta_entrenador'] ?? 'SESIONES';
        $this->carpetasInactivos = array_map(
            fn (string $nombre) => mb_strtolower(trim($nombre)),
            $config['carpetas_inactivos'] ?? []
        );
    }

    // ---------------------------------------------------------------------------------------------------------
    // Carpetas de entrenadores y alumnos
    // ---------------------------------------------------------------------------------------------------------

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

    // ---------------------------------------------------------------------------------------------------------
    // Excel de planificación de un alumno
    // ---------------------------------------------------------------------------------------------------------

    /**
     * Excel de planificación de la carpeta de un alumno. Tiene que haber exactamente uno: si hay varios no se
     * elige ninguno, porque escribir en el archivo equivocado sería peor que no escribir.
     *
     * @return array{id: int, nombre: string, modificado: int}
     *
     * @throws KdriveException
     */
    public function excelDelAlumno(int|string $carpetaAlumnoId): array
    {
        $exceles = [];

        foreach ($this->listar($carpetaAlumnoId) as $elemento) {
            // "~$" es el archivo temporal que crea Excel mientras tiene abierto un libro
            if (($elemento['type'] ?? null) === 'file'
                && str_ends_with(mb_strtolower($elemento['name']), '.xlsx')
                && ! str_starts_with($elemento['name'], '~$')) {
                $exceles[] = $elemento;
            }
        }

        return match (count($exceles)) {
            0 => throw KdriveException::sinExcel(),
            1 => $this->formatearArchivo($exceles[0]),
            default => throw KdriveException::variosExcel(array_column($exceles, 'name')),
        };
    }

    /**
     * Datos actuales de un archivo (sirve para saber si ha cambiado desde que se descargó).
     *
     * @return array{id: int, nombre: string, modificado: int}
     *
     * @throws KdriveException
     */
    public function archivo(int|string $archivoId): array
    {
        return $this->formatearArchivo($this->pedir('GET', "/files/{$archivoId}")->json('data') ?? []);
    }

    /**
     * Bloqueo del archivo, si lo tiene. OnlyOffice bloquea el Excel mientras alguien lo tiene abierto en kDrive
     * (y a veces hasta 2 horas si no se entera de que se ha cerrado); mientras dura, kDrive no deja subir versiones.
     *
     * @return array{desde: int, hasta: int}|null fechas en segundos (formato Unix); null si no está bloqueado
     *
     * @throws KdriveException
     */
    public function bloqueo(int|string $archivoId): ?array
    {
        $bloqueo = $this->pedir('GET', "/files/{$archivoId}", ['with' => 'lock'])->json('data.lock') ?? [];
        $desde = $bloqueo['locked_at'] ?? null;
        $hasta = $bloqueo['unlocked_at'] ?? null;

        // Un bloqueo ya caducado no impide escribir
        if ($desde === null || ($hasta !== null && $hasta <= now()->getTimestamp())) {
            return null;
        }

        return ['desde' => (int) $desde, 'hasta' => (int) $hasta];
    }

    /**
     * Descarga un archivo de kDrive y lo guarda en $rutaDestino.
     *
     * @throws KdriveException
     */
    public function descargar(int|string $archivoId, string $rutaDestino): void
    {
        // La descarga está en la versión 2 de la API; el resto de operaciones, en la 3
        $respuesta = $this->pedir('GET', "/files/{$archivoId}/download", version: 2, timeout: self::TIMEOUT_ARCHIVOS);

        file_put_contents($rutaDestino, $respuesta->body());
    }

    /**
     * Sube $rutaLocal como NUEVA VERSIÓN del archivo $nombre de la carpeta. El archivo conserva su identificador
     * y kDrive guarda la versión anterior en su historial, así que la escritura se puede deshacer desde kDrive.
     *
     * @return array{id: int, nombre: string, modificado: int}
     *
     * @throws KdriveException
     */
    public function subirVersion(int|string $carpetaId, string $nombre, string $rutaLocal): array
    {
        $this->comprobarEscrituraPermitida($carpetaId);

        $contenido = file_get_contents($rutaLocal);

        $respuesta = $this->pedir('POST', '/upload', [
            'directory_id' => $carpetaId,
            'file_name' => $nombre,
            'total_size' => strlen($contenido),
            'conflict' => 'version',
        ], cuerpo: $contenido, timeout: self::TIMEOUT_ARCHIVOS);

        return $this->formatearArchivo($respuesta->json('data') ?? []);
    }

    /**
     * Salvaguarda para el desarrollo: con KDRIVE_CARPETA_PRUEBAS definida solo se escribe en carpetas de alumnos
     * que estén dentro de la carpeta del entrenador de pruebas. Se comprueba contra kDrive (no contra la base de
     * datos) para que un dato equivocado en la aplicación no pueda saltársela.
     *
     * @throws KdriveException
     */
    private function comprobarEscrituraPermitida(int|string $carpetaId): void
    {
        if ($this->carpetaPruebas === null) {
            return;
        }

        $carpeta = $this->pedir('GET', "/files/{$carpetaId}")->json('data') ?? [];

        if ((string) ($carpeta['parent_id'] ?? '') !== $this->carpetaPruebas) {
            throw KdriveException::escrituraFueraDePruebas();
        }
    }

    // ---------------------------------------------------------------------------------------------------------
    // Peticiones
    // ---------------------------------------------------------------------------------------------------------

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

    private function formatearArchivo(array $archivo): array
    {
        return [
            'id' => (int) ($archivo['id'] ?? 0),
            'nombre' => (string) ($archivo['name'] ?? ''),
            'modificado' => (int) ($archivo['last_modified_at'] ?? 0),   // fecha en segundos (formato Unix)
        ];
    }

    /**
     * Subcarpetas directas de una carpeta (ignora los archivos).
     *
     * @throws KdriveException
     */
    private function listarSubcarpetas(int|string|null $carpetaId): array
    {
        return array_values(array_filter($this->listar($carpetaId), fn (array $elemento) => ($elemento['type'] ?? null) === 'dir'));
    }

    /**
     * Carpetas y archivos directos de una carpeta, recorriendo todas las páginas.
     * La API pagina con un cursor: mientras "has_more" sea true, se pide la página siguiente.
     *
     * @throws KdriveException
     */
    private function listar(int|string|null $carpetaId): array
    {
        $elementos = [];
        $cursor = null;

        do {
            $parametros = ['limit' => self::LIMITE_POR_PAGINA];
            if ($cursor) {
                $parametros['cursor'] = $cursor;
            }

            $respuesta = $this->pedir('GET', "/files/{$carpetaId}/files", $parametros);

            array_push($elementos, ...($respuesta->json('data') ?? []));

            $cursor = $respuesta->json('cursor');
        } while ($respuesta->json('has_more') && $cursor);

        return $elementos;
    }

    /**
     * Hace una petición a la API y convierte los fallos en una KdriveException con un mensaje para el usuario.
     * Todas las peticiones pasan por aquí: un solo sitio para el token, los tiempos de espera y los errores.
     *
     * @param  string  $ruta  a partir del identificador del drive, p. ej. "/files/123/files"
     * @param  string|null  $cuerpo  contenido binario (para subir un archivo); los parámetros van entonces en la URL
     *
     * @throws KdriveException
     */
    private function pedir(string $metodo, string $ruta, array $parametros = [], ?string $cuerpo = null, int $version = 3, int $timeout = self::TIMEOUT_SEGUNDOS): Response
    {
        $this->comprobarConfiguracion();

        // La URL configurada es la de la versión 3 (".../3/drive"); la descarga usa la 2
        $base = $version === 3 ? $this->baseUrl : preg_replace('#/3/drive$#', "/{$version}/drive", $this->baseUrl);
        $url = "{$base}/{$this->driveId}{$ruta}";

        try {
            $peticion = Http::withToken($this->token)->timeout($timeout);

            $respuesta = $metodo === 'GET'
                ? $peticion->get($url, $parametros)
                : $peticion->withBody($cuerpo ?? '', 'application/octet-stream')->post($url.'?'.http_build_query($parametros));
        } catch (ConnectionException $e) {
            Log::error('kDrive: sin conexión', ['ruta' => $ruta, 'error' => $e->getMessage()]);
            throw KdriveException::sinConexion($e);
        }

        if ($respuesta->failed()) {
            // Del cuerpo solo se guarda el principio: puede ser el contenido de un archivo
            Log::error('kDrive: respuesta con error', ['ruta' => $ruta, 'estado' => $respuesta->status(), 'cuerpo' => mb_substr($respuesta->body(), 0, 500)]);

            throw $respuesta->json('error.code') === 'lock_error'
                ? KdriveException::excelBloqueado()
                : KdriveException::respuestaFallida($respuesta->status());
        }

        return $respuesta;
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
