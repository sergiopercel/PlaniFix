<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Planificacion extends Model
{
    // Límites que impone el Excel de planificación de cada alumno.
    public const ULTIMA_SEMANA = 58;          // hojas "Semana 1" a "Semana 58"

    public const MAX_SESIONES_SEMANA = 5;     // bloques de sesión en cada hoja de semana

    public const LINEAS_POR_SESION = 21;      // filas de cada bloque (por parte: activación y principal)

    // Laravel pluraliza en inglés ("planificacions"): se indica el nombre de la tabla.
    protected $table = 'planificaciones';

    protected $fillable = [
        'alumno_id',
        'entrenador_id',
        'semana_inicio',
        'num_semanas',
        'sesiones_por_semana',
        'escrita_at',
    ];

    protected function casts(): array
    {
        return [
            'semana_inicio' => 'integer',
            'num_semanas' => 'integer',
            'sesiones_por_semana' => 'integer',
            'escrita_at' => 'datetime',
        ];
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class);
    }

    /** Entrenador que la creó (null si se eliminó su cuenta). */
    public function entrenador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entrenador_id');
    }

    /** Huecos ordenados como se escriben: primero la activación y después la parte principal, cada una por posición. */
    public function huecos(): HasMany
    {
        return $this->hasMany(Hueco::class)->orderBy('parte')->orderBy('posicion');
    }

    /** Última semana que ocupa (en ella se marca la siguiente planificación). */
    public function semanaFin(): int
    {
        return $this->semana_inicio + $this->num_semanas - 1;
    }

    public function totalSesiones(): int
    {
        return $this->num_semanas * $this->sesiones_por_semana;
    }

    public function esBorrador(): bool
    {
        return $this->escrita_at === null;
    }
}
