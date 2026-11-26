@props(['counts','label'])
@php
$items=collect($counts)->except('Sin fecha');$max=max(1,$items->max()??0);$points=[];$size=$items->count();
foreach($items->values() as $i=>$n){$points[]=['x'=>$size>1?45+($i/($size-1))*570:330,'y'=>175-($n/$max)*140,'n'=>$n,'label'=>$items->keys()[$i]];}
@endphp
@if($size)<figure class="pdr-chart"><svg viewBox="0 0 660 220" role="img" aria-label="{{ $label }}. {{ $size }} meses; valores disponibles en Ver datos del gráfico.">
@foreach([0,.5,1] as $fraction)<line x1="45" x2="615" y1="{{ 175-140*$fraction }}" y2="{{ 175-140*$fraction }}" stroke="var(--surface-border)"/><text x="35" y="{{ 179-140*$fraction }}" text-anchor="end">{{ round($max*$fraction,1) }}</text>
@endforeach<polyline points="{{ collect($points)->map(fn($p)=>$p['x'].','.$p['y'])->implode(' ') }}" fill="none" stroke="var(--accent-color)" stroke-width="3"/>
@foreach($points as $p)<circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="4" fill="var(--accent-color)"><title>{{ $p['label'] }}: {{ $p['n'] }}</title></circle>
@if($loop->first||$loop->last)<text x="{{ $p['x'] }}" y="202" text-anchor="middle">{{ $p['label'] }}</text>
@endif
@endforeach</svg><figcaption class="pdr-chart-caption">{{ $label }} · cantidad de registros por mes</figcaption></figure><details class="pdr-chart-table"><summary>Ver datos del gráfico</summary><table><thead><tr><th scope="col">Mes</th><th scope="col">Registros</th></tr></thead><tbody>
@foreach($items as $name=>$n)<tr><td>{{ $name }}</td><td>{{ $n }}</td></tr>
@endforeach</tbody></table></details>
@endif
