{{-- Activity row for the annual Gantt table --}}
@php
    $seg = $act->seguimiento_por_mes;
    $anioActual = (int) date('Y');
    $anioPrograma = (int) ($anioPrograma ?? $act->categoria?->programa?->anio ?? $anioActual);
    $esMesVencido = fn (int $mes) => $anioPrograma < $anioActual || ($anioPrograma === $anioActual && $mes < $mesActual);
    $priColors = ['ALTA' => '#ef4444', 'MEDIA' => '#f59e0b', 'BAJA' => '#10b981'];
    $priLabels = ['ALTA' => 'Alta', 'MEDIA' => 'Media', 'BAJA' => 'Baja'];
    $estColors = ['PENDIENTE'=>'#94a3b8','EN_PROGRESO'=>'#f59e0b','COMPLETADA'=>'#10b981','CANCELADA'=>'#ef4444'];
    $estLabels = \App\Models\SstActividad::estadosMap();
    $mesesCorto = ['','Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
@endphp
<tr id="actividad-{{ $act->id }}" class="sst-act-row" data-actividad-id="{{ $act->id }}"
    data-act="{{ json_encode([
        'id' => $act->id,
        'nombre' => $act->nombre,
        'descripcion' => $act->descripcion,
        'responsable_id' => $act->responsable_id,
        'prioridad' => $act->prioridad,
        'estado' => $act->estado,
        'periodicidad' => $act->periodicidad,
        'cantidad_programada' => (int) ($act->cantidad_programada ?? 1),
        'permitir_exceder_meta' => (bool) $act->permitir_exceder_meta,
        'fecha_inicio' => $act->fecha_inicio ? $act->fecha_inicio->format('Y-m-d') : '',
        'fecha_fin' => $act->fecha_fin ? $act->fecha_fin->format('Y-m-d') : '',
        'meses_prog' => collect($seg)->filter(fn($s) => $s['programado'])->keys()->values()->all(),
    ]) }}">
    {{-- Nombre con acciones --}}
    <td class="sst-th-sticky" style="font-weight:600;font-size:.82rem">
        <div style="display:flex;align-items:center;gap:.35rem">
            @if($puedeAdministrarPrograma)
                <input type="checkbox" class="gantt-batch-select" value="{{ $act->id }}" aria-label="Seleccionar {{ $act->nombre }}" hidden>
            @endif
            <button class="sst-icon-btn sst-icon-btn-xs" onclick="openDetail(this.closest('tr'))" title="Ver detalle de {{ $act->nombre }}" aria-label="Ver detalle de {{ $act->nombre }}">
                <i class="bi bi-eye"></i>
            </button>
            <span class="sst-act-name" style="flex:1;cursor:pointer" onclick="openDetail(this.closest('tr'))">{{ $act->nombre }}</span>
        </div>
    </td>
    {{-- Responsable --}}
    <td style="font-size:.78rem;color:var(--text-muted);min-width:105px">
        @if($act->responsableUser)
            <span title="{{ $act->responsableUser->email }}">{{ $act->nombre_responsable }}</span>
        @else
            <span class="gantt-owner-needed">{{ filled($act->responsable) ? 'Sin usuario vinculado' : 'Sin responsable' }}</span>
            @if(filled($act->responsable))
                <small class="gantt-owner-source">{{ $act->responsable }}</small>
            @endif
        @endif
    </td>
    {{-- Prioridad --}}
    <td style="text-align:center">
        <span style="display:inline-block;padding:.15rem .45rem;border-radius:6px;font-size:.7rem;font-weight:700;
                      background:{{ $priColors[$act->prioridad] ?? '#94a3b8' }}20;color:{{ $priColors[$act->prioridad] ?? '#94a3b8' }}">
            {{ $priLabels[$act->prioridad] ?? '—' }}
        </span>
    </td>
    {{-- Estado --}}
    <td style="text-align:center">
        <span style="display:inline-block;padding:.15rem .45rem;border-radius:6px;font-size:.68rem;font-weight:600;
                      background:{{ $estColors[$act->estado] ?? '#94a3b8' }}20;color:{{ $estColors[$act->estado] ?? '#94a3b8' }}">
            {{ Str::limit($estLabels[$act->estado] ?? '—', 10) }}
        </span>
    </td>
    {{-- 12 meses Gantt --}}
    @php
        $cantProg = max(1, (int) ($act->cantidad_programada ?? 1));
        $seguimientoGranular = $act->usaSeguimientoPorOcurrencia();
        $rolPuedeEditar = $puedeGestionarActividades ?? ($puedeEditar ?? false);
    @endphp
    @for($m = 1; $m <= 12; $m++)
    @php
        $s = $seg[$m] ?? null;
        $prog = $s ? $s['programado'] : false;
        $real = $s ? $s['realizado'] : false;
        $cantReal = $s ? (int) ($s['cantidad_realizada'] ?? 0) : 0;
        $cantProgMes = max(1, (int) ($s['cantidad_programada'] ?? $cantProg));
        $vencido = $prog && !$real && $esMesVencido($m);
        $parcial = $prog && !$real && $cantReal > 0;
        $mesNombre = $mesesCorto[$m] ?? "Mes {$m}";
        $estadoMes = $real ? 'realizado' : ($vencido ? 'vencido' : ($parcial ? 'parcial' : 'programado'));
        $accionMes = ($rolPuedeEditar && !$seguimientoGranular)
            ? ($act->periodicidad === 'MENSUAL' ? 'Clic para ver y registrar el avance por semana' : ($cantProg > 1 ? ($real ? 'Clic para resetear avance' : 'Clic para avanzar una repetición') : ($real ? 'Clic para desmarcar' : 'Clic para marcar realizado')))
            : ($seguimientoGranular ? 'Seguimiento por día o semana en las vistas de calendario' : 'Solo lectura');
        $tituloMes = "{$act->nombre} - {$mesNombre}: {$estadoMes}. {$accionMes}.";
    @endphp
    <td class="sst-td-mes {{ $m === $mesActual ? 'sst-mes-actual' : '' }}">
        @if($prog)
        @if($rolPuedeEditar && !$seguimientoGranular)
        @if($cantProgMes > 1 || $cantReal > 1)
        <button class="gantt-cell {{ $real ? 'gantt-done' : ($vencido ? 'gantt-overdue' : ($parcial ? 'gantt-partial' : 'gantt-plan')) }}"
                onclick="@if($act->periodicidad === 'MENSUAL')goToMonthlyProgress({{ $m }})@else toggleSeguimiento({{ $act->id }}, {{ $m }}, this)@endif"
                title="{{ $tituloMes }} Avance {{ $cantReal }}/{{ $cantProgMes }}."
                aria-label="{{ $tituloMes }} Avance {{ $cantReal }} de {{ $cantProgMes }}.">
            {{ $cantReal > $cantProgMes ? round($cantReal / $cantProgMes * 100).'%' : ($real ? '✓' : $cantReal.'/'.$cantProgMes) }}
        </button>
        @else
        <button class="gantt-cell {{ $real ? 'gantt-done' : ($vencido ? 'gantt-overdue' : 'gantt-plan') }}"
                onclick="@if($act->periodicidad === 'MENSUAL')goToMonthlyProgress({{ $m }})@else toggleSeguimiento({{ $act->id }}, {{ $m }}, this)@endif"
                title="{{ $tituloMes }}"
                aria-label="{{ $tituloMes }}">
            {{ $real ? '✓' : ($vencido ? '!' : '○') }}
        </button>
        @endif
        @else
        {{-- Solo vista: sin onclick --}}
        @if($cantProgMes > 1 || $cantReal > 1)
        <span class="gantt-cell {{ $real ? 'gantt-done' : ($vencido ? 'gantt-overdue' : ($parcial ? 'gantt-partial' : 'gantt-plan')) }}" style="cursor:default;"
              title="{{ $tituloMes }} Avance {{ $cantReal }}/{{ $cantProgMes }}."
              aria-label="{{ $tituloMes }} Avance {{ $cantReal }} de {{ $cantProgMes }}.">
            {{ $cantReal > $cantProgMes ? round($cantReal / $cantProgMes * 100).'%' : ($real ? '✓' : $cantReal.'/'.$cantProgMes) }}
        </span>
        @else
        <span class="gantt-cell {{ $real ? 'gantt-done' : ($vencido ? 'gantt-overdue' : 'gantt-plan') }}" style="cursor:default;"
              title="{{ $tituloMes }}"
              aria-label="{{ $tituloMes }}">
            {{ $real ? '✓' : ($vencido ? '!' : '○') }}
        </span>
        @endif
        @endif
        @endif
    </td>
    @endfor
    {{-- Acciones --}}
    @php
        $user = auth()->user();
        $esSuperAdmin = $user->rol && $user->rol->codigo === 'SUPER_ADMIN';
        $esCreador = $user->id === $cartaGantt->creado_por;
        $esResponsable = $user->id === $act->responsable_id;
        $puedeEditarLocal = $puedeGestionarActividades ?? (($esSuperAdmin || $esCreador) && ($puedeEditar ?? false));
        $puedeEliminarLocal = $puedeEliminarEstructura ?? (($esSuperAdmin || $esCreador) && ($puedeEliminar ?? false));
        // Meses vencidos (programado, no realizado, mes pasado)
        $mesesVencidos = collect($seg)->filter(fn($s, $m) => $s['programado'] && !$s['realizado'] && $esMesVencido((int) $m) && (int) ($s['cantidad_realizada'] ?? 0) === 0)->keys()->all();
    @endphp
    <td class="sst-actions-sticky" style="text-align:right;white-space:nowrap">
        <div style="display:flex;gap:.2rem;justify-content:flex-end">
            @if($puedeEditarLocal)
            <button class="sst-icon-btn sst-icon-btn-xs" onclick="openEditModal(this.closest('tr'))" title="Editar actividad: {{ $act->nombre }}" aria-label="Editar actividad: {{ $act->nombre }}">
                <i class="bi bi-pencil"></i>
            </button>
            @endif
            <button class="sst-icon-btn sst-icon-btn-xs" onclick="togglePlanes({{ $act->id }})" title="Ver o agregar planes de acción: {{ $act->nombre }}" aria-label="Ver o agregar planes de acción: {{ $act->nombre }}">
                <i class="bi bi-clipboard-check"></i>
            </button>
            <button class="sst-icon-btn sst-icon-btn-xs" onclick="toggleComentarios({{ $act->id }})" title="Ver o agregar comentarios: {{ $act->nombre }}" aria-label="Ver o agregar comentarios: {{ $act->nombre }}">
                <i class="bi bi-chat-left-text"></i>
                @if($act->comentarios->count() > 0)
                <span style="font-size:.6rem;position:absolute;top:-2px;right:-4px;background:#0ea5e9;color:#fff;border-radius:50%;width:14px;height:14px;display:flex;align-items:center;justify-content:center;font-weight:700;">{{ $act->comentarios->count() }}</span>
                @endif
            </button>
            @if(count($mesesVencidos) > 0 && $puedeEditarLocal)
            <button class="sst-icon-btn sst-icon-btn-xs" style="color:#6366f1" onclick="openReprogramar({{ $act->id }}, {{ json_encode($mesesVencidos) }})" title="Reprogramar meses vencidos sin avance: {{ $act->nombre }}" aria-label="Reprogramar meses vencidos sin avance: {{ $act->nombre }}">
                <i class="bi bi-calendar2-range"></i>
            </button>
            @endif
            @if($act->reprogramaciones->count() > 0)
            <button class="sst-icon-btn sst-icon-btn-xs" style="color:#8b5cf6" onclick="toggleReprogramaciones({{ $act->id }})" title="Historial de reprogramaciones de {{ $act->nombre }} ({{ $act->reprogramaciones->count() }})" aria-label="Historial de reprogramaciones de {{ $act->nombre }}">
                <i class="bi bi-clock-history"></i>
                <span style="font-size:.6rem;position:absolute;top:-2px;right:-4px;background:#8b5cf6;color:#fff;border-radius:50%;width:14px;height:14px;display:flex;align-items:center;justify-content:center;font-weight:700;">{{ $act->reprogramaciones->count() }}</span>
            </button>
            @endif
            @if($act->logs->count() > 0)
            <button class="sst-icon-btn sst-icon-btn-xs" style="color:#64748b" onclick="toggleHistorial({{ $act->id }})" title="Bitácora de cambios de {{ $act->nombre }} ({{ $act->logs->count() }})" aria-label="Bitácora de cambios de {{ $act->nombre }}">
                <i class="bi bi-list-check"></i>
                <span style="font-size:.6rem;position:absolute;top:-2px;right:-4px;background:#64748b;color:#fff;border-radius:50%;width:14px;height:14px;display:flex;align-items:center;justify-content:center;font-weight:700;">{{ $act->logs->count() }}</span>
            </button>
            @endif
            @if($puedeEliminarLocal)
            <form method="POST" action="{{ route('carta-gantt.actividades.destroy', $act) }}"
                  onsubmit="return confirm('¿Eliminar esta actividad?')" style="display:inline">
                @csrf @method('DELETE')
                <button type="submit" class="sst-icon-btn sst-icon-btn-xs sst-icon-btn-danger" title="Eliminar actividad: {{ $act->nombre }}" aria-label="Eliminar actividad: {{ $act->nombre }}">
                    <i class="bi bi-trash3"></i>
                </button>
            </form>
            @endif
        </div>
    </td>
