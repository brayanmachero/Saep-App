@props(['counts','label'])
@php
$items=collect($counts)->filter(fn($n)=>$n>0);$total=$items->sum();$colors=['#2563eb','#0d9488','#ea580c','#7c3aed','#be185d','#64748b'];
if($items->count()>6){$rest=$items->slice(5)->sum();$items=$items->take(5);$items['Otras categorías']=$rest;}
$offset=0;
@endphp
@if($total>0)<figure class="pdr-chart"><svg viewBox="0 0 260 230" role="img" aria-label="{{ $label }}: {{ $total }} registros. Distribución detallada a continuación."><circle cx="130" cy="110" r="78" fill="none" stroke="var(--surface-border)" stroke-width="30"/>
@foreach($items as $name=>$n)
@php($portion=100*$n/$total)<circle cx="130" cy="110" r="78" fill="none" stroke="{{ $colors[$loop->index] }}" stroke-width="30" pathLength="100" stroke-dasharray="{{ $portion }} {{ 100-$portion }}" stroke-dashoffset="{{ -$offset }}" transform="rotate(-90 130 110)"><title>{{ $name }}: {{ $n }} ({{ round($portion,1) }}%)</title></circle>
@php($offset+=$portion)
@endforeach<text x="130" y="113" text-anchor="middle" class="pdr-total">{{ $total }}</text><text x="130" y="135" text-anchor="middle">registros</text></svg><figcaption><table class="pdr-donut-table"><thead><tr><th>Categoría</th><th>Registros</th><th>%</th></tr></thead><tbody>
@foreach($items as $name=>$n)<tr><td><span><i class="pdr-chart-dot" style="background:{{ $colors[$loop->index] }}" aria-hidden="true"></i>{{ $name }}</span></td><td>{{ $n }}</td><td>{{ round(100*$n/$total,1) }}%</td></tr>
@endforeach</tbody></table></figcaption></figure>
@endif
