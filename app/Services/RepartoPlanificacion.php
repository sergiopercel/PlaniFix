<?php

namespace App\Services;

use App\Enums\ParteSesion;
use App\Enums\TipoHueco;
use App\Models\Hueco;
use App\Models\Planificacion;
use App\Support\LineaSesion;
use App\Support\SesionPlanificada;

/**
 * Reparte los huecos de una planificación en sus sesiones, como hacían los entrenadores copiando y pegando
 * en la zona auxiliar del Excel:
 *
 *   - Hueco de ejercicios: la sesión k lleva el ejercicio k de la lista y, al acabarse, vuelve a empezar.
 *   - Texto fijo: el mismo texto en todas las sesiones.
 *   - Línea en blanco: celda vacía en todas las sesiones.
 *
 * Las sesiones no se guardan en la base de datos: se calculan siempre aquí, a partir de los huecos.
 * Lo usan la vista previa y la escritura en el Excel, así que las dos muestran exactamente lo mismo.
 */
class RepartoPlanificacion
{
    /**
     * @return list<SesionPlanificada> en orden: semana a semana y, dentro de cada semana, sesión a sesión
     */
    public function sesiones(Planificacion $planificacion): array
    {
        // Se cargan huecos, listas y ejercicios de una vez (3 consultas) salvo que ya vengan cargados.
        // (No se usa loadMissing(): para revisar las relaciones anidadas construye consultas aunque no las ejecute.)
        if (! $planificacion->relationLoaded('huecos')) {
            $planificacion->load('huecos.ejercicios.ejercicio');
        }

        // Huecos de cada parte indexados por su línea (posición)
        $huecos = [ParteSesion::Activacion->value => [], ParteSesion::Principal->value => []];
        foreach ($planificacion->huecos as $hueco) {
            $huecos[$hueco->parte->value][$hueco->posicion] = $hueco;
        }

        $sesiones = [];
        for ($k = 0; $k < $planificacion->totalSesiones(); $k++) {
            $sesiones[] = new SesionPlanificada(
                semana: $planificacion->semana_inicio + intdiv($k, $planificacion->sesiones_por_semana),
                sesion: $k % $planificacion->sesiones_por_semana + 1,
                activacion: $this->lineas($huecos[ParteSesion::Activacion->value], $k),
                principal: $this->lineas($huecos[ParteSesion::Principal->value], $k),
            );
        }

        return $sesiones;
    }

    /**
     * Texto de la celda: "Nombre. detalle", o solo el nombre si no hay detalle (sin dobles puntos ni espacios de más).
     */
    public static function textoCelda(string $nombre, ?string $detalle): string
    {
        $nombre = preg_replace('/\.+$/', '', trim($nombre));
        $detalle = trim($detalle ?? '');

        return $detalle === '' ? $nombre : "{$nombre}. {$detalle}";
    }

    /**
     * Líneas de una parte para la sesión k. La línea n es la del hueco en la posición n; si no hay ninguno, va en blanco.
     *
     * @param  array<int, Hueco>  $huecos  indexados por posición
     * @return array<int, LineaSesion>
     */
    private function lineas(array $huecos, int $k): array
    {
        if ($huecos === []) {
            return [];
        }

        $lineas = [];
        for ($posicion = 1; $posicion <= max(array_keys($huecos)); $posicion++) {
            $lineas[$posicion] = isset($huecos[$posicion])
                ? $this->linea($huecos[$posicion], $k)
                : LineaSesion::blanca();
        }

        return $lineas;
    }

    private function linea(Hueco $hueco, int $k): LineaSesion
    {
        if ($hueco->tipo === TipoHueco::Texto) {
            return new LineaSesion(trim($hueco->texto ?? ''), $hueco->negrita);
        }

        $lista = $hueco->tipo === TipoHueco::Ejercicios ? $hueco->ejercicios->sortBy('orden')->values() : collect();
        if ($lista->isEmpty()) {
            return LineaSesion::blanca();
        }

        $elegido = $lista[$k % $lista->count()];

        return new LineaSesion(self::textoCelda($elegido->ejercicio->nombre, $elegido->detalle), $elegido->negrita);
    }
}
