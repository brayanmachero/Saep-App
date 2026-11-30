@props(['label','value','icon'=>'bi-files','color'=>'#2563eb'])
<div class="glass-card pdr-stat" style="--pdr-stat-color:{{ $color }}"><div class="pdr-stat-icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></div><div><div class="pdr-stat-value">{{ $value }}</div><div class="pdr-stat-label">{{ $label }}</div></div></div>
