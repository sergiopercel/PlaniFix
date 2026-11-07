<?php

namespace App\Models;

use App\Enums\GrupoCategoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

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
     * Todas las categorías agrupadas por grupo (región, movimiento, otros, en ese orden) y ordenadas dentro de cada uno.
     *
     * @return Collection<string, Collection<int, Categoria>>
     */
    public static function agrupadas(): Collection
    {
        $porGrupo = static::orderBy('orden')->get()->groupBy(fn (Categoria $categoria) => $categoria->grupo->value);

        return collect(GrupoCategoria::cases())
            ->mapWithKeys(fn (GrupoCategoria $grupo) => [$grupo->value => $porGrupo->get($grupo->value, collect())]);
    }

    /**
     * Ejercicios clasificados en esta categoría; el tipo de trabajo está en la tabla intermedia (pivot->tipo).
     */
    public function ejercicios(): BelongsToMany
    {
        return $this->belongsToMany(Ejercicio::class)->withPivot('tipo');
    }
}
