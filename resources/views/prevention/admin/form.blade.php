@extends('layouts.app')
@section('title',($post->exists?'Editar publicación':'Nueva publicación').' · Publicaciones PDR')
@include('prevention.admin._styles')
@section('content')
<div class="page-container pva"><header class="pva-hero"><div><span class="pva-eyebrow">Publicaciones PDR · Editor</span><h2>{{ $post->exists?'Editar publicación':'Una nueva historia para compartir' }}</h2><p>El contenido y los archivos serán visibles sin iniciar sesión únicamente cuando publiques.</p></div><div class="pva-actions"><a class="pva-button secondary" href="{{ route('prevention.admin.index') }}">← Volver</a>@if($post->exists)<a class="pva-button" target="_blank" rel="noopener" href="{{ route('prevention.admin.preview',$post) }}"><i class="bi bi-eye"></i> Vista previa guardada</a>@endif</div></header>
@include('partials._alerts')
@if($errors->any())<div class="pva-card"><strong class="pva-title">Revisa estos campos antes de continuar</strong><ul class="pva-error-list">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><p class="pva-note">Si seleccionaste archivos, vuelve a adjuntarlos antes de guardar.</p></div>@endif
@if($post->status==='archived')<div class="pva-card pva-archived"><strong class="pva-title">Esta publicación está archivada</strong><p class="pva-note">Puedes editarla, guardarla como borrador o volver a publicarla cuando corresponda.</p></div>@endif
<form method="POST" action="{{ $post->exists?route('prevention.admin.update',$post):route('prevention.admin.store') }}" enctype="multipart/form-data" id="prevention-editor">@csrf @if($post->exists)@method('PUT')<input type="hidden" name="version" value="{{ $post->version }}">@endif
<div class="pva-editor"><div class="pva-fields"><section class="pva-card pva-fields"><h3 class="pva-title">Contenido de la publicación</h3><label>Título<input name="title" class="pva-input-title" maxlength="180" required value="{{ old('title',$post->title) }}" placeholder="¿Qué vamos a compartir con nuestra comunidad?"></label><label>Resumen breve<textarea name="excerpt" rows="2" maxlength="320" placeholder="Una introducción para el muro de novedades">{{ old('excerpt',$post->excerpt) }}</textarea></label><label>Contenido<textarea name="body" rows="14" maxlength="50000" placeholder="Escribe la noticia, comunicado o mensaje del equipo. Puedes separar las ideas en párrafos.">{{ old('body',$post->body) }}</textarea></label><p class="pva-note">Se presenta como texto de lectura. Agrega las imágenes, documentos y videos en la sección de archivos.</p></section>
<section class="pva-card"><h3 class="pva-title">Documentos, imágenes y videos</h3><p class="pva-note">PDF para el visor · JPG, PNG, WebP y GIF · videos MP4 o WebM. Hasta 8 archivos por envío, 100 MB por archivo y 300 MB en total. Cada publicación puede conservar hasta 12 archivos.</p><div class="pva-upload" style="margin-top:15px">
    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
    <strong class="pva-upload-title">Agrega material a tu publicación</strong>
    <input id="publication-files" class="pva-file-input" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.mp4,.webm" data-file-list="selected-files" aria-describedby="selected-files">
    <label for="publication-files" class="pva-file-picker"><i class="bi bi-plus-lg" aria-hidden="true"></i>Seleccionar archivos</label>
    <span id="selected-files" class="pva-inline-state" aria-live="polite">Ningún archivo seleccionado.</span>
    <span class="pva-note">Tus archivos se muestran en el portal, sin controles de descarga.</span>
