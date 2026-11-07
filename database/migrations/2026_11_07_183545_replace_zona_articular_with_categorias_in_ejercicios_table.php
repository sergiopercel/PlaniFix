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
        Schema::table('ejercicios', function (Blueprint $table) {
            // La clasificación pasa a la tabla categoria_ejercicio (varias categorías por ejercicio, cada una con su tipo).
            $table->dropColumn('zona_articular');

            // Nomenclatura común: no puede haber dos ejercicios con el mismo nombre.
            $table->unique('nombre');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // zona_articular vuelve opcional y vacía: los valores eliminados no se pueden recuperar.
        Schema::table('ejercicios', function (Blueprint $table) {
            $table->dropUnique(['nombre']);
            $table->enum('zona_articular', [
                'cabeza_cuello', 'hombros', 'codos', 'munecas', 'mano', 'torax',
                'lumbar', 'lumbopelvico', 'cadera', 'rodilla', 'tobillo', 'pie',
            ])->nullable()->after('nombre');
        });
    }
};
