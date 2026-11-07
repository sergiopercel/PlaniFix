<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Ejercicio extends Model
{
    protected $fillable = [
        'nombre',
        'zona_articular',
        'descripcion',
    ];

    /**
     * Categorías en las que está clasificado; el tipo de trabajo está en la tabla intermedia (pivot->tipo).
     */
    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(Categoria::class)->withPivot('tipo');
    }
}
