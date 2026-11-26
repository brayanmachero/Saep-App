
@php($pdrViews = \App\Support\PdrDashboardNavigation::available(auth()->user()))
<nav class="pdr-switcher glass-card" aria-label="Vistas de indicadores PDR y SOP">
    <div><span class="pdr-eyebrow">PREVENCIÓN SST</span><a href="{{ route('indicadores-pdr.index') }}" class="pdr-home">Indicadores PDR / SOP</a></div>
    <label class="pdr-view-label">Vista<select class="form-input" aria-label="Seleccionar vista de indicadores" onchange="if(this.value) window.location.assign(this.value)"><option value="{{ route('indicadores-pdr.index') }}" @selected(request()->routeIs('indicadores-pdr.index'))>Todas las vistas</option>
@foreach($pdrViews as $v)<option value="{{ route($v['route'],$v['params']??[]) }}" @selected((request()->routeIs($v['route']) && (!isset($v['params']) || request()->route('view')===$v['params']['view'])))>{{ $v['label'] }}</option>
@endforeach</select></label>
    <details class="pdr-view-links"><summary>Ver accesos</summary><div>
@foreach($pdrViews as $v)<a href="{{ route($v['route'],$v['params']??[]) }}"
@if((request()->routeIs($v['route']) && (!isset($v['params']) || request()->route('view')===$v['params']['view']))) aria-current="page"
@endif>{{ $v['label'] }}</a>
@endforeach</div></details>
</nav>
