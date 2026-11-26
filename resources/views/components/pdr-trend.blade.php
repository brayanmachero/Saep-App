@props(['counts','label'])
@php
$items=collect($counts)->except('Sin fecha');$max=max(2,ceil(($items->max()??0)/2)*2);$points=[];$size=$items->count();$tickCount=min(6,$size);$tickIndexes=$tickCount>1?array_map(fn($i)=>(int)round($i*($size-1)/($tickCount-1)),range(0,$tickCount-1)):[0];
foreach($items->values() as $i=>$n){$points[]=['x'=>$size>1?45+($i/($size-1))*570:330,'y'=>175-($n/$max)*140,'n'=>$n,'label'=>$items->keys()[$i]];}
@endphp
@if($size)<figure class="pdr-chart"><svg viewBox="0 0 660 220" role="img" aria-label="{{ $label }}. {{ $size }} meses; valores disponibles en Ver datos del gráfico.">
@foreach([0,.5,1] as $fraction)<line x1="45" x2="615" y1="{{ 175-140*$fraction }}" y2="{{ 175-140*$fraction }}" stroke="var(--surface-border)"/><text x="35" y="{{ 179-140*$fraction }}" text-anchor="end">{{ round($max*$fraction,1) }}</text>
@endforeach<polyline points="{{ collect($points)->map(fn($p)=>$p['x'].','.$p['y'])->implode(' ') }}" fill="none" class="pdr-line" stroke="#3b82f6" stroke-width="3"/>
@foreach($points as $p)<circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="4" class="pdr-point" fill="#3b82f6"><title>{{ $p['label'] }}: {{ $p['n'] }}</title></circle>
@if(in_array($loop->index,$tickIndexes,true))<text x="{{ $p['x'] }}" y="202" text-anchor="middle">{{ $p['label'] }}</text>
@endif
@if($size<=12)<text class="pdr-point-value" x="{{ $p['x'] }}" y="{{ $p['y']-12 }}" text-anchor="middle">{{ $p['n'] }}</text>@endif
@endforeach</svg><figcaption class="pdr-chart-caption">{{ $label }} · cantidad de registros por mes</figcaption></figure><details class="pdr-chart-table"><summary>Ver datos del gráfico</summary><table><thead><tr><th scope="col">Mes</th><th scope="col">Registros</th></tr></thead><tbody>
@foreach($items as $name=>$n)<tr><td>{{ $name }}</td><td>{{ $n }}</td></tr>
@endforeach</tbody></table></details>
@endif
