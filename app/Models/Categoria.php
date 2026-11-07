<?php

namespace App\Models;

use App\Enums\GrupoCategoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Categoria extends Model
{
    protected $fillable = [
        'nombre',
        'grupo',
        'orden',
    ];

    protected function casts(): array
    {
        return [
            'grupo' => GrupoCategoria::class,
        ];
    }

    /**
     * Ejercicios clasificados en esta categoría; el tipo de trabajo está en la tabla intermedia (pivot->tipo).
     */
    public function ejercicios(): BelongsToMany
    {
        return $this->belongsToMany(Ejercicio::class)->withPivot('tipo');
    }
}
