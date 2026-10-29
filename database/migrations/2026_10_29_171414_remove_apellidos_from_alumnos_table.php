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
        // El nombre se guarda completo, tal cual está escrita la carpeta en kDrive:
        // separar nombre y apellidos no es fiable con nombres compuestos.
        Schema::table('alumnos', function (Blueprint $table) {
            $table->dropColumn('apellidos');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // La columna vuelve vacía: los apellidos eliminados no se pueden recuperar.
        Schema::table('alumnos', function (Blueprint $table) {
            $table->string('apellidos')->default('')->after('nombre');
        });
    }
};
