@php
$pdrViews = \App\Support\PdrDashboardNavigation::available(auth()->user());
$pdrCurrent = collect($pdrViews)->first(fn($v) => request()->routeIs($v['route']) && (!isset($v['params']) || request()->route('view') === $v['params']['view']));
@endphp
<nav class="pdr-switcher glass-card" aria-label="Vistas de indicadores PDR y SOP">
 <div><span class="pdr-eyebrow">PREVENCIÓN SST</span><a href="{{ route('indicadores-pdr.index') }}" class="pdr-home">Indicadores PDR / SOP</a></div>
 <details class="pdr-view-menu">
  <summary aria-label="Seleccionar vista de indicadores"><span><small>Vista</small><strong>{{ $pdrCurrent['label']??'Todas las vistas' }}</strong></span><i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
  <div class="pdr-view-options">
   <a href="{{ route('indicadores-pdr.index') }}" @if(!$pdrCurrent) aria-current="page" @endif><i class="bi bi-grid" aria-hidden="true"></i><span>Todas las vistas</span></a>
   @foreach($pdrViews as $v)
   <a href="{{ route($v['route'],$v['params']??[]) }}" @if($pdrCurrent===$v) aria-current="page" @endif><i class="bi {{ $v['icon'] }}" aria-hidden="true"></i><span>{{ $v['label'] }}</span>@if($pdrCurrent===$v)<i class="bi bi-check2" aria-hidden="true"></i>@endif</a>
   @endforeach
  </div>
 </details>
</nav>
@once
<script>
document.addEventListener('click',function(e){document.querySelectorAll('.pdr-view-menu[open]').forEach(function(menu){if(!menu.contains(e.target))menu.open=false;});});
document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.pdr-view-menu[open]').forEach(function(menu){menu.open=false;menu.querySelector('summary').focus();});}});
</script>
@endonce
