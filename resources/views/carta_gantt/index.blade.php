@extends('layouts.app')
@section('title','Carta Gantt SST')
@section('content')
<style>
.gantt-year{margin-bottom:1rem;overflow:hidden}
.gantt-year-header{display:flex;flex-wrap:wrap;align-items:center;gap:.55rem;cursor:pointer;padding:.9rem 1rem;list-style:none;color:var(--text-main)}
.gantt-year-header::-webkit-details-marker{display:none}
.gantt-year-header:focus-visible{outline:2px solid var(--accent-color);outline-offset:-3px}
.gantt-year-header:hover{background:var(--surface-color)}
.gantt-year[open] > .gantt-year-header{border-bottom:1px solid var(--surface-border)}
.gantt-year-chevron{margin-left:auto;color:var(--text-muted)}
.gantt-year[open] .gantt-year-chevron{transform:rotate(180deg)}
.gantt-year-count{font-size:.83rem;color:var(--text-muted)}
.gantt-summary-scope{font-size:.85rem;font-weight:650;color:var(--text-muted);margin:0 0 .55rem}
.gantt-program-import{color:var(--text-main);font-size:.8rem;font-weight:650;width:fit-content;text-underline-offset:.2rem}
.gantt-program-link{font-weight:700;color:var(--text-main);text-underline-offset:.2rem}
.gantt-row-title{display:flex;flex-direction:column;gap:.25rem}
.gantt-row-role{display:inline-flex;align-items:center;gap:.25rem;color:var(--text-muted);font-size:.7rem;font-weight:600}
.gantt-row-insights{display:flex;align-items:center;gap:.3rem;flex-wrap:wrap;margin-top:.2rem}
.gantt-row-chip{display:inline-flex;align-items:center;gap:.25rem;border:1px solid var(--border-color,#e5e7eb);border-radius:999px;padding:.13rem .42rem;font-size:.66rem;font-weight:700;color:var(--text-muted);background:var(--surface-bg,#f8fafc);white-space:nowrap}
.gantt-row-chip.is-ok{color:#047857;background:rgba(16,185,129,.1);border-color:rgba(16,185,129,.18)}
.gantt-row-chip.is-warn{color:#b45309;background:rgba(245,158,11,.1);border-color:rgba(245,158,11,.2)}
.gantt-row-chip.is-danger{color:#b91c1c;background:rgba(239,68,68,.1);border-color:rgba(239,68,68,.2)}
@media(max-width:768px){.gantt-row-insights{gap:.25rem}.gantt-row-chip{font-size:.62rem}}
</style>
<div class="page-container">
    @include('carta_gantt._navigation')

    <div class="page-header gantt-hero">
        <div>
            <h2 class="page-heading"><i class="bi bi-calendar3" aria-hidden="true"></i> Carta Gantt SST</h2>
            <p class="page-subheading">Programas anuales de Seguridad y Salud en el Trabajo</p>
        </div>
        @if(auth()->user()->tieneAcceso('carta_gantt', 'puede_crear'))
        <a href="{{ route('carta-gantt.create', request()->filled('anio') ? ['anio' => request()->integer('anio')] : []) }}" class="btn-premium gantt-primary">
            <i class="bi bi-plus-lg"></i> Nuevo Programa
        </a>
        @endif
    </div>

    @include('partials._alerts')

    <p class="gantt-summary-scope">
        @if($hayFiltros)
            Indicadores de los resultados filtrados
        @elseif($anioAbierto)
            Indicadores del año {{ $anioAbierto }}
        @endif
    </p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;margin-bottom:1.5rem;">
        <div class="glass-card" style="padding:1rem 1.25rem;text-align:center;">
            <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);font-weight:600;">Total Programas</div>
            <div style="font-size:1.8rem;font-weight:700;color:var(--primary-color);">{{ $stats['total'] }}</div>
        </div>
        <div class="glass-card" style="padding:1rem 1.25rem;text-align:center;">
            <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);font-weight:600;">Activos</div>
            <div style="font-size:1.8rem;font-weight:700;color:#16a34a;">{{ $stats['activos'] }}</div>
        </div>
        <div class="glass-card" style="padding:1rem 1.25rem;text-align:center;">
            <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.05em;color:var(--text-muted);font-weight:600;">Actividades con fecha vencida</div>
            <div style="font-size:1.8rem;font-weight:700;color:{{ $stats['vencidas'] > 0 ? '#dc2626' : '#16a34a' }};">{{ $stats['vencidas'] }}</div>
        </div>
    </div>

    {{-- Filtros --}}
    <details class="glass-card gantt-list-filters" style="margin-bottom:1rem" data-gantt-list-filters open>
        <summary><i class="bi bi-funnel" aria-hidden="true"></i> Filtros
            @php $filtrosActivos = collect(request()->except('page'))->filter(fn ($valor) => filled($valor))->count(); @endphp
            @if($filtrosActivos > 0)
                <span>{{ $filtrosActivos === 1 ? '1 activo' : $filtrosActivos.' activos' }}</span>
            @endif
        </summary>
        <form method="GET" action="{{ route('carta-gantt.index') }}" class="gantt-filter">
            <div class="filter-group">
                <label for="gantt-programs-anio">Año</label>
                <select id="gantt-programs-anio" name="anio" class="form-input">
                    <option value="">Todos</option>
                    @foreach($anios as $a)
                        <option value="{{ $a }}" {{ request('anio') == $a ? 'selected' : '' }}>{{ $a }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-group">
                <label for="gantt-programs-estado">Estado</label>
                <select id="gantt-programs-estado" name="estado" class="form-input">
                    <option value="">Todos</option>
                    <option value="ACTIVO" {{ request('estado') === 'ACTIVO' ? 'selected' : '' }}>Activo</option>
                    <option value="BORRADOR" {{ request('estado') === 'BORRADOR' ? 'selected' : '' }}>Borrador</option>
                    <option value="CERRADO" {{ request('estado') === 'CERRADO' ? 'selected' : '' }}>Cerrado</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="gantt-programs-centro_costo_id">Centro de Costo</label>
                <select id="gantt-programs-centro_costo_id" name="centro_costo_id" class="form-input">
                    <option value="">Todos</option>
                    @foreach($centros as $cc)
                        <option value="{{ $cc->id }}" {{ request('centro_costo_id') == $cc->id ? 'selected' : '' }}>{{ $cc->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gantt-filter-actions">
                <button class="btn-premium" type="submit"><i class="bi bi-funnel"></i> Aplicar</button>
                @if(request()->filled('anio') || request()->filled('estado') || request()->filled('centro_costo_id'))
                    <a href="{{ route('carta-gantt.index') }}" class="btn-ghost">Limpiar</a>
                @endif
            </div>
        </form>
    </details>

    @forelse($programas->groupBy('anio') as $anio => $programasDelAnio)
    <details class="glass-card gantt-year" data-program-year="{{ $anio }}" @if((int) $anio === $anioAbierto) open @endif>
        <summary class="gantt-year-header">
            <i class="bi bi-calendar3" aria-hidden="true"></i>
            <strong>{{ $anio }}</strong>
            @if((int) $anio < $anioTrabajo)
                <span class="badge secondary">Histórico</span>
            @endif
            <span class="gantt-year-count">{{ $programasDelAnio->count() }} {{ $programasDelAnio->count() === 1 ? 'programa' : 'programas' }}</span>
            <i class="bi bi-chevron-down gantt-year-chevron" aria-hidden="true"></i>
        </summary>
        <div class="glass-table-container gantt-card-list-wrap">
            <table class="glass-table gantt-card-list" role="table" aria-label="Programas SST {{ $anio }}">
                <thead role="rowgroup"><tr role="row">
                    <th scope="col" role="columnheader">Código</th>
                    <th scope="col" role="columnheader">Nombre</th>
                    <th scope="col" role="columnheader">Centro Costo</th>
                    <th scope="col" role="columnheader">Responsable</th>
                    <th scope="col" role="columnheader">Avance</th>
                    <th scope="col" role="columnheader">Estado</th>
                    <th scope="col" role="columnheader" style="width:120px;">Acciones</th>
                </tr></thead>
                <tbody role="rowgroup">
                @foreach($programasDelAnio as $prog)
                @php
                    $puedeAdministrarFila = ($puedeAccesoGlobal ?? false) || auth()->id() === $prog->creado_por;
                    $equipoAsignado = $prog->asignados->pluck('nombre_completo')->filter()->values();
                    $resumenOperativo = $prog->resumen_operativo ?? [];
                    $avance = $prog->porcentajeRealizado;
                @endphp
                <tr role="row">
                    <td role="cell" data-label="Código"><code style="background:var(--surface-bg);padding:.15rem .4rem;border-radius:4px;font-size:.8rem;font-weight:600;">{{ $prog->codigo ?? '—' }}</code></td>
                    <td role="cell" class="gantt-card-title">
                        <div class="gantt-row-title">
                            <a class="gantt-program-link" href="{{ route('carta-gantt.show', $prog) }}">{{ $prog->nombre }}</a>
                            @if($puedeAdministrarFila && $prog->estado !== 'CERRADO' && ($resumenOperativo['total_actividades'] ?? 0) === 0 && auth()->user()->tieneAcceso('carta_gantt', 'puede_crear'))
                                <a class="gantt-program-import" href="{{ route('carta-gantt.show', ['cartaGantt' => $prog, 'importar' => 1]) }}">
                                    <i class="bi bi-cloud-upload" aria-hidden="true"></i> Importar CSV
                                </a>
                            @endif
                            @if(!empty($resumenOperativo['rol']))
                            <span class="gantt-row-role"><i class="bi bi-person-check"></i> Mi rol: {{ $resumenOperativo['rol'] }}</span>
                            @endif
                            <div class="gantt-row-insights" aria-label="Resumen operativo del programa">
                                <span class="gantt-row-chip">
                                    <i class="bi bi-list-check"></i> {{ $resumenOperativo['total_actividades'] ?? 0 }} act.
                                </span>
                                @if(($resumenOperativo['vencidas'] ?? 0) > 0)
                                <span class="gantt-row-chip is-danger" title="Actividades programadas en meses anteriores sin avance">
                                    <i class="bi bi-exclamation-triangle"></i> Meses vencidos: {{ $resumenOperativo['vencidas'] }}
                                </span>
                                @endif
                                @if(($resumenOperativo['pendientes_mes'] ?? 0) > 0)
                                <span class="gantt-row-chip is-warn" title="Actividades programadas para el mes actual sin cierre">
                                    <i class="bi bi-calendar-event"></i> Mes actual: {{ $resumenOperativo['pendientes_mes'] }}
                                </span>
                                @endif
                                @if(($resumenOperativo['parciales_mes'] ?? 0) > 0)
                                <span class="gantt-row-chip is-warn" title="Actividades del mes actual con avance parcial">
                                    <i class="bi bi-hourglass-split"></i> Parciales: {{ $resumenOperativo['parciales_mes'] }}
                                </span>
                                @endif
                                @if(($resumenOperativo['total_actividades'] ?? 0) > 0 && ($resumenOperativo['vencidas'] ?? 0) === 0 && ($resumenOperativo['pendientes_mes'] ?? 0) === 0)
                                <span class="gantt-row-chip is-ok">
                                    <i class="bi bi-check2-circle"></i> Sin críticos
                                </span>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td role="cell" data-label="Centro de costo">{{ $prog->centroCosto->nombre ?? '—' }}</td>
                    <td role="cell" data-label="Responsable">
                        <div>{{ $prog->responsable->nombre_completo ?? '—' }}</div>
                        @if($equipoAsignado->isNotEmpty())
                        <small style="display:block;color:var(--text-muted);font-size:.68rem;margin-top:.15rem">
                            <i class="bi bi-people"></i>
                            {{ $equipoAsignado->take(2)->join(', ') }}{{ $equipoAsignado->count() > 2 ? ' +' . ($equipoAsignado->count() - 2) : '' }}
                        </small>
                        @endif
                    </td>
                    <td role="cell" data-label="Avance">
                        <div style="display:flex;align-items:center;gap:.5rem;">
                            <div style="flex:1;background:#e5e7eb;border-radius:9999px;height:8px;min-width:80px;">
                                <div style="width:{{ min(100, $avance) }}%;background:linear-gradient(90deg,var(--primary-color),var(--accent-color,#f97316));height:8px;border-radius:9999px;transition:width .3s;"></div>
                            </div>
                            <span style="font-size:.8rem;font-weight:600;min-width:35px;">{{ $avance }}%</span>
                        </div>
                    </td>
                    <td role="cell" data-label="Estado"><span class="badge {{ $prog->estadoBadge }}">{{ ucfirst(strtolower($prog->estado)) }}</span></td>
                    <td role="cell" class="gantt-card-full">
                        <div style="display:flex;gap:.35rem;">
                            <a href="{{ route('carta-gantt.show', $prog) }}" class="icon-btn" title="Ver Gantt" aria-label="Abrir cronograma de {{ $prog->nombre }}"><i class="bi bi-grid-3x3-gap-fill"></i></a>
                            <a href="{{ route('carta-gantt.show', $prog) }}?reporte=1" class="icon-btn" title="Elegir formato del reporte PDF" aria-label="Reporte PDF de {{ $prog->nombre }}"><i class="bi bi-file-earmark-pdf-fill"></i></a>
                            @if($puedeAdministrarFila && auth()->user()->tieneAcceso('carta_gantt', 'puede_editar'))
                            <a href="{{ route('carta-gantt.edit', $prog) }}" class="icon-btn" title="Editar"><i class="bi bi-pencil-fill"></i></a>
                            @endif
                            @if($puedeAdministrarFila && auth()->user()->tieneAcceso('carta_gantt', 'puede_eliminar'))
                            <form method="POST" action="{{ route('carta-gantt.destroy', $prog) }}" style="display:inline" onsubmit="return confirm('¿Cerrar este programa?')">
                                @csrf @method('DELETE')
                                <button class="icon-btn danger" title="Cerrar"><i class="bi bi-archive-fill"></i></button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>
    @empty
        <div class="glass-card" style="text-align:center;padding:2rem;color:var(--text-muted)">
            @if($hayFiltros)
                No hay programas SST con estos filtros.
            @else
                No hay programas SST disponibles.
                @if(auth()->user()->tieneAcceso('carta_gantt', 'puede_crear'))
                    <a href="{{ route('carta-gantt.create') }}">Crear programa</a>
                @endif
            @endif
        </div>
    @endforelse
</div>
@endsection
