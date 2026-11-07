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
        Schema::create('ejercicios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->enum('zona_articular', [
                'cabeza_cuello',
                'hombros',
                'codos',
                'munecas',
                'mano',
                'torax',
                'lumbar',
                'lumbopelvico',
                'cadera',
                'rodilla',
                'tobillo',
                'pie',
            ]);
            $table->text('descripcion')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ejercicios');
    }
};
