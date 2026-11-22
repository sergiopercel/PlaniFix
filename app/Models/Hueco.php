<?php

namespace App\Models;

use App\Enums\ParteSesion;
use App\Enums\TipoHueco;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Línea de la sesión: una lista de ejercicios que rotan, un texto fijo o una línea en blanco.
 */
class Hueco extends Model
{
    // Los huecos se guardan y se rehacen junto con su planificación: no necesitan fechas propias.
    public $timestamps = false;

    protected $fillable = [
        'parte',
        'posicion',
        'tipo',
        'texto',
        'negrita',
    ];

    protected function casts(): array
    {
        return [
            'parte' => ParteSesion::class,
            'tipo' => TipoHueco::class,
            'posicion' => 'integer',
            'negrita' => 'boolean',
        ];
    }

    public function planificacion(): BelongsTo
    {
        return $this->belongsTo(Planificacion::class);
    }

    /** Ejercicios del hueco en su orden de rotación. */
    public function ejercicios(): HasMany
    {
        return $this->hasMany(HuecoEjercicio::class)->orderBy('orden');
    }
}
