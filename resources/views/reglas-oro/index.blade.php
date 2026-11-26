@extends('layouts.app')
@section('title', 'Reglas de Oro SOP / PDR')
@section('content')
@php
    $forms = \App\Services\ReglasOroService::FORMS;
    $dimensions = \App\Services\ReglasOroService::DIMENSIONS;
    $legacy = \App\Services\ReglasOroService::LEGACY;
    $labels = ['SI' => 'Sí', 'NO' => 'No', 'NA' => 'No aplica', 'SIN_DATO' => 'Sin dato'];
@endphp
<style>
.oro{--oro-green:#15803d;--oro-red:#b91c1c;--oro-na:#64748b;--oro-missing:#d97706;display:grid;gap:20px}.oro h2,.oro h3,.oro p{margin:0}.oro-head{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}.oro-muted{color:var(--text-muted,#64748b);font-size:.85rem;line-height:1.6}.oro-card{background:var(--card-bg,#fff);border:1px solid var(--border-color,#e2e8f0);border-radius:14px;padding:22px;min-width:0}.oro-filters{display:flex;gap:14px;flex-wrap:wrap;align-items:end}.oro-filters label{display:grid;gap:5px;font-size:.8rem;flex:1;min-width:145px}.oro-filters input,.oro-filters select{width:100%;padding:9px;border:1px solid var(--border-color,#cbd5e1);border-radius:7px;background:var(--card-bg,#fff);color:var(--text-color,inherit)}.oro-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}.oro-kpi strong{display:block;font-size:2rem;margin-top:5px}.oro-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}.oro-table{width:100%;border-collapse:collapse;font-size:.85rem}.oro-table th,.oro-table td{text-align:left;padding:12px 8px;border-bottom:1px solid var(--border-color,#e2e8f0);vertical-align:middle}.oro-table th{color:var(--text-muted,#64748b);font-size:.75rem}.oro-scroll{overflow:auto}.oro-badge{display:inline-block;padding:3px 8px;border-radius:5px;font-weight:600;font-size:.75rem;white-space:nowrap;background:#eef2ff;color:#3730a3}.oro-SI{background:#dcfce7;color:#166534}.oro-NO{background:#fee2e2;color:#991b1b}.oro-NA{background:#e2e8f0;color:#334155}.oro-SIN_DATO{background:#fef3c7;color:#92400e}.oro-bar{height:14px;display:flex;overflow:hidden;background:#f1f5f9;border-radius:6px;min-width:110px}.oro-bar span{height:100%}.oro-rank{display:grid;grid-template-columns:minmax(100px,1fr) 2fr 40px;gap:12px;align-items:center;margin-top:14px;font-size:.83rem}.oro-track{height:9px;border-radius:5px;background:#e2e8f0;overflow:hidden}.oro-track span{display:block;height:100%;background:#f97316}.oro-note{border-left:4px solid #f97316;padding:12px 16px;background:var(--card-bg,#fff);font-size:.85rem;line-height:1.6}.oro-btn{display:inline-block;border:0;border-radius:7px;background:#172554;color:white;padding:10px 15px;text-decoration:none;cursor:pointer;font-weight:600}.oro-empty{text-align:center;padding:30px;color:var(--text-muted,#64748b)}@media(max-width:900px){.oro-grid{grid-template-columns:1fr}.oro-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
<div class="oro">
    <div class="oro-head"><div><h2><i class="bi bi-shield-check"></i> Reglas de Oro</h2><p class="oro-muted">Observaciones realizadas · SOP y PDR</p></div>
    @if(auth()->user()->tieneAcceso('kizeo_analytics', 'puede_editar'))
    <form method="POST" action="{{ route('reglas-oro.sync') }}">@csrf<button class="oro-btn" type="submit">Sincronizar datos</button></form>
    @endif</div>
    @if(session('success'))<div class="oro-note" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="oro-note" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="oro-note" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div class="oro-muted">
        @if($lastSync)
        Última sincronización completa: {{ \Carbon\Carbon::parse($lastSync['at'])->timezone('America/Santiago')->format('d/m/Y H:i') }} (Chile).
        Fuentes: SOP {{ $lastSync['counts']['SOP'] ?? 0 }} · PDR {{ $lastSync['counts']['PDR'] ?? 0 }} observaciones.
        @else Aún no hay una sincronización completa. @endif
        @if(($syncStatus['state'] ?? '') === 'failed')<strong>La última actualización falló; se conserva la sincronización anterior.</strong>@endif
        @if(($syncStatus['state'] ?? '') === 'running')<strong>Sincronización en curso. Actualiza esta página en unos instantes.</strong>@endif
    </div>
    <form method="GET" class="oro-card oro-filters">
        <label>Desde<input type="date" name="desde" value="{{ $filters['desde'] ?? '' }}"></label>
        <label>Hasta<input type="date" name="hasta" value="{{ $filters['hasta'] ?? '' }}"></label>
        <label>Origen<select name="form_id"><option value="">SOP y PDR</option>@foreach($forms as $id => $name)<option value="{{ $id }}" @selected(($filters['form_id'] ?? '') == $id)>{{ $name }}</option>@endforeach</select></label>
        <label>Centro de distribución<select name="centro"><option value="">Todos los CD</option>@foreach($centros as $value)<option @selected(($filters['centro'] ?? '') === $value)>{{ $value }}</option>@endforeach</select></label>
        <label>Observador<select name="observador"><option value="">Todos los observadores</option>@foreach($observadores as $value)<option @selected(($filters['observador'] ?? '') === $value)>{{ $value }}</option>@endforeach</select></label>
        <button class="oro-btn" type="submit">Aplicar</button><a href="{{ route('reglas-oro.index') }}">Limpiar</a>
    </form>
    <div class="oro-kpis">
        @foreach(['Realizadas' => $analytics['total'], 'SOP' => ($analytics['sources']['1183405'] ?? 0), 'PDR' => ($analytics['sources']['1218848'] ?? 0), 'CD con registros' => $analytics['centros']->except('Sin dato')->count()] as $label => $value)
        <div class="oro-card oro-kpi"><span class="oro-muted">{{ $label }}</span><strong>{{ number_format($value, 0, ',', '.') }}</strong></div>
        @endforeach
    </div>
    @if($analytics['undated'])<div class="oro-note">Hay {{ $analytics['undated'] }} registros sin fecha válida en la base completa. Se incluyen al consultar todo el período y se excluyen al filtrar por fecha.</div>@endif
    <section class="oro-card"><h3>Las cuatro dimensiones</h3><p class="oro-muted">Porcentaje de Sí = Sí / (Sí + No). No aplica y Sin dato se muestran por separado y se excluyen del porcentaje.</p>
        <div class="oro-scroll"><table class="oro-table"><thead><tr><th>Dimensión</th><th>Distribución</th>@foreach($labels as $label)<th>{{ $label }}</th>@endforeach<th>% Sí</th></tr></thead><tbody>
        @foreach($dimensions as $key => $label)
        @php($row = $analytics['matrix'][$key])
        <tr><td>{{ $label }}</td><td><div class="oro-bar" aria-label="Distribución de respuestas para {{ $label }}">@foreach(['SI' => '#15803d', 'NO' => '#b91c1c', 'NA' => '#64748b', 'SIN_DATO' => '#d97706'] as $answer => $color)<span title="{{ $labels[$answer] }}: {{ $row['counts'][$answer] }}" style="background:{{ $color }};width:{{ $analytics['total'] ? 100 * $row['counts'][$answer] / $analytics['total'] : 0 }}%"></span>@endforeach</div></td>
        @foreach($labels as $answer => $text)<td><span class="oro-badge oro-{{ $answer }}">{{ $row['counts'][$answer] }}</span></td>@endforeach<td>{{ $row['percentage'] !== null ? $row['percentage'].'%' : 'Sin base' }}</td></tr>
        @endforeach</tbody></table></div>
    </section>
    @php($old = $analytics['matrix'][$legacy])
    @if($old['counts']['SI'] + $old['counts']['NO'] + $old['counts']['NA'] > 0)
    <details class="oro-card"><summary>Histórico SOP: «Practica los procedimientos»</summary><p class="oro-muted">Criterio anterior, separado de «Para y verifica». No se mezcla con las cuatro dimensiones actuales.</p>@foreach($labels as $answer => $label)<span class="oro-badge oro-{{ $answer }}">{{ $label }}: {{ $old['counts'][$answer] }}</span> @endforeach</details>
    @endif
    <div class="oro-grid">
    @foreach(['centros' => 'Observaciones por CD', 'observadores' => 'Observaciones por observador', 'months' => 'Evolución mensual'] as $key => $title)
    <section class="oro-card"><h3>{{ $title }}</h3><p class="oro-muted">{{ $key === 'months' ? 'Según fecha de la observación' : 'Hasta 10 con mayor cantidad · filtros aplicados' }}</p>
    @php($series = $key === 'months' ? $analytics[$key] : $analytics[$key]->take(10))
    @forelse($series as $label => $count)<div class="oro-rank"><span>{{ $label }}</span><div class="oro-track"><span style="width:{{ 100 * $count / max(1, $series->max()) }}%"></span></div><strong>{{ $count }}</strong></div>@empty<p class="oro-empty">Sin observaciones para estos filtros.</p>@endforelse</section>
    @endforeach
    </div>
    <section class="oro-card"><h3>Detalle de observaciones</h3><p class="oro-muted">Una fila por registro Kizeo. Los gráficos consideran todos los resultados, no solo esta página.</p>
    <div class="oro-scroll"><table class="oro-table"><thead><tr><th>Fecha</th><th>Origen</th><th>CD</th><th>Observador</th><th>Trabajador observado</th>@foreach($dimensions as $label)<th>{{ $label }}</th>@endforeach<th>Registro</th></tr></thead><tbody>
    @forelse($records as $record)<tr><td>{{ $record->fecha?->format('d/m/Y') ?? 'Sin fecha' }}</td><td><span class="oro-badge">{{ $forms[$record->form_id] }}</span></td><td>{{ $record->centro }}</td><td>{{ $record->observador }}</td><td>{{ $record->trabajador }}</td>@foreach($dimensions as $key => $label)@php($answer = $record->respuestas[$key] ?? 'SIN_DATO')<td><span class="oro-badge oro-{{ $answer }}">{{ $labels[$answer] }}</span></td>@endforeach<td>{{ $record->record_id }}</td></tr>@empty<tr><td colspan="10" class="oro-empty">No hay observaciones para los filtros seleccionados.</td></tr>@endforelse
    </tbody></table></div><div style="margin-top:16px">{{ $records->links() }}</div></section>
</div>
@endsection
