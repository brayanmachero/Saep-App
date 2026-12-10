<?php

namespace App\Services;

use App\Models\PreventionMedia;
use App\Models\PreventionPost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PreventionPublicationService
{
    public function save(PreventionPost $post, array $data, array $files, $cover, array $remove, int $actor, string $intent): PreventionPost
    {
        $written = [];
        $removed = [];
        try {
            $result = DB::transaction(function () use ($post, $data, $files, $cover, $remove, $actor, $intent, &$written, &$removed) {
                $fresh = $post->exists ? PreventionPost::lockForUpdate()->findOrFail($post->id) : $post;
                if ($fresh->exists && $fresh->version !== (int) $data['version']) {
                    throw ValidationException::withMessages(['title' => 'La publicación cambió mientras la editabas. Vuelve a abrirla para conservar los cambios más recientes.']);
                }
                $old = $fresh->status;
                $creating = ! $fresh->exists;
                $fresh->fill(collect($data)->only(['title', 'excerpt', 'body', 'body_html', 'kind', 'category_id', 'video_url', 'pinned'])->all());
                $fresh->status = $intent === 'publish' ? 'published' : 'draft';
                if ($creating) {
                    $fresh->slug = Str::slug($fresh->title).'-'.strtolower(Str::random(8));
                    $fresh->created_by = $actor;
                }
                $fresh->updated_by = $actor;
                $fresh->version = $creating ? 1 : $fresh->version + 1;
                if ($fresh->status === 'published' && ($old !== 'published' || ! $fresh->published_at)) {
                    $fresh->published_at = now();
                }
                $fresh->save();
                if ($remove) {
                    $deleted = $fresh->media()->whereIn('id', $remove)->get();
                    foreach ($deleted as $m) {
                        $removed[] = $m->path;
                        $m->delete();
                    }
                }
                if ($cover) {
                    $fresh->media()->update(['is_cover' => false]);
                    $this->storeMedia($fresh, $cover, true, $written);
                }
                foreach ($files as $file) {
                    $this->storeMedia($fresh, $file, false, $written);
                }
                $fresh->events()->create(['actor_id' => $actor, 'action' => $creating ? 'created' : ($fresh->status === 'published' ? 'published' : 'draft_saved'), 'details' => ['status' => $fresh->status, 'previous_status' => $old, 'added' => count($written), 'removed' => count($removed)]]);

                return $fresh;
            });
        } catch (\Throwable$e) {
            foreach ($written as $p) {
                Storage::disk('local')->delete($p);
            }throw $e;
        }
        foreach ($removed as $p) {
            Storage::disk('local')->delete($p);
        }

        return $result;
    }

    private function storeMedia(PreventionPost $post, $file, bool $cover, array &$written): void
    {
        $mime = $file->getMimeType();
        if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/webm'], true)) {
            throw ValidationException::withMessages(['files' => 'El archivo debe ser PDF, imagen o video en uno de los formatos admitidos.']);
        }
        $kind = str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : 'pdf');
        $path = $file->store('prevention-publications/'.$post->id, 'local');
        if (! $path) {
            throw new \RuntimeException('No se pudo guardar el archivo. Intenta nuevamente.');
        }$written[] = $path;
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', basename($file->getClientOriginalName()));
        PreventionMedia::create(['post_id' => $post->id, 'path' => $path, 'name' => Str::limit($name, 210, ''), 'mime' => $mime, 'kind' => $kind, 'size' => $file->getSize(), 'is_cover' => $cover, 'position' => $post->media()->count()]);
    }
}
