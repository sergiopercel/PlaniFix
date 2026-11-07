<?php

namespace App\Services;

use App\Enums\GrupoCategoria;
use App\Enums\TipoTrabajo;
use App\Exceptions\ImportacionEjerciciosException;
use App\Models\Categoria;
use App\Models\Ejercicio;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Importa el catálogo de ejercicios desde el Excel de revisión:
 *
 *   Hoja "Ejercicios":     A Nº | B Nombre original | C Nombre final | D ¿Incluir? (Sí/No)
 *   Hoja "Clasificación":  A Nº | B Ejercicio (fórmula) | C Categoría | D Tipo de trabajo
 *
 * Primero valida TODO el archivo; si hay algún error no guarda nada. Los ejercicios que ya existen
 * (mismo nombre) no se modifican: tras la importación la aplicación es la referencia del catálogo.
 */
class ImportadorEjercicios
{
    private const HOJA_EJERCICIOS = 'Ejercicios';

    private const HOJA_CLASIFICACION = 'Clasificación';

    /**
     * @return array{creados: list<string>, existentes: list<string>, descartados: int, clasificaciones: int, sin_region: list<string>}
     *
     * @throws ImportacionEjerciciosException si el archivo tiene errores (no se guarda nada)
     */
    public function importar(string $ruta, bool $simular = false): array
    {
        $lector = IOFactory::createReaderForFile($ruta);
        $lector->setReadDataOnly(true);
        $libro = $lector->load($ruta);

        $errores = [];
        $hojaEjercicios = $libro->getSheetByName(self::HOJA_EJERCICIOS);
        $hojaClasificacion = $libro->getSheetByName(self::HOJA_CLASIFICACION);

        if (! $hojaEjercicios || ! $hojaClasificacion) {
            throw new ImportacionEjerciciosException(['El archivo debe tener las hojas "'.self::HOJA_EJERCICIOS.'" y "'.self::HOJA_CLASIFICACION.'".']);
        }

        [$ejercicios, $descartados] = $this->leerEjercicios($hojaEjercicios, $errores);
        $clasificacion = $this->leerClasificacion($hojaClasificacion, $ejercicios, $descartados, $errores);

        if ($errores !== []) {
            throw new ImportacionEjerciciosException($errores);
        }

        $resultado = [
            'creados' => [],
            'existentes' => [],
            'descartados' => count($descartados),
            'clasificaciones' => 0,
            'sin_region' => [],
        ];

        $categoriasDeRegion = Categoria::where('grupo', GrupoCategoria::Region)->pluck('id')->all();

        foreach ($ejercicios as $n => $nombre) {
            $asignadas = $clasificacion[$n] ?? [];
            if (array_intersect(array_keys($asignadas), $categoriasDeRegion) === []) {
                $resultado['sin_region'][] = $nombre;
            }
        }

        if ($simular) {
            // Misma comprobación de "ya existe" que al guardar, pero sin escribir nada.
            $existentes = Ejercicio::whereIn('nombre', array_values($ejercicios))->pluck('nombre')->map(fn ($n) => mb_strtolower($n))->all();
            foreach ($ejercicios as $n => $nombre) {
                $clave = in_array(mb_strtolower($nombre), $existentes, true) ? 'existentes' : 'creados';
                $resultado[$clave][] = $nombre;
                if ($clave === 'creados') {
                    $resultado['clasificaciones'] += count($clasificacion[$n] ?? []);
                }
            }

            return $resultado;
        }

        DB::transaction(function () use ($ejercicios, $clasificacion, &$resultado) {
            foreach ($ejercicios as $n => $nombre) {
                if (Ejercicio::where('nombre', $nombre)->exists()) {
                    $resultado['existentes'][] = $nombre;

                    continue;
                }

                $ejercicio = Ejercicio::create(['nombre' => $nombre]);
                $ejercicio->categorias()->attach($clasificacion[$n] ?? []);

                $resultado['creados'][] = $nombre;
                $resultado['clasificaciones'] += count($clasificacion[$n] ?? []);
            }
        });

        return $resultado;
    }

