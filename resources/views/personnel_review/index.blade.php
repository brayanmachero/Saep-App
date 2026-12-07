@extends('layouts.app')
@section('title','Mi revisión de personal')
@push('styles')
<style>
.personnel-review{min-width:0;width:100%;--review-blue:#1e3a5f;display:grid;gap:18px;max-width:1900px;margin:auto}.personnel-review>*{min-width:0}.pr-hero{flex-wrap:wrap;background:linear-gradient(115deg,#172d49,#214e65);color:#fff;padding:26px;border-radius:16px;display:flex;align-items:center;justify-content:space-between;gap:20px}.pr-hero>div:first-child{min-width:0;flex:1 1 440px}.pr-hero h2{font-size:1.45rem;margin:8px 0}.pr-hero p{font-size:.85rem;color:#d7e4f2;margin:0;max-width:800px}.pr-eyebrow{font-size:.7rem;letter-spacing:.1em;color:#8be8f5;text-transform:uppercase}.pr-actions{display:flex;gap:8px;flex-wrap:wrap;flex-shrink:0}.pr-actions button,.pr-actions a{font:inherit;font-size:.8rem;cursor:pointer;border:1px solid #b8c9d9;background:#fff;color:#193453;padding:10px 14px;border-radius:8px;text-decoration:none;display:inline-flex;align-items:center;gap:6px}.pr-card{min-width:0;background:var(--card-bg,#fff);border:1px solid var(--border-color,#e2e8f0);border-radius:13px;padding:20px}.pr-time-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.pr-time-grid strong{display:block;margin:6px 0;font-size:.95rem}.pr-label{font-size:.77rem;color:var(--text-muted,#64748b)}.pr-note{font-size:.78rem;color:var(--text-muted,#64748b);line-height:1.55;margin:8px 0 0}.pr-stats{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}.pr-stat{border-top:3px solid #3b82f6}.pr-stat strong{font-size:1.8rem;display:block;margin-bottom:4px}.pr-stat.green{border-top-color:#22c55e}.pr-stat.orange{border-top-color:#f97316}.pr-stat.purple{border-top-color:#8b5cf6}.pr-stat.gray{border-top-color:#64748b}.pr-filters{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.pr-filters label{font-size:.77rem;display:grid;gap:7px;color:var(--text-muted,#64748b)}.pr-filters input,.pr-filters select{width:100%;min-width:0;padding:9px 10px;border:1px solid var(--border-color,#d7dee8);border-radius:7px;color:var(--text-primary,#172033);background:var(--card-bg,#fff);font:inherit;font-size:.8rem}.pr-filter-actions{display:flex;gap:12px;align-items:center;margin-top:14px}.pr-filter-actions button{background:#1c3556;color:white;border:0;border-radius:7px;padding:9px 16px;cursor:pointer}.pr-filter-actions a{font-size:.8rem;color:var(--text-muted,#64748b)}.pr-table-wrap{overflow:auto}.pr-table{border-collapse:collapse;width:100%;font-size:.8rem;text-align:left;min-width:1200px}.pr-table th{font-size:.7rem;color:var(--text-muted,#64748b);text-transform:uppercase;font-weight:600;white-space:nowrap;padding:12px 10px;border-bottom:1px solid var(--border-color,#e2e8f0)}.pr-table td{padding:14px 10px;vertical-align:top;border-bottom:1px solid var(--border-color,#e2e8f0)}.pr-table td.pr-person{min-width:210px}.pr-table .pr-select-cell{width:36px;min-width:36px}.pr-table .pr-kizeo-cell{min-width:220px}.pr-table small{display:block;color:var(--text-muted,#64748b);margin-top:5px;line-height:1.45}.pr-badge{display:inline-block;font-size:.72rem;font-weight:600;border-radius:6px;padding:5px 8px;background:#edf2f7;color:#475569;white-space:nowrap}.pr-ok,.pr-vigente{background:#e1f7e8;color:#147a40}.pr-missing,.pr-excluded_present,.pr-error{background:#ffeddc;color:#ac4a05}.pr-changed,.pr-duplicate{background:#f0e8ff;color:#7040b2}.pr-detail{margin-top:9px;font-size:.75rem;max-width:330px}.pr-detail summary{color:#267090;cursor:pointer}.pr-detail p{line-height:1.5;margin:9px 0}.pr-detail ul{padding-left:16px;color:var(--text-muted,#64748b)}.pr-empty{text-align:center;padding:45px;color:var(--text-muted,#64748b)}.pr-list-heading{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:12px}.pr-list-heading h3{font-size:.95rem;margin:0}.pr-pagination{display:flex;justify-content:space-between;align-items:center;gap:14px;font-size:.8rem;margin-top:18px}.pr-pagination a{padding:8px 12px;border:1px solid var(--border-color,#d7dee8);border-radius:7px;text-decoration:none;color:var(--text-primary,#172033)}.pr-warning{border-left:3px solid #f97316}.pr-info{border-left:3px solid #0ea5e9}.pr-refresh{font-size:.8rem;color:var(--text-muted,#64748b)}
.pr-selection-bar{display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:14px 0;border-bottom:1px solid var(--border-color,#e2e8f0);margin-bottom:12px}.pr-selection-bar button{cursor:pointer;padding:9px 14px;border-radius:7px;border:1px solid var(--border-color,#d7dee8);background:var(--card-bg,#fff);color:var(--text-primary,#172033)}.pr-selection-bar button[type=submit]{background:#1c3556;color:#fff}.pr-selection-bar button:disabled{opacity:.5;cursor:not-allowed}.pr-table input[type=checkbox]{width:17px;height:17px;accent-color:#24567a}.pr-quick-links{display:flex;gap:8px;flex-wrap:wrap}.pr-quick-links a{font-size:.78rem;padding:7px 10px;border:1px solid var(--border-color,#d7dee8);border-radius:7px;text-decoration:none;color:var(--text-primary,#172033)}.pr-batch-list{display:grid;gap:8px;margin-top:12px}.pr-batch-list p{margin:0;padding:8px 0;border-top:1px solid var(--border-color,#e2e8f0);font-size:.8rem}.pr-stat a{color:inherit;text-decoration:none}.pr-selection-error{color:#b45309;font-size:.8rem}.pr-batch-title{display:flex;justify-content:space-between;gap:8px;font-size:.85rem}@media(max-width:1100px){.pr-hero{align-items:flex-start;flex-direction:column}.pr-filters{grid-template-columns:repeat(2,minmax(0,1fr))}.pr-stats{grid-template-columns:repeat(3,minmax(0,1fr))}.pr-time-grid{grid-template-columns:1fr}}
@media(max-width:600px){.pr-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.pr-filters{grid-template-columns:1fr}.pr-hero{padding:20px}.pr-card{padding:16px}.pr-list-heading{align-items:flex-start;flex-direction:column}.pr-pagination{flex-wrap:wrap}}
</style>
@endpush
@section('content')
@php
    $dateLabel=fn($date)=>$date ? \Carbon\Carbon::parse($date)->timezone('America/Santiago')->format('d/m/Y H:i') : 'Sin registro';
    $shortDate=fn($date)=>$date ? \Carbon\Carbon::parse($date)->format('d/m/Y') : null;
    $runSummary=$latestRun?->summary ? json_decode($latestRun->summary,true) : [];
    $latestSelection=$selectionBatches->first();
    $selectionDate=$latestSelection?->finished_at ?: $latestSelection?->started_at;
    $runDate=$latestRun?->finished_at ?: $latestRun?->started_at;
    $selectionIsLatest=$selectionDate && (!$runDate || \Carbon\Carbon::parse($selectionDate)->gt(\Carbon\Carbon::parse($runDate)));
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
            <form action="{{ route('personnel-review.refresh',request()->only(['q','vigencia','estado','centro','empresa','talana','presencia'])) }}" method="POST">@csrf<button type="submit"><i class="bi bi-arrow-repeat"></i> Consultar Kizeo ahora</button></form>
        </div>
    </div>
    @include('partials._alerts')
    @foreach($selectionBatches as $batch)
        @php $batchResults=$batch->results?json_decode($batch->results,true):[];$requestedRuts=json_decode($batch->requested_ruts,true);$activeBatch=in_array($batch->status,['queued','running']); @endphp
        <div class="pr-card {{ in_array($batch->status,['failed','partial'])?'pr-warning':'pr-info' }}" data-selection-batch @if($activeBatch)data-active="true"@endif>
            <div class="pr-batch-title"><strong>Selección de {{ count($requestedRuts) }} trabajador(es) · {{ ['queued'=>'En cola','running'=>'En curso','completed'=>'Finalizada','partial'=>'Finalizada con observaciones','failed'=>'No se pudo completar'][$batch->status]??$batch->status }}</strong><span class="pr-label">{{ $dateLabel($batch->created_at) }}</span></div>
            @if($activeBatch)<p class="pr-note">Se procesan únicamente los RUT seleccionados. El resultado aparecerá aquí por persona. Esta vista se actualizará mientras no estés seleccionando o editando filtros.</p><p class="pr-note">RUT: {{ implode(', ',$requestedRuts) }}</p>@endif
            @if($batch->error)<p class="pr-note">{{ \Illuminate\Support\Str::limit($batch->error,250) }}</p>@endif
            @if($batchResults)
                <details @if($loop->first) open @endif>
                    <summary class="pr-note">Ver resultados por trabajador</summary>
                    <div class="pr-batch-list">
                        @foreach($batchResults as $result)
                            <p><span class="pr-badge {{ $result['status']==='success'?'pr-ok':'pr-error' }}">{{ ['success'=>'Comprobado','error'=>'Error','skipped'=>'No enviado'][$result['status']]??$result['status'] }}</span> <strong>{{ $result['name'] }}</strong> · {{ $result['rut'] }}<br>{{ $result['message'] }}</p>
                        @endforeach
                    </div>
                </details>
            @endif
        </div>
    @endforeach
    <div class="pr-time-grid">
        <div class="pr-card"><span class="pr-label">Última lectura de contratos Talana en SAEP</span><strong>{{ $dateLabel($lastTalana) }}</strong><p class="pr-note">Datos de personas: {{ $dateLabel($lastPersonas) }}. Fechas en hora de Chile.</p></div>
        <div class="pr-card"><span class="pr-label">Última sincronización con Kizeo</span><strong>{{ $dateLabel($selectionIsLatest ? $selectionDate : ($runDate ?: $lastConfirmed)) }}</strong>
            @if($selectionIsLatest)
                <p class="pr-note">Selección puntual: {{ ['queued'=>'En cola','running'=>'En curso','completed'=>'Finalizada y comprobada','partial'=>'Finalizada con observaciones','failed'=>'Falló; revisar resultados'][$latestSelection->status]??$latestSelection->status }}. Último ciclo general: {{ $dateLabel($runDate) }}.</p>
            @endif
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
        @foreach([['total','Personas registradas','',[]],['present','Sí están en Kizeo','green',['presencia'=>'present']],['absent','No están en Kizeo','orange',['presencia'=>'absent']],['ok','Sincronizados y al día','purple',['estado'=>'ok']],['revisar','Diferencias por revisar','orange',[]],['vigentes','Habilitados por regla','gray',['vigencia'=>'vigente']]] as [$key,$label,$color,$linkFilters])
        <div class="pr-card pr-stat {{ $color }}">
            @if($key!=='revisar')<a href="{{ route('personnel-review.index',$linkFilters) }}">@endif
            <strong>{{ number_format($stats[$key],0,',','.') }}</strong><span class="pr-label">{{ $label }}</span>
            @if($key!=='revisar')</a>@endif
        </div>
        @endforeach
    </div>
    <form class="pr-card" method="GET" action="{{ route('personnel-review.index') }}">
        <div class="pr-filters">
            <label>Buscar trabajador<input name="q" value="{{ $filters['q']??'' }}" placeholder="RUT o nombre" maxlength="120"></label>
            <label>Vigencia<select name="vigencia"><option value="">Todas</option value="vigente" @selected(($filters['vigencia']??'')==='vigente')>Vigente</option><option value="renovacion" @selected(($filters['vigencia']??'')==='renovacion')>Renovación pendiente</option><option value="no_vigente" @selected(($filters['vigencia']??'')==='no_vigente')>No vigente</option></select></label>
            <label>¿Está en Kizeo?<select name="presencia"><option value="">Todos</option><option value="present" @selected(($filters['presencia']??'')==='present')>Sí, está presente</option><option value="absent" @selected(($filters['presencia']??'')==='absent')>No, está ausente</option><option value="unknown" @selected(($filters['presencia']??'')==='unknown')>Sin comprobar</option></select></label><label>Comparación con Kizeo<select name="estado"><option value="">Todos los estados</option>@foreach($statuses as $key=>$label)<option value="{{ $key }}" @selected(($filters['estado']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
            <label>Centro de distribución<select name="centro"><option value="">Todos los centros</option>@foreach($centers as $center)<option value="{{ $center }}" @selected(($filters['centro']??'')===$center)>{{ $center }}</option>@endforeach</select></label>
            <label>Activo en Talana<select name="talana"><option value="">Todos los estados</option><option value="active" @selected(($filters['talana']??'')==='active')>Activo: sí</option><option value="inactive" @selected(($filters['talana']??'')==='inactive')>Activo: no</option><option value="unknown" @selected(($filters['talana']??'')==='unknown')>Sin verificar</option></select></label><label>Empresa<select name="empresa"><option value="">Todas las empresas</option>@foreach($companies as $company)<option value="{{ $company }}" @selected(($filters['empresa']??'')===$company)>{{ $company }}</option>@endforeach</select></label>
        </div>
        <div class="pr-filter-actions"><button type="submit"><i class="bi bi-funnel-fill"></i> Aplicar filtros</button><a href="{{ route('personnel-review.index') }}">Limpiar filtros</a></div>
    </form>
    <div class="pr-card pr-info"><p class="pr-note" style="margin:0">La inclusión en Kizeo sigue la regla solicitada; no equivale al estado «activo» de Talana: último contrato iniciado no finiquitado. La fecha de vencimiento no excluye al trabajador: se mantiene incluido mientras no esté finiquitado y se señala como renovación pendiente. Esto también aplica a las renovaciones semanales de EST. «Coincide» compara los datos que SAEP publica con la última lectura de Kizeo. «Activo» y «finiquitado» son campos distintos. «Sin verificar» significa que todavía no se ha leído el campo activo desde Talana. Las fechas individuales indican cuándo SAEP publicó o comprobó esos datos; no son la fecha original de modificación en Talana. Renovaciones pendientes en el padrón: {{ number_format($stats['renovaciones'],0,',','.') }}. Los indicadores superiores muestran el padrón completo; la tabla y el CSV respetan los filtros.</p></div>
    <form class="pr-card" id="personnel-selection" method="POST" action="{{ route('personnel-review.sync-selected') }}" data-selection-storage="saep-personnel-{{ auth()->id() }}-{{ $listId }}" data-clear-selection="{{ session('selection_queued')?'yes':'no' }}">
        @csrf
        @foreach(request()->only(['q','vigencia','estado','centro','empresa','talana','presencia']) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <div class="pr-list-heading"><h3>Quién está sincronizado y quién falta</h3><span class="pr-label">{{ number_format($rows->total(),0,',','.') }} resultados · {{ $rows->firstItem()??0 }}–{{ $rows->lastItem()??0 }}</span></div>
        <div class="pr-quick-links"><a href="{{ route('personnel-review.index',['presencia'=>'present']) }}">Ver quienes están en Kizeo</a><a href="{{ route('personnel-review.index',['presencia'=>'absent','vigencia'=>'vigente']) }}">Ver habilitados que faltan</a><a href="{{ route('personnel-review.index',['estado'=>'changed']) }}">Ver pendientes de actualizar</a></div>
        <div class="pr-selection-bar"><strong><span id="selected-count">0</span> seleccionados</strong><button type="submit" id="sync-selected-button" disabled>Sincronizar seleccionados ahora</button><button type="button" id="clear-personnel-selection">Limpiar selección</button><span class="pr-label">Máximo 50 por solicitud</span></div>
        <p class="pr-note">Marca las casillas de los trabajadores que quieres enviar. Puedes conservar la selección al filtrar o cambiar de página. Esta acción es puntual; la sincronización automática conserva la regla de no finiquitados.</p>
        <p id="selection-error" class="pr-selection-error" role="status" aria-live="polite"></p>
        <details id="selected-personnel-summary" hidden><summary class="pr-note">Revisar trabajadores seleccionados</summary><ul id="selected-personnel-list" class="pr-note"></ul></details>
        <div id="other-page-selections"></div>
        <div class="pr-table-wrap"><table class="pr-table"><thead><tr><th class="pr-select-cell"><input type="checkbox" id="select-personnel-page" aria-label="Seleccionar trabajadores habilitados de esta página"></th><th>Trabajador</th><th>¿Está en Kizeo?</th><th>Empresa / centro</th><th>Regla de publicación</th><th>Contrato en Talana</th><th>Últimas lecturas</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr>
            <td class="pr-select-cell"><input type="checkbox" name="ruts[]" value="{{ $row['key'] }}" data-person-rut="{{ $row['key'] }}" data-person-name="{{ $row['name'] }}" aria-label="Seleccionar {{ $row['name'] }} {{ $row['rut'] }}" @disabled(!$row['vigente']) title="{{ $row['vigente']?'Seleccionar para sincronizar ahora':$row['reason'] }}"></td>
            <td class="pr-person"><strong>{{ $row['name'] }}</strong><small>{{ $row['rut'] }}</small><small>{{ $row['job'] }}</small></td>
            <td class="pr-kizeo-cell"><span class="pr-badge {{ $row['kizeo_present']===true?'pr-ok':($row['kizeo_present']===false?'pr-missing':'') }}">{{ $row['kizeo_present']===null?'Sin comprobar':($row['kizeo_present']?'Sí, está en Kizeo':'No está en Kizeo') }}</span><small>{{ $statuses[$row['status']] }}</small><small>Confirmación SAEP: {{ $dateLabel($row['last_sync']) }}</small>
                <details class="pr-detail"><summary>Ver motivo y antecedentes</summary><p>{{ $row['reason'] }}</p><p>Ítems encontrados en Kizeo: {{ $snapshot?->fetched_at ? $row['remote_count'] : 'No comprobado' }}.</p>
                    @if($row['error'])<p>Último error registrado: {{ \Illuminate\Support\Str::limit($row['error'],300) }}</p>@endif
                    @if($row['retry'])<p>Próximo intento desde: {{ $dateLabel($row['retry']) }}</p>@endif
                    @if($row['history'])<strong>Últimos contratos registrados</strong><ul>@foreach($row['history'] as $h)<li>{{ $h }}</li>@endforeach</ul>@endif
                </details>
            </td>
            <td>{{ $row['company'] }}<small>{{ $row['center'] }}</small></td>
            <td><span class="pr-badge {{ $row['vigente']?'pr-vigente':'' }}">{{ $row['vigente']?'Habilitado':'No habilitado' }}</span>@if($row['renewal_pending']??false)<small><span class="pr-badge pr-changed">Renovación pendiente</span></small>@endif<small>Desde: {{ $shortDate($row['desde'])??'Sin dato' }}<br>Hasta: {{ $shortDate($row['hasta'])??'Sin fecha informada' }}</small></td>
            <td><strong>Activo: {{ $row['talana_active']===null?'Sin verificar':($row['talana_active']?'Sí':'No') }}</strong><small>Finiquitado: {{ $row['talana_terminated']===null?'Sin dato':($row['talana_terminated']?'Sí':'No') }}</small><small>Estado leído: {{ $dateLabel($row['talana_status_read']) }}</small></td>
            <td>{{ $dateLabel($row['last_source_read']) }}<small>Consulta de Kizeo: {{ $dateLabel($snapshot?->fetched_at) }}</small></td></tr>
        @empty<tr><td colspan="7"><div class="pr-empty"><i class="bi bi-search"></i><p>No hay personal que coincida con estos filtros.</p></div></td></tr>@endforelse
        </tbody></table></div>
        @if($rows->hasPages())<div class="pr-pagination"><div>@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">← Anterior</a>@endif</div><span>Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</span><div>@if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Siguiente →</a>@endif</div></div>@endif
    </form>
</div>
@endsection
@push('scripts')
<script>
(() => {
    const form=document.getElementById('personnel-selection');
    if(!form)return;
    const key=form.dataset.selectionStorage;
    let selected={};
    try{if(form.dataset.clearSelection==='yes')sessionStorage.removeItem(key);selected=JSON.parse(sessionStorage.getItem(key)||'{}');}catch(e){selected={};}
    if(!selected||Array.isArray(selected)||typeof selected!=='object')selected={};
    const checks=[...form.querySelectorAll('[data-person-rut]')];
    const pageToggle=document.getElementById('select-personnel-page');
    const button=document.getElementById('sync-selected-button');
    const error=document.getElementById('selection-error');
    const update=()=>{
        const keys=Object.keys(selected).filter(rut=>/^\d{7,8}[0-9K]$/.test(rut)).slice(0,50);
        selected=Object.fromEntries(keys.map(rut=>[rut,String(selected[rut])]));
        checks.forEach(c=>c.checked=!c.disabled&&Object.hasOwn(selected,c.value));
        document.getElementById('selected-count').textContent=keys.length;
        button.disabled=keys.length===0;
        const enabled=checks.filter(c=>!c.disabled);const marked=enabled.filter(c=>c.checked).length;
        pageToggle.checked=enabled.length>0&&marked===enabled.length;
        pageToggle.indeterminate=marked>0&&marked<enabled.length;
        pageToggle.disabled=enabled.length===0;
        document.getElementById('selected-personnel-summary').hidden=keys.length===0;
        const list=document.getElementById('selected-personnel-list');list.replaceChildren();
        keys.forEach(rut=>{const li=document.createElement('li');li.textContent=selected[rut]+' · '+rut;list.append(li);});
        try{sessionStorage.setItem(key,JSON.stringify(selected));}catch(e){}
    };
    checks.forEach(c=>c.addEventListener('change',()=>{
        error.textContent='';
        if(c.checked){if(Object.keys(selected).length>=50){c.checked=false;error.textContent='Selecciona hasta 50 trabajadores por solicitud.';}else selected[c.value]=c.dataset.personName;}
        else delete selected[c.value];update();
    }));
    pageToggle.addEventListener('change',()=>{
        error.textContent='';const select=pageToggle.checked;
        checks.filter(c=>!c.disabled).forEach(c=>{if(!select)delete selected[c.value];else if(Object.hasOwn(selected,c.value)||Object.keys(selected).length<50)selected[c.value]=c.dataset.personName;else error.textContent='Se alcanzó el máximo de 50 seleccionados.';});update();
    });
    document.getElementById('clear-personnel-selection').addEventListener('click',()=>{selected={};error.textContent='';update();});
    form.addEventListener('submit',event=>{
        const keys=Object.keys(selected);if(!keys.length){event.preventDefault();return;}
        const onPage=new Set(checks.filter(c=>!c.disabled).map(c=>c.value));
        const extra=document.getElementById('other-page-selections');extra.replaceChildren();
        keys.filter(rut=>!onPage.has(rut)).forEach(rut=>{const input=document.createElement('input');input.type='hidden';input.name='ruts[]';input.value=rut;extra.append(input);});
        button.disabled=true;button.textContent='Enviando selección…';
    });
    update();
    let editingFilters=false;document.querySelectorAll('form[method="GET"] input,form[method="GET"] select').forEach(e=>e.addEventListener('change',()=>editingFilters=true));
    if(document.querySelector('[data-selection-batch][data-active="true"]'))setInterval(()=>{if(!document.hidden&&!editingFilters&&Object.keys(selected).length===0&& !['INPUT','SELECT'].includes(document.activeElement?.tagName))location.reload();},30000);
})();
</script>
@endpush
