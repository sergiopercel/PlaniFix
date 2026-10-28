<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alumno extends Model
{
    protected $fillable = [
        'nombre',
        'apellidos',
        'entrenador_id',
        'kdrive_folder_id',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function entrenador()
    {
        return $this->belongsTo(User::class, 'entrenador_id');
    }
}