</tr>

{{-- Fila expandible: Comentarios operativos --}}
<tr id="comentarios-{{ $act->id }}" style="display:none" class="sst-planes-row">
    <td colspan="17" style="padding:.65rem 1rem;background:var(--surface-color)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.6rem;gap:.75rem;flex-wrap:wrap">
            <h4 style="margin:0;font-size:.82rem;font-weight:700;color:var(--text-main)"><i class="bi bi-chat-left-text"></i> Comentarios — {{ $act->nombre }}</h4>
            <span style="font-size:.7rem;color:var(--text-muted)">Registro visible para el equipo asignado y coordinadores.</span>
        </div>

        @if($act->comentarios->count())
        <div style="display:grid;gap:.45rem;margin-bottom:.65rem">
            @foreach($act->comentarios as $comentario)
            @php
                $puedeEliminarComentario = ((int) $comentario->user_id === (int) auth()->id()) || $puedeEliminarLocal;
            @endphp
            <div style="border:1px solid var(--surface-border);background:var(--bg-color);border-radius:8px;padding:.55rem .65rem">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.6rem;margin-bottom:.25rem">
                    <div style="font-size:.72rem;color:var(--text-muted)">
                        <strong style="color:var(--text-main)">{{ $comentario->usuario?->nombre_completo ?? 'Usuario eliminado' }}</strong>
                        <span>· {{ $comentario->created_at?->format('d/m/Y H:i') }}</span>
                    </div>
                    @if($puedeEliminarComentario)
                    <form method="POST" action="{{ route('carta-gantt.comentarios.destroy', $comentario) }}" onsubmit="return confirm('¿Eliminar este comentario?')" style="display:inline">
                        @csrf @method('DELETE')
                        <button type="submit" class="sst-icon-btn sst-icon-btn-xs" title="Eliminar comentario" aria-label="Eliminar comentario"><i class="bi bi-x-lg"></i></button>
                    </form>
                    @endif
                </div>
                <div style="font-size:.8rem;line-height:1.45;color:var(--text-main);white-space:pre-line">{{ $comentario->comentario }}</div>
            </div>
            @endforeach
        </div>
        @else
        <p style="color:var(--text-muted);font-size:.78rem;font-style:italic;margin:0 0 .65rem">Sin comentarios todavía.</p>
        @endif

        @if($puedeEditarLocal)
        <form method="POST" action="{{ route('carta-gantt.comentarios.store', $act) }}" style="display:flex;gap:.45rem;align-items:flex-end;flex-wrap:wrap">
            @csrf
            <div style="flex:1;min-width:260px">
                <label class="sst-label">Nuevo comentario</label>
                <textarea name="comentario" required maxlength="1000" class="form-input" rows="2" placeholder="Agregar novedad, acuerdo, bloqueo o contexto operativo..." style="font-size:.78rem;resize:vertical"></textarea>
            </div>
            <button type="submit" class="sst-btn sst-btn-sm sst-btn-primary" style="font-size:.75rem"><i class="bi bi-send"></i> Comentar</button>
        </form>
        @endif
    </td>