    /**
     * @return array{0: array<int, string>, 1: list<int>} [Nº => nombre final de los incluidos, Nºs descartados]
     */
    private function leerEjercicios(Worksheet $hoja, array &$errores): array
    {
        $ejercicios = [];
        $descartados = [];
        $nombresVistos = [];

        foreach ($this->filas($hoja, 'D') as $fila => [$n, $original, $final, $incluir]) {
            $nombre = trim((string) ($final ?: $original));

            if ($n === null && $nombre === '') {
                continue; // fila vacía
            }
            if (! is_numeric($n)) {
                $errores[] = "Ejercicios, fila {$fila}: falta el Nº o no es un número.";

                continue;
            }

            $n = (int) $n;
            if (isset($ejercicios[$n]) || in_array($n, $descartados, true)) {
                $errores[] = "Ejercicios, fila {$fila}: el Nº {$n} está repetido.";

                continue;
            }
            if (mb_strtolower(trim((string) $incluir)) === 'no') {
                $descartados[] = $n;

                continue;
            }
            if ($nombre === '') {
                $errores[] = "Ejercicios, fila {$fila}: el ejercicio Nº {$n} no tiene nombre.";

                continue;
            }
            if (mb_strlen($nombre) > 150) {
                $errores[] = "Ejercicios, fila {$fila}: el nombre del Nº {$n} supera los 150 caracteres.";

                continue;
            }

            $clave = mb_strtolower($nombre);
            if (isset($nombresVistos[$clave])) {
                $errores[] = "Ejercicios, fila {$fila}: el nombre \"{$nombre}\" ya lo tiene el Nº {$nombresVistos[$clave]} (los nombres no se pueden repetir; marca uno con ¿Incluir? = No).";

                continue;
            }

            $nombresVistos[$clave] = $n;
            $ejercicios[$n] = $nombre;
        }

        return [$ejercicios, $descartados];
    }

    /**
     * @return array<int, array<int, array{tipo: string}>> [Nº => [id_categoria => ['tipo' => ...]]] (formato de attach())
     */
    private function leerClasificacion(Worksheet $hoja, array $ejercicios, array $descartados, array &$errores): array
    {
        $categorias = Categoria::all()->keyBy(fn (Categoria $c) => mb_strtolower($c->nombre));

        $tipos = [];
        foreach (TipoTrabajo::cases() as $tipo) {
            $tipos[mb_strtolower($tipo->etiqueta())] = $tipo;
            $tipos[$tipo->value] = $tipo;
        }

        $clasificacion = [];

        foreach ($this->filas($hoja, 'D') as $fila => [$n, , $nombreCategoria, $nombreTipo]) {
            if ($n === null && trim((string) $nombreCategoria) === '') {
                continue; // fila vacía (las de debajo solo tienen la fórmula)
            }
            if (! is_numeric($n)) {
                $errores[] = "Clasificación, fila {$fila}: falta el Nº o no es un número.";

                continue;
            }

            $n = (int) $n;
            if (in_array($n, $descartados, true)) {
                continue; // ejercicio marcado como "no incluir"
            }
            if (! isset($ejercicios[$n])) {
                $errores[] = "Clasificación, fila {$fila}: el Nº {$n} no existe en la hoja Ejercicios.";

                continue;
            }

            $categoria = $categorias->get(mb_strtolower(trim((string) $nombreCategoria)));
            $tipo = $tipos[mb_strtolower(trim((string) $nombreTipo))] ?? null;

            if (! $categoria) {
                $errores[] = "Clasificación, fila {$fila}: la categoría \"{$nombreCategoria}\" no existe.";
            }
            if (! $tipo) {
                $errores[] = "Clasificación, fila {$fila}: el tipo de trabajo \"{$nombreTipo}\" no existe.";
            }
            if (! $categoria || ! $tipo) {
                continue;
            }

            $anterior = $clasificacion[$n][$categoria->id]['tipo'] ?? null;
            if ($anterior !== null && $anterior !== $tipo->value) {
                $errores[] = "Clasificación, fila {$fila}: \"{$ejercicios[$n]}\" ya está en {$categoria->nombre} con otro tipo de trabajo (solo puede tener uno por categoría).";

                continue;
            }

            $clasificacion[$n][$categoria->id] = ['tipo' => $tipo->value];
        }

        return $clasificacion;
    }

    /**
     * Recorre las filas de datos (desde la 2) devolviendo [nº de fila => valores de las columnas A..$hasta].
     */
    private function filas(Worksheet $hoja, string $hasta): iterable
    {
        $ultima = $hoja->getHighestDataRow();

        for ($fila = 2; $fila <= $ultima; $fila++) {
            yield $fila => $hoja->rangeToArray("A{$fila}:{$hasta}{$fila}", null, false, false)[0];
        }
    }
}
