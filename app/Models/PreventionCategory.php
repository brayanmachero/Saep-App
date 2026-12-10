<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreventionCategory extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['enabled' => 'boolean'];

    public function posts()
    {
        return $this->hasMany(PreventionPost::class, 'category_id');
    }
}
