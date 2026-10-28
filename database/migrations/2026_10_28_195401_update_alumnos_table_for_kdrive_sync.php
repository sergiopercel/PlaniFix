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
        Schema::table('alumnos', function (Blueprint $table) {
            // Los alumnos se importan desde kDrive sin entrenador hasta que el admin vincula su carpeta.
            // Al borrar un entrenador sus alumnos se conservan (set null) en lugar de borrarse (cascade).
            $table->dropForeign(['entrenador_id']);
            $table->foreignId('entrenador_id')->nullable()->change();
            $table->foreign('entrenador_id')->references('id')->on('users')->nullOnDelete();

            // La sincronización identifica a cada alumno por su carpeta de kDrive.
            $table->unique('kdrive_folder_id');

            // Alumnos archivados en las carpetas de "ya no entrenan".
            $table->boolean('activo')->default(true)->after('kdrive_folder_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('alumnos', function (Blueprint $table) {
            $table->dropColumn('activo');
            $table->dropUnique(['kdrive_folder_id']);

            $table->dropForeign(['entrenador_id']);
            $table->foreignId('entrenador_id')->nullable(false)->change();
            $table->foreign('entrenador_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
