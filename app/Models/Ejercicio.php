<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ejercicio extends Model
{
    protected $fillable = [
        'nombre',
        'descripcion',
        'activo',
    ];

    /**
     * Sin esto, un ejercicio recién creado tendría activo = null en memoria hasta volver a leerlo de la base de datos.
     */
    protected $attributes = [
        'activo' => true,
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /**
     * Categorías en las que está clasificado; el tipo de trabajo está en la tabla intermedia (pivot->tipo).
     */
    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(Categoria::class)->withPivot('tipo');
    }

    /**
     * Veces que aparece en las listas de las planificaciones. Si tiene alguna, no se puede borrar (solo desactivar).
     */
    public function usos(): HasMany
    {
        return $this->hasMany(HuecoEjercicio::class);
    }
}
