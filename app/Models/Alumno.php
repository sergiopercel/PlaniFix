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
    ];

    public function entrenador()
    {
        return $this->belongsTo(User::class, 'entrenador_id');
    }
}
