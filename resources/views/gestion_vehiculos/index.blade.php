@extends('layouts.app')

@section('title', 'Gestión de vehículos')

@push('styles')
<style>
    .fleet-page{max-width:1480px;margin:0 auto}.fleet-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;margin-bottom:1rem}.fleet-head h2{margin:0;color:var(--text-primary);font-size:1.55rem}.fleet-head p{margin:.3rem 0 0;color:var(--text-muted);font-size:.82rem;line-height:1.45}.fleet-actions{display:flex;gap:.55rem;flex-wrap:wrap}.fleet-panel{padding:0;margin-bottom:.9rem;overflow:hidden}.fleet-panel-inner{padding:1rem}.fleet-filter{display:grid;grid-template-columns:minmax(240px,1fr) 180px auto;gap:.65rem;align-items:end}.fleet-field label{display:block;margin-bottom:.3rem;color:var(--text-muted);font-size:.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em}.fleet-field input,.fleet-field select,.fleet-field textarea{box-sizing:border-box;width:100%;padding:.55rem .62rem;border:1px solid var(--border-color,#d9e0ea);border-radius:6px;background:var(--input-bg,var(--card-bg,#fff));color:var(--text-primary);font:inherit;font-size:.8rem}.fleet-field textarea{min-height:74px;resize:vertical}.fleet-help{display:block;margin-top:.32rem;color:var(--text-muted);font-size:.69rem;line-height:1.35}.fleet-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem;margin-bottom:.9rem}.fleet-stat{padding:.9rem;border-left:4px solid #8b5cf6}.fleet-stat.green{border-left-color:#16a34a}.fleet-stat.orange{border-left-color:#ff6b35}.fleet-stat.red{border-left-color:#dc2626}.fleet-stat span{display:block;color:var(--text-muted);font-size:.68rem;font-weight:800;text-transform:uppercase}.fleet-stat strong{display:block;margin-top:.28rem;color:var(--text-primary);font-size:1.45rem}.fleet-accordion{border:0}.fleet-accordion>summary{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1rem;cursor:pointer;list-style:none;color:var(--text-primary)}.fleet-accordion>summary::-webkit-details-marker{display:none}.fleet-accordion>summary::after{content:'⌄';font-size:1.2rem;color:var(--text-muted);transition:transform .16s}.fleet-accordion[open]>summary::after{transform:rotate(180deg)}.fleet-accordion-title{display:flex;align-items:flex-start;gap:.7rem}.fleet-accordion-title i{margin-top:.08rem;color:var(--accent-color)}.fleet-accordion-title h3{margin:0;font-size:1rem}.fleet-accordion-title p{margin:.24rem 0 0;color:var(--text-muted);font-size:.72rem;line-height:1.4}.fleet-accordion-meta{flex:none;border-radius:999px;background:#f1f5f9;color:#475569;padding:.22rem .48rem;font-size:.66rem;font-weight:800;white-space:nowrap}.fleet-accordion-body{padding:0 1rem 1rem;border-top:1px solid var(--border-color,#d9e0ea)}.fleet-section-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;margin:1rem 0 .75rem}.fleet-section-head h3{margin:0;color:var(--text-primary);font-size:.98rem}.fleet-section-head p{margin:.26rem 0 0;color:var(--text-muted);font-size:.72rem;line-height:1.4}.fleet-table-wrap{overflow-x:auto}.fleet-table{width:100%;min-width:880px;border-collapse:collapse}.fleet-table th{padding:.55rem .62rem;border-bottom:1px solid var(--border-color,#d9e0ea);color:var(--text-muted);font-size:.67rem;text-align:left;text-transform:uppercase;letter-spacing:.04em}.fleet-table td{padding:.68rem .62rem;border-bottom:1px solid var(--border-color,#d9e0ea);color:var(--text-primary);font-size:.78rem;vertical-align:top}.fleet-table tr:last-child td{border-bottom:0}.fleet-muted{display:block;margin-top:.2rem;color:var(--text-muted);font-size:.7rem;line-height:1.35}.fleet-badge{display:inline-flex;align-items:center;border-radius:999px;padding:.18rem .46rem;background:#ecfdf5;color:#047857;font-size:.66rem;font-weight:800;white-space:nowrap}.fleet-badge.MANTENIMIENTO{background:#fff7ed;color:#c2410c}.fleet-badge.FUERA_SERVICIO{background:#fff1f2;color:#be123c}.fleet-badge.off{background:#f1f5f9;color:#64748b}.fleet-icon,.fleet-doc-link,.fleet-manage-button{display:inline-flex;height:30px;align-items:center;justify-content:center;padding:0;border:1px solid var(--border-color,#d9e0ea);border-radius:6px;background:var(--card-bg,#fff);color:var(--text-primary);cursor:pointer;text-decoration:none;font:inherit}.fleet-icon{width:30px}.fleet-doc-link{width:auto;margin:.15rem .25rem .15rem 0;padding:0 .5rem;font-size:.69rem;font-weight:700}.fleet-manage-button{gap:.35rem;width:auto;padding:0 .58rem;font-size:.72rem;font-weight:800}.fleet-icon:hover,.fleet-doc-link:hover,.fleet-manage-button:hover{color:var(--accent-color);border-color:var(--accent-color)}.fleet-form-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.65rem}.fleet-form-grid .wide{grid-column:span 2}.fleet-form-grid .full{grid-column:1/-1}.fleet-checkbox{display:flex;align-items:center;gap:.45rem;padding:.55rem .62rem;color:var(--text-primary);font-size:.78rem}.fleet-details{margin-top:.8rem;border:1px solid var(--border-color,#d9e0ea);border-radius:6px}.fleet-details summary{cursor:pointer;padding:.72rem .8rem;color:var(--text-primary);font-size:.78rem;font-weight:800}.fleet-details form{padding:0 .8rem .8rem}.fleet-details.compact{margin:0}.fleet-details.compact summary{padding:.35rem .48rem}.fleet-empty{padding:2rem;text-align:center;color:var(--text-muted);font-size:.82rem}.fleet-calendar-controls{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}.fleet-calendar{display:grid;grid-template-columns:repeat(7,minmax(150px,1fr));min-width:1050px;border:1px solid var(--border-color,#d9e0ea);border-radius:7px;overflow:hidden}.fleet-calendar-scroll{overflow-x:auto}.fleet-calendar-day{min-height:188px;background:var(--card-bg,#fff);border-right:1px solid var(--border-color,#d9e0ea)}.fleet-calendar-day:last-child{border-right:0}.fleet-calendar-day.today{background:#fffaf6}.fleet-calendar-day-head{padding:.65rem .7rem;background:#f5f7fb;border-bottom:1px solid var(--border-color,#d9e0ea)}.fleet-calendar-day.today .fleet-calendar-day-head{background:#fff2ea}.fleet-calendar-day-head small{display:block;color:#64748b;font-size:.62rem;font-weight:800;text-transform:uppercase}.fleet-calendar-day-head strong{display:block;margin-top:.12rem;color:#172033;font-size:.9rem}.fleet-calendar-event{margin:.55rem;padding:.56rem;border-left:3px solid #ff6b35;border-radius:4px;background:#fff7ed}.fleet-calendar-event time{display:block;color:#9a3412;font-size:.68rem;font-weight:900}.fleet-calendar-event strong{display:block;margin-top:.24rem;color:#172033;font-size:.76rem}.fleet-calendar-event small{display:block;margin-top:.16rem;color:#64748b;font-size:.68rem;line-height:1.35}.fleet-calendar-empty{padding:.8rem .6rem;color:#94a3b8;font-size:.7rem;line-height:1.4}.fleet-multi-select{position:relative}.fleet-multi-select summary{display:flex;align-items:center;justify-content:space-between;min-height:34px;box-sizing:border-box;border:1px solid var(--border-color,#d9e0ea);border-radius:6px;padding:.45rem .62rem;cursor:pointer;font-size:.8rem;list-style:none}.fleet-multi-select summary::-webkit-details-marker{display:none}.fleet-multi-select summary::after{content:'⌄';color:var(--text-muted);font-size:1rem}.fleet-multi-select[open] summary{border-color:var(--accent-color);border-bottom-left-radius:0;border-bottom-right-radius:0}.fleet-multi-options{position:absolute;z-index:12;top:100%;right:0;left:0;padding:.55rem;border:1px solid var(--accent-color);border-top:0;border-radius:0 0 6px 6px;background:var(--card-bg,#fff);box-shadow:0 10px 22px rgba(30,41,59,.18)}.fleet-multi-options input[type="search"]{box-sizing:border-box;width:100%;margin-bottom:.45rem;border:1px solid var(--border-color,#d9e0ea);border-radius:5px;padding:.48rem .55rem;font:inherit;font-size:.76rem}.fleet-multi-list{display:grid;max-height:160px;overflow:auto}.fleet-multi-option{display:flex;gap:.48rem;padding:.42rem;border-radius:4px;color:var(--text-primary);font-size:.76rem;line-height:1.3}.fleet-multi-option:hover{background:#f5f7fb}.fleet-multi-option input{margin:.1rem 0 0}.fleet-multi-option small{display:block;color:var(--text-muted);font-size:.65rem}.fleet-action-row{display:flex;gap:.45rem;flex-wrap:wrap;align-items:center}.fleet-note{margin:1rem 0 0;padding:.72rem .8rem;border-left:3px solid #ff6b35;background:#fff7ed;color:#7c3e1e;font-size:.73rem;line-height:1.45}
    .fleet-drawer-backdrop{position:fixed;z-index:1040;inset:0;background:rgba(15,23,42,.58);opacity:0;pointer-events:none;transition:opacity .2s ease}.fleet-drawer-backdrop.is-open{opacity:1;pointer-events:auto}.fleet-drawer{position:fixed;z-index:1041;top:0;right:0;bottom:0;display:flex;width:min(570px,100vw);max-width:100%;flex-direction:column;background:var(--card-bg,#fff);box-shadow:-16px 0 38px rgba(15,23,42,.22);transform:translateX(102%);visibility:hidden;pointer-events:none;transition:transform .24s ease,visibility .24s}.fleet-drawer.is-open{transform:translateX(0);visibility:visible;pointer-events:auto}.fleet-drawer-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;padding:1rem 1.1rem;border-bottom:1px solid var(--border-color,#d9e0ea);background:var(--card-bg,#fff)}.fleet-drawer-eyebrow{display:block;margin-bottom:.18rem;color:var(--accent-color);font-size:.68rem;font-weight:900;letter-spacing:.05em;text-transform:uppercase}.fleet-drawer-head h3{margin:0;color:var(--text-primary);font-size:1.06rem}.fleet-drawer-head p{margin:.25rem 0 0;color:var(--text-muted);font-size:.73rem}.fleet-drawer-close{flex:none;width:34px;height:34px;border:1px solid var(--border-color,#d9e0ea);border-radius:7px;background:transparent;color:var(--text-primary);font-size:1rem;cursor:pointer}.fleet-drawer-close:hover{border-color:var(--accent-color);color:var(--accent-color)}.fleet-drawer-body{flex:1;overflow-y:auto;padding:1rem 1.1rem 1.4rem}.fleet-drawer-section{padding:.9rem;margin-bottom:.75rem;border:1px solid var(--border-color,#d9e0ea);border-radius:8px}.fleet-drawer-section h4{margin:0 0 .7rem;color:var(--text-primary);font-size:.82rem}.fleet-drawer-section p{margin:.3rem 0 0;color:var(--text-muted);font-size:.72rem;line-height:1.45}.fleet-drawer-summary{display:grid;grid-template-columns:1fr 1fr;gap:.68rem;margin:0}.fleet-drawer-summary div{min-width:0}.fleet-drawer-summary dt{margin-bottom:.16rem;color:var(--text-muted);font-size:.64rem;font-weight:900;letter-spacing:.04em;text-transform:uppercase}.fleet-drawer-summary dd{margin:0;color:var(--text-primary);font-size:.77rem;line-height:1.35;overflow-wrap:anywhere}.fleet-drawer-actions{display:flex;gap:.55rem;flex-wrap:wrap;align-items:center}.fleet-drawer-actions .form-control{width:auto;min-width:158px;min-height:42px}.fleet-drawer-actions .btn-premium,.fleet-drawer-actions .btn-secondary{font-size:.76rem;min-height:42px}.fleet-drawer .form-control{box-sizing:border-box}.fleet-multi-select summary{min-height:42px;border-radius:10px;padding:.72rem 1rem;background:rgba(255,255,255,.04);border-color:var(--surface-border);color:var(--text-main);transition:border-color .2s,box-shadow .2s}.fleet-multi-select[open] summary{border-color:var(--primary-color);box-shadow:0 0 0 3px rgba(15,27,76,.12)}body.dark-mode .fleet-multi-select summary{background:#1f2937;border-color:#4b5563;color:#f9fafb}.fleet-drawer-danger{border-color:#fecdd3;background:#fff8f8}.fleet-drawer-danger h4{color:#be123c}.fleet-drawer-danger button{border-color:#fecdd3;background:#fff1f2;color:#be123c}.fleet-drawer-danger button:hover{border-color:#be123c}.fleet-delete-confirm{display:flex;align-items:center;gap:.55rem;flex-wrap:wrap;margin-top:.7rem;padding-top:.7rem;border-top:1px solid #fecdd3}.fleet-delete-confirm[hidden]{display:none}.fleet-delete-confirm span{flex-basis:100%;color:#9f1239;font-size:.72rem;line-height:1.4}.fleet-delete-confirm .btn-secondary{min-height:38px}.fleet-drawer-form .fleet-form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.fleet-drawer-form .fleet-form-grid .wide{grid-column:1/-1}.fleet-drawer-form .fleet-multi-options{position:relative}.fleet-drawer-form .fleet-multi-options input[type="search"]{font-size:16px}.fleet-drawer-lock{display:flex;gap:.48rem;align-items:flex-start;padding:.7rem;border-radius:6px;background:#fff7ed;color:#9a3412;font-size:.73rem;line-height:1.4}.fleet-drawer-lock i{margin-top:.06rem}.fleet-drawer-open{overflow:hidden}
    @media(max-width:960px){.fleet-filter{grid-template-columns:1fr 1fr}.fleet-filter .fleet-submit{grid-column:1/-1}.fleet-form-grid{grid-template-columns:1fr 1fr}.fleet-stats{grid-template-columns:1fr 1fr}}@media(max-width:680px){.fleet-head{flex-direction:column}.fleet-actions{width:100%}.fleet-actions>*{flex:1}.fleet-filter,.fleet-form-grid,.fleet-stats{grid-template-columns:1fr}.fleet-form-grid .wide,.fleet-form-grid .full{grid-column:auto}.fleet-accordion>summary{padding:.85rem}.fleet-accordion-title p{font-size:.68rem}.fleet-accordion-meta{display:none}.fleet-accordion-body{padding:0 .75rem .75rem}.fleet-calendar-scroll{overflow:visible}.fleet-calendar{grid-template-columns:1fr;min-width:0}.fleet-calendar-day{min-height:0;border-right:0;border-bottom:1px solid var(--border-color,#d9e0ea)}.fleet-calendar-day:last-child{border-bottom:0}.fleet-calendar-empty{text-align:left}.fleet-calendar-controls{width:100%}.fleet-calendar-controls .btn-secondary{flex:1}.fleet-multi-options{position:relative}.fleet-multi-options input[type="search"]{font-size:16px}.fleet-drawer{width:100vw}.fleet-drawer-head{padding:.9rem 1rem}.fleet-drawer-body{padding:.85rem 1rem 1.2rem}.fleet-drawer-summary{grid-template-columns:1fr}.fleet-drawer-form .fleet-form-grid{grid-template-columns:1fr}.fleet-drawer-form .fleet-form-grid .wide{grid-column:auto}}
</style>
<link rel="stylesheet" href="{{ asset('css/bodega-reservas.css') }}?v=20261217">
@endpush

@section('content')
@php
    $canCreate = auth()->user()->tieneAcceso('gestion_vehiculos', 'puede_crear');
    $canEdit = auth()->user()->tieneAcceso('gestion_vehiculos', 'puede_editar');
    $canDelete = auth()->user()->tieneAcceso('gestion_vehiculos', 'puede_eliminar');
    $diasCalendario = collect(range(0, 6))->map(fn ($dia) => $semanaCalendario->copy()->addDays($dia));
    $enlaceSemana = fn ($fecha) => route('gestion-vehiculos.index', array_filter(['semana' => $fecha->format('Y-m-d'), 'buscar' => $buscar ?: null, 'estado' => $estado ?: null])).(($buscar || $estado) ? '#calendario' : '');
@endphp


<div class="page-container fleet-page" data-fleet-home="{{ ($buscar || $estado) ? 'flota' : 'calendario' }}">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><strong>Revisa los datos ingresados:</strong><ul style="margin:.45rem 0 0;padding-left:1rem">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @include('gestion_vehiculos._agenda')
    @include('gestion_vehiculos._retornos')

    <section id="reservas" data-fleet-panel class="glass-card fleet-panel fleet-list">
        <details class="fleet-accordion" open>
            <summary><span class="fleet-accordion-title"><span><h3>Reservas por gestionar</h3>
                <p>Próximas 30 reservas, pendientes de retorno y reservas abiertas de la semana seleccionada.</p>
            </span></span></summary>
            <div class="fleet-accordion-body">
                <div class="op-list-filter" hidden></div>
                <div class="fleet-table-wrap"><table class="fleet-table"><thead><tr><th>Código</th><th>Vehículo</th><th>Solicitante</th><th>Rango</th><th>Destino / motivo</th><th>Calendario</th><th>Actas y firma</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>@forelse($proximasReservas as $reserva)<tr><td><strong>{{ $reserva->codigo }}</strong>@if($reserva->serie_uuid)<span class="fleet-muted">Serie {{ substr($reserva->serie_uuid,0,8) }}</span>@endif</td><td>{{ $reserva->vehiculo?->patente }}<span class="fleet-muted">{{ $reserva->vehiculo?->nombre_operativo }}</span></td><td><strong>{{ $reserva->solicitante_nombre }}</strong><span class="fleet-muted">{{ $reserva->solicitante_email }}</span></td><td>{{ $reserva->inicio->format('d/m H:i') }}<span class="fleet-muted">hasta {{ $reserva->termino->format('d/m H:i') }}</span></td><td>{{ $reserva->destino ?: 'Sin destino' }}<span class="fleet-muted">{{ \Illuminate\Support\Str::limit($reserva->motivo, 80) }}</span></td><td>@if($reserva->calendar_event_id)<span class="fleet-badge"><i class="bi bi-cloud-check"></i>&nbsp; Sincronizado</span><span class="fleet-muted">{{ optional($reserva->calendar_synced_at)->format('d/m H:i') }}</span>@elseif($calendarConfigurado)<span class="fleet-badge off"><i class="bi bi-cloud-slash"></i>&nbsp; Pendiente</span><span class="fleet-muted">{{ \Illuminate\Support\Str::limit($reserva->calendar_last_error, 54) ?: 'Sin evento creado' }}</span>@else<span class="fleet-muted">No configurado</span>@endif</td><td>@if(config('vehiculos_actas.enabled'))@include('gestion_vehiculos._actas_saep', ['reserva' => $reserva])@elseif($reserva->devuelta_at || $reserva->kizeo_devolucion_sharepoint_path)<span class="fleet-badge"><i class="bi bi-check2-all"></i>&nbsp; Devolucion firmada</span>@elseif($reserva->entregada_at || $reserva->kizeo_entrega_sharepoint_path)<span class="fleet-badge"><i class="bi bi-box-arrow-right"></i>&nbsp; Entrega firmada</span>@elseif($reserva->tieneFichaKizeoPendiente())<span class="fleet-badge off"><i class="bi bi-hourglass-split"></i>&nbsp; Ficha pendiente</span><span class="fleet-muted">Sin acta firmada · aún editable</span>@elseif($reserva->kizeo_last_error)<span class="fleet-badge FUERA_SERVICIO"><i class="bi bi-exclamation-triangle"></i>&nbsp; Reintentar</span>@elseif($kizeoConfigurado)<span class="fleet-muted">Pendiente de preparar</span>@else<span class="fleet-muted">Integracion no configurada</span>@endif</td><td><span class="fleet-badge {{ $reserva->estado === 'CANCELADA' ? 'FUERA_SERVICIO' : ($reserva->estado === 'VENCIDA' ? 'MANTENIMIENTO' : '') }}">{{ \App\Models\ReservaVehiculo::ESTADOS[$reserva->estado] }}</span></td><td>@if($canEdit || $canDelete)<button type="button" class="fleet-manage-button" data-fleet-drawer-open="reserva-{{ $reserva->id }}" aria-controls="fleet-drawer-reserva-{{ $reserva->id }}"><i class="bi bi-sliders"></i> Gestionar</button>@else<span class="fleet-muted">Sin permisos de edición</span>@endif</td></tr>@empty<tr><td colspan="9" class="fleet-empty">No hay reservas vigentes o recientes para gestionar.</td></tr>@endforelse</tbody></table></div>
                <p class="fleet-note"><i class="bi bi-shield-check"></i> {{ config('vehiculos_actas.enabled') ? 'La inspección y el consentimiento se registran en SAEP. Una inspección iniciada conserva el vehículo y los datos de su reserva; el acta firmada no se puede editar.' : 'La reprogramacion valida disponibilidad y el margen operativo. Solo una entrega o devolución ya firmada en Kizeo bloquea los datos; una ficha pendiente sigue siendo editable.' }}</p>
            </div>
        </details>
    </section>

    <div id="flota" data-fleet-panel>
    <section class="glass-card fleet-panel"><div class="fleet-panel-inner"><form method="GET" action="{{ route('gestion-vehiculos.index') }}#flota" class="fleet-filter"><div class="fleet-field"><label for="fleet-search">Buscar flota</label><input id="fleet-search" name="buscar" value="{{ $buscar }}" placeholder="Patente, modelo o sede"></div><div class="fleet-field"><label for="fleet-status">Estado</label><select id="fleet-status" name="estado"><option value="">Todos los estados</option>@foreach(\App\Models\Vehiculo::ESTADOS as $key => $label)<option value="{{ $key }}" @selected($estado === $key)>{{ $label }}</option>@endforeach</select></div><input type="hidden" name="semana" value="{{ $semanaCalendario->format('Y-m-d') }}"><div class="fleet-submit"><button class="btn-premium" style="font-size:.8rem"><i class="bi bi-funnel-fill"></i> Filtrar</button> <a href="{{ route('gestion-vehiculos.index') }}#flota" class="btn-secondary" title="Quitar filtros">Limpiar</a></div></form></div></section>
    <section class="fleet-stats"><article class="glass-card fleet-stat"><span>Vehículos</span><strong>{{ $vehiculos->count() }}</strong></article><article class="glass-card fleet-stat green"><span>Habilitados para reservar</span><strong>{{ $vehiculos->where('estado', 'DISPONIBLE')->where('reservas_habilitadas', true)->count() }}</strong></article><article class="glass-card fleet-stat orange"><span>Mantenimiento</span><strong>{{ $vehiculos->where('estado', 'MANTENIMIENTO')->count() }}</strong></article></section>
    <section class="glass-card fleet-panel">
        <details class="fleet-accordion" open>
            <summary><span class="fleet-accordion-title"><i class="bi bi-car-front"></i><span><h3>Estado de la flota</h3><p>Vehiculos disponibles, en mantencion y habilitacion para el portal.</p></span></span><span class="fleet-accordion-meta">{{ $vehiculos->count() }} vehiculos</span></summary>
            <div class="fleet-accordion-body">
                @if($canCreate)<details class="fleet-details"><summary><i class="bi bi-plus-circle"></i> Incorporar vehiculo a la flota</summary><form method="POST" action="{{ route('gestion-vehiculos.store') }}">@csrf @include('gestion_vehiculos._form', ['vehiculo' => null])<div style="margin-top:.75rem"><button class="btn-premium" style="font-size:.8rem"><i class="bi bi-check-lg"></i> Guardar vehiculo</button></div></form></details>@endif
                <div class="fleet-table-wrap" style="margin-top:.8rem"><table class="fleet-table"><thead><tr><th>Codigo / vehiculo</th><th>Sede / capacidad</th><th>Estado</th><th>Reservas</th><th>Observacion</th><th></th></tr></thead><tbody>@forelse($vehiculos as $vehiculo)<tr><td><strong>{{ $vehiculo->codigo_interno ? '#'.$vehiculo->codigo_interno.' · ' : '' }}{{ $vehiculo->patente }}</strong><span class="fleet-muted">{{ $vehiculo->nombre_operativo }} · {{ $vehiculo->tipo }}</span></td><td>{{ $vehiculo->sede ?: 'Sin sede' }}<span class="fleet-muted">{{ $vehiculo->capacidad ? $vehiculo->capacidad.' personas' : 'Capacidad por informar' }}</span></td><td><span class="fleet-badge {{ $vehiculo->estado }}">{{ \App\Models\Vehiculo::ESTADOS[$vehiculo->estado] }}</span><br><span class="fleet-badge {{ $vehiculo->reservas_habilitadas ? '' : 'off' }}" style="margin-top:.3rem">{{ $vehiculo->reservas_habilitadas ? 'Reservable' : 'Reservas pausadas' }}</span></td><td>{{ $vehiculo->reservas_vigentes_count }} vigente(s)</td><td>{{ \Illuminate\Support\Str::limit($vehiculo->observacion, 70) ?: 'Sin observacion' }}</td><td>@if($canEdit)<details class="fleet-details compact"><summary class="fleet-icon" title="Editar vehiculo"><i class="bi bi-pencil"></i></summary><form method="POST" action="{{ route('gestion-vehiculos.update', $vehiculo) }}">@csrf @method('PUT')@include('gestion_vehiculos._form', ['vehiculo' => $vehiculo])<div style="margin-top:.75rem"><button class="btn-premium" style="font-size:.78rem">Guardar cambios</button></div></form></details>@endif</td></tr>@empty<tr><td colspan="6" class="fleet-empty"><i class="bi bi-car-front" style="font-size:1.5rem;color:var(--accent-color)"></i><p>Aun no hay vehiculos cargados.</p></td></tr>@endforelse</tbody></table></div>
            </div>
        </details>
    </section>
    </div>
    <div id="catalogos" data-fleet-panel>
    <section class="glass-card fleet-panel">
        <details class="fleet-accordion" open>
            <summary><span class="fleet-accordion-title"><i class="bi bi-people"></i><span><h3>Solicitantes preautorizados</h3><p>Catalogo para crear reservas a nombre de otra persona.</p></span></span><span class="fleet-accordion-meta">{{ $solicitantes->count() }} personas</span></summary>
            <div class="fleet-accordion-body">
                @if($canCreate)<details class="fleet-details"><summary><i class="bi bi-person-plus"></i> Agregar solicitante</summary><form method="POST" action="{{ route('gestion-vehiculos.solicitantes.store') }}">@csrf<div class="fleet-form-grid"><div class="fleet-field wide"><label>Nombre completo</label><input name="nombre" maxlength="200" required></div><div class="fleet-field"><label>Correo corporativo</label><input type="email" name="email" maxlength="200" placeholder="nombre@saep.cl"></div><label class="fleet-checkbox"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" checked> Activo</label></div><div style="margin-top:.75rem"><button class="btn-premium" style="font-size:.78rem">Guardar solicitante</button></div></form></details>@endif
                <div class="fleet-table-wrap" style="margin-top:.8rem"><table class="fleet-table"><thead><tr><th>Nombre</th><th>Correo corporativo</th><th>Estado</th><th></th></tr></thead><tbody>@forelse($solicitantes as $solicitante)<tr><td><strong>{{ $solicitante->nombre }}</strong></td><td>{{ $solicitante->email ?: 'Pendiente de informar' }}</td><td><span class="fleet-badge {{ $solicitante->activo ? '' : 'off' }}">{{ $solicitante->activo ? 'Activo' : 'Inactivo' }}</span></td><td>@if($canEdit)<details class="fleet-details compact"><summary class="fleet-icon" title="Editar solicitante"><i class="bi bi-pencil"></i></summary><form method="POST" action="{{ route('gestion-vehiculos.solicitantes.update', $solicitante) }}">@csrf @method('PATCH')<div class="fleet-form-grid"><div class="fleet-field wide"><label>Nombre completo</label><input name="nombre" maxlength="200" required value="{{ $solicitante->nombre }}"></div><div class="fleet-field"><label>Correo corporativo</label><input type="email" name="email" maxlength="200" value="{{ $solicitante->email }}" placeholder="nombre@saep.cl"></div><label class="fleet-checkbox"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($solicitante->activo)> Activo</label></div><div style="margin-top:.75rem"><button class="btn-premium" style="font-size:.78rem">Guardar cambios</button></div></form></details>@endif</td></tr>@empty<tr><td colspan="4" class="fleet-empty">No hay solicitantes preautorizados.</td></tr>@endforelse</tbody></table></div>
            </div>
        </details>
    </section>

    <section class="glass-card fleet-panel">
        <details class="fleet-accordion" open>
            <summary><span class="fleet-accordion-title"><i class="bi bi-list-check"></i><span><h3>Motivos de reserva</h3><p>Catalogo incremental que alimenta el desplegable del portal y de Bodega.</p></span></span><span class="fleet-accordion-meta">{{ $motivosGestion->where('activo', true)->count() }} activos</span></summary>
            <div class="fleet-accordion-body">
                @if($canCreate)<details class="fleet-details"><summary><i class="bi bi-plus-circle"></i> Agregar motivo</summary><form method="POST" action="{{ route('gestion-vehiculos.motivos.store') }}">@csrf<div class="fleet-form-grid"><div class="fleet-field wide"><label>Nombre del motivo</label><input name="nombre" maxlength="200" required placeholder="Ej: Traslado para inspeccion"></div><div class="fleet-field"><label>Orden</label><input name="orden" type="number" min="0" max="9999" value="100"></div><label class="fleet-checkbox"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" checked> Disponible en el formulario</label></div><div style="margin-top:.75rem"><button class="btn-premium" style="font-size:.78rem">Guardar motivo</button></div></form></details>@endif
                <div class="fleet-table-wrap" style="margin-top:.8rem"><table class="fleet-table"><thead><tr><th>Motivo</th><th>Orden</th><th>Estado</th><th></th></tr></thead><tbody>@forelse($motivosGestion as $motivo)<tr><td><strong>{{ $motivo->nombre }}</strong></td><td>{{ $motivo->orden }}</td><td><span class="fleet-badge {{ $motivo->activo ? '' : 'off' }}">{{ $motivo->activo ? 'Activo' : 'Oculto' }}</span></td><td>@if($canEdit)<details class="fleet-details compact"><summary class="fleet-icon" title="Editar motivo"><i class="bi bi-pencil"></i></summary><form method="POST" action="{{ route('gestion-vehiculos.motivos.update', $motivo) }}">@csrf @method('PATCH')<div class="fleet-form-grid"><div class="fleet-field wide"><label>Nombre</label><input name="nombre" maxlength="200" required value="{{ $motivo->nombre }}"></div><div class="fleet-field"><label>Orden</label><input name="orden" type="number" min="0" max="9999" value="{{ $motivo->orden }}"></div><label class="fleet-checkbox"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($motivo->activo)> Disponible</label></div><div style="margin-top:.75rem"><button class="btn-premium" style="font-size:.78rem">Guardar cambios</button></div></form></details>@endif</td></tr>@empty<tr><td colspan="4" class="fleet-empty">No hay motivos cargados.</td></tr>@endforelse</tbody></table></div>
            </div>
        </details>
    </section>
    </div>
    <section id="historial" data-fleet-panel class="glass-card fleet-panel fleet-list">
        <details class="fleet-accordion" open>
            <summary><span class="fleet-accordion-title"><i class="bi bi-journal-check"></i><span><h3>Reservas gestionadas y actas</h3><p>Historial de reservas en uso, vencidas, devueltas o canceladas.</p></span></span><span class="fleet-accordion-meta">{{ $reservasGestionadas->count() }} registros</span></summary>
            <div class="fleet-accordion-body"><div class="op-list-filter" hidden></div><div class="fleet-table-wrap"><table class="fleet-table"><thead><tr><th>Código</th><th>Vehículo</th><th>Solicitante</th><th>Rango</th><th>Estado</th><th>Actas</th><th>Actualizado</th></tr></thead><tbody>@forelse($reservasGestionadas as $reserva)<tr><td><strong>{{ $reserva->codigo }}</strong><span class="fleet-muted">{{ $reserva->kizeo_data_id ? 'Kizeo '.$reserva->kizeo_data_id : 'Sin ficha Kizeo' }}</span></td><td>{{ $reserva->vehiculo?->patente }}<span class="fleet-muted">{{ $reserva->vehiculo?->nombre_operativo }}</span></td><td>{{ $reserva->solicitante_nombre }}<span class="fleet-muted">{{ $reserva->solicitante_email }}</span></td><td>{{ $reserva->inicio->format('d/m/Y H:i') }}<span class="fleet-muted">hasta {{ $reserva->termino->format('d/m/Y H:i') }}</span></td><td><span class="fleet-badge {{ $reserva->estado === 'CANCELADA' ? 'FUERA_SERVICIO' : ($reserva->estado === 'VENCIDA' ? 'MANTENIMIENTO' : '') }}">{{ \App\Models\ReservaVehiculo::ESTADOS[$reserva->estado] }}</span></td><td>@include('gestion_vehiculos._reserva_actas', ['reserva' => $reserva])</td><td>{{ $reserva->updated_at->format('d/m/Y H:i') }}</td></tr>@empty<tr><td colspan="7" class="fleet-empty">Aun no hay reservas gestionadas para mostrar.</td></tr>@endforelse</tbody></table></div></div>
        </details>
    </section>
</div>

@if($canCreate)
    <aside id="fleet-drawer-nueva-reserva" class="fleet-drawer" data-fleet-drawer aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="fleet-drawer-nueva-reserva-title" tabindex="-1">
        <header class="fleet-drawer-head"><div><span class="fleet-drawer-eyebrow">Nueva reserva</span><h3 id="fleet-drawer-nueva-reserva-title">Reservar a nombre de otra persona</h3><p>Completa los datos y el sistema avisará al solicitante.</p></div><button type="button" class="fleet-drawer-close" data-fleet-drawer-close aria-label="Cerrar panel"><span aria-hidden="true">×</span></button></header>
        <div class="fleet-drawer-body"><section class="fleet-drawer-section"><form method="POST" action="{{ route('gestion-vehiculos.reservas.store') }}" class="fleet-drawer-form">@csrf @include('gestion_vehiculos._reserva_form', ['reservaForm' => null, 'formPrefix' => 'nueva-reserva'])<div class="fleet-drawer-actions" style="margin-top:1rem"><button class="btn-premium"><i class="bi bi-calendar-plus"></i> Crear reserva y avisar</button><button type="button" class="btn-secondary" data-fleet-drawer-close>Cancelar</button></div></form></section></div>
    </aside>
@endif

@foreach($proximasReservas as $reserva)
    @php
        $actaKizeoCompletada = $reserva->tieneActaKizeoCompletada();
        $fichaKizeoPendiente = $reserva->tieneFichaKizeoPendiente();
        $puedeReprogramar = $canEdit
            && $reserva->estado === 'CONFIRMADA'
            && ! $actaKizeoCompletada && (!config('vehiculos_actas.enabled') || $reserva->actasSaep->isEmpty());
    @endphp
    <aside id="fleet-drawer-reserva-{{ $reserva->id }}" class="fleet-drawer" data-fleet-drawer aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="fleet-drawer-reserva-{{ $reserva->id }}-title" tabindex="-1">
        <header class="fleet-drawer-head"><div><span class="fleet-drawer-eyebrow">{{ $reserva->codigo }}</span><h3 id="fleet-drawer-reserva-{{ $reserva->id }}-title">Gestionar reserva</h3><p>{{ $reserva->vehiculo?->patente }} · {{ $reserva->solicitante_nombre }}</p></div><button type="button" class="fleet-drawer-close" data-fleet-drawer-close aria-label="Cerrar panel"><span aria-hidden="true">×</span></button></header>
        <div class="fleet-drawer-body">
            <div class="op-docs">@include('gestion_vehiculos._actas_saep', ['reserva' => $reserva])</div>
            <section class="fleet-drawer-section">
                <h4>Detalle de la reserva</h4>
                <dl class="fleet-drawer-summary"><div><dt>Vehículo</dt><dd>{{ $reserva->vehiculo?->patente }} · {{ $reserva->vehiculo?->nombre_operativo }}</dd></div><div><dt>Estado</dt><dd>{{ \App\Models\ReservaVehiculo::ESTADOS[$reserva->estado] }}</dd></div><div><dt>Inicio</dt><dd>{{ $reserva->inicio->format('d/m/Y H:i') }}</dd></div><div><dt>Término</dt><dd>{{ $reserva->termino->format('d/m/Y H:i') }}</dd></div><div><dt>Solicitante</dt><dd>{{ $reserva->solicitante_nombre }}<br>{{ $reserva->solicitante_email }}</dd></div><div><dt>Teléfono / pasajeros</dt><dd>{{ $reserva->solicitante_telefono ?: 'Sin teléfono' }}<br>{{ $reserva->pasajeros ?: 1 }} pasajero(s)</dd></div><div><dt>Destino</dt><dd>{{ $reserva->destino ?: 'Sin destino informado' }}</dd></div><div><dt>Motivo</dt><dd>{{ $reserva->motivo ?: 'Sin motivo informado' }}</dd></div><div><dt>Actas</dt><dd>@if(config("vehiculos_actas.enabled") && $reserva->actasSaep->isNotEmpty()){{ $reserva->actasSaep->map(fn ($acta) => ucfirst($acta->tipo)." · ".$acta->etiqueta_estado)->implode(" / ") }}@elseif($reserva->cierre_sin_inspeccion)<span class="fleet-badge off">Sin inspección de respaldo</span>@elseif($actaKizeoCompletada)<span class="fleet-badge"><i class="bi bi-file-earmark-check"></i>&nbsp; {{ $reserva->devuelta_at ? 'Devolución firmada' : 'Entrega firmada' }}</span>@elseif($fichaKizeoPendiente)<span class="fleet-badge off"><i class="bi bi-hourglass-split"></i>&nbsp; Ficha pendiente</span><br><span class="fleet-muted">Sin acta firmada</span>@else<span class="fleet-muted">Sin ficha preparada</span>@endif</dd></div></dl>
            </section>

            @include('gestion_vehiculos._cierre_sin_inspeccion', ['reserva' => $reserva])
            @if($canEdit && !config('vehiculos_actas.enabled'))
                <section class="fleet-drawer-section"><h4>Accion rápida: cambiar estado</h4><form method="POST" action="{{ route('gestion-vehiculos.reservas.update', $reserva) }}" class="fleet-drawer-actions">@csrf @method('PATCH')<select class="form-control" name="estado" aria-label="Estado de {{ $reserva->codigo }}">@foreach(\App\Models\ReservaVehiculo::ESTADOS as $value => $label)<option value="{{ $value }}" @selected($value === $reserva->estado)>{{ $label }}</option>@endforeach</select><button class="btn-premium"><i class="bi bi-check-lg"></i> Guardar estado</button></form></section>
            @endif

            @if(!config('vehiculos_actas.enabled') && $kizeoConfigurado && $canEdit && $reserva->estado === 'CONFIRMADA' && ! $reserva->kizeo_form_id && ! $reserva->kizeo_pushed_at && ! $reserva->kizeo_data_id)
                <section class="fleet-drawer-section"><h4>Accion rápida: preparar Kizeo</h4><p style="margin-bottom:.7rem">Prepara la ficha de entrega para Bodega; no entrega el vehiculo ni cambia el estado.</p><form method="POST" action="{{ route('gestion-vehiculos.reservas.kizeo', $reserva) }}" onsubmit="return confirm('Se preparara una ficha de entrega en Kizeo para Bodega. Esta accion no entrega el vehiculo ni cambia el estado. ¿Continuar?')"><input type="hidden" name="_token" value="{{ csrf_token() }}"><button class="btn-secondary"><i class="bi bi-clipboard-plus"></i> Preparar ficha Kizeo</button></form></section>
            @endif

            @if($fichaKizeoPendiente)
                <section class="fleet-drawer-section"><h4><i class="bi bi-hourglass-split"></i> Kizeo: ficha pendiente de completar</h4><p>SAEP aún no ha recibido un acta firmada, por lo que esta reserva se puede editar. Si cambias vehículo, fecha u horario, revisa esos datos en la ficha pendiente de Kizeo antes de completarla.</p></section>
            @endif

            @if($puedeReprogramar)
                <section class="fleet-drawer-section"><h4>Editar programacion</h4><p>Actualiza vehiculo, fecha, hora o solicitante. Se validará disponibilidad y margen operativo.</p><form method="POST" action="{{ route('gestion-vehiculos.reservas.programacion.update', $reserva) }}" class="fleet-drawer-form" style="margin-top:.85rem">@csrf @method('PUT') @include('gestion_vehiculos._reserva_form', ['reservaForm' => $reserva, 'formPrefix' => 'editar-reserva-'.$reserva->id])<div class="fleet-drawer-actions" style="margin-top:1rem"><button class="btn-premium"><i class="bi bi-save"></i> Guardar reprogramacion</button></div></form></section>
            @elseif($actaKizeoCompletada)
                <section class="fleet-drawer-section"><div class="fleet-drawer-lock"><i class="bi bi-shield-lock"></i><span>No se puede reprogramar: Kizeo ya registró un acta de entrega o devolución firmada para esta reserva, por lo que los datos se conservan como trazabilidad.</span></div></section>
            @endif

            @if($canDelete)
                <section class="fleet-drawer-section fleet-drawer-danger"><h4>Eliminar reserva</h4><p style="margin-bottom:.7rem">Solo se pueden eliminar reservas sin inspecciones ni actas asociadas. También se eliminará su evento de Outlook. Esta acción no se puede deshacer.</p><form method="POST" action="{{ route('gestion-vehiculos.reservas.destroy', $reserva) }}" data-fleet-delete-form>@csrf @method('DELETE')<button type="button" class="fleet-manage-button" data-fleet-delete-reveal><i class="bi bi-trash3"></i> Eliminar reserva</button><div class="fleet-delete-confirm" data-fleet-delete-confirm hidden><span>Confirma que quieres eliminar definitivamente {{ $reserva->codigo }}.</span><button type="submit" class="fleet-manage-button"><i class="bi bi-trash3"></i> Confirmar eliminación</button><button type="button" class="btn-secondary" data-fleet-delete-cancel>Cancelar</button></div></form></section>
            @endif
        </div>
    </aside>
@endforeach
<div class="fleet-drawer-backdrop" data-fleet-drawer-backdrop aria-hidden="true"></div>
@endsection

@push('scripts')
<script defer src="{{ asset('js/bodega-reservas.js') }}?v=20261217"></script>
<script>
    document.querySelectorAll('[data-requester-picker]').forEach((picker) => {
        const select = picker.querySelector('[data-requester-select]');
        const name = picker.querySelector('[data-requester-name]');
        const email = picker.querySelector('[data-requester-email]');
        select?.addEventListener('change', () => {
            const option = select.selectedOptions[0];
            if (!option?.value) return;
            if (name) name.value = option.dataset.name || '';
            if (email) email.value = option.dataset.email || '';
        });
    });
    document.querySelectorAll('[data-fleet-destination-select]').forEach((select) => {
        const label = select.querySelector('[data-fleet-destination-label]');
        const checks = Array.from(select.querySelectorAll('[data-fleet-destination-check]'));
        const search = select.querySelector('[data-fleet-destination-search]');
        const options = Array.from(select.querySelectorAll('[data-fleet-destination-option]'));
        const syncLabel = () => { const amount = checks.filter((check) => check.checked).length; if (label) label.textContent = amount ? amount + ' centro(s) seleccionado(s)' : 'Selecciona uno o mas centros'; };
        checks.forEach((check) => check.addEventListener('change', syncLabel));
        search?.addEventListener('input', () => { const query = search.value.trim().toLocaleLowerCase('es'); options.forEach((option) => { option.hidden = query !== '' && !option.innerText.toLocaleLowerCase('es').includes(query); }); });
        syncLabel();
    });

    const fleetDrawerBackdrop = document.querySelector('[data-fleet-drawer-backdrop]');
    let fleetDrawerActive = null;
    let fleetDrawerTrigger = null;
    const openFleetDrawer = (drawer, trigger = null) => {
        if (!drawer) return;
        if (fleetDrawerActive && fleetDrawerActive !== drawer) {
            fleetDrawerActive.classList.remove('is-open');
            fleetDrawerActive.setAttribute('aria-hidden', 'true');
        }
        fleetDrawerActive = drawer;
        fleetDrawerTrigger = trigger;
        drawer.setAttribute('aria-hidden', 'false');
        drawer.classList.add('is-open');
        fleetDrawerBackdrop?.classList.add('is-open');
        document.body.classList.add('fleet-drawer-open');
        drawer.querySelector('.fleet-drawer-body')?.scrollTo(0, 0);
        window.setTimeout(() => {
            if (fleetDrawerActive === drawer) drawer.querySelector('[data-fleet-drawer-close]')?.focus({ preventScroll: true });
        }, 120);
    };
    const closeFleetDrawer = () => {
        if (!fleetDrawerActive) return;
        fleetDrawerActive.classList.remove('is-open');
        fleetDrawerActive.setAttribute('aria-hidden', 'true');
        fleetDrawerBackdrop?.classList.remove('is-open');
        document.body.classList.remove('fleet-drawer-open');
        fleetDrawerTrigger?.focus();
        fleetDrawerActive = null;
        fleetDrawerTrigger = null;
    };
    document.querySelectorAll('[data-fleet-drawer-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const drawer = document.getElementById('fleet-drawer-' + trigger.dataset.fleetDrawerOpen);
            openFleetDrawer(drawer, trigger);
        });
    });
    document.querySelectorAll('[data-fleet-drawer-close]').forEach((button) => button.addEventListener('click', closeFleetDrawer));
    fleetDrawerBackdrop?.addEventListener('click', closeFleetDrawer);
    document.addEventListener('keydown', (event) => {
        if (!fleetDrawerActive) return;
        if (event.key === 'Escape') closeFleetDrawer();
        if (event.key !== 'Tab') return;
        const items = [...fleetDrawerActive.querySelectorAll('a[href],button,input,select,textarea,summary')]
            .filter(item => !item.disabled && item.getClientRects().length);
        const first = items[0], last = items.at(-1);
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
    document.querySelectorAll('[data-fleet-delete-form]').forEach((form) => {
        const reveal = form.querySelector('[data-fleet-delete-reveal]');
        const confirmation = form.querySelector('[data-fleet-delete-confirm]');
        const cancel = form.querySelector('[data-fleet-delete-cancel]');
        reveal?.addEventListener('click', () => { reveal.hidden = true; confirmation.hidden = false; confirmation.querySelector('button[type="submit"]')?.focus(); });
        cancel?.addEventListener('click', () => { confirmation.hidden = true; reveal.hidden = false; reveal.focus(); });
    });
    const fleetDrawerToRestore = @json(session('fleet_drawer'));
    if (fleetDrawerToRestore) {
        openFleetDrawer(document.getElementById('fleet-drawer-' + fleetDrawerToRestore));
    }
</script>
@endpush