</tr>

{{-- Fila expandible: Planes de Acción --}}
<tr id="planes-{{ $act->id }}" style="display:none" class="sst-planes-row">
    <td colspan="17" style="padding:.5rem 1rem;background:var(--surface-color)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem">
            <h4 style="margin:0;font-size:.82rem;font-weight:700;color:var(--text-main)"><i class="bi bi-clipboard-check"></i> Planes de Acción — {{ $act->nombre }}</h4>
        </div>
        @if($act->planesAccion->count())
        <table style="width:100%;font-size:.78rem;border-collapse:collapse;margin-bottom:.5rem">
            <thead><tr style="background:var(--bg-color)">
                <th style="padding:.3rem .5rem;text-align:left;font-weight:600">Acción</th>
                <th style="padding:.3rem .5rem;width:110px">Responsable</th>
                <th style="padding:.3rem .5rem;width:100px">Compromiso</th>
                <th style="padding:.3rem .5rem;width:80px">Estado</th>
                <th style="padding:.3rem .5rem;width:50px"></th>
            </tr></thead>
            <tbody>
            @foreach($act->planesAccion as $plan)
            <tr style="border-bottom:1px solid var(--surface-border)">
                <td style="padding:.3rem .5rem">{{ $plan->accion }}</td>
                <td style="padding:.3rem .5rem;color:var(--text-muted)">{{ $plan->responsable ?? '—' }}</td>
                <td style="padding:.3rem .5rem;color:var(--text-muted)">{{ $plan->fecha_compromiso?->format('d/m/Y') ?? '—' }}</td>
                <td style="padding:.3rem .5rem"><span class="badge {{ $plan->estado_badge }}">{{ $plan->estado_label }}</span></td>
                <td style="padding:.3rem .5rem;text-align:right">
                    @if($puedeEliminarLocal)
                    <form method="POST" action="{{ route('carta-gantt.plan-accion.destroy', $plan) }}"
                          onsubmit="return confirm('¿Eliminar este plan?')" style="display:inline">
                        @csrf @method('DELETE')
                        <button type="submit" class="sst-icon-btn sst-icon-btn-xs sst-icon-btn-danger" title="Eliminar plan de acción" aria-label="Eliminar plan de acción"><i class="bi bi-x-lg"></i></button>
                    </form>
                    @endif
                </td>
            </tr>
            @endforeach
            </tbody>
        </table>
        @else
        <p style="color:var(--text-muted);font-size:.78rem;font-style:italic;margin:0 0 .5rem">Sin planes de acción.</p>
        @endif
        {{-- Agregar plan --}}
        @if($puedeEditarLocal)
        <form method="POST" action="{{ route('carta-gantt.plan-accion.store', $act) }}"
              style="display:flex;gap:.4rem;align-items:flex-end;flex-wrap:wrap">
            @csrf
            <div style="flex:2;min-width:160px"><label class="sst-label">Acción *</label><input type="text" name="accion" required class="form-input" placeholder="¿Qué hacer?" style="font-size:.78rem"></div>
            <div style="flex:1;min-width:120px"><label class="sst-label">Responsable</label><input type="text" name="responsable" class="form-input" placeholder="Nombre" style="font-size:.78rem"></div>
            <div style="width:120px"><label class="sst-label">Fecha compromiso</label><input type="date" name="fecha_compromiso" class="form-input" style="font-size:.78rem"></div>
            <button type="submit" class="sst-btn sst-btn-sm sst-btn-primary" style="font-size:.75rem"><i class="bi bi-plus-lg"></i> Agregar</button>
        </form>
        @endif
    </td>
