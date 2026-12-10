@extends('layouts.app')
@section('title','Publicaciones Prevención')
@include('prevention.admin._styles')
@section('content')
<div class="page-container pva">
    <header class="pva-hero">
        <div><span class="pva-eyebrow">Prevención SST · Comunicación y comunidad</span><h2>Publicaciones de Prevención</h2><p>Prepara noticias, comunicados, imágenes, documentos y videos para el muro público de SAEP.</p></div>
        <div class="pva-actions">
            <a class="pva-button secondary" target="_blank" rel="noopener" href="{{ route('prevention.public.index') }}"><i class="bi bi-box-arrow-up-right"></i> Ver muro público</a>
            @can('prevencion-publicaciones.crear')
                <a class="pva-button" href="{{ route('prevention.admin.create') }}"><i class="bi bi-plus-lg"></i> Nueva publicación</a>
            @endcan
        </div>
    </header>
    @include('partials._alerts')
    @if($errors->any())
        <div class="pva-card"><ul class="pva-error-list">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="pva-stats">
        @foreach([['published','Publicadas','bi-broadcast','#22986a','#22986a15'],['draft','En preparación','bi-pencil-square','#d28a2e','#d28a2e15'],['archived','Archivadas','bi-archive','#788da0','#788da015'],['trash','En papelera','bi-trash3','#be6453','#be645315'],['likes','Me gusta','bi-heart','#c8755d','#c8755d15']] as [$key,$label,$icon,$color,$tint])
            <div class="pva-card pva-stat" style="--accent:{{ $color }};--tint:{{ $tint }}"><i class="bi {{ $icon }}"></i><div><strong>{{ $stats[$key] }}</strong><span>{{ $label }}</span></div></div>
        @endforeach
    </div>
    <nav class="pva-view-tabs" aria-label="Vistas de publicaciones">
        <a href="{{ route('prevention.admin.index') }}" class="{{ !$trash?'active':'' }}"><i class="bi bi-newspaper"></i>Publicaciones</a>
        <a href="{{ route('prevention.admin.index',['status'=>'trash']) }}" class="{{ $trash?'active':'' }}"><i class="bi bi-trash3"></i>Papelera ({{ $stats['trash'] }})</a>
    </nav>
    <form method="GET" class="pva-card">
        <div class="pva-filters">
            <label>Buscar publicación<input name="q" value="{{ $filters['q']??'' }}" maxlength="120" placeholder="Título, tema o contenido"></label>
            <label>Categoría<select name="category"><option value="">Todas las categorías</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)($filters['category']??'')===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></label>
            <label>Estado<select name="status"><option value="">Todos los estados</option>@foreach(\App\Models\PreventionPost::STATUSES+['trash'=>'Eliminadas (papelera)'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['status']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
            <label>Formato<select name="kind"><option value="">Todos los formatos</option>@foreach(\App\Models\PreventionPost::KINDS as $key=>$label)<option value="{{ $key }}" @selected(($filters['kind']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
        </div>
        <div class="pva-filter-footer"><button type="submit" class="pva-button primary"><i class="bi bi-funnel"></i> Filtrar</button><a class="pva-link" href="{{ route('prevention.admin.index',$trash?['status'=>'trash']:[]) }}">Limpiar filtros</a><a class="pva-link" style="margin-left:auto" href="{{ route('prevention.admin.categories') }}"><i class="bi bi-grid"></i> Gestionar categorías</a></div>
    </form>
    <section class="pva-card">
        <div class="pva-head"><div><h3 class="pva-title">{{ $trash?'Papelera de publicaciones':'Contenido del equipo' }}</h3><p class="pva-note">{{ $posts->total() }} {{ $posts->total()===1?'publicación':'publicaciones' }} en esta selección. {{ $trash?'Las publicaciones eliminadas y sus archivos no son visibles para el público. Al recuperarlas vuelven como borrador.':'Los borradores y archivos de publicaciones archivadas no son visibles para el público.' }}</p></div></div>
        @if($posts->count())
            <div class="pva-table-wrap"><table class="pva-table">
                <thead><tr><th>Publicación</th><th>Categoría / formato</th><th>Estado</th><th>Actualización</th><th>Reacciones</th><th>Acciones</th></tr></thead>
                <tbody>
                    @foreach($posts as $post)
                        <tr>
                            <td><div class="pva-post-label">
                                @if(!$trash&&$post->cover)
                                    <img class="pva-thumb" src="{{ route('prevention.public.media',$post->cover) }}" alt="">
                                @else
                                    <span class="pva-thumb"><i class="bi {{ ['document'=>'bi-file-earmark-pdf','video'=>'bi-play-circle','gallery'=>'bi-images','notice'=>'bi-megaphone','news'=>'bi-newspaper'][$post->kind] }}"></i></span>
                                @endif
                                <div><strong>{{ $post->title }}</strong><small>{{ $post->media->count() }} {{ $post->media->count()===1?'archivo':'archivos' }} · {{ $post->author?->nombre_completo?:'Equipo de Prevención' }}</small>
                                    @if($post->pinned&&!$trash)<span class="pva-badge pinned"><i class="bi bi-pin-angle"></i> Destacada</span>@endif
                                </div>
                            </div></td>
                            <td>{{ $post->category->name }}<small>{{ \App\Models\PreventionPost::KINDS[$post->kind] }}</small></td>
                            <td><span class="pva-badge {{ $trash?'deleted':$post->status }}">{{ $trash?'Eliminada':\App\Models\PreventionPost::STATUSES[$post->status] }}</span></td>
                            <td>{{ $post->updated_at->timezone('America/Santiago')->format('d/m/Y H:i') }}
                                @if($trash)<small>Eliminada {{ $post->deleted_at->timezone('America/Santiago')->format('d/m/Y H:i') }}</small>
                                @elseif($post->published_at)<small>Publicada {{ $post->published_at->timezone('America/Santiago')->format('d/m/Y') }}</small>@endif
                            </td>
                            <td><i class="bi bi-heart"></i> {{ $post->likes_count }}</td>
                            <td><div class="pva-actions">
                                @if($trash)
                                    @can('prevencion-publicaciones.eliminar')
                                        <form class="pva-confirm-form" method="POST" action="{{ route('prevention.admin.restore',$post) }}">@csrf<input type="hidden" name="version" value="{{ $post->version }}"><button class="pva-button" type="submit"><i class="bi bi-arrow-counterclockwise"></i>Recuperar borrador</button></form>
                                    @endcan
                                @else
                                    @can('prevencion-publicaciones.editar')<a class="pva-button" href="{{ route('prevention.admin.edit',$post) }}">Editar</a>@endcan
                                    <a class="pva-link" target="_blank" rel="noopener" href="{{ route('prevention.admin.preview',$post) }}">Vista previa</a>
                                    @can('prevencion-publicaciones.eliminar')
                                        <form class="pva-confirm-form" method="POST" action="{{ route('prevention.admin.destroy',$post) }}" onsubmit="return confirm('¿Eliminar esta publicación? Se retirará del portal público y podrás recuperarla desde la papelera.')">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $post->version }}"><button class="pva-button pva-danger" type="submit"><i class="bi bi-trash3"></i>Eliminar</button></form>
                                    @endcan
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @include('prevention.admin._pager',['page'=>$posts])
        @else
            <div class="pva-empty">
                <i class="bi {{ $trash?'bi-trash3':'bi-newspaper' }}"></i>
                <h3>{{ $trash?'La papelera está vacía':(empty($filters)?'Comencemos a compartir':'No hay publicaciones para esta selección') }}</h3>
                <p>{{ $trash?'Las publicaciones que elimines aparecerán aquí para que puedas recuperarlas.':'El muro se alimenta con las publicaciones del equipo. Puedes preparar un borrador y revisarlo antes de hacerlo visible.' }}</p>
                @unless($trash)
                    @can('prevencion-publicaciones.crear')<a class="pva-button primary" href="{{ route('prevention.admin.create') }}">Crear primera publicación</a>@endcan
                @endunless
            </div>
        @endif
    </section>
</div>
@endsection
