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
        // Lista de ejercicios de un hueco, que van rotando por las sesiones (sesión k → ejercicio k de la lista).
        // Tabla con modelo propio (no un pivot): la lista puede repetir un ejercicio y cada fila tiene su orden.
        Schema::create('hueco_ejercicios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hueco_id')->constrained('huecos')->cascadeOnDelete();
            $table->unsignedTinyInteger('orden');
            // restrict: no se puede borrar del catálogo un ejercicio que se usa en una planificación.
            $table->foreignId('ejercicio_id')->constrained('ejercicios')->restrictOnDelete();
            $table->string('detalle', 500)->nullable();   // series, repeticiones e indicaciones (texto libre)
            $table->boolean('negrita')->default(false);

            $table->unique(['hueco_id', 'orden']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hueco_ejercicios');
    }
};
