<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Un hueco es una línea de la sesión (una columna de la zona auxiliar del Excel de los entrenadores).
        Schema::create('huecos', function (Blueprint $table) {
            $table->id();
            // cascade: los huecos no tienen sentido sin su planificación.
            $table->foreignId('planificacion_id')->constrained('planificaciones')->cascadeOnDelete();
            $table->enum('parte', ['activacion', 'principal']);   // columna A o E de la hoja de la semana
            $table->unsignedTinyInteger('posicion');                // línea dentro de la sesión (1-21)
            $table->enum('tipo', ['ejercicios', 'texto', 'blanco']);
            // Solo para los huecos de texto fijo (en los de ejercicios la negrita va en cada ejercicio).
            $table->string('texto', 500)->nullable();
            $table->boolean('negrita')->default(false);

            // Dos huecos no pueden ocupar la misma línea de la misma parte.
            $table->unique(['planificacion_id', 'parte', 'posicion']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('huecos');
    }
};