</div>
@if($post->exists&&$post->media->count())<div class="pva-file-list">@foreach($post->media as $media)<div class="pva-file">@if($media->kind==='image')<img src="{{ route('prevention.public.media',$media) }}" alt="Vista previa de archivo">@else<i class="bi {{ $media->kind==='pdf'?'bi-file-earmark-pdf':'bi-play-circle' }}"></i>@endif<span class="pva-file-name">{{ $media->name }}<small>{{ number_format($media->size/1024/1024,1,',','.') }} MB @if($media->is_cover)· Portada actual @endif</small></span><label class="pva-check"><input type="checkbox" name="remove[]" value="{{ $media->id }}">Retirar</label></div>@endforeach</div>@endif</section>
<section class="pva-card pva-fields"><h3 class="pva-title">Video desde YouTube o Vimeo</h3><label>Enlace del video<input type="url" name="video_url" value="{{ old('video_url',$post->video_url) }}" maxlength="600" placeholder="https://www.youtube.com/watch?v=..."></label><p class="pva-note">Opcional. Se reproduce dentro de la publicación al pulsar el botón de video.</p></section>
<section class="pva-card"><div class="pva-save-bar"><button type="submit" name="intent" value="draft" class="pva-button"><i class="bi bi-file-earmark"></i> Guardar borrador</button><button type="submit" name="intent" value="publish" class="pva-button primary"><i class="bi bi-broadcast"></i> {{ $post->status==='published'?'Guardar y actualizar publicación':'Publicar en el muro' }}</button><span class="pva-submit-note" data-submit-message>Publicar hace visible el contenido en la página pública.</span></div></section></div>
<aside class="pva-editor-side"><section class="pva-card pva-fields"><div class="pva-head" style="margin:0"><h3 class="pva-title">Organización</h3><span class="pva-badge {{ $post->status }}">{{ \App\Models\PreventionPost::STATUSES[$post->status] }}</span></div><label>Categoría<select name="category_id" required><option value="">Elige una categoría</option>@foreach($categories->where('enabled',true) as $category)<option value="{{ $category->id }}" @selected((string)old('category_id',$post->category_id)===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></label><label>Formato principal<select name="kind" required>@foreach(\App\Models\PreventionPost::KINDS as $key=>$label)<option value="{{ $key }}" @selected(old('kind',$post->kind)===$key)>{{ $label }}</option>@endforeach</select></label><label class="pva-check"><input type="checkbox" name="pinned" value="1" @checked(old('pinned',$post->pinned))><span>Destacar en el muro<small class="pva-note" style="display:block;margin-top:3px">Se mostrará antes que las publicaciones habituales.</small></span></label></section>
<section class="pva-card pva-fields"><h3 class="pva-title">Imagen de portada</h3>@if($post->exists&&$post->cover)<img class="pva-cover" src="{{ route('prevention.public.media',$post->cover) }}" alt="Portada de la publicación" data-cover-preview>@else<img class="pva-cover" alt="Vista previa de portada" data-cover-preview hidden>@endif<div class="pva-upload compact">
    <i class="bi bi-image" aria-hidden="true"></i>
    <input id="publication-cover" class="pva-file-input" type="file" name="cover" accept="image/jpeg,image/png,image/webp,image/gif" data-cover-input aria-describedby="selected-cover">
    <label for="publication-cover" class="pva-file-picker">Elegir imagen de portada</label>
    <span id="selected-cover" class="pva-inline-state" aria-live="polite">Ninguna imagen seleccionada.</span>
</div><p class="pva-note">Opcional. Hasta 10 MB. Una imagen horizontal funciona bien en el muro. La portada también forma parte de la galería de la publicación.</p></section>
<section class="pva-card"><h3 class="pva-title">Antes de publicar</h3><p class="pva-note">Guarda un borrador y abre su vista previa para revisar el texto y los visores.</p><div class="pva-callout">Este es un espacio público de Prevención SAEP. Publica material preparado para compartir con todos los colaboradores.</div>@if($post->exists&&$post->isPublic())<a style="margin-top:15px" class="pva-button" target="_blank" rel="noopener" href="{{ route('prevention.public.show',$post) }}">Ver publicación pública</a>@endif</section>
@if($post->exists&&$post->events->count())<details class="pva-card"><summary class="pva-title" style="cursor:pointer">Historial de cambios</summary><div class="pva-history">@foreach($post->events->take(12) as $event)<div><strong>{{ ['created'=>'Creación','published'=>'Publicación actualizada','draft_saved'=>'Borrador guardado','archived'=>'Archivada','deleted'=>'Eliminada','restored'=>'Recuperada como borrador'][$event->action]??$event->action }}</strong><span>{{ $event->created_at->timezone('America/Santiago')->format('d/m/Y H:i') }} · {{ $event->actor?->nombre_completo?:'Equipo' }}</span></div>@endforeach</div></details>@endif
</aside></div></form>
@if($post->exists&&$post->status!=='archived')<section class="pva-card"><div class="pva-head" style="margin:0"><div><h3 class="pva-title">Retirar del muro</h3><p class="pva-note">Archivar conserva el contenido para el equipo y lo retira de la página pública.</p></div><form method="POST" action="{{ route('prevention.admin.archive',$post) }}" onsubmit="return confirm('¿Archivar esta publicación y retirarla del muro público?')">@csrf<button class="pva-button pva-danger" type="submit"><i class="bi bi-archive"></i> Archivar</button></form></div></section>@endif
@if($post->exists)
    @can('prevencion-publicaciones.eliminar')
        <section class="pva-card pva-danger-zone">
            <div class="pva-head" style="margin:0">
                <div><h3 class="pva-title">Eliminar publicación</h3><p class="pva-note">Retira esta publicación y sus archivos del portal público y del listado de gestión. Puedes recuperarla desde la papelera.</p></div>
                <form class="pva-confirm-form" method="POST" action="{{ route('prevention.admin.destroy',$post) }}" onsubmit="return confirm('¿Eliminar esta publicación? Se retirará del portal público y podrás recuperarla desde la papelera.')">
                    @csrf @method('DELETE')
                    <input type="hidden" name="version" value="{{ $post->version }}">
                    <button class="pva-button pva-danger" type="submit"><i class="bi bi-trash3"></i>Eliminar publicación</button>
                </form>
            </div>
        </section>
    @endcan
@endif
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/prevention-admin.js') }}?v={{ filemtime(public_path('js/prevention-admin.js')) }}" defer></script>
@endpush
