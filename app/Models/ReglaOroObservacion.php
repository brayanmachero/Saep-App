<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReglaOroObservacion extends Model
{
    protected $table = 'reglas_oro_observaciones';

    protected $guarded = ['id'];

    protected $casts = ['respuestas' => 'array', 'fecha' => 'date', 'synced_at' => 'datetime'];
}
