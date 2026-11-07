<?php

namespace Database\Seeders;

use App\Enums\GrupoCategoria;
use App\Models\Categoria;
use Illuminate\Database\Seeder;

/**
 * Categorías de clasificación de ejercicios, con los mismos nombres que las hojas del Excel de ejercicios del centro.
 * Se puede ejecutar varias veces: actualiza por nombre y no duplica.
 */
class CategoriaSeeder extends Seeder
{
    public const CATEGORIAS = [
        'region' => [
            'Cabeza - Cuello', 'Hombros', 'Codos', 'Muñecas', 'Mano', 'Tórax',
            'Lumbar', 'Lumbopélvica', 'Cadera', 'Rodilla', 'Tobillo', 'Pie (Core-foot)',
        ],
        'movimiento' => [
            'Tracción', 'Empuje', 'Dominantes rodilla', 'Dominantes cadera', 'CORE',
        ],
        'otros' => [
            'Equilibrio', 'Propiocepción', 'Recuperar verticalidad', 'Estiramientos', 'Suelo Pélvico', 'HIIT - Metabólicos',
        ],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIAS as $grupo => $nombres) {
            foreach ($nombres as $orden => $nombre) {
                Categoria::updateOrCreate(
                    ['nombre' => $nombre],
                    ['grupo' => GrupoCategoria::from($grupo), 'orden' => $orden + 1]
                );
            }
        }
    }
}
