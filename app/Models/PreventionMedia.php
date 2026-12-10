<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PreventionMedia extends Model
{
    use HasUlids;

    protected $table = 'prevention_media';

    protected $guarded = ['id'];

    protected $casts = ['is_cover' => 'boolean'];

    public function post()
    {
        return $this->belongsTo(PreventionPost::class, 'post_id');
    }
}
