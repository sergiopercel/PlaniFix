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
        // Tabla intermedia (N:M): un ejercicio pertenece a varias categorías y en cada una tiene un tipo de trabajo.
        Schema::create('categoria_ejercicio', function (Blueprint $table) {
            $table->foreignId('ejercicio_id')->constrained('ejercicios')->cascadeOnDelete();
            // restrict: no se puede borrar una categoría que esté clasificando ejercicios.
            $table->foreignId('categoria_id')->constrained('categorias')->restrictOnDelete();
            $table->enum('tipo', ['movilidad', 'estabilidad', 'fuerza', 'movilidad_escapular', 'estabilidad_escapular']);

            // Un ejercicio no puede estar dos veces en la misma categoría.
            $table->primary(['ejercicio_id', 'categoria_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categoria_ejercicio');
    }
};