</tr>

{{-- Fila expandible: Historial de Reprogramaciones --}}
@if($act->reprogramaciones->count() > 0)
<tr id="reprog-{{ $act->id }}" style="display:none" class="sst-planes-row">
    <td colspan="17" style="padding:.5rem 1rem;background:var(--surface-color)">
        <h4 style="margin:0 0 .5rem;font-size:.82rem;font-weight:700;color:#8b5cf6">
            <i class="bi bi-clock-history"></i> Historial de Reprogramaciones — {{ $act->nombre }}
        </h4>
        @php $mesesNom = ['','Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic']; @endphp
        <table style="width:100%;font-size:.78rem;border-collapse:collapse;">
            <thead><tr style="background:var(--bg-color)">
                <th style="padding:.3rem .5rem;text-align:left;font-weight:600">Fecha</th>
                <th style="padding:.3rem .5rem;width:100px">Mes Original</th>
                <th style="padding:.3rem .5rem;width:30px;text-align:center;">→</th>
                <th style="padding:.3rem .5rem;width:100px">Mes Nuevo</th>
                <th style="padding:.3rem .5rem;text-align:left;font-weight:600">Motivo</th>
                <th style="padding:.3rem .5rem;width:130px">Reprogramado por</th>
            </tr></thead>
            <tbody>
            @foreach($act->reprogramaciones->sortByDesc('created_at') as $reprog)
            <tr style="border-bottom:1px solid var(--surface-border)">
                <td style="padding:.3rem .5rem;color:var(--text-muted)">{{ $reprog->created_at->format('d/m/Y H:i') }}</td>
                <td style="padding:.3rem .5rem">
                    <span style="background:#ef444420;color:#ef4444;padding:.1rem .4rem;border-radius:4px;font-weight:600;font-size:.72rem">
                        {{ $mesesNom[$reprog->mes_original] ?? '?' }}
                    </span>
                </td>
                <td style="text-align:center;color:var(--text-muted);font-weight:700;">→</td>
                <td style="padding:.3rem .5rem">
                    <span style="background:#22c55e20;color:#22c55e;padding:.1rem .4rem;border-radius:4px;font-weight:600;font-size:.72rem">
                        {{ $mesesNom[$reprog->mes_nuevo] ?? '?' }}
                    </span>
                </td>
                <td style="padding:.3rem .5rem">{{ $reprog->motivo }}</td>
                <td style="padding:.3rem .5rem;color:var(--text-muted)">{{ $reprog->usuario?->nombre_completo ?? '—' }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </td>
</tr>
@endif

{{-- Fila expandible: Bitacora de cambios --}}
@if($act->logs->count() > 0)
<tr id="historial-{{ $act->id }}" style="display:none" class="sst-planes-row">
    <td colspan="17" style="padding:.65rem 1rem;background:var(--surface-color)">
        <h4 style="margin:0 0 .5rem;font-size:.82rem;font-weight:700;color:#64748b">
            <i class="bi bi-list-check"></i> Bitácora de cambios — {{ $act->nombre }}
        </h4>
        <table style="width:100%;font-size:.76rem;border-collapse:collapse">
            <thead>
                <tr style="background:var(--bg-color)">
                    <th style="padding:.35rem .5rem;text-align:left;width:125px">Fecha</th>
                    <th style="padding:.35rem .5rem;text-align:left;width:170px">Usuario</th>
                    <th style="padding:.35rem .5rem;text-align:left;width:150px">Acción</th>
                    <th style="padding:.35rem .5rem;text-align:left">Detalle</th>
                </tr>
            </thead>
            <tbody>
                @foreach($act->logs->take(12) as $log)
                <tr style="border-bottom:1px solid var(--surface-border)">
                    <td style="padding:.35rem .5rem;color:var(--text-muted);white-space:nowrap">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                    <td style="padding:.35rem .5rem;color:var(--text-main)">
                        {{ $log->usuario?->nombre_completo ?? 'Usuario eliminado' }}
                    </td>
                    <td style="padding:.35rem .5rem">
                        <span style="background:rgba(100,116,139,.12);color:#64748b;padding:.12rem .45rem;border-radius:999px;font-weight:700;font-size:.68rem">
                            {{ str_replace('_', ' ', $log->accion) }}
                        </span>
                    </td>
                    <td style="padding:.35rem .5rem;color:var(--text-muted);line-height:1.35">
                        {{ $log->resumen }}
                        @if(!empty($log->cambios))
                            <details style="margin-top:.25rem">
                                <summary style="cursor:pointer;color:var(--accent-color);font-weight:600">Ver datos registrados</summary>
                                <pre style="white-space:pre-wrap;word-break:break-word;margin:.35rem 0 0;padding:.45rem;background:var(--bg-color);border:1px solid var(--surface-border);border-radius:6px;font-size:.68rem;line-height:1.35">{{ json_encode($log->cambios, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                            </details>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @if($act->logs->count() > 12)
        <div style="font-size:.7rem;color:var(--text-muted);margin-top:.45rem">Se muestran los últimos 12 movimientos de {{ $act->logs->count() }} registrados.</div>
        @endif
    </td>
</tr>
@endif
