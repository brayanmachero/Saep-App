@extends('layouts.app')
@section('title','Mi revisión de personal')
@push('styles')
<style>
.personnel-review{min-width:0;width:100%;--review-blue:#1e3a5f;display:grid;gap:18px;max-width:1900px;margin:auto}.personnel-review>*{min-width:0}.pr-hero{flex-wrap:wrap;background:linear-gradient(115deg,#172d49,#214e65);color:#fff;padding:26px;border-radius:16px;display:flex;align-items:center;justify-content:space-between;gap:20px}.pr-hero>div:first-child{min-width:0;flex:1 1 440px}.pr-hero h2{font-size:1.45rem;margin:8px 0}.pr-hero p{font-size:.85rem;color:#d7e4f2;margin:0;max-width:800px}.pr-eyebrow{font-size:.7rem;letter-spacing:.1em;color:#8be8f5;text-transform:uppercase}.pr-actions{display:flex;gap:8px;flex-wrap:wrap;flex-shrink:0}.pr-actions button,.pr-actions a{font:inherit;font-size:.8rem;cursor:pointer;border:1px solid #b8c9d9;background:#fff;color:#193453;padding:10px 14px;border-radius:8px;text-decoration:none;display:inline-flex;align-items:center;gap:6px}.pr-card{min-width:0;background:var(--card-bg,#fff);border:1px solid var(--border-color,#e2e8f0);border-radius:13px;padding:20px}.pr-time-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.pr-time-grid strong{display:block;margin:6px 0;font-size:.95rem}.pr-label{font-size:.77rem;color:var(--text-muted,#64748b)}.pr-note{font-size:.78rem;color:var(--text-muted,#64748b);line-height:1.55;margin:8px 0 0}.pr-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px}.pr-stat{border-top:3px solid #3b82f6}.pr-stat strong{font-size:1.8rem;display:block;margin-bottom:4px}.pr-stat.green{border-top-color:#22c55e}.pr-stat.orange{border-top-color:#f97316}.pr-stat.purple{border-top-color:#8b5cf6}.pr-stat.gray{border-top-color:#64748b}.pr-filters{display:grid;grid-template-columns:1.5fr repeat(4,minmax(120px,1fr));gap:12px}.pr-filters label{font-size:.77rem;display:grid;gap:7px;color:var(--text-muted,#64748b)}.pr-filters input,.pr-filters select{width:100%;min-width:0;padding:9px 10px;border:1px solid var(--border-color,#d7dee8);border-radius:7px;color:var(--text-primary,#172033);background:var(--card-bg,#fff);font:inherit;font-size:.8rem}.pr-filter-actions{display:flex;gap:12px;align-items:center;margin-top:14px}.pr-filter-actions button{background:#1c3556;color:white;border:0;border-radius:7px;padding:9px 16px;cursor:pointer}.pr-filter-actions a{font-size:.8rem;color:var(--text-muted,#64748b)}.pr-table-wrap{overflow:auto}.pr-table{border-collapse:collapse;width:100%;font-size:.8rem;text-align:left;min-width:1200px}.pr-table th{font-size:.7rem;color:var(--text-muted,#64748b);text-transform:uppercase;font-weight:600;white-space:nowrap;padding:12px 10px;border-bottom:1px solid var(--border-color,#e2e8f0)}.pr-table td{padding:14px 10px;vertical-align:top;border-bottom:1px solid var(--border-color,#e2e8f0)}.pr-table td:first-child{min-width:210px}.pr-table small{display:block;color:var(--text-muted,#64748b);margin-top:5px;line-height:1.45}.pr-badge{display:inline-block;font-size:.72rem;font-weight:600;border-radius:6px;padding:5px 8px;background:#edf2f7;color:#475569;white-space:nowrap}.pr-ok,.pr-vigente{background:#e1f7e8;color:#147a40}.pr-missing,.pr-excluded_present,.pr-error{background:#ffeddc;color:#ac4a05}.pr-changed,.pr-duplicate{background:#f0e8ff;color:#7040b2}.pr-detail{margin-top:9px;font-size:.75rem;max-width:330px}.pr-detail summary{color:#267090;cursor:pointer}.pr-detail p{line-height:1.5;margin:9px 0}.pr-detail ul{padding-left:16px;color:var(--text-muted,#64748b)}.pr-empty{text-align:center;padding:45px;color:var(--text-muted,#64748b)}.pr-list-heading{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:12px}.pr-list-heading h3{font-size:.95rem;margin:0}.pr-pagination{display:flex;justify-content:space-between;align-items:center;gap:14px;font-size:.8rem;margin-top:18px}.pr-pagination a{padding:8px 12px;border:1px solid var(--border-color,#d7dee8);border-radius:7px;text-decoration:none;color:var(--text-primary,#172033)}.pr-warning{border-left:3px solid #f97316}.pr-info{border-left:3px solid #0ea5e9}.pr-refresh{font-size:.8rem;color:var(--text-muted,#64748b)}
@media(max-width:1100px){.pr-hero{align-items:flex-start;flex-direction:column}.pr-filters{grid-template-columns:repeat(2,minmax(0,1fr))}.pr-stats{grid-template-columns:repeat(3,minmax(0,1fr))}.pr-time-grid{grid-template-columns:1fr}}
@media(max-width:600px){.pr-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.pr-filters{grid-template-columns:1fr}.pr-hero{padding:20px}.pr-card{padding:16px}.pr-list-heading{align-items:flex-start;flex-direction:column}.pr-pagination{flex-wrap:wrap}}
</style>
@endpush
@section('content')
@php
    $dateLabel=fn($date)=>$date ? \Carbon\Carbon::parse($date)->timezone('America/Santiago')->format('d/m/Y H:i') : 'Sin registro';
    $shortDate=fn($date)=>$date ? \Carbon\Carbon::parse($date)->format('d/m/Y') : null;
    $runSummary=$latestRun?->summary ? json_decode($latestRun->summary,true) : [];
    $listId=config('services.kizeo.personal_cdd_list_id');
    $stale=$snapshot?->fetched_at && \Carbon\Carbon::parse($snapshot->fetched_at)->lt(now()->subHours(2));
@endphp
<div class="page-container personnel-review">
    <div class="pr-hero">
        <div><span class="pr-eyebrow"><i class="bi bi-person-lock"></i> Revisión privada · solo tu cuenta</span>
            <h2>Personal SAEP y Kizeo</h2><p>Consulta quién tiene contrato vigente, quién está presente en la lista avanzada y qué necesita revisión.</p>
        </div>
        <div class="pr-actions">
            <a href="{{ route('personnel-review.index',array_merge(request()->except('page'),['export'=>'csv'])) }}"><i class="bi bi-download"></i> Descargar CSV</a>
            <form action="{{ route('personnel-review.refresh',request()->only(['q','vigencia','estado','centro','empresa','talana'])) }}" method="POST">@csrf<button type="submit"><i class="bi bi-arrow-repeat"></i> Consultar Kizeo ahora</button></form>
        </div>
    </div>
    @include('partials._alerts')
    <div class="pr-time-grid">
        <div class="pr-card"><span class="pr-label">Última lectura de contratos Talana en SAEP</span><strong>{{ $dateLabel($lastTalana) }}</strong><p class="pr-note">Datos de personas: {{ $dateLabel($lastPersonas) }}. Fechas en hora de Chile.</p></div>
        <div class="pr-card"><span class="pr-label">Última sincronización con Kizeo</span><strong>{{ $latestRun ? $dateLabel($latestRun->finished_at ?: $latestRun->started_at) : $dateLabel($lastConfirmed) }}</strong>
            <p class="pr-note">@if($latestRun){{ $latestRun->status==='running' && \Carbon\Carbon::parse($latestRun->started_at)->lt(now()->subHour()) ? 'Sin finalización registrada; revisar proceso' : (['completed'=>'Finalizado','partial'=>'Finalizado con errores','failed'=>'Falló','running'=>'En ejecución'][$latestRun->status]??$latestRun->status) }}. @endif Última confirmación individual registrada: {{ $dateLabel($lastConfirmed) }}. @if(!$latestRun)El historial de ciclos se registrará desde la próxima ejecución.@endif</p>
            @if(($runSummary['scope']??'all')==='rut')<p class="pr-note">Sincronización individual: RUT {{ $runSummary['rut'] }}. El resto del padrón se mantiene para el ciclo programado.</p>@endif
            @if($latestRun?->error)<p class="pr-note">{{ \Illuminate\Support\Str::limit($latestRun->error,220) }}</p>@endif
        </div>
        <div class="pr-card"><span class="pr-label">Última consulta de presencia real en Kizeo</span><strong>{{ $dateLabel($snapshot?->fetched_at) }}</strong><p class="pr-note">Lista avanzada {{ $listId }}. Consulta automática cada hora y después de sincronizar. El botón consulta Kizeo sin cambiar sus datos.</p></div>
    </div>
    @if(!$snapshot?->fetched_at || $snapshot?->last_error || $stale)
        <div class="pr-card pr-warning"><strong>{{ !$snapshot?->fetched_at ? 'Falta la primera consulta de Kizeo' : 'Revisar actualización de Kizeo' }}</strong><p class="pr-note">{{ $snapshot?->last_error ? 'La última consulta falló. Se conserva la lectura anterior; solicita una nueva consulta.' : (!$snapshot?->fetched_at ? 'Solicita una consulta para comprobar presencias y diferencias. La ausencia de una lectura no significa que el trabajador esté ausente.' : 'La lectura de Kizeo tiene más de dos horas. Consulta nuevamente antes de sacar conclusiones.') }}</p></div>
    @endif
    <div class="pr-stats">
        @foreach([['total','Personas registradas',''],['vigentes','No finiquitados para sincronizar','green'],['no_vigentes','Fuera de la regla / sin contrato','gray'],['ok','Coinciden con Kizeo','purple'],['revisar','Diferencias por revisar','orange']] as [$key,$label,$color])
        <div class="pr-card pr-stat {{ $color }}"><strong>{{ number_format($stats[$key],0,',','.') }}</strong><span class="pr-label">{{ $label }}</span></div>
        @endforeach
    </div>
    <form class="pr-card" method="GET" action="{{ route('personnel-review.index') }}">
        <div class="pr-filters">
            <label>Buscar trabajador<input name="q" value="{{ $filters['q']??'' }}" placeholder="RUT o nombre" maxlength="120"></label>
            <label>Vigencia<select name="vigencia"><option value="">Todas</option value="vigente" @selected(($filters['vigencia']??'')==='vigente')>Vigente</option><option value="renovacion" @selected(($filters['vigencia']??'')==='renovacion')>Renovación pendiente</option><option value="no_vigente" @selected(($filters['vigencia']??'')==='no_vigente')>No vigente</option></select></label>
            <label>Comparación con Kizeo<select name="estado"><option value="">Todos los estados</option>@foreach($statuses as $key=>$label)<option value="{{ $key }}" @selected(($filters['estado']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
            <label>Centro de distribución<select name="centro"><option value="">Todos los centros</option>@foreach($centers as $center)<option value="{{ $center }}" @selected(($filters['centro']??'')===$center)>{{ $center }}</option>@endforeach</select></label>
            <label>Activo en Talana<select name="talana"><option value="">Todos los estados</option><option value="active" @selected(($filters['talana']??'')==='active')>Activo: sí</option><option value="inactive" @selected(($filters['talana']??'')==='inactive')>Activo: no</option><option value="unknown" @selected(($filters['talana']??'')==='unknown')>Sin verificar</option></select></label><label>Empresa<select name="empresa"><option value="">Todas las empresas</option>@foreach($companies as $company)<option value="{{ $company }}" @selected(($filters['empresa']??'')===$company)>{{ $company }}</option>@endforeach</select></label>
        </div>
        <div class="pr-filter-actions"><button type="submit"><i class="bi bi-funnel-fill"></i> Aplicar filtros</button><a href="{{ route('personnel-review.index') }}">Limpiar filtros</a></div>
    </form>
    <div class="pr-card pr-info"><p class="pr-note" style="margin:0">La inclusión en Kizeo sigue la regla solicitada; no equivale al estado «activo» de Talana: último contrato iniciado no finiquitado. La fecha de vencimiento no excluye al trabajador: se mantiene incluido mientras no esté finiquitado y se señala como renovación pendiente. Esto también aplica a las renovaciones semanales de EST. «Coincide» compara los datos que SAEP publica con la última lectura de Kizeo. «Activo» y «finiquitado» son campos distintos. «Sin verificar» significa que todavía no se ha leído el campo activo desde Talana. Las fechas individuales indican cuándo SAEP publicó o comprobó esos datos; no son la fecha original de modificación en Talana. Renovaciones pendientes en el padrón: {{ number_format($stats['renovaciones'],0,',','.') }}. Los indicadores superiores muestran el padrón completo; la tabla y el CSV respetan los filtros.</p></div>
    <div class="pr-card">
        <div class="pr-list-heading"><h3>Base de revisión de personal</h3><span class="pr-label">{{ number_format($rows->total(),0,',','.') }} resultados · {{ $rows->firstItem()??0 }}–{{ $rows->lastItem()??0 }}</span></div>
        <div class="pr-table-wrap"><table class="pr-table"><thead><tr><th>Trabajador</th><th>Empresa / centro</th><th>Inclusión en Kizeo</th><th>Estado del contrato en Talana</th><th>Comparación Kizeo</th><th>Última lectura Talana</th><th>Última confirmación Kizeo</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr><td><strong>{{ $row['name'] }}</strong><small>{{ $row['rut'] }}</small><small>{{ $row['job'] }}</small></td>
            <td>{{ $row['company'] }}<small>{{ $row['center'] }}</small></td>
            <td><span class="pr-badge {{ $row['vigente']?'pr-vigente':'' }}">{{ $row['vigente']?'Incluido por regla':'No incluido por regla' }}</span>@if($row['renewal_pending']??false)<small><span class="pr-badge pr-changed">Renovación pendiente</span></small>@endif<small>Desde: {{ $shortDate($row['desde'])??'Sin dato' }}<br>Hasta: {{ $shortDate($row['hasta'])??'Sin fecha informada' }}</small></td>
            <td><strong>Activo: {{ $row['talana_active']===null?'Sin verificar':($row['talana_active']?'Sí':'No') }}</strong><small>Finiquitado registrado: {{ $row['talana_terminated']===null?'Sin dato':($row['talana_terminated']?'Sí':'No') }}</small><small>Estado activo leído: {{ $dateLabel($row['talana_status_read']) }}</small></td><td><span class="pr-badge pr-{{ $row['status'] }}">{{ $statuses[$row['status']] }}</span>
                <details class="pr-detail"><summary>Ver motivo y antecedentes</summary><p>{{ $row['reason'] }}</p><p>Ítems encontrados en Kizeo: {{ $snapshot?->fetched_at ? $row['remote_count'] : 'No comprobado' }}.</p>
                    @if($row['error'])<p>Último error registrado: {{ \Illuminate\Support\Str::limit($row['error'],300) }}</p>@endif
                    @if($row['retry'])<p>Próximo intento desde: {{ $dateLabel($row['retry']) }}</p>@endif
                    @if($row['history'])<strong>Últimos contratos registrados</strong><ul>@foreach($row['history'] as $h)<li>{{ $h }}</li>@endforeach</ul>@endif
                </details>
            </td><td>{{ $dateLabel($row['last_source_read']) }}</td><td>{{ $dateLabel($row['last_sync']) }}</td></tr>
        @empty<tr><td colspan="7"><div class="pr-empty"><i class="bi bi-search"></i><p>No hay personal que coincida con estos filtros.</p></div></td></tr>@endforelse
        </tbody></table></div>
        @if($rows->hasPages())<div class="pr-pagination"><div>@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">← Anterior</a>@endif</div><span>Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</span><div>@if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente →</a>@endif</div></div>@endif
    </div>
</div>
@endsection
