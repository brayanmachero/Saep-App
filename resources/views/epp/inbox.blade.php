@extends('layouts.app')
@section('title', 'Solicitudes de EPP')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/epp-inbox.css') }}?v=20261120">
<link rel="stylesheet" href="{{ asset('css/epp-gestion.css') }}?v=20261216">
@endpush
@section('content')
<div class="epp-inbox warehouse-orders">
    <header class="epp-heading">
        <div><p>Bodega SAEP</p><h2>Pedidos recibidos</h2></div>
        <div class="wh-actions">
            @if(auth()->user()->tieneAcceso('inventario_bodega'))
            <a class="epp-action" href="{{ route('inventario-bodega.epp.matriz') }}">Matriz por centro</a>
            @endif
            <a class="epp-action wh-primary" href="{{ route('epp.portal') }}">Abrir formulario ↗</a>
        </div>
    </header>
    <div class="wh-controls">
        <form class="wh-filter" action="{{ route('inventario-bodega.epp.index') }}">
            <label>Mes de recepción
                <select name="mes" required>
                    @foreach($months as $value=>$month)
                        <option value="{{ $value }}" @selected($value===$filters['mes'])>{{ $month }}</option>
                    @endforeach
                </select>
            </label>
            <label>Buscar pedido<input type="search" name="buscar" maxlength="150" placeholder="Número, centro, nombre o correo" value="{{ $filters['buscar'] ?? '' }}"></label>
            <input type="hidden" name="estado" value="{{ $filters['estado'] }}">
            <button class="epp-action">Filtrar</button>
            @if(filled($filters['buscar'] ?? null) || $filters['mes']!==now()->format('Y-m'))
                <a class="wh-clear" href="{{ route('inventario-bodega.epp.index') }}">Restablecer</a>
            @endif
        </form>
        <nav class="wh-stats" aria-label="Estado de las solicitudes">
            @foreach(['pendientes'=>'Pendientes','gestion'=>'En gestión','completadas'=>'Completadas','todas'=>'Todas'] as $key=>$label)
                <a class="wh-{{ $key }}" href="{{ route('inventario-bodega.epp.index', array_merge($filters, ['estado'=>$key])) }}" @if($filters['estado']===$key) aria-current="page" @endif>
                    <span>{{ $label }}</span><b>{{ $counts[$key] }}</b>
                </a>
            @endforeach
        </nav>
    </div>
    @if($backlog->isNotEmpty())
        <aside class="wh-backlog">
            <div><strong>Pedidos abiertos de meses anteriores</strong><small>Incluye todos los centros y se cuenta por separado del mes seleccionado.</small></div>
            <div class="wh-actions">
            @foreach($backlog as $row)
                @foreach(['pendientes'=>'pendientes','gestion'=>'en gestión'] as $key=>$label)
                    @if($row->$key)
                        <a href="{{ route('inventario-bodega.epp.index',['mes'=>$row->periodo,'estado'=>$key]) }}">{{ $months[$row->periodo] }} · {{ $row->$key }} {{ $row->$key == 1 && $key==='pendientes' ? 'pendiente' : $label }} →</a>
                    @endif
                @endforeach
            @endforeach
            </div>
        </aside>
    @endif
    @if(session('epp_status'))<p role="status">{{ session('epp_status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <div class="wh-list">
    <div class="wh-list-heading"><h3>{{ $months[$filters['mes']] }}</h3><span>{{ $requests->total() }} {{ $requests->total()===1 ? 'solicitud' : 'solicitudes' }}</span></div>
    @if($requests->isNotEmpty())
        <div class="wh-columns" aria-hidden="true"><span>Pedido</span><span>Centro y solicitante</span><span>Detalle</span><span>Stock central</span><span>Estado</span><span></span></div>
    @endif
    @forelse($requests as $r)
        <button type="button" class="wh-row" data-epp-panel="pedido-{{ $r->id }}" aria-haspopup="dialog">
            <span><strong>#{{ $r->id }}</strong><small>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y') }}</small></span>
            <span class="wh-who"><strong>{{ $r->centro }}</strong><small>{{ $r->nombre }}</small></span>
            <span>{{ count($r->items) }} {{ count($r->items)===1 ? 'artículo' : 'artículos' }}<small>{{ $r->demand->sum() }} {{ $r->demand->sum() === 1 ? 'unidad' : 'unidades' }}{{ $r->insumos ? ' + insumos' : '' }}</small></span>
            <span>
                @if($r->completada_en) <small>Gestión cerrada</small>
                @elseif(!$r->items) <small>Solo insumos</small>
                @elseif(!$central) <small>Sin ubicación</small>
                @elseif($r->faltantes) <span class="epp-warn">{{ $r->faltantes == 1 ? 'Falta 1 ud.' : 'Faltan '.$r->faltantes.' uds.' }}</span>
                @else <span class="epp-ok">Disponible</span> @endif
                @if($r->insumos && $r->items && !$r->completada_en)<small>Revisar insumos</small>@endif
            </span>
            <span><span class="wh-state {{ $r->completada_en ? 'wh-completadas' : ($r->events ? 'wh-gestion' : 'wh-pendientes') }}">{{ $r->estado }}</span>@if($r->pending)<small>Esperando respuesta</small>@endif</span>
            <span class="wh-view">{{ $r->completada_en || !auth()->user()->tieneAcceso('solicitudes_epp','puede_editar') ? 'Ver detalle' : 'Gestionar' }} →</span>
        </button>
        <dialog class="epp-panel" id="pedido-{{ $r->id }}" aria-labelledby="titulo-{{ $r->id }}" data-open="{{ request('pedido') == $r->id ? '1' : '0' }}">
            <header><img class="epp-brand" src="{{ asset('brand/wp/Logo_Saep.svg') }}" alt="SAEP"><h2 id="titulo-{{ $r->id }}">Pedido #{{ $r->id }}</h2><button type="button" data-close aria-label="Cerrar detalle">Cerrar ×</button></header>
            <div><div class="epp-order-summary"><strong>{{ $r->centro }}</strong><span>{{ $r->estado }}</span></div>
            <div class="wh-meta">
                <div><small>Solicitante</small><strong>{{ $r->nombre }}</strong><small>{{ $r->email }}</small></div>
                <div><small>Recibido</small>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y · H:i') }}</div>
                <div><small>Mes solicitado</small>{{ ucfirst(\Illuminate\Support\Carbon::parse($r->mes.'-01')->locale('es')->translatedFormat('F Y')) }}</div>
            </div>
            @if($r->pending)<p class="epp-warn">Se espera la respuesta del solicitante al reemplazo propuesto.</p>@endif
            @php($canManage = !$r->completada_en && auth()->user()->tieneAcceso('solicitudes_epp','puede_editar'))
            @if($r->items)
                <div class="epp-scroll"><table>
                    <caption>Disponibilidad actual en Sede Central SAEP</caption>
                    <thead><tr><th>Artículo / talla</th><th>Pedido</th><th>Stock actual</th><th>Cobertura</th></tr></thead>
                    <tbody>@foreach($r->items as $line => $item)
                        @php($balance = (float) $stock->get($item['id'], 0))
                        @php($needed = $r->demand[$item['id']])
                        @php($missing = $needed - max(0, $balance))
                        <tr class="wh-item"><td><strong>{{ $item['nombre'] }}</strong><small>{{ $item['talla'] }}</small></td>
                            <td data-label="Pedido">@if($canManage && !$r->pending)
                                <input class="epp-quantity" form="gestion-{{ $r->id }}" aria-label="Cantidad de {{ $item['nombre'] }} {{ $item['talla'] }}" type="number" min="1" max="99999" step="1" required name="cantidades[{{ $line }}]" value="{{ $item['cantidad'] }}">
                                @else {{ $item['cantidad'] }} @endif</td><td data-label="Stock actual">{{ $central ? $balance : '—' }}</td>
                            <td data-label="Cobertura"><span class="{{ $central && $balance >= $needed ? 'epp-ok' : 'epp-warn' }}">{{ !$central ? 'Sin ubicación activa' : ($missing <= 0 ? 'Disponible' : ($missing == 1 ? 'Falta 1' : 'Faltan '.$missing)) }}</span></td></tr>
                        @if(!isset($r->pending[$line]) && $central && !$r->completada_en && $balance < $needed && auth()->user()->tieneAcceso('solicitudes_epp','puede_editar'))
                            <tr><td colspan="4">
                            @if(!empty($r->options[$line]))
                                <form class="epp-replace" method="post" action="{{ route('inventario-bodega.epp.substitute', ['pedido'=>$r->id, 'mes'=>$filters['mes']]) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="linea" value="{{ $line }}">
                                    <input type="hidden" name="actual" value="{{ $item['id'] }}">
                                    <fieldset><legend>Alternativa con stock</legend>
                                        <details class="epp-picker">
                                            <summary><span data-picked>Selecciona artículo y talla</span></summary>
                                            <div class="epp-options">
                                                @foreach($r->options[$line] as $variant)
                                                    <label class="epp-option">
                                                        <input required type="radio" name="reemplazo" value="{{ $variant->id }}">
                                                        <span data-option>{{ $variant->producto->nombre }}@if(filled($variant->talla)) · Talla {{ $variant->talla }}@endif</span>
                                                        <small>Stock {{ (float)$variant->stock_actual }}</small>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </details>
                                    </fieldset>
                                    <button type="submit" class="epp-action">Proponer reemplazo</button>
                                </form>
                            @else Sin alternativas con stock suficiente para esta cantidad.
                            @endif
                            </td></tr>
                        @endif
                    @endforeach</tbody>
                </table></div>
            @endif
            @if($r->insumos)<p><strong>Insumos fuera del catálogo</strong> · {{ $r->insumos }}</p>@endif
            @if($canManage)
                <form id="gestion-{{ $r->id }}" class="epp-management" method="post" action="{{ route('inventario-bodega.epp.manage', ['pedido'=>$r->id, 'mes'=>$filters['mes']]) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="revision" value="{{ count($r->events) }}">
                    <label for="observacion-{{ $r->id }}">Observación de Bodega para el solicitante</label>
                    <textarea id="observacion-{{ $r->id }}" name="observacion" rows="3" maxlength="3000" placeholder="Indica los ajustes o instrucciones para este pedido."></textarea>
                    <p>Los cambios y la observación se guardarán en el historial y se enviarán por correo al solicitante.</p>
                    @if($r->pending)<p>Las cantidades se podrán editar cuando se respondan los reemplazos pendientes.</p>@endif
                    <button class="epp-action">Guardar cantidades y observación</button>
                </form>
            @endif
            <section class="wh-events">
                <h3>Seguimiento del pedido</h3>
                @include('epp.progress',['internal'=>true])
            </section>
            @if(!$r->pending && !$r->completada_en && auth()->user()->tieneAcceso('solicitudes_epp','puede_editar'))
                <form class="wh-complete" method="post" action="{{ route('inventario-bodega.epp.complete', $r->id) }}">@csrf @method('PATCH')
                    <p>Completa la solicitud cuando hayas terminado su gestión. La salida de stock se registra en Inventario.</p>
                    <button class="epp-action">Marcar como completada</button>
                </form>
            @endif
            </div>
        </dialog>
    @empty
        <div class="wh-blank">
            <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M3 7l9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5"/></svg>
            @if($counts['todas'])
                <h4>No hay solicitudes en este estado</h4>
                <a href="{{ route('inventario-bodega.epp.index',array_merge($filters,['estado'=>'todas'])) }}">Ver todas las solicitudes del mes →</a>
            @elseif(filled($filters['buscar'] ?? null))
                <h4>Sin coincidencias para «{{ $filters['buscar'] }}»</h4>
                <a href="{{ route('inventario-bodega.epp.index',['mes'=>$filters['mes'],'estado'=>'todas']) }}">Quitar búsqueda y ver el mes →</a>
            @else
                <h4>No se recibieron solicitudes en {{ mb_strtolower($months[$filters['mes']]) }}</h4>
                <p>Los pedidos se agrupan por fecha de recepción, aunque se soliciten para otro mes.</p>
            @endif
        </div>
    @endforelse
    </div>
    {{ $requests->links() }}
</div>
<script defer src="{{ asset('js/epp-inbox.js') }}?v=20261216"></script>
@endsection
