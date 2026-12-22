@extends('layouts.app')

@section('title', 'Inspecciones PDR')

@push('styles')
    @unless(\App\Support\PdrDashboardNavigation::isCurrent())
        <link rel="stylesheet" href="{{ asset('css/pdr-indicators.css') }}?v={{ filemtime(public_path('css/pdr-indicators.css')) }}">
    @endunless
    <link rel="stylesheet" href="{{ asset('css/inspecciones-pdr.css') }}?v={{ filemtime(public_path('css/inspecciones-pdr.css')) }}">
@endpush

@section('content')
@php
    $index = route('pdr-inspecciones-dashboard.index');
    $options = $analytics['filter_options'];
    $fields = [
        'centro' => ['Centro / instalación', 'centros'],
        'inspector_nombre' => ['Inspector principal', 'inspectores'],
        'objetivo' => ['Objetivo', 'objetivos'],
        'responsable_area' => ['Responsable de área', 'responsables'],
        'frecuencia' => ['Frecuencia de medidas', 'frecuencias'],
        'verificacion' => ['Verificación', 'verificaciones'],
    ];
    $series = ['inspecciones' => 'Inspecciones', 'condiciones' => 'Condiciones', 'medidas' => 'Medidas'];
    $trend = $analytics['evolucion'];
    $daily = $trend['por_dia'];
    $trendTitle = $daily ? 'Evolución diaria' : 'Evolución mensual';
    $maxTrend = collect($trend['puntos'])->max(fn ($point) => max($point['inspecciones'], $point['condiciones'], $point['medidas'])) ?: 1;
    $monthLabel = fn (string $date) => \Carbon\CarbonImmutable::createFromFormat('!Y-m', $date)->locale('es')->translatedFormat('M y');
    $formatDate = fn (string $date) => \Carbon\Carbon::parse($date)->format('d/m/Y');
    $from = isset($filters['fecha_desde']) ? $formatDate($filters['fecha_desde']) : null;
    $to = isset($filters['fecha_hasta']) ? $formatDate($filters['fecha_hasta']) : null;
    $period = match (true) {
        $from && $to => "{$from} al {$to}",
        (bool) $from => "Desde el {$from}",
        (bool) $to => "Hasta el {$to}",
        default => 'Todo el historial',
    };
@endphp

