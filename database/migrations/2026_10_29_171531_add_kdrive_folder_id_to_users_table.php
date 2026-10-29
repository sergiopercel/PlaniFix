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
        // Carpeta "SESIONES ..." de kDrive del entrenador: el sincronizador le asigna los alumnos que contiene.
        // Única: dos entrenadores no pueden compartir carpeta.
        Schema::table('users', function (Blueprint $table) {
            $table->string('kdrive_folder_id')->nullable()->unique()->after('rol');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['kdrive_folder_id']);
            $table->dropColumn('kdrive_folder_id');
        });
    }
};
