<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Alumno extends Model
{
    protected $fillable = [
        'nombre',
        'entrenador_id',
        'kdrive_folder_id',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function entrenador()
    {
        return $this->belongsTo(User::class, 'entrenador_id');
    }

    /** Planificaciones del alumno, de la más reciente a la más antigua. */
    public function planificaciones(): HasMany
    {
        return $this->hasMany(Planificacion::class)->orderByDesc('semana_inicio')->orderByDesc('id');
    }
}
