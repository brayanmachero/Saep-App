<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreliminarPdr extends Model
{
    protected $table = 'pdr_preliminares';

    protected $guarded = ['id'];

    protected $casts = ['fecha' => 'date', 'synced_at' => 'datetime'];
}
