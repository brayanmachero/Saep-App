<?php

namespace App\Http\Controllers;

use App\Models\PreventionCategory;
use App\Models\PreventionPost;
use App\Services\PreventionPublicationService;
use App\Support\PreventionPortalAccess;
use App\Support\PreventionPostBody;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PreventionPublicationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'category' => 'nullable|integer', 'status' => 'nullable|in:draft,published,archived,trash', 'kind' => 'nullable|in:'.implode(',', array_keys(PreventionPost::KINDS))]);
        $trash = ($filters['status'] ?? '') === 'trash';
        $q = PreventionPost::with(['category', 'author', 'media'])->withCount('likes');
        if ($trash) {
            $q->onlyTrashed();
        }
        if ($filters['q'] ?? null) {
            $s = '%'.$filters['q'].'%';
            $q->where(fn ($q) => $q->where('title', 'like', $s)->orWhere('body', 'like', $s));
        }
        foreach (['status' => 'status', 'kind' => 'kind', 'category' => 'category_id'] as $f => $field) {
            if (($filters[$f] ?? null) && ! ($f === 'status' && $trash)) {
                $q->where($field, $filters[$f]);
            }
        }
        $posts = $q->latest('updated_at')->paginate(15)->withQueryString();
        $stats = ['published' => PreventionPost::published()->count(), 'draft' => PreventionPost::where('status', 'draft')->count(), 'archived' => PreventionPost::where('status', 'archived')->count(), 'trash' => PreventionPost::onlyTrashed()->count(), 'likes' => DB::table('prevention_likes')->join('prevention_posts', 'prevention_posts.id', '=', 'prevention_likes.post_id')->whereNull('prevention_posts.deleted_at')->count()];

        return response()->view('prevention.admin.index', compact('posts', 'stats', 'filters', 'trash') + ['categories' => PreventionCategory::orderBy('position')->get()])->header('Cache-Control', 'private, no-store');
    }

    public function create()
    {
        return $this->form(new PreventionPost(['status' => 'draft', 'kind' => 'news', 'version' => 1]));
    }

    public function edit(PreventionPost $post)
    {
        $post->load(['media', 'events.actor']);

        return $this->form($post);
    }

    private function form(PreventionPost $post)
    {
        return response()->view('prevention.admin.form', ['post' => $post, 'categories' => PreventionCategory::orderBy('position')->get()])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PreventionPublicationService $service)
    {
        return $this->save($request, new PreventionPost(['status' => 'draft']), $service);
    }

    public function update(Request $request, PreventionPost $post, PreventionPublicationService $service)
    {
        return $this->save($request, $post, $service);
    }

    private function save(Request $request, PreventionPost $post, PreventionPublicationService $service)
    {
        $intent = $request->input('intent', 'draft');
        $data = $request->validate(['title' => 'required|string|max:180', 'excerpt' => 'nullable|string|max:320', 'body' => 'nullable|string|max:50000', 'body_html' => 'nullable|string|max:150000', 'body_format' => 'nullable|in:plain,html', 'category_id' => ['required', 'integer', Rule::exists('prevention_categories', 'id')->where('enabled', true)], 'kind' => 'required|in:'.implode(',', array_keys(PreventionPost::KINDS)), 'pinned' => 'nullable|boolean', 'video_url' => 'nullable|url:https|max:600', 'intent' => 'nullable|in:draft,publish', 'version' => $post->exists ? 'required|integer|min:1' : 'nullable|integer',
            'cover' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:10240|dimensions:max_width=8000,max_height=8000',
            'files' => 'nullable|array|max:8', 'files.*' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,gif,mp4,webm|max:'.config('prevention_portal.max_file_kb'),
            'remove' => 'nullable|array', 'remove.*' => ['string', 'distinct', Rule::exists('prevention_media', 'id')->where('post_id', $post->id ?? 0)],
        ], [], ['title' => 'título', 'body' => 'contenido', 'category_id' => 'categoría', 'cover' => 'portada', 'files.*' => 'archivo', 'video_url' => 'enlace de video']);
        if (($data['video_url'] ?? null) && ! PreventionPortalAccess::videoEmbed($data['video_url'])) {
            throw ValidationException::withMessages(['video_url' => 'Usa un enlace HTTPS de YouTube o Vimeo.']);
        }
        $data['body_html'] = ($data['body_format'] ?? 'plain') === 'html' ? PreventionPostBody::sanitize($data['body_html'] ?? null) : null;
        if (($data['body_format'] ?? 'plain') === 'html') {
            $data['body'] = PreventionPostBody::text($data['body_html']);
            if (mb_strlen($data['body']) > 50000) {
                throw ValidationException::withMessages(['body' => 'El contenido puede tener hasta 50.000 caracteres.']);
            }
        }
        $files = $request->file('files', []);
        $remove = $data['remove'] ?? [];
        $remaining = ($post->exists ? $post->media()->whereNotIn('id', $remove)->count() : 0);
        if (collect($files)->sum(fn ($f) => $f->getSize()) + ($request->file('cover')?->getSize() ?? 0) > 300 * 1024 * 1024) {
            throw ValidationException::withMessages(['files' => 'Los archivos de un envío pueden sumar hasta 300 MB.']);
        }
        if ($remaining + count($files) + (int) $request->hasFile('cover') > config('prevention_portal.max_media_per_post')) {
            throw ValidationException::withMessages(['files' => 'Cada publicación admite hasta 12 archivos. Retira alguno antes de agregar más.']);
        }
        if ($intent === 'publish' && ! trim($data['body'] ?? '') && ! $remaining && ! count($files) && ! $request->hasFile('cover') && empty($data['video_url'])) {
            throw ValidationException::withMessages(['body' => 'Agrega contenido, una imagen, un documento o un video antes de publicar.']);
        }
        $data['pinned'] = $request->boolean('pinned');
        $data['video_url'] = $data['video_url'] ?? null;
        $data['excerpt'] = $data['excerpt'] ?? null;
        $data['body'] = $data['body'] ?? null;
        $saved = $service->save($post, $data, $files, $request->file('cover'), $remove, $request->user()->id, $intent);

        return redirect()->route('prevention.admin.edit', $saved)->with('success', $intent === 'publish' ? 'Publicación visible en el portal de Prevención SAEP.' : 'Borrador guardado. Puedes revisar la vista previa antes de publicarlo.');
    }

    public function archive(Request $request, PreventionPost $post)
    {
        DB::transaction(function () use ($post, $request) {
            $fresh = PreventionPost::lockForUpdate()->findOrFail($post->id);
            $fresh->update(['status' => 'archived', 'updated_by' => $request->user()->id, 'version' => $fresh->version + 1]);
            $fresh->events()->create(['actor_id' => $request->user()->id, 'action' => 'archived', 'details' => []]);
        });

        return redirect()->route('prevention.admin.index')->with('success', 'Publicación archivada. Ya no está disponible en el muro público ni en sus visores.');
    }

    public function destroy(Request $request, PreventionPost $post)
    {
        $data = $request->validate(['version' => 'required|integer|min:1']);
        DB::transaction(function () use ($post, $request, $data) {
            $fresh = PreventionPost::lockForUpdate()->findOrFail($post->id);
            $this->assertVersion($fresh, $data['version']);
            $fresh->events()->create(['actor_id' => $request->user()->id, 'action' => 'deleted', 'details' => ['previous_status' => $fresh->status]]);
            $fresh->update(['updated_by' => $request->user()->id, 'version' => $fresh->version + 1]);
            $fresh->delete();
        });

        return redirect()->route('prevention.admin.index')->with('success', 'Publicación eliminada. Ya no está visible y puedes recuperarla desde la papelera.');
    }

    public function restore(Request $request, PreventionPost $post)
    {
        abort_unless($post->trashed(), 404);
        $data = $request->validate(['version' => 'required|integer|min:1']);
        DB::transaction(function () use ($post, $request, $data) {
            $fresh = PreventionPost::onlyTrashed()->lockForUpdate()->findOrFail($post->id);
            $this->assertVersion($fresh, $data['version']);
            // Recover as a draft: restoring never republishes content automatically.
            $fresh->fill(['status' => 'draft', 'updated_by' => $request->user()->id, 'version' => $fresh->version + 1]);
            $fresh->restore();
            $fresh->events()->create(['actor_id' => $request->user()->id, 'action' => 'restored', 'details' => ['status' => 'draft']]);
        });

        return redirect()->route('prevention.admin.index', ['status' => 'draft'])->with('success', 'Publicación recuperada como borrador. Revísala antes de volver a publicarla.');
    }

    private function assertVersion(PreventionPost $post, int $version): void
    {
        if ($post->version !== $version) {
            throw ValidationException::withMessages(['title' => 'La publicación cambió mientras la revisabas. Actualiza la página antes de eliminarla o recuperarla.']);
        }
    }

    public function categories()
    {
        return view('prevention.admin.categories', ['categories' => PreventionCategory::withCount('posts')->orderBy('position')->get()]);
    }

    public function saveCategory(Request $request, ?PreventionCategory $category = null)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('prevention_categories', 'name')->ignore($category?->id)], 'description' => 'nullable|string|max:250', 'icon' => 'required|in:newspaper,mortarboard,megaphone,journal-check,exclamation-triangle,people,heart-pulse,shield-check,book,collection-play', 'color' => 'required|regex:/^#[0-9a-fA-F]{6}$/', 'position' => 'required|integer|min:0|max:999', 'enabled' => 'nullable|boolean']);
        $data['enabled'] = $request->boolean('enabled');
        if (! $data['enabled'] && $category?->posts()->published()->exists()) {
            throw ValidationException::withMessages(['enabled' => 'Esta categoría tiene publicaciones visibles. Reubícalas o archívalas antes de ocultar la categoría.']);
        }
        $category ??= new PreventionCategory;
        if (! $category->exists) {
            $data['slug'] = Str::slug($data['name']).'-'.strtolower(Str::random(4));
        }$category->fill($data)->save();

        return redirect()->route('prevention.admin.categories')->with('success', 'Categoría guardada.');
    }
}
