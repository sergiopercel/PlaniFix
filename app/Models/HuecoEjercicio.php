<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un ejercicio del catálogo dentro de la lista de un hueco, con su detalle (series, repeticiones, indicaciones).
 */
class HuecoEjercicio extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'orden',
        'ejercicio_id',
        'detalle',
        'negrita',
    ];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'negrita' => 'boolean',
        ];
    }

    public function hueco(): BelongsTo
    {
        return $this->belongsTo(Hueco::class);
    }

    public function ejercicio(): BelongsTo
    {
        return $this->belongsTo(Ejercicio::class);
    }
}
