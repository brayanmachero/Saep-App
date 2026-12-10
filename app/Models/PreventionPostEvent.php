<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreventionPostEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['details' => 'array'];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