<div class="page-container pdr-dashboard insp-dashboard">
    <header class="pdr-hero">
        <div>
            <span class="pdr-eyebrow">PREVENCIÓN · SEGURIDAD Y SALUD</span>
            <h2><i class="bi bi-clipboard2-check" aria-hidden="true"></i> PDR Inspección Preventiva</h2>
            <p>Condiciones detectadas, medidas correctivas y evidencias registradas en Kizeo.</p>
        </div>
        <div class="pdr-actions insp-actions">
            <a class="btn-secondary" href="{{ route('pdr-inspecciones-dashboard.excel', $filters) }}">
                <i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Descargar Excel
            </a>
            <a class="btn-secondary" href="{{ route('pdr-inspecciones-dashboard.email-preview', $filters) }}" target="_blank" rel="noopener">
                <i class="bi bi-envelope-open" aria-hidden="true"></i> Vista previa del correo
            </a>
            <form method="POST" action="{{ route('pdr-inspecciones-dashboard.email-self') }}" onsubmit="return confirm('¿Enviar el reporte del período filtrado a tu correo?')">
                @csrf
                @foreach($filters as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <button type="submit" class="btn-secondary"><i class="bi bi-send" aria-hidden="true"></i> Enviar a mi correo</button>
            </form>
            @if(auth()->user()->tieneAcceso('pdr_inspecciones_dashboard', 'puede_editar'))
                <form method="POST" action="{{ route('pdr-inspecciones-dashboard.sync') }}" onsubmit="return confirm('¿Iniciar la sincronización con Kizeo?')">
                    @csrf
                    <button type="submit" class="btn-premium"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Sincronizar Kizeo</button>
                </form>
            @endif
        </div>
    </header>

    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif

    <section class="glass-card insp-card" aria-labelledby="insp-filtros">
        <div class="insp-section-head">
            <h3 id="insp-filtros"><i class="bi bi-funnel" aria-hidden="true"></i> Filtros</h3>
            <span class="insp-muted">{{ $period }}</span>
        </div>
        <form method="GET" action="{{ $index }}">
            <div class="insp-filter-grid">
                @foreach($fields as $field => [$label, $optionKey])
                    <label for="insp-{{ $field }}">
                        {{ $label }}
                        <select class="form-input" id="insp-{{ $field }}" name="{{ $field }}">
                            <option value="">{{ $field === 'centro' ? 'Todos los centros' : 'Todos' }}</option>
                            @foreach($options[$optionKey] ?? [] as $option)
                                <option value="{{ $option }}" @selected(($filters[$field] ?? '') === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label for="insp-desde">Desde
                    <input class="form-input" id="insp-desde" type="date" name="fecha_desde" value="{{ $filters['fecha_desde'] ?? '' }}">
                </label>
                <label for="insp-hasta">Hasta
                    <input class="form-input" id="insp-hasta" type="date" name="fecha_hasta" value="{{ $filters['fecha_hasta'] ?? '' }}">
                </label>
            </div>
            <div class="insp-filter-actions">
                <button type="submit" class="btn-premium"><i class="bi bi-funnel-fill" aria-hidden="true"></i> Aplicar filtros</button>
                <a class="btn-ghost" href="{{ $index }}">Mes actual</a>
                <a class="btn-ghost" href="{{ route('pdr-inspecciones-dashboard.index', ['todo' => 1]) }}">Ver historial completo</a>
            </div>
        </form>
    </section>

    @if($syncInfo)
        <div class="pdr-sync insp-sync">
            <span><i class="bi bi-database-check" aria-hidden="true"></i> <strong>{{ number_format($syncInfo['total'], 0, ',', '.') }}</strong> inspecciones en el historial</span>
            @if($syncInfo['last_sync'])
                <span>Última sincronización {{ \Carbon\Carbon::parse($syncInfo['last_sync'])->timezone('America/Santiago')->format('d/m/Y H:i') }}</span>
            @endif
        </div>
    @endif

    @if(!$hasData || !$analytics['total'])
        <section class="glass-card insp-empty">
            <i class="bi bi-inbox" aria-hidden="true"></i>
            <h3>{{ $hasData ? 'Sin inspecciones para esta selección' : 'Pendiente de sincronización' }}</h3>
            <p>{{ $hasData ? 'Ajusta las fechas o los filtros para ver otros registros.' : 'Los registros aparecerán después de la primera sincronización con Kizeo.' }}</p>
        </section>
    @else
        <section class="insp-kpis" aria-label="Indicadores del período">
            <x-pdr-stat label="Inspecciones" :value="$analytics['total']" icon="bi-clipboard2-check"/>
            <x-pdr-stat label="Condiciones reportadas" :value="$analytics['condiciones']" icon="bi-exclamation-diamond" color="#ea580c"/>
            <x-pdr-stat label="Medidas correctivas / preventivas" :value="$analytics['medidas']" icon="bi-list-check" color="#0f766e"/>
            <x-pdr-stat :label="'Medidas inmediatas · '.number_format($analytics['porcentaje_inmediata'], 1, ',', '.').' %'" :value="$analytics['inmediatas']" icon="bi-lightning-charge" color="#b45309"/>
            <x-pdr-stat label="Evidencias fotográficas" :value="$analytics['evidencias']" icon="bi-camera" color="#7c3aed"/>
            <x-pdr-stat label="Centros con inspecciones" :value="$analytics['centros_activos']" icon="bi-buildings" color="#2563eb"/>
        </section>

        <div class="insp-overview">
            <section class="glass-card insp-card" aria-labelledby="insp-trend">
                <h3 id="insp-trend"><i class="bi bi-bar-chart-line" aria-hidden="true"></i> {{ $trendTitle }}</h3>
                @if($trend['puntos'])
                    <div class="insp-trend-legend">
                        @foreach($series as $key => $label)
                            <span class="insp-series-{{ $key }}"><i aria-hidden="true"></i>{{ $label }}</span>
                        @endforeach
                    </div>
                    <div class="insp-trend-scroll" role="region" aria-label="{{ $trendTitle }}" tabindex="0">
                        <div @class(['insp-trend', 'insp-trend-daily' => $daily])>
                            @foreach($trend['puntos'] as $point)
                                @php
                                    $day = substr($point['fecha'], -2);
                                    $dateLabel = $daily ? $formatDate($point['fecha']) : $monthLabel($point['fecha']);
                                    $axisLabel = $daily
                                        ? ($loop->first || $day === '01' ? substr($dateLabel, 0, 5) : $day)
                                        : $dateLabel;
                                    $showTick = !$daily || $loop->count <= 12 || $loop->first || $loop->last
                                        || $day === '01' || ((int) $day % 5 === 0 && $loop->remaining > 1);
                                    $pointLabel = $dateLabel.' · '.collect($series)
                                        ->map(fn ($label, $key) => mb_strtolower($label).' '.$point[$key])->implode(', ');
                                @endphp
                                <div class="insp-trend-group" role="img" aria-label="{{ $pointLabel }}" title="{{ $pointLabel }}">
                                    <div class="insp-trend-bars" aria-hidden="true">
                                        @foreach($series as $key => $label)
                                            <div class="insp-series-{{ $key }}" style="--bar-size:{{ 100 * $point[$key] / $maxTrend }}%">
                                                @if(!$daily)
                                                    <span>{{ $point[$key] }}</span>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                    @if($showTick)<span aria-hidden="true">{{ $axisLabel }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @if($daily)
                        <details class="insp-trend-values">
                            <summary>Ver cifras por día</summary>
                            <div class="insp-trend-scroll">
                                <table>
                                    <thead>
                                        <tr><th scope="col">Fecha</th>@foreach($series as $label)<th scope="col">{{ $label }}</th>@endforeach</tr>
                                    </thead>
                                    <tbody>
                                        @foreach($trend['puntos'] as $point)
                                            <tr>
                                                <th scope="row">{{ $formatDate($point['fecha']) }}</th>
                                                @foreach($series as $key => $label)<td>{{ $point[$key] }}</td>@endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif
                @else
                    <p class="insp-muted">Las inspecciones seleccionadas no tienen fecha informada.</p>
                @endif
            </section>

            <section class="glass-card insp-card insp-objective" aria-labelledby="insp-objective-title">
                <h3 id="insp-objective-title"><i class="bi bi-bullseye" aria-hidden="true"></i> Objetivo de inspección</h3>
                @if($analytics['objetivos'])
                    <x-pdr-donut :counts="$analytics['objetivos']" label="Objetivo de inspección"/>
                @else
                    <p class="insp-muted">Sin objetivos informados.</p>
                @endif
            </section>
        </div>

        <div class="pdr-two">
            @include('inspecciones-preventivas-dashboard._ranking', [
                'title' => 'Inspecciones por centro',
                'icon' => 'bi-buildings',
                'items' => $analytics['centros'],
                'empty' => 'Sin centros identificados.',
                'note' => $analytics['sin_centro'] ? $analytics['sin_centro'].' sin centro identificado' : null,
                'color' => '#2563eb',
                'linkCenter' => true,
                'limitNote' => $analytics['centros_activos'] > count($analytics['centros']) ? 'Se muestran los 10 centros con más inspecciones.' : null,
            ])
            @include('inspecciones-preventivas-dashboard._ranking', [
                'title' => 'Inspector principal y cargo',
                'icon' => 'bi-person-badge',
                'items' => $analytics['inspectores_cargo'],
                'empty' => 'Sin inspectores identificados.',
                'note' => $analytics['sin_inspector'] ? $analytics['sin_inspector'].' sin inspector identificado' : null,
                'color' => '#0f766e',
            ])
        </div>

        <div class="insp-breakdowns">
            @include('inspecciones-preventivas-dashboard._ranking', ['title' => 'Áreas inspeccionadas', 'icon' => 'bi-geo-alt', 'items' => $analytics['areas'], 'empty' => 'Sin áreas informadas.', 'color' => '#2563eb'])
            @include('inspecciones-preventivas-dashboard._ranking', ['title' => 'Por día de la semana', 'icon' => 'bi-calendar-week', 'items' => $analytics['dias_inspeccion'], 'empty' => 'Sin fechas informadas.', 'color' => '#7c3aed'])
            @include('inspecciones-preventivas-dashboard._ranking', ['title' => 'Frecuencia de medidas', 'icon' => 'bi-clock-history', 'items' => $analytics['frecuencias'], 'empty' => 'Sin frecuencias informadas.', 'color' => '#ea580c'])
            @include('inspecciones-preventivas-dashboard._ranking', ['title' => 'Verificación de medidas', 'icon' => 'bi-check2-circle', 'items' => $analytics['verificaciones'], 'empty' => 'Sin verificaciones informadas.', 'color' => '#0f766e'])
        </div>

        <section id="insp-detail" class="glass-card insp-card" aria-labelledby="insp-detail-title">
            <div class="insp-section-head">
                <h3 id="insp-detail-title"><i class="bi bi-table" aria-hidden="true"></i> Inspecciones del período</h3>
                @if($records->count())
                    <span class="insp-muted">{{ $records->firstItem() }}–{{ $records->lastItem() }} de {{ $records->total() }}</span>
                @endif
            </div>
            <div class="insp-table-scroll" role="region" aria-label="Tabla de inspecciones del período" tabindex="0">
                <table class="insp-table">
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th><th scope="col">Centro / área</th><th scope="col">Objetivo</th>
                            <th scope="col">Inspector y cargo</th><th scope="col">Condiciones</th>
                            <th scope="col">Evidencias</th><th scope="col">Medidas y seguimiento</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($records as $record)
                            @php($frequency = collect(explode('|', (string) $record->frecuencias_text))->filter()->unique()->implode(', '))
                            <tr>
                                <td><strong>{{ $record->fecha_inspeccion?->format('d/m/Y') ?? 'Sin fecha' }}</strong><small>{{ $record->hora_inspeccion }}</small></td>
                                <td><strong>{{ $record->centro ?: 'Sin identificar' }}</strong><small>{{ $record->area_inspeccionada ?: 'Sin área informada' }}</small></td>
                                <td><span class="insp-tag">{{ $record->objetivo ?: 'Sin objetivo' }}</span></td>
                                <td>
                                    <strong>{{ $record->inspector_nombre ?: 'Sin identificar' }}</strong><small>{{ $record->inspector_cargo }}</small>
                                    @if($record->inspector_secundario_nombre)
                                        <small>También participó {{ $record->inspector_secundario_nombre }}{{ $record->inspector_secundario_cargo ? ' · '.$record->inspector_secundario_cargo : '' }}</small>
                                    @endif
                                </td>
                                <td><strong>{{ $record->condiciones_count }}</strong><small title="{{ $record->condiciones_resumen }}">{{ \Illuminate\Support\Str::limit($record->condiciones_resumen, 90) }}</small></td>
                                <td><strong>{{ $record->evidencias_count }}</strong><small>fotografías</small></td>
                                <td><strong>{{ $record->medidas_count }}</strong><small>{{ $frequency ?: 'Sin frecuencia' }} · {{ $record->responsable_medida ?: 'Sin responsable' }}</small></td>
                            </tr>
                        @empty
                            <tr><td colspan="7">No hay registros en esta página.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($records->hasPages())
                <nav class="insp-pagination" aria-label="Páginas de inspecciones">
                    @if($records->previousPageUrl())
                        <a class="btn-secondary" href="{{ $records->previousPageUrl() }}#insp-detail">Anterior</a>
                    @endif
                    <span>Página {{ $records->currentPage() }} de {{ $records->lastPage() }}</span>
                    @if($records->nextPageUrl())
                        <a class="btn-secondary" href="{{ $records->nextPageUrl() }}#insp-detail">Siguiente</a>
                    @endif
                </nav>
            @endif
        </section>
    @endif
</div>
@endsection
