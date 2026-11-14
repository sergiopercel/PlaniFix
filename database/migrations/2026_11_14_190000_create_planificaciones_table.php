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
        // Una planificación ocupa varias hojas "Semana N" seguidas del Excel del alumno.
        Schema::create('planificaciones', function (Blueprint $table) {
            $table->id();
            // restrict: no se puede borrar un alumno con planificaciones (los alumnos se archivan, no se borran).
            $table->foreignId('alumno_id')->constrained('alumnos')->restrictOnDelete();
            // Entrenador que la creó. Si se elimina, la planificación se conserva sin autor (igual que los alumnos).
            $table->foreignId('entrenador_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('semana_inicio');
            $table->unsignedTinyInteger('num_semanas')->default(6);
            $table->unsignedTinyInteger('sesiones_por_semana');
            // Vacía = borrador; con fecha = ya escrita en el Excel de kDrive.
            $table->timestamp('escrita_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('planificaciones');
    }
};
