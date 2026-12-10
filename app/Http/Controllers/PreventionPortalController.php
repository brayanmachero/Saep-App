<?php

namespace App\Http\Controllers;

use App\Models\PreventionCategory;
use App\Models\PreventionMedia;
use App\Models\PreventionPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class PreventionPortalController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'categoria' => 'nullable|string|max:140', 'tipo' => 'nullable|in:'.implode(',', array_keys(PreventionPost::KINDS)), 'vista' => 'nullable|in:muro,biblioteca', 'orden' => 'nullable|in:recientes,gustados']);
        $filters['vista'] = $filters['vista'] ?? 'muro';
        $visitor = $request->attributes->get('prevention_visitor_hash');
        $query = PreventionPost::published()->with(['category', 'media'])->withCount('likes')->withExists(['likes as liked_by_visitor' => fn ($q) => $q->where('visitor_hash', $visitor)]);
        if ($filters['categoria'] ?? null) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $filters['categoria']));
        }
        if ($filters['q'] ?? null) {
            $s = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('title', 'like', $s)->orWhere('excerpt', 'like', $s)->orWhere('body', 'like', $s)->orWhereHas('media', fn ($q) => $q->where('name', 'like', $s)));
        }
        if ($filters['tipo'] ?? null) {
            $type = $filters['tipo'];
            $media = ['document' => 'pdf', 'gallery' => 'image', 'video' => 'video'][$type] ?? null;
            $query->where(fn ($q) => $q->where('kind', $type)->when($media, fn ($q) => $q->orWhereHas('media', fn ($q) => $q->where('kind', $media))));
        }
        $featured = (clone $query)->where('pinned', true)->latest('published_at')->first();
        $posts = $query->when($featured, fn ($q) => $q->whereKeyNot($featured->id))->orderByDesc('pinned')->when(($filters['orden'] ?? '') === 'gustados', fn ($q) => $q->orderByDesc('likes_count'))->latest('published_at')->latest('id')->paginate(8)->withQueryString();
        $library = PreventionMedia::with('post.category')->whereHas('post', function ($q) use ($filters) {
            $q->published();
            if ($filters['categoria'] ?? null) {
                $q->whereHas('category', fn ($q) => $q->where('slug', $filters['categoria']));
            }
        });
        if ($filters['q'] ?? null) {
            $s = '%'.$filters['q'].'%';
            $library->where(fn ($q) => $q->where('name', 'like', $s)->orWhereHas('post', fn ($q) => $q->where('title', 'like', $s)->orWhere('body', 'like', $s)));
        }
        if ($filters['tipo'] ?? null) {
            $library->where('kind', ['document' => 'pdf', 'gallery' => 'image', 'video' => 'video'][$filters['tipo']] ?? 'none');
        }
        $resources = $library->latest('id')->paginate(12, ['*'], 'recursos_page')->withQueryString();

        return view('prevention.public.index', $this->shared() + compact('posts', 'featured', 'filters', 'resources'));
    }

    public function show(Request $request, PreventionPost $post)
    {
        abort_unless($post->isPublic(), 404);
        $post->load(['category', 'media'])->loadCount('likes');
        $post->liked_by_visitor = $post->likes()->where('visitor_hash', $request->attributes->get('prevention_visitor_hash'))->exists();

        return view('prevention.public.show', $this->shared() + ['post' => $post, 'preview' => false, 'filters' => ['vista' => 'muro']]);
    }

    public function media(Request $request, PreventionMedia $media)
    {
        $post = $media->post;
        abort_unless($post && ($post->isPublic() || Gate::allows('prevencion-publicaciones.ver')), 404);
        abort_unless(Storage::disk('local')->exists($media->path), 404);
        $response = response()->file(Storage::disk('local')->path($media->path), ['Content-Type' => $media->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
        $fallback = Str::slug(pathinfo($media->name, PATHINFO_FILENAME)) ?: 'archivo';
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $media->name, $fallback.'.'.pathinfo($media->path, PATHINFO_EXTENSION));

        return $response;
    }

    public function like(Request $request, PreventionPost $post)
    {
        abort_unless($post->isPublic(), 404);
        $data = $request->validate(['liked' => 'required|boolean']);
        $visitor = $request->attributes->get('prevention_visitor_hash');
        if ($data['liked']) {
            DB::table('prevention_likes')->insertOrIgnore(['post_id' => $post->id, 'visitor_hash' => $visitor, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table('prevention_likes')->where('post_id', $post->id)->where('visitor_hash', $visitor)->delete();
        }

        return response()->json(['liked' => (bool) $data['liked'], 'count' => $post->likes()->count()]);
    }

    public function preview(PreventionPost $post)
    {
        $post->load(['category', 'media'])->loadCount('likes');

        return response()->view('prevention.public.show', $this->shared() + ['post' => $post, 'preview' => true, 'filters' => ['vista' => 'muro']])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function shared(): array
    {
        return ['categories' => PreventionCategory::where('enabled', true)->withCount(['posts' => fn ($q) => $q->published()])->orderBy('position')->get(),
            'recentResources' => PreventionPost::published()->whereHas('media', fn ($q) => $q->where('kind', 'pdf'))->with('category')->latest('published_at')->limit(4)->get(),
            'publicCount' => PreventionPost::published()->count(),
        ];
    }
}
