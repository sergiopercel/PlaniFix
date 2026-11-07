<?php

namespace App\Console\Commands;

use App\Exceptions\ImportacionEjerciciosException;
use App\Models\Categoria;
use App\Services\ImportadorEjercicios;
use Illuminate\Console\Command;

class ImportarEjercicios extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ejercicios:importar
                            {archivo : Ruta del Excel de revisión (.xlsx)}
                            {--simular : Comprueba el archivo y muestra qué se importaría, sin guardar nada}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Importa el catálogo de ejercicios y su clasificación desde el Excel de revisión';

    /**
     * Execute the console command.
     */
    public function handle(ImportadorEjercicios $importador): int
    {
        $archivo = $this->argument('archivo');
        $simular = (bool) $this->option('simular');

        if (! is_file($archivo)) {
            $this->error("No existe el archivo: {$archivo}");

            return self::FAILURE;
        }

        if (Categoria::count() === 0) {
            $this->error('No hay categorías en la base de datos. Ejecuta antes: php artisan db:seed --class=CategoriaSeeder');

            return self::FAILURE;
        }

        try {
            $resultado = $importador->importar($archivo, $simular);
        } catch (ImportacionEjerciciosException $e) {
            $this->error('El archivo tiene errores y NO se ha importado nada. Corrígelos y vuelve a intentarlo:');
            foreach ($e->errores as $error) {
                $this->line("  · {$error}");
            }

            return self::FAILURE;
        }

        $this->table(['', 'Total'], [
            [$simular ? 'Ejercicios que se crearían' : 'Ejercicios creados', count($resultado['creados'])],
            [$simular ? 'Clasificaciones que se guardarían' : 'Clasificaciones guardadas', $resultado['clasificaciones']],
            ['Ya existían (no se modifican)', count($resultado['existentes'])],
            ['Descartados (¿Incluir? = No)', $resultado['descartados']],
        ]);

        if ($resultado['sin_region'] !== []) {
            $this->warn(count($resultado['sin_region']).' ejercicio(s) sin región anatómica (se importan igualmente):');
            foreach ($resultado['sin_region'] as $nombre) {
                $this->line("  · {$nombre}");
            }
        }

        $simular
            ? $this->info('Simulación: no se ha guardado nada. Ejecuta el comando sin --simular para importar.')
            : $this->info('Importación completada.');

        return self::SUCCESS;
    }
}
