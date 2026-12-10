@extends('prevention.public.layout')
@php
    $filters=$filters??['vista'=>'muro'];
    $portalUrl=fn($extra=[])=>route('prevention.public.index',array_merge(\Illuminate\Support\Arr::only($filters,['q','categoria','tipo','vista','orden']),$extra));
    $portalDate=fn($value)=>$value?\Carbon\Carbon::parse($value)->timezone('America/Santiago')->locale('es')->translatedFormat('d M Y'):'Sin publicar';
@endphp

@section('content')
<section class="pvp-hero"><div class="pvp-hero-copy"><span class="pvp-eyebrow"><i class="bi bi-shield-check"></i> Prevención de Riesgos SAEP</span><h1>La prevención se vive<br><em>en equipo.</em></h1><p>Noticias, campañas y recursos para estar informados, aprender y construir juntos una cultura de cuidado.</p><span class="pvp-hero-tag"><i class="bi bi-people"></i> Nuestro espacio para informarnos y participar</span></div></section>
<div class="pvp-grid">@include('prevention.public._left')<section class="pvp-feed" aria-label="Publicaciones de Prevención">
<form class="pvp-search" method="GET" action="{{ route('prevention.public.index') }}"><i class="bi bi-search"></i><label for="portal-search" class="sr-only">Buscar publicaciones</label><input id="portal-search" name="q" value="{{ $filters['q']??'' }}" placeholder="Buscar noticias, documentos o temas…" maxlength="120">@foreach(\Illuminate\Support\Arr::only($filters,['categoria','tipo','vista','orden']) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach<button type="submit">Buscar</button></form>
<nav class="pvp-filter-bar" aria-label="Tipo de contenido">@foreach(($filters['vista']==='biblioteca'?[''=>'Todo','document'=>'Documentos','video'=>'Videos','gallery'=>'Imágenes']:[''=>'Todo','news'=>'Noticias','notice'=>'Comunicados','document'=>'Documentos','video'=>'Videos','gallery'=>'Imágenes']) as $key=>$label)<a class="{{ ($filters['tipo']??'')===$key?'active':'' }}" href="{{ $portalUrl(['tipo'=>$key]) }}">{{ $label }}</a>@endforeach</nav>
<div class="pvp-feed-heading"><div><h2>{{ $filters['vista']==='biblioteca'?'Biblioteca para consultar':'Novedades de nuestra comunidad' }}</h2><p>{{ $filters['vista']==='biblioteca'?$resources->total():$posts->total()+($featured?1:0) }} {{ $filters['vista']==='biblioteca'?($resources->total()===1?'recurso disponible':'recursos disponibles'):(($posts->total()+($featured?1:0))===1?'publicación en esta selección':'publicaciones en esta selección') }}</p></div>@if(!empty($filters['q'])||!empty($filters['tipo'])||!empty($filters['categoria']))<a class="pvp-muted" href="{{ route('prevention.public.index',['vista'=>$filters['vista']]) }}">Limpiar filtros</a>@endif</div>
@if($filters['vista']==='biblioteca')
    @if($resources->count())
        <div class="pvp-library">
            @foreach($resources as $media)
                <a class="pvp-card pvp-library-card" href="{{ route('prevention.public.show',$media->post) }}#archivo-{{ $media->id }}">
                    @if($media->kind==='image')
                        <img src="{{ route('prevention.public.media',$media) }}" alt="{{ $media->post->title }}" loading="lazy">
                    @else
                        <span class="pvp-library-icon"><i class="bi {{ $media->kind==='pdf'?'bi-file-earmark-pdf':'bi-play-circle' }}"></i></span>
                    @endif
                    <h3>{{ $media->name }}</h3>
                    <p>{{ $media->post->category->name }}</p>
                    <span class="pvp-readmore">{{ $media->kind==='video'?'Ver video':($media->kind==='pdf'?'Abrir visor':'Ver imagen') }} <i class="bi bi-arrow-up-right"></i></span>
                </a>
            @endforeach
        </div>
        @include('prevention.public._pager',['page'=>$resources])
    @else
        @include('prevention.public._empty',['library'=>true])
    @endif
@else
    @if($featured&&$posts->currentPage()===1)
        @include('prevention.public._card',['post'=>$featured])
    @endif
    @forelse($posts as $post)
        @include('prevention.public._card',['post'=>$post])
    @empty
        @unless($featured)
            @include('prevention.public._empty')
        @endunless
    @endforelse
    @include('prevention.public._pager',['page'=>$posts])
@endif
</section>@include('prevention.public._right')</div>
@endsection
