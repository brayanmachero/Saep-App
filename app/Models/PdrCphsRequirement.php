<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PdrCphsRequirement extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['desde' => 'date', 'hasta' => 'date'];
}
