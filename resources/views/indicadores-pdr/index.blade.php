@extends('layouts.app')
@section('title','Indicadores PDR / SOP')
@section('content')
<div class="page-container pdr-hub">
    <div class="page-header"><div><h2 class="page-heading">Indicadores de Prevención</h2><p class="page-subheading">Selecciona una vista para consultar sus indicadores, filtros y reportes.</p></div></div>
    <div class="pdr-view-grid">@foreach($views as $v)<a class="glass-card pdr-view-card" href="{{ route($v['route'],$v['params']??[]) }}"><i class="bi {{ $v['icon'] }}" aria-hidden="true"></i><h3>{{ $v['label'] }}</h3><p>{{ $v['description'] }}</p><span>Ver indicadores <i class="bi bi-arrow-right" aria-hidden="true"></i></span></a>@endforeach</div>
</div>
@endsection
