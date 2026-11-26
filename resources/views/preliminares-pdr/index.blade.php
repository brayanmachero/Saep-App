@extends('layouts.app')
@section('title', 'Preliminares PDR')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/reglas-oro.css') }}?v={{ filemtime(public_path('css/reglas-oro.css')) }}">
<style>.oro .prelim-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}@media(max-width:600px){.oro .prelim-kpis{grid-template-columns:1fr}}.prelim-table{min-width:900px}.prelim-table td{vertical-align:top}.prelim-table details{min-width:180px;max-width:340px}.prelim-table summary{cursor:pointer;color:var(--text-main);padding:.3rem}.prelim-table dl{display:grid;gap:.35rem;margin-top:.5rem}.prelim-table dt{font-weight:600}.prelim-table dd{margin:0 0 .4rem;overflow-wrap:anywhere}.prelim-panel{scroll-margin-top:80px}.prelim-more{margin-top:1rem}.prelim-more summary{cursor:pointer;font-size:.82rem;color:var(--text-main)}.prelim-note{font-size:.78rem;color:var(--text-muted);margin-top:.6rem!important;line-height:1.6}.prelim-table tbody td:nth-child(2),.prelim-table tbody td:nth-child(4){min-width:150px;max-width:240px;overflow-wrap:anywhere}</style>
@endpush
@section('content')
@php
    $names=['desde'=>'Desde','hasta'=>'Hasta','centro'=>'CD','reportante'=>'Reportante','tipo'=>'Tipo de incidente'];
    $active=collect($filters)->filter(fn($v)=>filled($v));
