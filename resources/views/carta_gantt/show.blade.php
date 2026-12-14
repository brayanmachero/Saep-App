@extends('layouts.app')
@section('title', $cartaGantt->nombre)
@section('content')
@php
    $hoy = today();
    $mesActual = $hoy->month;
    $diaActual = $hoy->day;
    $anioPrograma = (int) $cartaGantt->anio;
    $anioActual = $hoy->year;
    $vistaInicial = strtolower($cartaGantt->vista_inicial ?: 'ANUAL');
    $mesVistaInicial = (int) ($cartaGantt->mes_inicial ?: $mesActual);
    $tipoReporteInicial = in_array($vistaInicial, ['mensual', 'semanal'], true) ? 'mensual' : ($vistaInicial === 'semestral' ? 'semestral' : 'anual');
    $totalAct = $cartaGantt->actividadesTotales;
    $pct = $cartaGantt->porcentajeRealizado;
    $completadas = 0; $enProgreso = 0; $pendientes = 0; $porVencer = 0; $vencidosMes = 0;
    $allActividades = collect();
    foreach ($cartaGantt->categorias as $cat) {
        foreach ($cat->actividades as $a) {
            if ($a->estaPorVencer) $porVencer++;
            // Contar meses vencidos (programado + pasado + no realizado)
            foreach ($a->seguimiento_por_mes as $m => $s) {
                if ($s['programado'] && !$s['realizado'] && ($anioPrograma < $anioActual || ($anioPrograma === $anioActual && $m < $mesActual))) $vencidosMes++;
            }
            // Contar completadas/en progreso/pendientes del mes actual
            $sMesAct = $a->seguimiento_por_mes[$mesActual] ?? null;
            if ($sMesAct && $sMesAct['programado']) {
                if ($sMesAct['realizado']) $completadas++;
                elseif (($sMesAct['cantidad_realizada'] ?? 0) > 0) $enProgreso++;
                else $pendientes++;
            }
            $allActividades->push($a);
        }
    }
    $mesesNombres = ['','Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
    $actividadesJson = $allActividades->map(function($a) {
        return [
            'id' => $a->id,
            'nombre' => $a->nombre,
            'descripcion' => $a->descripcion,
            'responsable' => $a->nombre_responsable,
            'responsable_id' => $a->responsable_id,
            'responsable_vinculado' => (bool) $a->responsableUser,
            'responsable_original' => $a->responsableUser ? null : $a->responsable,
            'categoria' => $a->categoria->nombre ?? '—',
            'prioridad' => $a->prioridad,
            'estado' => $a->estado,
            'periodicidad' => $a->periodicidad,
            'cantidad_programada' => (int) ($a->cantidad_programada ?? 1),
            'permitir_exceder_meta' => (bool) $a->permitir_exceder_meta,
            'fecha_inicio' => $a->fecha_inicio ? $a->fecha_inicio->format('Y-m-d') : null,
            'fecha_fin' => $a->fecha_fin ? $a->fecha_fin->format('Y-m-d') : null,
            'seguimiento' => $a->seguimiento_por_mes,
            'semanas' => $a->seguimientoSemanas->map(fn($semana) => [
                'mes' => (int) $semana->mes,
                'semana_inicio' => $semana->semana_inicio?->format('Y-m-d'),
                'cantidad_realizada' => (int) $semana->cantidad_realizada,
            ])->values()->all(),
            'ocurrencias' => $a->ocurrencias->where('programado', true)->map(fn($o) => [
                'id' => $o->id,
                'tipo' => $o->tipo,
                'fecha_programada' => $o->fecha_programada?->format('Y-m-d'),
                'fecha_inicio' => $o->fecha_inicio?->format('Y-m-d'),
                'fecha_fin' => $o->fecha_fin?->format('Y-m-d'),
                'realizado' => (bool) $o->realizado,
            ])->values()->all(),
            'reprogramaciones' => $a->reprogramaciones->map(fn($r) => [
                'mes_original' => $r->mes_original,
                'mes_nuevo' => $r->mes_nuevo,
            ])->values()->toArray(),
        ];
    })->values();
    $accionesAsignado = $allActividades->map(function($a) use ($anioPrograma, $anioActual, $mesActual, $mesesNombres) {
        $seg = $a->seguimiento_por_mes;
        $cantProg = max(1, (int) ($a->cantidad_programada ?? 1));
        $mesesVencidos = [];
        foreach ($seg as $mes => $estadoMes) {
            $mes = (int) $mes;
            $cantidadRealizada = (int) ($estadoMes['cantidad_realizada'] ?? 0);
            if (($estadoMes['programado'] ?? false)
                && !($estadoMes['realizado'] ?? false)
                && ($anioPrograma < $anioActual || ($anioPrograma === $anioActual && $mes < $mesActual))
                && $cantidadRealizada === 0) {
                $mesesVencidos[] = $mes;
            }
        }

        $mesActualSeg = $seg[$mesActual] ?? null;
        $pendienteMesActual = $mesActualSeg
            && ($mesActualSeg['programado'] ?? false)
            && !($mesActualSeg['realizado'] ?? false);

        if (empty($mesesVencidos) && !$pendienteMesActual) {
            return null;
        }

        if (!empty($mesesVencidos)) {
            $resumen = 'Mes vencido: ' . collect($mesesVencidos)->map(fn($mes) => $mesesNombres[$mes] ?? "Mes {$mes}")->join(', ');
            $tipo = 'vencida';
            $icono = 'bi-exclamation-triangle-fill';
        } elseif ((int) ($mesActualSeg['cantidad_realizada'] ?? 0) > 0) {
            $resumen = 'Avance parcial: ' . (int) $mesActualSeg['cantidad_realizada'] . '/' . $cantProg . ' en ' . ($mesesNombres[$mesActual] ?? 'mes actual');
            $tipo = 'parcial';
            $icono = 'bi-hourglass-split';
        } else {
            $resumen = 'Pendiente de registrar en ' . ($mesesNombres[$mesActual] ?? 'mes actual');
            $tipo = 'pendiente';
            $icono = 'bi-calendar-check';
        }

        return [
            'id' => $a->id,
            'nombre' => $a->nombre,
            'categoria' => $a->categoria->nombre ?? 'Sin categoría',
            'resumen' => $resumen,
            'tipo' => $tipo,
            'icono' => $icono,
            'meses_vencidos' => $mesesVencidos,
        ];
    })->filter()->values()->take(6);
    $usuarioTieneAlcancePrograma = !$puedeAdministrarPrograma && $cartaGantt->estaAsignadoA(auth()->user());
    $movimientosRecientes = $allActividades->flatMap(function($actividad) {
        return $actividad->logs->map(fn($log) => [
            'log' => $log,
            'actividad' => $actividad,
        ]);
    })->sortByDesc(fn($item) => $item['log']->created_at?->timestamp ?? 0)->take(6)->values();
@endphp
<div class="page-container">
    @include('carta_gantt._navigation')

    {{-- ========== HEADER ========== --}}
    <div class="gantt-hero">
        <div>
            <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.35rem;flex-wrap:wrap">
                <h2 class="page-heading" style="margin:0">{{ $cartaGantt->nombre }}</h2>
                <span class="badge {{ $cartaGantt->estadoBadge }}">{{ ucfirst(strtolower($cartaGantt->estado)) }}</span>
            </div>
            <div class="page-subheading" style="display:flex;align-items:center;gap:.75rem;font-size:.875rem;flex-wrap:wrap">
                <span style="background:rgba(255,255,255,.1);padding:.2rem .6rem;border-radius:6px;font-weight:600;font-family:monospace;font-size:.78rem;border:1px solid var(--surface-border)">{{ $cartaGantt->codigo ?? '—' }}</span>
                <span><i class="bi bi-calendar3"></i> {{ $cartaGantt->anio }}</span>
                @if($cartaGantt->centroCosto)<span><i class="bi bi-building"></i> {{ $cartaGantt->centroCosto->nombre }}</span>@endif
                @if($cartaGantt->responsable)<span><i class="bi bi-person-fill"></i> Responsable: {{ $cartaGantt->responsable->nombre_completo }}</span>@endif
                @if($cartaGantt->asignados->isNotEmpty())
                <span title="{{ $cartaGantt->asignados->pluck('email')->filter()->join(', ') }}">
                    <i class="bi bi-people-fill"></i>
                    Equipo: {{ $cartaGantt->asignados->pluck('nombre_completo')->filter()->take(3)->join(', ') }}{{ $cartaGantt->asignados->count() > 3 ? ' +' . ($cartaGantt->asignados->count() - 3) : '' }}
                </span>
                @endif
            </div>
        </div>
        <div class="gantt-hero-actions">
            <a href="#cronograma" class="sst-btn sst-btn-outline gantt-primary">
                <i class="bi bi-calendar-week" aria-hidden="true"></i> Ir al cronograma
            </a>
            <button type="button" class="sst-btn sst-btn-outline" onclick="document.getElementById('pdfReportModal').style.display='flex'" title="Elegir periodo y descargar reporte PDF" aria-label="Configurar reporte PDF del programa">
                <i class="bi bi-file-earmark-pdf"></i> Reporte PDF
            </button>
            @if($puedeCrear)
            <button class="sst-btn sst-btn-outline" onclick="document.getElementById('importModal').style.display='flex'" title="Crear actividades nuevas desde archivo CSV">
                <i class="bi bi-cloud-upload"></i> Importar CSV
            </button>
            @endif
            @if($puedeCrear)
            <button type="button" class="sst-btn sst-btn-outline" onclick="document.getElementById('duplicateProgramModal').style.display='flex'" title="Crear una copia en borrador con la estructura y programación de este programa">
                <i class="bi bi-copy"></i> Duplicar
            </button>
            @endif
            @if($puedeAdministrarPrograma)
            <a href="{{ route('carta-gantt.edit', $cartaGantt) }}" class="sst-btn sst-btn-outline" title="Editar datos generales del programa" aria-label="Editar datos generales del programa"><i class="bi bi-pencil"></i> Editar</a>
            <a href="{{ route('carta-gantt.edit', $cartaGantt) }}#asignacion" class="sst-btn sst-btn-outline"><i class="bi bi-people" aria-hidden="true"></i> Gestionar equipo</a>
            @endif
        </div>
    </div>

    @include('partials._alerts')

    @if(!$puedeAdministrarPrograma && $puedeGestionarActividades)
    <div style="display:flex;align-items:flex-start;gap:.65rem;margin:-.35rem 0 1rem;padding:.75rem .9rem;border:1px solid rgba(99,102,241,.22);background:rgba(99,102,241,.06);border-radius:10px;color:var(--text-main)">
        <i class="bi bi-person-check-fill" style="color:var(--accent-color);font-size:1.05rem;margin-top:.05rem"></i>
        <div>
            <div style="font-size:.82rem;font-weight:700;margin-bottom:.15rem">Modo equipo asignado</div>
            <div style="font-size:.76rem;color:var(--text-muted);line-height:1.45">
                Puedes actualizar avances, agregar comentarios, crear planes de acción y reprogramar actividades habilitadas. La edición de datos generales, equipo asignado y cierre del programa queda para coordinadores o administradores.
            </div>
        </div>
    </div>
    @endif

    @if(!$puedeAdministrarPrograma && $puedeGestionarActividades && $accionesAsignado->count())
    <details class="sst-quick-actions gantt-panel" id="quick-actions-panel">
        <summary class="sst-quick-actions-head">
            <span>
                <span class="sst-quick-actions-title"><i class="bi bi-lightning-charge-fill"></i> Acciones rápidas</span>
                <span class="sst-quick-actions-subtitle">Atajos para cerrar pendientes sin buscar iconos pequeños en la tabla.</span>
            </span>
            <span class="sst-quick-actions-count">{{ $accionesAsignado->count() }} por revisar <i class="bi bi-chevron-down gantt-disclosure-icon" aria-hidden="true"></i></span>
        </summary>
        <div class="sst-quick-actions-grid">
            @foreach($accionesAsignado as $accion)
            <div class="sst-quick-card sst-quick-card-{{ $accion['tipo'] }}">
                <div class="sst-quick-card-main">
                    <span class="sst-quick-icon"><i class="bi {{ $accion['icono'] }}"></i></span>
                    <div style="min-width:0">
                        <div class="sst-quick-name" title="{{ $accion['nombre'] }}">{{ $accion['nombre'] }}</div>
                        <div class="sst-quick-meta">{{ $accion['categoria'] }}</div>
                        <div class="sst-quick-summary">{{ $accion['resumen'] }}</div>
                    </div>
                </div>
                <div class="sst-quick-buttons">
                    <button type="button" class="sst-btn sst-btn-sm sst-btn-outline" onclick="scrollToActividad({{ $accion['id'] }})">
                        <i class="bi bi-crosshair"></i> Ir a actividad
                    </button>
                    <button type="button" class="sst-btn sst-btn-sm sst-btn-outline" onclick="openActividadComentarios({{ $accion['id'] }})">
                        <i class="bi bi-chat-left-text"></i> Comentar
                    </button>
                    @if(!empty($accion['meses_vencidos']))
                    <button type="button" class="sst-btn sst-btn-sm sst-btn-primary" onclick="openReprogramar({{ $accion['id'] }}, {{ json_encode($accion['meses_vencidos']) }})">
                        <i class="bi bi-calendar2-range"></i> Reprogramar
                    </button>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </details>
    @endif

    @if($puedeGestionarActividades && $movimientosRecientes->count())
    <details class="sst-recent-activity gantt-panel">
        <summary class="sst-recent-activity-head">
            <span>
                <span class="sst-recent-activity-title"><i class="bi bi-clock-history"></i> Últimos movimientos del equipo</span>
                <span class="sst-recent-activity-subtitle">Registro rápido de avances, comentarios, planes y reprogramaciones realizadas por usuario.</span>
            </span>
            <span class="sst-recent-activity-count">{{ $movimientosRecientes->count() }} recientes <i class="bi bi-chevron-down gantt-disclosure-icon" aria-hidden="true"></i></span>
        </summary>
        <div class="sst-recent-activity-list">
            @foreach($movimientosRecientes as $item)
            @php
                $log = $item['log'];
                $actividad = $item['actividad'];
            @endphp
            <button type="button" class="sst-recent-activity-item" onclick="scrollToActividad({{ $actividad->id }})">
                <span class="sst-recent-activity-icon"><i class="bi bi-arrow-right-short"></i></span>
                <span class="sst-recent-activity-body">
                    <strong>{{ $actividad->nombre }}</strong>
                    <span>{{ str_replace('_', ' ', $log->accion) }} · {{ $log->usuario?->nombre_completo ?? 'Usuario eliminado' }} · {{ $log->created_at?->format('d/m/Y H:i') }}</span>
                    <small>{{ $log->resumen }}</small>
                </span>
            </button>
            @endforeach
        </div>
    </details>
    @endif

    @if($puedeAdministrarPrograma && $cartaGantt->logs->count())
    <details style="margin:0 0 1rem;border:1px solid var(--surface-border);background:var(--card-bg);border-radius:10px;box-shadow:var(--shadow-sm);overflow:hidden">
        <summary style="cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.75rem .9rem;list-style:none">
            <span style="font-size:.82rem;font-weight:800;color:var(--text-main);text-transform:uppercase;letter-spacing:.04em">
                <i class="bi bi-journal-text"></i> Bitácora del programa
            </span>
            <span style="font-size:.72rem;color:var(--text-muted);font-weight:600">
                Últimos {{ min($cartaGantt->logs->count(), 12) }} movimientos
            </span>
        </summary>
        <div style="border-top:1px solid var(--surface-border);overflow-x:auto">
            <table style="width:100%;font-size:.76rem;border-collapse:collapse;min-width:760px">
                <thead>
                    <tr style="background:var(--surface-color);color:var(--text-muted);text-transform:uppercase;letter-spacing:.04em">
                        <th style="padding:.45rem .65rem;text-align:left;width:130px">Fecha</th>
                        <th style="padding:.45rem .65rem;text-align:left;width:180px">Usuario</th>
                        <th style="padding:.45rem .65rem;text-align:left;width:170px">Acción</th>
                        <th style="padding:.45rem .65rem;text-align:left">Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($cartaGantt->logs->take(12) as $log)
                    <tr style="border-top:1px solid var(--surface-border)">
                        <td style="padding:.45rem .65rem;color:var(--text-muted);white-space:nowrap">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                        <td style="padding:.45rem .65rem;color:var(--text-main)">{{ $log->usuario?->nombre_completo ?? 'Usuario eliminado' }}</td>
                        <td style="padding:.45rem .65rem">
                            <span style="display:inline-flex;align-items:center;padding:.15rem .5rem;border-radius:999px;background:rgba(99,102,241,.12);color:var(--accent-color);font-size:.68rem;font-weight:800">
                                {{ str_replace('_', ' ', $log->accion) }}
                            </span>
                        </td>
                        <td style="padding:.45rem .65rem;color:var(--text-muted);line-height:1.35">
                            {{ $log->resumen }}
                            @if(!empty($log->cambios))
                                <details style="margin-top:.25rem">
                                    <summary style="cursor:pointer;color:var(--accent-color);font-weight:700">Ver datos registrados</summary>
                                    <pre style="white-space:pre-wrap;word-break:break-word;margin:.35rem 0 0;padding:.45rem;background:var(--surface-color);border:1px solid var(--surface-border);border-radius:6px;font-size:.68rem;line-height:1.35">{{ json_encode($log->cambios, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                </details>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
    @endif

    {{-- ========== STATS CARDS ========== --}}
    <div class="sst-stats-grid">
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#6366f1,#818cf8)"><i class="bi bi-speedometer2"></i></div>
            <div style="flex:1">
                <div class="sst-stat-label">Avance Global <span class="sst-help-tooltip" title="Porcentaje total realizado considerando todas las actividades programadas del año." aria-label="Porcentaje total realizado considerando todas las actividades programadas del año.">?</span></div>
                <div class="sst-stat-value" id="progressNum">{{ $pct }}%</div>
                <div class="sst-progress-track"><div class="sst-progress-fill" id="progressBar" style="width:{{ min(100, $pct) }}%"></div></div>
            </div>
        </div>
        @php
            $mesProgTotal = 0; $mesRealTotal = 0;
            foreach ($allActividades as $a) {
                $sMes = $a->seguimiento_por_mes[$mesActual] ?? null;
                if ($sMes && $sMes['programado']) {
                    $esperadas = max(1, (int) ($sMes['cantidad_programada'] ?? $a->cantidad_programada ?? 1));
                    $mesProgTotal += $esperadas;
                    $mesRealTotal += max(0, (int) ($sMes['cantidad_realizada'] ?? 0));
                }
            }
            $mesPct = $mesProgTotal > 0 ? (int) round($mesRealTotal / $mesProgTotal * 100) : 0;
            $totalReprogramaciones = 0;
            $reprogMesActual = 0;
            $actConReprog = 0;
            $actPorVencer = 0;
            foreach ($allActividades as $a) {
                $repCount = $a->reprogramaciones->count();
                $totalReprogramaciones += $repCount;
                if ($repCount > 0) $actConReprog++;
                foreach ($a->reprogramaciones as $r) {
                    if ($r->mes_original === $mesActual || $r->mes_nuevo === $mesActual) $reprogMesActual++;
                }
                if ($a->estaPorVencer) $actPorVencer++;
            }
        @endphp
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#8b5cf6,#a78bfa)"><i class="bi bi-calendar-check"></i></div>
            <div style="flex:1">
                <div class="sst-stat-label" id="labelAvanceMes"><span data-progress-label>Avance {{ $mesesNombres[$mesVistaInicial] }}</span> <span class="sst-help-tooltip" title="Porcentaje de actividades completadas para el mes seleccionado." aria-label="Porcentaje de actividades completadas para el mes seleccionado.">?</span></div>
                <div class="sst-stat-value" id="monthProgressNum">{{ $mesPct }}%</div>
                <div class="sst-progress-track"><div class="sst-progress-fill" id="monthProgressBar" style="width:{{ min(100, $mesPct) }}%;background:linear-gradient(90deg,#8b5cf6,#a78bfa)"></div></div>
            </div>
        </div>
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#10b981,#34d399)"><i class="bi bi-check-circle-fill"></i></div>
            <div><div class="sst-stat-label" id="labelCompletadas">Completadas</div><div class="sst-stat-value" id="statCompletadas" style="color:#10b981">{{ $completadas }}</div></div>
        </div>
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#f59e0b,#fbbf24)"><i class="bi bi-clock-history"></i></div>
            <div><div class="sst-stat-label" id="labelEnProgreso">En Progreso</div><div class="sst-stat-value" id="statEnProgreso" style="color:#f59e0b">{{ $enProgreso }}</div></div>
        </div>
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#ef4444,#f87171)"><i class="bi bi-exclamation-triangle-fill"></i></div>
            <div><div class="sst-stat-label">Meses Vencidos <span class="sst-help-tooltip" title="Meses programados que ya pasaron y siguen sin cierre." aria-label="Meses programados que ya pasaron y siguen sin cierre.">?</span></div><div class="sst-stat-value" id="statVencidas" style="color:#ef4444">{{ $vencidosMes }}</div></div>
        </div>
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#6366f1,#818cf8)"><i class="bi bi-calendar2-range"></i></div>
            <div><div class="sst-stat-label" id="labelReprogramaciones">Reprogramaciones</div><div class="sst-stat-value" id="statReprogramaciones" style="color:#6366f1">{{ $reprogMesActual }}</div></div>
        </div>
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#94a3b8,#cbd5e1)"><i class="bi bi-hourglass-split"></i></div>
            <div><div class="sst-stat-label" id="labelPendientes">Pendientes</div><div class="sst-stat-value" id="statPendientes" style="color:#94a3b8">{{ $pendientes }}</div></div>
        </div>
        @if($actPorVencer > 0)
        <div class="sst-stat-card">
            <div class="sst-stat-icon" style="background:linear-gradient(135deg,#f97316,#fb923c)"><i class="bi bi-bell-fill"></i></div>
            <div><div class="sst-stat-label">Por Vencer (7d)</div><div class="sst-stat-value" style="color:#f97316">{{ $actPorVencer }}</div></div>
        </div>
        @endif
    </div>

    {{-- ========== TOOLBAR: VISTA + LEYENDA ========== --}}
    <section class="sst-toolbar" id="cronograma" aria-labelledby="tituloCronograma">
        <div class="sst-toolbar-title">
            <h3 id="tituloCronograma">Cronograma {{ $anioPrograma }}</h3>
            <div class="sst-period-select">
                <label for="mesFilterSelect">Mes del resumen y filtros</label>
                <select id="mesFilterSelect" onchange="filterByMonth(this.value)" class="form-input">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($m === $mesVistaInicial)>{{ $mesesNombres[$m] }}</option>
                    @endfor
                </select>
            </div>
        </div>
        <div class="sst-view-switcher" role="group" aria-label="Escala del cronograma">
            <button class="sst-view-btn {{ $vistaInicial === 'anual' ? 'active' : '' }}" aria-pressed="{{ $vistaInicial === 'anual' ? 'true' : 'false' }}" data-view="anual" onclick="switchView('anual')" title="Ver los 12 meses del año" aria-label="Ver los 12 meses del año">
                <i class="bi bi-calendar3-range"></i> Anual
            </button>
            <button class="sst-view-btn {{ $vistaInicial === 'semestral' ? 'active' : '' }}" aria-pressed="{{ $vistaInicial === 'semestral' ? 'true' : 'false' }}" data-view="semestral" onclick="switchView('semestral')" title="Ver el semestre seleccionado" aria-label="Ver el semestre seleccionado">
                <i class="bi bi-calendar3-event"></i> Semestre
            </button>
            <button class="sst-view-btn {{ $vistaInicial === 'mensual' ? 'active' : '' }}" aria-pressed="{{ $vistaInicial === 'mensual' ? 'true' : 'false' }}" data-view="mensual" onclick="switchView('mensual')" title="Ver solo el mes seleccionado" aria-label="Ver solo el mes seleccionado">
                <i class="bi bi-calendar-month"></i> Mes
            </button>
            <button class="sst-view-btn {{ $vistaInicial === 'semanal' ? 'active' : '' }}" aria-pressed="{{ $vistaInicial === 'semanal' ? 'true' : 'false' }}" data-view="semanal" onclick="switchView('semanal')" title="Ver semanas del mes seleccionado" aria-label="Ver semanas del mes seleccionado">
                <i class="bi bi-calendar-week"></i> Semana
            </button>
        </div>

        <div class="sst-period-nav" id="periodNav" hidden>
            <button type="button" class="sst-icon-btn" id="ganttPeriodPrev" onclick="navigatePeriod(-1)" aria-label="Periodo anterior"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
            <span id="periodLabel" class="sst-period-label" aria-live="polite"></span>
            <button type="button" class="sst-icon-btn" id="ganttPeriodNext" onclick="navigatePeriod(1)" aria-label="Periodo siguiente"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            @if($anioPrograma === $anioActual)
                <button type="button" class="sst-btn sst-btn-sm sst-btn-outline" onclick="navigateToToday()" aria-label="Volver al periodo actual"><i class="bi bi-geo-alt" aria-hidden="true"></i> Hoy</button>
            @endif
        </div>

        <div class="sst-legend">
            <span><span class="gantt-cell gantt-plan" style="width:18px;height:18px;font-size:.55rem;cursor:default">○</span> Programado</span>
            <span><span class="gantt-cell gantt-done" style="width:18px;height:18px;font-size:.55rem;cursor:default">✓</span> Realizado</span>
            <span><span class="gantt-cell gantt-partial" style="width:18px;height:18px;font-size:.5rem;cursor:default">2/4</span> Parcial</span>
            <span><span class="gantt-cell gantt-overdue" style="width:18px;height:18px;font-size:.55rem;cursor:default" aria-hidden="true">!</span> Vencida</span>
        </div>
    </section>

    <div class="sst-activity-filter" role="region" aria-label="Filtros de actividades">
        <div class="sst-activity-search">
            <label class="sst-activity-filter-title" for="ganttSearch"><i class="bi bi-search" aria-hidden="true"></i> Buscar actividad</label>
            <input type="search" class="form-input" id="ganttSearch" placeholder="Actividad, categoría o responsable" oninput="applyActivityFilter()">
            <div class="sst-activity-filter-help" id="activityFilterInfo" role="status"></div>
        </div>
        <div class="sst-activity-filter-buttons">
            <button type="button" class="sst-filter-btn active" aria-pressed="true" data-filter="all" onclick="setActivityFilter('all')">Todas <span data-filter-badge="all">0</span></button>
            <button type="button" class="sst-filter-btn" aria-pressed="false" data-filter="mine" onclick="setActivityFilter('mine')">Mi alcance <span data-filter-badge="mine">0</span></button>
            <button type="button" class="sst-filter-btn" aria-pressed="false" data-filter="pending" onclick="setActivityFilter('pending')">Pendientes del mes <span data-filter-badge="pending">0</span></button>
            <button type="button" class="sst-filter-btn" aria-pressed="false" data-filter="partial" onclick="setActivityFilter('partial')">Parciales del mes <span data-filter-badge="partial">0</span></button>
            <button type="button" class="sst-filter-btn" aria-pressed="false" data-filter="overdue" onclick="setActivityFilter('overdue')">Vencidas sin avance <span data-filter-badge="overdue">0</span></button>
            <button type="button" class="sst-filter-btn" aria-pressed="false" data-filter="unassigned" onclick="setActivityFilter('unassigned')">Sin responsable vinculado <span data-filter-badge="unassigned">0</span></button>
            <button type="button" class="sst-filter-btn" aria-pressed="false" data-filter="done" onclick="setActivityFilter('done')">Completadas del mes <span data-filter-badge="done">0</span></button>
        </div>
    </div>
    @if($puedeAdministrarPrograma && $allActividades->isNotEmpty())
        <div class="glass-card gantt-batch-bar">
            <button type="button" class="sst-btn sst-btn-outline" id="ganttBatchToggle" aria-pressed="false">
                <i class="bi bi-person-plus" aria-hidden="true"></i> Asignar responsable
            </button>
            <div class="gantt-batch-panel" id="ganttBatchPanel" hidden>
                <strong id="ganttBatchCount" role="status"></strong>
                <button type="button" class="sst-btn sst-btn-outline" id="ganttBatchVisible">Seleccionar visibles</button>
                <button type="button" class="sst-btn sst-btn-primary" id="ganttBatchReview" disabled>Revisar selección</button>
            </div>
        </div>
        <dialog id="ganttBatchDialog" class="gantt-dialog" aria-labelledby="ganttBatchHeading">
            <form method="POST" action="{{ route('carta-gantt.actividades.asignar', $cartaGantt) }}">
                @csrf
                <div class="sst-modal-header">
                    <h3 id="ganttBatchHeading" style="margin:0">Asignar responsable</h3>
                    <button type="button" class="sst-icon-btn" onclick="this.closest('dialog').close()" aria-label="Cerrar asignación"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>
                <div class="sst-modal-body">
                    @include('carta_gantt._person_field', [
                        'fieldId' => 'gantt-batch-owner',
                        'label' => 'Responsable de las actividades',
                        'usuarios' => $usuarios->where('activo', true),
                        'required' => true,
                        'help' => 'Esta persona quedará como responsable de cada actividad seleccionada.',
                    ])
                    <p id="ganttBatchTotal" class="gantt-field-help"></p>
                    <ul class="gantt-review-list" id="ganttBatchNames"></ul>
                    <div id="ganttBatchInputs" hidden></div>
                </div>
                <div class="gantt-dialog-footer">
                    <button type="button" class="sst-btn sst-btn-outline" onclick="this.closest('dialog').close()">Volver a la selección</button>
                    <button type="submit" class="sst-btn sst-btn-primary">Confirmar asignación</button>
                </div>
            </form>
        </dialog>
    @endif

    <div class="sst-filter-empty" id="activityFilterEmpty" style="display:none">
        <i class="bi bi-search"></i>
        <div>
            <strong>No hay actividades para este filtro.</strong>
            <span>Ajusta la búsqueda o limpia los filtros para ver todas las actividades.</span>
        </div>
        <button type="button" class="sst-btn sst-btn-sm sst-btn-outline" onclick="clearActivityFilters()">Limpiar filtros</button>
    </div>

    {{-- ========== VISTA ANUAL (por defecto) ========== --}}
    <div id="view-anual">
    @foreach($cartaGantt->categorias as $categoria)
    @php
        $catActs = $categoria->actividades;
        $catProg = 0; $catReal = 0;
        foreach ($catActs as $a) {
            foreach ($a->seguimiento_por_mes as $s) {
                if (!($s['programado'] ?? false)) continue;
                $cp = max(1, (int) ($s['cantidad_programada'] ?? $a->cantidad_programada ?? 1));
                $catProg += $cp;
                $catReal += max(0, (int) ($s['cantidad_realizada'] ?? 0));
            }
        }
        $catPct = $catProg > 0 ? (int) round($catReal / $catProg * 100) : 0;
    @endphp
    <div class="sst-cat-card">
        <div class="sst-cat-header">
            <div style="display:flex;align-items:center;gap:.75rem">
                <div class="sst-cat-icon"><i class="bi bi-folder2-open"></i></div>
                <div>
                    <h3 class="sst-cat-title">{{ $categoria->nombre }}</h3>
                    <span style="font-size:.72rem;color:var(--text-muted)" data-filter-count data-progress="{{ $catPct }}">{{ $catActs->count() }} actividades · {{ $catPct }}% avance</span>
                </div>
                <div class="sst-cat-progress"><div class="sst-cat-progress-fill" style="width:{{ min(100, $catPct) }}%"></div></div>
            </div>
            <div style="display:flex;gap:.35rem">
                @if($puedeCrear)
                <button class="sst-btn sst-btn-sm sst-btn-primary" onclick="toggleAddActividad({{ $categoria->id }})" title="Crear una nueva actividad en {{ $categoria->nombre }}" aria-label="Crear una nueva actividad en {{ $categoria->nombre }}">
                    <i class="bi bi-plus-lg"></i> Actividad
                </button>
                @endif
                @if($puedeEliminar)
                <form method="POST" action="{{ route('carta-gantt.categorias.destroy', $categoria) }}"
                      onsubmit="return confirm('¿Eliminar esta categoría y todas sus actividades?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="sst-btn sst-btn-sm sst-btn-danger" title="Eliminar categoría {{ $categoria->nombre }}" aria-label="Eliminar categoría {{ $categoria->nombre }}"><i class="bi bi-trash3"></i></button>
                </form>
                @endif
            </div>
        </div>

        @if($puedeCrear)
        {{-- Formulario Agregar Actividad (oculto) --}}
        <div id="addAct-{{ $categoria->id }}" style="display:none" class="sst-add-form">
            <form method="POST" action="{{ route('carta-gantt.actividades.store', $categoria) }}">
                @csrf
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.65rem;margin-bottom:.65rem">
                    <div class="form-group" style="margin:0"><label class="sst-label">Nombre *</label><input type="text" name="nombre" required class="form-input" placeholder="Ej: Inspección de EPP"></div>
                    <div class="form-group" style="margin:0"><label class="sst-label">Responsable</label>
                        <select name="responsable_id" class="form-input"><option value="">— Sin asignar —</option>
                            @foreach($usuarios as $u)<option value="{{ $u->id }}">{{ $u->name }} {{ $u->apellido_paterno ?? '' }}</option>@endforeach
                        </select></div>
                    <div class="form-group" style="margin:0"><label class="sst-label">Prioridad</label>
                        <select name="prioridad" class="form-input">@foreach(\App\Models\SstActividad::prioridadesMap() as $k => $v)<option value="{{ $k }}" {{ $k === 'MEDIA' ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select></div>
                    <div class="form-group" style="margin:0"><label class="sst-label">Periodicidad</label>
                        <select name="periodicidad" class="form-input"><option value="">— Ninguna —</option>@foreach(\App\Models\SstActividad::periodicidadesMap() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="form-group" style="margin:0"><label class="sst-label">Cantidad <small style="text-transform:none;font-weight:400">(repeticiones/mes)</small></label><input type="number" name="cantidad_programada" class="form-input" value="1" min="1" max="999" placeholder="1"></div>
                    <div class="form-group" style="grid-column:1/-1;margin:0"><input type="hidden" name="permitir_exceder_meta" value="0"><label style="display:flex;align-items:center;gap:.5rem;font-size:.82rem"><input type="checkbox" name="permitir_exceder_meta" value="1"> Permitir superar la meta mensual</label><small style="display:block;color:var(--text-muted);font-size:.72rem">En actividades mensuales permite sumar ejecuciones adicionales y mostrar un cumplimiento superior al 100%. Desactivarlo bloquea nuevas sumas al llegar a la meta; conserva lo ya registrado.</small></div>
                    <div class="form-group" style="margin:0"><label class="sst-label">Fecha inicio</label><input type="date" name="fecha_inicio" class="form-input"></div>
                    <div class="form-group" style="margin:0"><label class="sst-label">Fecha fin</label><input type="date" name="fecha_fin" class="form-input"></div>
                    <div class="form-group" style="margin:0;grid-column:1/-1"><label class="sst-label">Descripción</label><textarea name="descripcion" class="form-input" rows="2" placeholder="Descripción o instrucciones..."></textarea></div>
                </div>
                <div style="margin-bottom:.65rem">
                    <label class="sst-label" style="display:block;margin-bottom:.3rem">Meses programados <small style="text-transform:none;font-weight:400">(se auto-calculan con periodicidad)</small></label>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                        @foreach(['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'] as $idx => $mesNom)
                        <label class="sst-mes-check"><input type="checkbox" name="meses_prog[]" value="{{ $idx + 1 }}"> {{ $mesNom }}</label>
                        @endforeach
                    </div>
                </div>
                <div style="display:flex;gap:.4rem;justify-content:flex-end">
                    <button type="button" class="sst-btn sst-btn-sm sst-btn-outline" onclick="toggleAddActividad({{ $categoria->id }})">Cancelar</button>
                    <button type="submit" class="sst-btn sst-btn-sm sst-btn-primary"><i class="bi bi-plus-lg"></i> Agregar</button>
                </div>
            </form>
        </div>
        @endif

        {{-- Tabla Gantt Anual --}}
        <div class="sst-table-wrap" tabindex="0" role="region" aria-label="Cronograma de {{ $categoria->nombre }}">
        <table class="sst-gantt">
            <thead><tr>
                <th class="sst-th-sticky" style="min-width:220px">Actividad</th>
                <th style="min-width:100px">Responsable</th>
                <th style="width:55px;text-align:center">Prior.</th>
                <th style="width:70px;text-align:center">Estado</th>
                @foreach(['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'] as $idx => $mesNom)
                <th class="sst-th-mes {{ $anioPrograma === $anioActual && ($idx + 1) === $mesActual ? 'sst-mes-actual' : '' }}">{{ $mesNom }}</th>
                @endforeach
                <th class="sst-actions-sticky" style="width:92px" title="Acciones disponibles para cada actividad" aria-label="Acciones">Acc.</th>
            </tr></thead>
            <tbody>
            @forelse($catActs as $act)
            @include('carta_gantt._activity_row', ['act' => $act, 'mesActual' => $mesActual])
            @empty
            <tr><td class="sst-empty-row" colspan="17" style="padding:2rem;color:var(--text-muted);font-style:italic;text-align:center">
                Sin actividades. @if($puedeCrear)<button class="sst-link" onclick="toggleAddActividad({{ $categoria->id }})">Agregar primera actividad</button>@endif
            </td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
    @endforeach
    </div>

    {{-- ========== AGREGAR CATEGORÍA ========== --}}
    @if($puedeCrear)
    <div class="sst-add-cat-card">
        <button class="sst-btn sst-btn-outline" onclick="toggleAddCat()" style="width:100%" title="Crear una nueva categoría de actividades" aria-label="Crear una nueva categoría de actividades">
            <i class="bi bi-folder-plus"></i> Agregar Categoría
        </button>
        <div id="addCat" style="display:none;margin-top:1rem">
            <form method="POST" action="{{ route('carta-gantt.categorias.store', $cartaGantt) }}"
                  style="display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap">
                @csrf
                <div style="flex:1;min-width:200px"><label class="sst-label">Nombre de la categoría *</label><input type="text" name="nombre" required class="form-input" placeholder="Ej: Capacitaciones"></div>
                <div style="width:80px"><label class="sst-label">Orden</label><input type="number" name="orden" value="{{ $cartaGantt->categorias->count() + 1 }}" class="form-input" min="1"></div>
                <button type="submit" class="sst-btn sst-btn-sm sst-btn-primary">Agregar</button>
                <button type="button" class="sst-btn sst-btn-sm sst-btn-outline" onclick="toggleAddCat()">Cancelar</button>
            </form>
        </div>
    </div>
    @endif
</div>

{{-- ========== OPCIONES DE REPORTE PDF ========== --}}
<div id="pdfReportModal" class="sst-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="pdfReportModalTitle" onclick="if(event.target===this)this.style.display='none'">
    <div class="sst-modal" style="max-width:470px;width:100%">
        <div class="sst-modal-header">
            <div>
                <h3 id="pdfReportModalTitle"><i class="bi bi-file-earmark-pdf"></i> Exportar reporte SST</h3>
                <p>El contenido y los indicadores se ajustarán al periodo elegido.</p>
            </div>
            <button type="button" class="sst-icon-btn" onclick="document.getElementById('pdfReportModal').style.display='none'" title="Cerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <form method="GET" action="{{ route('carta-gantt.reporte-pdf', $cartaGantt) }}" target="_blank">
            <div class="sst-modal-body">
                <div class="form-group" style="margin-bottom:.9rem">
                    <label class="sst-label" for="pdfReportType">Formato del informe</label>
                    <select id="pdfReportType" name="tipo" class="form-input" onchange="updatePdfReportPeriodInputs()">
                        <option value="mensual" {{ $tipoReporteInicial === 'mensual' ? 'selected' : '' }}>Mensual - detalle por semanas</option>
                        <option value="semestral" {{ $tipoReporteInicial === 'semestral' ? 'selected' : '' }}>Semestral - seis meses</option>
                        <option value="anual" {{ $tipoReporteInicial === 'anual' ? 'selected' : '' }}>Anual - doce meses</option>
                    </select>
                </div>
                <div class="form-group" id="pdfReportMonthGroup" style="margin-bottom:.9rem">
                    <label class="sst-label" for="pdfReportMonth">Mes del informe</label>
                    <select id="pdfReportMonth" name="mes" class="form-input">
                        @foreach($mesesNombres as $m => $nombreMes)
                            @if($m > 0)<option value="{{ $m }}" {{ $m === $mesVistaInicial ? 'selected' : '' }}>{{ $nombreMes }} {{ $cartaGantt->anio }}</option>@endif
                        @endforeach
                    </select>
                </div>
                <div class="form-group" id="pdfReportSemesterGroup" style="margin-bottom:.9rem">
                    <label class="sst-label" for="pdfReportSemester">Semestre del informe</label>
                    <select id="pdfReportSemester" name="semestre" class="form-input">
                        <option value="1" {{ $mesVistaInicial <= 6 ? 'selected' : '' }}>Primer semestre (enero-junio)</option>
                        <option value="2" {{ $mesVistaInicial > 6 ? 'selected' : '' }}>Segundo semestre (julio-diciembre)</option>
                    </select>
                </div>
                <p style="margin:0;color:var(--text-muted);font-size:.78rem;line-height:1.45">Solo se incluirán actividades programadas y avances del periodo seleccionado.</p>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:.5rem;padding:0 1.1rem 1.1rem">
                <button type="button" class="sst-btn sst-btn-outline" onclick="document.getElementById('pdfReportModal').style.display='none'">Cancelar</button>
                <button type="submit" class="sst-btn sst-btn-primary"><i class="bi bi-download"></i> Descargar PDF</button>
            </div>
        </form>
    </div>
</div>
<script>
function updatePdfReportPeriodInputs() {
    const type = document.getElementById('pdfReportType').value;
    const month = document.getElementById('pdfReportMonth');
    const semester = document.getElementById('pdfReportSemester');
    document.getElementById('pdfReportMonthGroup').style.display = type === 'mensual' ? '' : 'none';
    document.getElementById('pdfReportSemesterGroup').style.display = type === 'semestral' ? '' : 'none';
    month.disabled = type !== 'mensual';
    semester.disabled = type !== 'semestral';
}
document.addEventListener('DOMContentLoaded', function () {
    updatePdfReportPeriodInputs();
    if (new URLSearchParams(window.location.search).get('reporte') === '1') {
        document.getElementById('pdfReportModal').style.display = 'flex';
    }
});
</script>

@if($puedeGestionarActividades)
<dialog id="editModal" class="gantt-dialog" aria-labelledby="ganttEditTitle">
    <form id="editForm" method="POST">
        @csrf @method('PUT')
        <div class="sst-modal-header">
            <h3 id="ganttEditTitle" style="margin:0;font-size:1rem;font-weight:700">Editar actividad</h3>
            <button type="button" onclick="this.closest('dialog').close()" class="sst-icon-btn" aria-label="Cerrar edición"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="sst-modal-body">
            <div class="form-group">
                <label for="edit-nombre">Nombre de la actividad</label>
                <input type="text" name="nombre" id="edit-nombre" required class="form-input">
            </div>
            @include('carta_gantt._person_field', [
                'fieldId' => 'edit-responsable',
                'label' => 'Responsable de la actividad',
                'emptyLabel' => 'Sin usuario vinculado',
                'help' => 'Puedes vincular a una persona aunque la actividad ya esté en el cronograma.',
            ])
            <p class="gantt-field-help" id="ganttImportedOwner" hidden></p>
            <details class="gantt-edit-details" id="ganttEditOther">
                <summary>Estado, prioridad y descripción</summary>
                <div class="form-grid-2">
                    <div class="form-group"><label for="edit-prioridad">Prioridad</label>
                        <select name="prioridad" id="edit-prioridad" class="form-input">@foreach(\App\Models\SstActividad::prioridadesMap() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="form-group"><label for="edit-estado">Estado</label>
                        <select name="estado" id="edit-estado" class="form-input">@foreach(\App\Models\SstActividad::estadosMap() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                </div>
                <div class="form-group"><label for="edit-descripcion">Descripción</label>
                    <textarea name="descripcion" id="edit-descripcion" class="form-input" rows="2"></textarea>
                </div>
            </details>
            <details class="gantt-edit-details" id="ganttEditSchedule">
                <summary>Fechas, frecuencia y metas</summary>
                <div class="form-grid-2">
                    <div class="form-group"><label for="edit-periodicidad">Periodicidad</label>
                        <select name="periodicidad" id="edit-periodicidad" class="form-input"><option value="">Sin periodicidad</option>@foreach(\App\Models\SstActividad::periodicidadesMap() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </div>
                    <div class="form-group"><label for="edit-cantidad">Ejecuciones por mes</label>
                        <input type="number" name="cantidad_programada" id="edit-cantidad" class="form-input" value="1" min="1" max="999">
                    </div>
                    <div class="form-group"><label for="edit-fecha-inicio">Fecha de inicio</label><input type="date" name="fecha_inicio" id="edit-fecha-inicio" class="form-input"></div>
                    <div class="form-group"><label for="edit-fecha-fin">Fecha límite</label><input type="date" name="fecha_fin" id="edit-fecha-fin" class="form-input"></div>
                </div>
                <input type="hidden" name="permitir_exceder_meta" value="0">
                <label class="gantt-field-help"><input type="checkbox" name="permitir_exceder_meta" value="1" id="edit-permitir-exceder-meta"> Permitir superar la meta en actividades mensuales</label>
                <fieldset style="border:0;padding:.5rem 0 0;margin:0">
                    <legend>Meses programados</legend>
                    <input type="hidden" name="has_meses_prog" value="1">
                    <div id="edit-meses-grid" style="display:flex;gap:.35rem;flex-wrap:wrap">
                        @foreach(['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'] as $idx => $mesNom)
                            <label class="sst-mes-check"><input type="checkbox" name="meses_prog[]" value="{{ $idx + 1 }}" id="edit-mes-{{ $idx + 1 }}"> {{ $mesNom }}</label>
                        @endforeach
                    </div>
                </fieldset>
            </details>
        </div>
        <div class="gantt-dialog-footer">
            <button type="button" class="sst-btn sst-btn-outline" onclick="this.closest('dialog').close()">Cancelar</button>
            <button type="submit" class="sst-btn sst-btn-primary">Guardar cambios</button>
        </div>
    </form>
</dialog>
@endif

@if($puedeCrear)
<div id="duplicateProgramModal" class="sst-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="duplicateProgramTitle" onclick="if(event.target===this)this.style.display='none'">
    <div class="sst-modal" style="max-width:560px">
        <div class="sst-modal-header">
            <div>
                <h3 id="duplicateProgramTitle"><i class="bi bi-copy"></i> Duplicar programa</h3>
                <p>La copia se crea como borrador para que puedas ajustar sus datos.</p>
            </div>
            <button type="button" class="sst-icon-btn" onclick="document.getElementById('duplicateProgramModal').style.display='none'" title="Cerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <form method="POST" action="{{ route('carta-gantt.duplicate', $cartaGantt) }}">
            @csrf
            <div class="sst-modal-body">
                <label class="sst-label" for="duplicate-program-name">Nombre del nuevo programa</label>
                <input id="duplicate-program-name" name="nombre" class="form-input" maxlength="300" required value="Copia de {{ $cartaGantt->nombre }}" autocomplete="off">
                <p style="margin:.75rem 0 0;color:var(--text-muted);font-size:.78rem;line-height:1.45">Se copian datos generales, responsables, equipo asignado, categorías, actividades, fechas, meses programados y planes de acción. El avance, comentarios, reprogramaciones, notificaciones e historial no se copian.</p>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:.5rem;padding:0 1.1rem 1.1rem">
                <button type="button" class="sst-btn sst-btn-outline" onclick="document.getElementById('duplicateProgramModal').style.display='none'">Cancelar</button>
                <button type="submit" class="sst-btn sst-btn-primary"><i class="bi bi-copy"></i> Crear borrador</button>
            </div>
        </form>
    </div>
</div>
@endif

@if($puedeCrear)
{{-- ========== MODAL IMPORTACIÓN CSV ========== --}}
<div id="importModal" class="sst-modal-overlay" style="display:none" onclick="if(event.target===this)this.style.display='none'">
    <div class="sst-modal" style="max-width:720px">
        <div class="sst-modal-header" style="background:linear-gradient(135deg,var(--accent-color),#818cf8);border-bottom:none">
            <h3 style="margin:0;font-size:1rem;font-weight:700;color:#fff"><i class="bi bi-cloud-upload"></i> Importar Actividades desde CSV</h3>
            <button onclick="document.getElementById('importModal').style.display='none'" class="sst-icon-btn" style="color:#fff;border-color:rgba(255,255,255,.3);background:rgba(255,255,255,.1)" title="Cerrar importación" aria-label="Cerrar importación"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="sst-modal-body" style="padding:1.25rem">
            {{-- Pasos --}}
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;margin-bottom:1.25rem">
                <div style="text-align:center;padding:.6rem .4rem;background:rgba(99,102,241,.06);border-radius:10px;border:1px solid rgba(99,102,241,.15)">
                    <div style="width:28px;height:28px;border-radius:50%;background:var(--accent-color);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:.78rem;margin-bottom:.3rem">1</div>
                    <div style="font-size:.72rem;font-weight:600;color:var(--text-main)">Descarga la plantilla</div>
                    <div style="font-size:.65rem;color:var(--text-muted)">CSV con formato correcto</div>
                </div>
                <div style="text-align:center;padding:.6rem .4rem;background:rgba(245,158,11,.06);border-radius:10px;border:1px solid rgba(245,158,11,.15)">
                    <div style="width:28px;height:28px;border-radius:50%;background:#f59e0b;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:.78rem;margin-bottom:.3rem">2</div>
                    <div style="font-size:.72rem;font-weight:600;color:var(--text-main)">Completa los datos</div>
                    <div style="font-size:.65rem;color:var(--text-muted)">Una actividad por fila</div>
                </div>
                <div style="text-align:center;padding:.6rem .4rem;background:rgba(16,185,129,.06);border-radius:10px;border:1px solid rgba(16,185,129,.15)">
                    <div style="width:28px;height:28px;border-radius:50%;background:#10b981;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:.78rem;margin-bottom:.3rem">3</div>
                    <div style="font-size:.72rem;font-weight:600;color:var(--text-main)">Sube e importa</div>
                    <div style="font-size:.65rem;color:var(--text-muted)">Se crearán las actividades</div>
                </div>
            </div>

            {{-- Tabla de campos --}}
            <div style="background:var(--bg-color);border:1px solid var(--surface-border);border-radius:10px;overflow:hidden;margin-bottom:1rem">
                <div style="padding:.6rem .8rem;background:var(--surface-color);border-bottom:1px solid var(--surface-border);display:flex;align-items:center;gap:.4rem">
                    <i class="bi bi-table" style="color:var(--accent-color)"></i>
                    <span style="font-size:.78rem;font-weight:700;color:var(--text-main)">Columnas del CSV</span>
                    <span style="font-size:.65rem;color:var(--text-muted);margin-left:auto">Separador: punto y coma ( ; )</span>
                </div>
                <table style="width:100%;font-size:.73rem;border-collapse:collapse">
                    <thead>
                        <tr style="background:var(--surface-color)">
                            <th style="padding:.4rem .6rem;text-align:left;font-weight:700;color:var(--text-muted);text-transform:uppercase;font-size:.62rem;letter-spacing:.03em;border-bottom:1px solid var(--surface-border)">Columna</th>
                            <th style="padding:.4rem .6rem;text-align:center;font-weight:700;color:var(--text-muted);text-transform:uppercase;font-size:.62rem;letter-spacing:.03em;border-bottom:1px solid var(--surface-border);width:50px"></th>
                            <th style="padding:.4rem .6rem;text-align:left;font-weight:700;color:var(--text-muted);text-transform:uppercase;font-size:.62rem;letter-spacing:.03em;border-bottom:1px solid var(--surface-border)">Descripción</th>
                            <th style="padding:.4rem .6rem;text-align:left;font-weight:700;color:var(--text-muted);text-transform:uppercase;font-size:.62rem;letter-spacing:.03em;border-bottom:1px solid var(--surface-border)">Ejemplo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">categoria</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:#fee2e2;color:#dc2626;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Req.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">Nombre de la categoría. Si no existe, se crea automáticamente.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">Capacitaciones</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">nombre</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:#fee2e2;color:#dc2626;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Req.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">Nombre de la actividad o tarea SST.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">Inducción SST</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">responsable_email</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:rgba(99,102,241,.1);color:#6366f1;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Opc.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">Email del usuario responsable. Si no se encuentra, se guarda como texto.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">user@saep.cl</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">prioridad</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:rgba(99,102,241,.1);color:#6366f1;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Opc.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">ALTA, MEDIA o BAJA. Por defecto: MEDIA.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">ALTA</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">periodicidad</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:rgba(99,102,241,.1);color:#6366f1;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Opc.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">UNICA, DIARIA, SEMANAL, QUINCENAL, MENSUAL, BIMENSUAL, TRIMESTRAL, SEMESTRAL o ANUAL.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">MENSUAL</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">cantidad</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:rgba(99,102,241,.1);color:#6366f1;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Opc.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">Repeticiones por mes. Si la tarea se debe hacer 4 veces al mes, poner 4. Por defecto: 1.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">4</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">fecha_inicio</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:rgba(99,102,241,.1);color:#6366f1;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Opc.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">Formato AAAA-MM-DD. Se auto-calcula desde los meses programados si se omite.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">{{ $cartaGantt->anio }}-01-15</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--surface-border)">
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">fecha_fin</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:rgba(99,102,241,.1);color:#6366f1;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Opc.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">Formato AAAA-MM-DD. Se auto-calcula desde los meses programados si se omite.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">{{ $cartaGantt->anio }}-12-31</td>
                        </tr>
                        <tr>
                            <td style="padding:.35rem .6rem;font-weight:600;color:var(--text-main)">meses_programados</td>
                            <td style="padding:.35rem .6rem;text-align:center"><span style="background:rgba(99,102,241,.1);color:#6366f1;padding:.1rem .35rem;border-radius:4px;font-size:.6rem;font-weight:700">Opc.</span></td>
                            <td style="padding:.35rem .6rem;color:var(--text-muted)">Números del 1 al 12 separados por coma. Si se omite, se calculan desde la periodicidad.</td>
                            <td style="padding:.35rem .6rem;font-family:monospace;color:var(--accent-color);font-size:.68rem">1,3,6,9,12</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Tips --}}
            <div class="sst-import-tips" style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;margin-bottom:1.15rem">
                <div style="padding:.5rem .65rem;background:rgba(16,185,129,.06);border:1px solid rgba(16,185,129,.15);border-radius:8px;font-size:.7rem">
                    <i class="bi bi-check-circle-fill" style="color:#10b981"></i>
                    <strong style="color:var(--text-main)">Auto-categorías:</strong>
                    <span style="color:var(--text-muted)">Si la categoría no existe, se crea automáticamente.</span>
                </div>
                <div style="padding:.5rem .65rem;background:rgba(16,185,129,.06);border:1px solid rgba(16,185,129,.15);border-radius:8px;font-size:.7rem">
                    <i class="bi bi-check-circle-fill" style="color:#10b981"></i>
                    <strong style="color:var(--text-main)">Auto-meses:</strong>
                    <span style="color:var(--text-muted)">Sin meses_programados, se calculan desde la periodicidad.</span>
                </div>
                <div style="padding:.5rem .65rem;background:rgba(245,158,11,.06);border:1px solid rgba(245,158,11,.15);border-radius:8px;font-size:.7rem">
                    <i class="bi bi-exclamation-triangle-fill" style="color:#f59e0b"></i>
                    <strong style="color:var(--text-main)">Separador:</strong>
                    <span style="color:var(--text-muted)">El CSV debe usar punto y coma ( ; ) no coma.</span>
                </div>
                <div style="padding:.5rem .65rem;background:rgba(245,158,11,.06);border:1px solid rgba(245,158,11,.15);border-radius:8px;font-size:.7rem">
                    <i class="bi bi-exclamation-triangle-fill" style="color:#f59e0b"></i>
                    <strong style="color:var(--text-main)">Codificación:</strong>
                    <span style="color:var(--text-muted)">Guardar como UTF-8 para conservar tildes y ñ.</span>
                </div>
            </div>

            {{-- Descargar + Upload --}}
            <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.15rem;padding:.65rem .8rem;background:rgba(99,102,241,.04);border:1px dashed rgba(99,102,241,.25);border-radius:10px">
                <i class="bi bi-file-earmark-spreadsheet" style="font-size:1.5rem;color:var(--accent-color)"></i>
                <div style="flex:1">
                    <div style="font-size:.78rem;font-weight:600;color:var(--text-main)">¿Primera vez? Descarga la plantilla</div>
                    <div style="font-size:.68rem;color:var(--text-muted)">Incluye las cabeceras y un ejemplo de fila con todos los campos.</div>
                </div>
                <a href="{{ route('carta-gantt.plantilla') }}" class="sst-btn sst-btn-sm sst-btn-primary" style="white-space:nowrap"><i class="bi bi-download"></i> Descargar Plantilla</a>
            </div>

            <form method="POST" action="{{ route('carta-gantt.importar', $cartaGantt) }}" enctype="multipart/form-data">
                @csrf
                <div style="margin-bottom:1rem">
                    <label class="sst-label" style="margin-bottom:.4rem">Archivo CSV *</label>
                    <div style="position:relative;border:2px dashed var(--surface-border);border-radius:10px;padding:1.25rem;text-align:center;transition:all .2s;cursor:pointer" id="dropZone"
                         ondragover="event.preventDefault();this.style.borderColor='var(--accent-color)';this.style.background='rgba(99,102,241,.04)'"
                         ondragleave="this.style.borderColor='var(--surface-border)';this.style.background='transparent'"
                         ondrop="event.preventDefault();this.style.borderColor='var(--surface-border)';this.style.background='transparent';document.getElementById('csvFileInput').files=event.dataTransfer.files;document.getElementById('csvFileName').textContent=event.dataTransfer.files[0]?.name||'';document.getElementById('csvFileInfo').style.display='flex'"
                         onclick="document.getElementById('csvFileInput').click()">
                        <input type="file" name="archivo" id="csvFileInput" required accept=".csv,.txt" class="form-input" style="display:none"
                               onchange="document.getElementById('csvFileName').textContent=this.files[0]?.name||'';document.getElementById('csvFileInfo').style.display=this.files[0]?'flex':'none'">
                        <div id="csvFileInfo" style="display:none;align-items:center;justify-content:center;gap:.5rem">
                            <i class="bi bi-file-earmark-check" style="font-size:1.3rem;color:#10b981"></i>
                            <span id="csvFileName" style="font-size:.82rem;font-weight:600;color:var(--text-main)"></span>
                        </div>
                        <div id="csvPlaceholder">
                            <i class="bi bi-cloud-arrow-up" style="font-size:1.8rem;color:var(--text-muted);display:block;margin-bottom:.3rem"></i>
                            <div style="font-size:.82rem;font-weight:600;color:var(--text-main)">Arrastra tu archivo CSV aquí</div>
                            <div style="font-size:.7rem;color:var(--text-muted);margin-top:.15rem">o haz clic para seleccionar · Máx. 5 MB · Formato .csv o .txt</div>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:.5rem;justify-content:flex-end">
                    <button type="button" class="sst-btn sst-btn-outline" onclick="document.getElementById('importModal').style.display='none'">Cancelar</button>
                    <button type="submit" class="sst-btn sst-btn-primary"><i class="bi bi-cloud-upload"></i> Importar Actividades</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- ========== MODAL AVANCE POR FECHA ========== --}}
<div id="occurrenceModal" class="sst-modal-overlay" style="display:none" role="dialog" aria-modal="true" aria-labelledby="occurrenceModalTitle" onclick="if(event.target===this)closeOccurrenceModal()">
    <div class="sst-modal" style="max-width:460px">
        <div class="sst-modal-header">
            <h3 id="occurrenceModalTitle" style="margin:0;font-size:1rem;font-weight:700">Avance por fecha</h3>
            <button type="button" onclick="closeOccurrenceModal()" class="sst-icon-btn" title="Cerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="sst-modal-body">
            <p id="occurrenceModalSummary" style="margin:0 0 .85rem;color:var(--text-muted);font-size:.8rem"></p>
            <div id="occurrenceModalList" class="sst-occurrence-list"></div>
            <div style="display:flex;gap:.5rem;justify-content:flex-end;flex-wrap:wrap;margin-top:1rem">
                <button id="occurrenceResetButton" type="button" class="sst-btn sst-btn-danger" onclick="resetOccurrencePeriod()">Desmarcar este período</button>
                <button type="button" class="sst-btn sst-btn-outline" onclick="closeOccurrenceModal()">Cerrar</button>
            </div>
        </div>
    </div>
</div>

{{-- ========== MODAL DETALLE ACTIVIDAD ========== --}}
<div id="detailModal" class="sst-modal-overlay" style="display:none" onclick="if(event.target===this)this.style.display='none'">
    <div class="sst-modal" style="max-width:700px">
        <div class="sst-modal-header">
            <h3 id="detail-title" style="margin:0;font-size:1rem;font-weight:700"><i class="bi bi-info-circle"></i> Detalle</h3>
            <button onclick="document.getElementById('detailModal').style.display='none'" class="sst-icon-btn" title="Cerrar detalle" aria-label="Cerrar detalle"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="sst-modal-body" id="detail-body"></div>
    </div>
</div>

{{-- Modal Reprogramar --}}
<div id="reprogramarModal" class="sst-modal-overlay" style="display:none" onclick="if(event.target===this)closeReprogramar()">
    <div class="sst-modal" style="max-width:480px">
        <div class="sst-modal-header" style="background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;">
            <h3 style="margin:0;font-size:1rem;font-weight:700"><i class="bi bi-calendar2-range"></i> Reprogramar Actividad</h3>
            <button onclick="closeReprogramar()" class="sst-icon-btn" style="color:#fff" title="Cerrar reprogramación" aria-label="Cerrar reprogramación"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="sst-modal-body">
            <form method="POST" id="reprogramarForm">
                @csrf
                <div style="margin-bottom:.85rem">
                    <label class="sst-label">Mes vencido a reprogramar *</label>
                    <select name="mes_original" id="reprog_mes_original" required class="form-input" style="font-size:.85rem"></select>
                </div>
                <div style="margin-bottom:.85rem">
                    <label class="sst-label">Nuevo mes (actual o futuro) *</label>
                    <select name="mes_nuevo" id="reprog_mes_nuevo" required class="form-input" style="font-size:.85rem"></select>
                </div>
                <div style="margin:-.35rem 0 .85rem;color:var(--text-muted);font-size:.74rem;line-height:1.35">
                    Solo se puede mover un mes vencido sin avance registrado.
                </div>
                <div style="margin-bottom:.85rem">
                    <label class="sst-label">Motivo de reprogramación *</label>
                    <textarea name="motivo" id="reprog_motivo" required class="form-input" rows="3" maxlength="500" placeholder="Explique por qué se reprograma esta actividad..." style="font-size:.85rem;resize:vertical"></textarea>
                </div>
                <div style="display:flex;gap:.5rem;justify-content:flex-end">
                    <button type="button" class="sst-btn sst-btn-outline" onclick="closeReprogramar()">Cancelar</button>
                    <button type="submit" class="sst-btn sst-btn-primary" style="background:linear-gradient(135deg,#6366f1,#8b5cf6)">
                        <i class="bi bi-calendar2-range"></i> Reprogramar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('carta_gantt._styles')
@include('carta_gantt._assignment_ui')
@include('carta_gantt._scripts', ['actividadesJson' => $actividadesJson, 'anioPrograma' => $anioPrograma, 'mesActual' => $mesActual, 'mesesNombres' => $mesesNombres])
@include('carta_gantt._batch_assignment')
@endsection
