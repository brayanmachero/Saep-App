@extends('layouts.app')
@section('title', 'Reglas de Oro')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/reglas-oro.css') }}?v={{ filemtime(public_path('css/reglas-oro.css')) }}">
@endpush
@section('content')
@php
    $forms = \App\Services\ReglasOroService::FORMS;
    $dimensions = \App\Services\ReglasOroService::DIMENSIONS;
    $legacy = \App\Services\ReglasOroService::LEGACY;
    $activeFilters = collect($filters)->filter(fn($value) => filled($value));
    $filterNames = ['desde' => 'Desde', 'hasta' => 'Hasta', 'form_id' => 'Origen', 'centro' => 'CD', 'observador' => 'Observador'];
    $syncBusy = $syncRunning;
    $labels = ['SI' => 'Sí', 'NO' => 'No', 'NA' => 'No aplica', 'SIN_DATO' => 'Sin dato'];
@endphp

<div class="page-container oro">
    <div class="page-header oro-head"><div><h2 class="page-heading"><i class="bi bi-shield-check oro-accent" aria-hidden="true"></i> Reglas de Oro</h2><p class="page-subheading">Observaciones realizadas · SOP y PDR</p></div>
    @if(auth()->user()->tieneAcceso('kizeo_analytics', 'puede_editar'))
    <form method="POST" action="{{ route('reglas-oro.sync') }}" onsubmit="const button = this.querySelector('button'); button.disabled = true; button.textContent = 'Solicitando sincronización…';">@csrf<button class="btn-premium" type="submit" @disabled($syncBusy) aria-describedby="oro-sync-status"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> {{ $syncBusy ? 'Sincronización en curso' : 'Sincronizar datos' }}</button></form>
    @endif</div>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-error" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div class="oro-muted oro-sync-status" id="oro-sync-status" role="status">
        @if($lastSync)
        Última sincronización completa: {{ \Carbon\Carbon::parse($lastSync['at'])->timezone('America/Santiago')->format('d/m/Y H:i') }} (Chile).
        Fuentes: SOP {{ $lastSync['counts']['SOP'] ?? 0 }} · PDR {{ $lastSync['counts']['PDR'] ?? 0 }} observaciones.
        @else Aún no hay una sincronización completa. @endif
        @if(!$syncBusy && ($syncStatus['state'] ?? '') === 'failed')<strong>La última actualización falló; se conserva la sincronización anterior.</strong>@endif
        @if($syncBusy)<strong>Actualización en cola o en curso. Los datos anteriores siguen disponibles.</strong> <a href="{{ route('reglas-oro.index', $filters) }}" class="oro-refresh">Actualizar estado</a>@endif
    </div>
    <section class="glass-card oro-card oro-filter-panel" aria-labelledby="oro-filters-title">
        <div class="oro-filter-heading"><h3 id="oro-filters-title"><i class="bi bi-funnel oro-accent" aria-hidden="true"></i> Filtros</h3><span class="oro-muted">{{ $activeFilters->count() }} {{ $activeFilters->count() === 1 ? 'activo' : 'activos' }}</span></div>
        <div class="oro-filter-summary">@forelse($activeFilters as $key => $value)<span class="oro-filter-chip">{{ $filterNames[$key] ?? $key }}: {{ $key === 'form_id' ? ($forms[$value] ?? $value) : (in_array($key, ['desde', 'hasta']) ? \Carbon\Carbon::parse($value)->format('d/m/Y') : $value) }}</span>@empty<span class="oro-muted">Histórico completo · Todos los CD y observadores</span>@endforelse</div>
        <form method="GET" action="{{ route('reglas-oro.index') }}" class="oro-filters">
        <label>Desde<input class="form-input" type="date" name="desde" value="{{ $filters['desde'] ?? '' }}"></label>
        <label>Hasta<input class="form-input" type="date" name="hasta" value="{{ $filters['hasta'] ?? '' }}"></label>
        <label>Origen<select class="form-input" name="form_id"><option value="">SOP y PDR</option>@foreach($forms as $id => $name)<option value="{{ $id }}" @selected(($filters['form_id'] ?? '') == $id)>{{ $name }}</option>@endforeach</select></label>
        <label>Centro de distribución<select class="form-input" name="centro"><option value="">Todos los CD</option>@foreach($centros as $value)<option @selected(($filters['centro'] ?? '') === $value)>{{ $value }}</option>@endforeach</select></label>
        <label>Observador<select class="form-input" name="observador"><option value="">Todos los observadores</option>@foreach($observadores as $value)<option @selected(($filters['observador'] ?? '') === $value)>{{ $value }}</option>@endforeach</select></label>
        <div class="oro-filter-actions"><button class="btn-secondary" type="submit"><i class="bi bi-funnel-fill" aria-hidden="true"></i> Aplicar filtros</button><a class="btn-ghost" href="{{ route('reglas-oro.index') }}"><i class="bi bi-x-circle" aria-hidden="true"></i> Limpiar filtros</a></div>
        </form>
    </section>
    @if($lastSync && !$syncBusy && ($lastSync['counts']['PDR'] ?? 0) === 0 && empty($filters['form_id']))<p class="oro-muted"><i class="bi bi-info-circle" aria-hidden="true"></i> PDR aún no tiene observaciones terminadas en la última sincronización.</p>@endif
    @if($analytics['total'] === 0)<div class="oro-empty-state" role="status"><i class="bi bi-inbox" aria-hidden="true"></i><strong>{{ !$lastSync ? 'Datos aún no sincronizados' : 'No hay observaciones para esta selección' }}</strong><p>{{ !$lastSync ? 'La carga se actualiza cada hora. Un usuario con permiso de edición también puede iniciarla manualmente.' : 'Prueba otro período u origen, o limpia los filtros para consultar el histórico completo.' }}</p></div>@endif
    <div class="oro-kpis">
        @foreach(['Realizadas' => $analytics['total'], 'SOP' => ($analytics['sources']['1183405'] ?? 0), 'PDR' => ($analytics['sources']['1218848'] ?? 0), 'CD con registros' => $analytics['centros']->except('Sin dato')->count()] as $label => $value)
        <div class="glass-card oro-card oro-kpi"><span class="oro-muted">{{ $label }}</span><strong>{{ number_format($value, 0, ',', '.') }}</strong></div>
        @endforeach
    </div>
    @if($analytics['undated'])<div class="oro-note">Hay {{ $analytics['undated'] }} registros sin fecha válida en la base completa. Se incluyen al consultar todo el período y se excluyen al filtrar por fecha.</div>@endif
    <section class="glass-card oro-card"><h3>Las cuatro dimensiones</h3><p class="oro-muted">Porcentaje de Sí = Sí / (Sí + No). No aplica y Sin dato se muestran por separado y se excluyen del porcentaje.</p>
        <p class="oro-mobile-hint oro-matrix-hint">Desliza para consultar todas las respuestas y porcentajes.</p><div class="oro-scroll" tabindex="0" role="region" aria-label="Resultados por dimensión"><table class="oro-table oro-matrix"><thead><tr><th scope="col">Dimensión</th><th scope="col">Distribución</th>@foreach($labels as $label)<th scope="col">{{ $label }}</th>@endforeach<th scope="col">% Sí</th></tr></thead><tbody>
        @foreach($dimensions as $key => $label)
        @php($row = $analytics['matrix'][$key])
        <tr><td>{{ $label }}</td><td><div class="oro-bar" aria-label="Distribución de respuestas para {{ $label }}">@foreach(['SI' => '#15803d', 'NO' => '#b91c1c', 'NA' => '#64748b', 'SIN_DATO' => '#d97706'] as $answer => $color)<span title="{{ $labels[$answer] }}: {{ $row['counts'][$answer] }}" style="background:{{ $color }};width:{{ $analytics['total'] ? 100 * $row['counts'][$answer] / $analytics['total'] : 0 }}%"></span>@endforeach</div></td>
        @foreach($labels as $answer => $text)<td><span class="oro-badge oro-{{ $answer }}">{{ $row['counts'][$answer] }}</span></td>@endforeach<td>{{ $row['percentage'] !== null ? $row['percentage'].'%' : 'Sin base' }}</td></tr>
        @endforeach</tbody></table></div>
    </section>
    @php($old = $analytics['matrix'][$legacy])
    @if($old['counts']['SI'] + $old['counts']['NO'] + $old['counts']['NA'] > 0)
    <details class="glass-card oro-card oro-history" open><summary>Histórico SOP: «Practica los procedimientos»</summary><p class="oro-muted">Criterio anterior, separado de «Para y verifica». No se mezcla con las cuatro dimensiones actuales.</p>@foreach($labels as $answer => $label)<span class="oro-badge oro-{{ $answer }}">{{ $label }}: {{ $old['counts'][$answer] }}</span> @endforeach</details>
    @endif
    <div class="oro-grid">
    @foreach(['centros' => 'Observaciones por CD', 'observadores' => 'Observaciones por observador', 'months' => 'Evolución mensual'] as $key => $title)
    <section class="glass-card oro-card {{ $key === 'months' ? 'oro-months' : '' }}"><h3>{{ $title }}</h3><p class="oro-muted">{{ $key === 'months' ? 'Según fecha de la observación' : 'Hasta 10 con mayor cantidad · filtros aplicados' }}</p>
    @php($series = $key === 'months' ? $analytics[$key] : $analytics[$key]->take(10))
    @forelse($series as $label => $count)<div class="oro-rank"><span class="oro-rank-label" title="{{ $label }}">{{ $label }}</span><div class="oro-track"><span style="width:{{ 100 * $count / max(1, $series->max()) }}%"></span></div><strong>{{ $count }}</strong></div>@empty<p class="oro-empty">Sin observaciones para estos filtros.</p>@endforelse</section>
    @endforeach
    </div>
    <section class="glass-card oro-card"><h3>Detalle de observaciones</h3><p class="oro-muted">Una fila por registro Kizeo. Los gráficos consideran todos los resultados, no solo esta página.</p>
    <p class="oro-mobile-hint">Desliza la tabla horizontalmente para ver todas las columnas.</p><div class="oro-scroll oro-detail-scroll" tabindex="0" role="region" aria-label="Detalle de observaciones"><table class="oro-table oro-detail"><thead><tr><th scope="col">Fecha</th><th scope="col">Origen</th><th scope="col">CD</th><th scope="col">Observador</th><th scope="col">Trabajador observado</th>@foreach($dimensions as $label)<th scope="col"><abbr title="{{ $label }}">{{ mb_substr($label, 0, 1) }}</abbr></th>@endforeach<th scope="col">Registro</th></tr></thead><tbody>
    @forelse($records as $record)<tr><td>{{ $record->fecha?->format('d/m/Y') ?? 'Sin fecha' }}</td><td><span class="oro-badge">{{ $forms[$record->form_id] }}</span></td><td>{{ $record->centro }}</td><td>{{ $record->observador }}</td><td>{{ $record->trabajador }}</td>@foreach($dimensions as $key => $label)@php($answer = $record->respuestas[$key] ?? 'SIN_DATO')<td><span class="oro-badge oro-{{ $answer }}">{{ $labels[$answer] }}</span></td>@endforeach<td>{{ $record->record_id }}</td></tr>@empty<tr><td colspan="10" class="oro-empty">No hay observaciones para los filtros seleccionados.</td></tr>@endforelse
    </tbody></table></div><div class="oro-pagination"><p class="oro-muted">Mostrando {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} de {{ $records->total() }} observaciones.</p>{{ $records->links() }}</div></section>
</div>
@endsection
