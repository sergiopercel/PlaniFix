<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un ejercicio que ya se ha usado en alguna planificación no se puede borrar (el historial lo necesita):
 * se desactiva para que deje de aparecer en el buscador del editor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ejercicios', function (Blueprint $table) {
            $table->boolean('activo')->default(true)->after('descripcion');
        });
    }

    public function down(): void
    {
        Schema::table('ejercicios', function (Blueprint $table) {
            $table->dropColumn('activo');
        });
    }
};