@endphp
<div class="page-container oro pdr-dashboard">
    <div class="page-header oro-head pdr-hero"><div><span class="pdr-eyebrow">PREVENCIÓN · SEGURIDAD Y SALUD</span><h2 class="page-heading"><i class="bi bi-clipboard2-pulse oro-accent" aria-hidden="true"></i> Reportes preliminares PDR</h2><p class="page-subheading">Incidentes y accidentes · Formulario Kizeo 973785</p></div>
    @if(auth()->user()->tieneAcceso('kizeo_analytics','puede_editar'))<form method="POST" action="{{ route('preliminares-pdr.sync') }}" onsubmit="this.querySelector('button').disabled=true;">@csrf<button class="btn-premium" @disabled($syncRunning)><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> {{ $syncRunning ? 'Sincronización en curso' : 'Sincronizar datos' }}</button></form>@endif</div>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-error" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div class="oro-muted pdr-sync" role="status">@if($lastSync)Actualizado {{ \Carbon\Carbon::parse($lastSync['at'])->timezone('America/Santiago')->format('d/m/Y H:i') }} (Chile) · {{ $lastSync['total'] }} reportes terminados · {{ $lastSync['excluded'] }} registros no terminados excluidos.@else Aún no hay una sincronización completa.@endif
    @if($syncRunning)<strong>Actualización en cola o en curso.</strong> <a class="oro-refresh" href="{{ route('preliminares-pdr.index',$filters) }}">Actualizar estado</a>@elseif(($syncStatus['state']??'')==='failed')<strong>La última actualización falló. Se conservan los datos anteriores.</strong>@endif</div>
    <section class="glass-card oro-card"><div class="oro-filter-heading"><h3><i class="bi bi-funnel oro-accent" aria-hidden="true"></i> Filtros</h3><span class="oro-muted">{{ $active->count() }} {{ $active->count()===1?'activo':'activos' }}</span></div>
        <div class="oro-filter-summary">@forelse($active as $key=>$value)<span class="oro-filter-chip">{{ $names[$key] }}: {{ in_array($key,['desde','hasta'])?\Carbon\Carbon::parse($value)->format('d/m/Y'):$value }}</span>@empty<span class="oro-muted">Histórico completo · Fecha del evento</span>@endforelse</div>
        <form method="GET" action="{{ route('preliminares-pdr.index') }}" class="oro-filters">
            <label>Desde<input class="form-input" type="date" name="desde" value="{{ $filters['desde']??'' }}"></label><label>Hasta<input class="form-input" type="date" name="hasta" value="{{ $filters['hasta']??'' }}"></label>
            @foreach(['centro'=>'Centro de distribución','tipo'=>'Tipo de incidente','reportante'=>'Quién realiza el reporte'] as $key=>$label)<label>{{ $label }}<select class="form-input" name="{{ $key }}"><option value="">Todos</option>@foreach($options[$key] as $value)<option @selected(($filters[$key]??'')===$value)>{{ $value }}</option>@endforeach</select></label>@endforeach
            <div class="oro-filter-actions"><button class="btn-secondary"><i class="bi bi-funnel-fill" aria-hidden="true"></i> Aplicar filtros</button><a class="btn-ghost" href="{{ route('preliminares-pdr.index') }}"><i class="bi bi-x-circle" aria-hidden="true"></i> Limpiar filtros</a></div>
        </form>
    </section>
    <div class="oro-kpis prelim-kpis">@foreach(['Reportes terminados'=>$analytics['total'],'CD identificados'=>$analytics['centros'],'Reportantes identificados'=>$analytics['reportantes']] as $label=>$count)<x-pdr-stat :label="$label" :value="$count" :color="['#2563eb','#16a34a','#8b5cf6'][$loop->index]" :icon="['bi-files','bi-buildings','bi-people'][$loop->index]" />@endforeach</div>
    <p class="oro-muted">Cada registro Kizeo cuenta como un reporte. Los gráficos muestran lo declarado en el formulario, no una calificación final de la investigación.</p>
    @if($analytics['undated'])<div class="oro-note">{{ $analytics['undated'] }} reportes de la base completa no tienen fecha válida del evento. Se excluyen al aplicar un período.</div>@endif
    @if(!$analytics['total'])<div class="oro-empty-state"><i class="bi bi-inbox" aria-hidden="true"></i><strong>{{ $lastSync?'Sin reportes para esta selección':'Datos pendientes de sincronización' }}</strong><p>{{ $lastSync?'Prueba otro período o limpia los filtros.':'Los datos se actualizan cada hora; un usuario con permiso de edición también puede iniciar la carga.' }}</p></div>@else
    <div class="oro-note">Edad y antigüedad se muestran según lo informado. «Sin dato» significa que el campo no fue informado; «Sin rango calculable» conserva un valor que no permite asignar un tramo. Los campos añadidos recientemente pueden estar vacíos en reportes antiguos. «Categoría histórica sin etiqueta» identifica códigos antiguos que ya no tienen nombre en el catálogo actual; se conserva su código original en el detalle.</div>
    <div class="oro-grid">
    @foreach($analytics['charts'] as $key=>$chart)
        @php($series=$key==='mes'?$chart['counts']:$chart['counts']->take(10))
        <section class="glass-card oro-card prelim-panel {{ $key==='mes'?'oro-months':'' }}"><h3>{{ $chart['label'] }}</h3><p class="oro-muted">{{ $key==='mes'?'Orden cronológico':'Hasta 10 categorías con mayor cantidad' }} · filtros aplicados</p>
        @if($key==='antiguedad_tramo')<p class="prelim-note">Solo se agrupan valores con unidades explícitas (años, meses o días); para días se usa un mes promedio de 30,4375 días.</p>@endif
        @if($key==='tipo')<x-pdr-donut :counts="$chart['counts']" :label="$chart['label']" />@endif
        @if($key==='mes')<x-pdr-trend :counts="$chart['counts']" :label="$chart['label']" />@else
        @foreach($series as $label=>$count)<div class="oro-rank"><span class="oro-rank-label">{{ $label }}</span><div class="oro-track"><span style="width:{{ 100*$count/max(1,$series->max()) }}%"></span></div><strong>{{ $count }}</strong></div>@endforeach
        @endif
        @if($key!=='mes' && $chart['counts']->count()>10)<details class="prelim-more"><summary>Ver todas las categorías ({{ $chart['counts']->count() }})</summary><div class="oro-scroll" tabindex="0" role="region" aria-label="Todas las categorías: {{ $chart['label'] }}"><table class="oro-table"><thead><tr><th scope="col">Categoría</th><th scope="col">Reportes</th></tr></thead><tbody>@foreach($chart['counts'] as $label=>$count)<tr><td>{{ $label }}</td><td>{{ $count }}</td></tr>@endforeach</tbody></table></div></details>@endif
        </section>
    @endforeach
    </div>
    @endif
    <section class="glass-card oro-card"><h3>Detalle de reportes</h3><p class="oro-muted">Abre «Ver datos» para consultar los valores declarados de cada registro. Los gráficos incluyen todas las páginas.</p><p class="oro-mobile-hint">Desliza horizontalmente para ver todas las columnas.</p>
    <div class="oro-scroll oro-detail-scroll" tabindex="0" role="region" aria-label="Detalle de reportes preliminares"><table class="oro-table prelim-table"><thead><tr><th scope="col">Fecha del evento</th><th scope="col">CD</th><th scope="col">Tipo de incidente</th><th scope="col">Reportante</th><th scope="col">Datos declarados</th><th scope="col">Registro</th></tr></thead><tbody>
    @forelse($records as $r)<tr><td>{{ $r->fecha?->format('d/m/Y')??'Sin fecha' }}</td><td>{{ $r->centro }}</td><td>{{ $r->tipo }}</td><td>{{ $r->reportante }}</td><td><details><summary>Ver datos</summary><dl>@foreach(['edad'=>'Edad','antiguedad'=>'Antigüedad en el cargo','lugar'=>'Lugar','maquina'=>'Máquina','contacto'=>'Contacto','cuerpo'=>'Parte del cuerpo','lesion'=>'Lesión','causa'=>'Acción / condición'] as $key=>$label)<div><dt>{{ $label }}</dt><dd><span title="{{ $r->$key }}">{{ \App\Support\PdrHistoricalLabels::display((string)$r->$key) }}</span></dd></div>@endforeach</dl></details></td><td>{{ $r->record_id }}</td></tr>@empty<tr><td colspan="6" class="oro-empty">Sin reportes para esta selección.</td></tr>@endforelse
    </tbody></table></div><div class="oro-pagination"><p class="oro-muted">Mostrando {{ $records->firstItem()??0 }}–{{ $records->lastItem()??0 }} de {{ $records->total() }} reportes.</p>{{ $records->links() }}</div>
    </section>
</div>
@endsection
