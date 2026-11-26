<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PdrActivityRecord extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['fecha' => 'date', 'periodo' => 'date', 'submitted_at' => 'datetime', 'synced_at' => 'datetime'];
}
