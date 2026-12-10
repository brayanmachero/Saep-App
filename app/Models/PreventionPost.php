<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PreventionPost extends Model
{
    use SoftDeletes;

    public const KINDS = ['news' => 'Noticia', 'notice' => 'Comunicado', 'document' => 'Documento', 'video' => 'Video', 'gallery' => 'Imágenes'];

    public const STATUSES = ['draft' => 'Borrador', 'published' => 'Publicada', 'archived' => 'Archivada'];

    protected $guarded = ['id'];

    protected $casts = ['pinned' => 'boolean', 'published_at' => 'datetime', 'liked_by_visitor' => 'boolean', 'version' => 'integer'];

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function category()
    {
        return $this->belongsTo(PreventionCategory::class, 'category_id');
    }

    public function media()
    {
        return $this->hasMany(PreventionMedia::class, 'post_id')->orderBy('position')->orderBy('id');
    }

    public function likes()
    {
        return $this->hasMany(PreventionLike::class, 'post_id');
    }

    public function events()
    {
        return $this->hasMany(PreventionPostEvent::class, 'post_id')->latest('id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished($q)
    {
        return $q->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now())->whereHas('category', fn ($q) => $q->where('enabled', true));
    }

    public function isPublic(): bool
    {
        return ! $this->trashed() && $this->status === 'published' && $this->published_at && $this->published_at->lte(now()) && $this->category?->enabled;
    }

    public function getCoverAttribute()
    {
        return $this->media->firstWhere('is_cover', true) ?? $this->media->firstWhere('kind', 'image');
    }
}
