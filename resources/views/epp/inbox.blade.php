@extends('layouts.app')
@section('title', 'Solicitudes de EPP')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/epp-inbox.css') }}?v=20261120">
@endpush
@section('content')
<div class="epp-inbox">
    <header class="epp-heading">
        <div><p>Bodega SAEP</p><h2>Pedidos recibidos</h2></div>
        @if(auth()->user()->tieneAcceso('inventario_bodega'))
        <a class="epp-action" href="{{ route('inventario-bodega.epp.matriz') }}">Matriz por centro</a>
        @endif
        <a class="epp-action" href="{{ route('epp.portal') }}">Abrir formulario de solicitud ↗</a>
    </header>
    <form class="epp-filters" action="{{ route('inventario-bodega.epp.index') }}">
        <label>Mes de recepción<input type="month" required name="mes" value="{{ $filters['mes'] }}"></label>
        <label>Buscar pedido<input type="search" name="buscar" maxlength="150" placeholder="Número, centro, nombre o correo" value="{{ $filters['buscar'] ?? '' }}"></label>
        <input type="hidden" name="estado" value="{{ $filters['estado'] }}">
        <button class="epp-action">Filtrar</button>
    </form>
    <nav class="epp-tabs" aria-label="Estado de las solicitudes">
        @foreach(['pendientes'=>'Pendientes','gestion'=>'En gestión','completadas'=>'Completadas','todas'=>'Todas'] as $key=>$label)
            <a href="{{ route('inventario-bodega.epp.index', array_merge($filters, ['estado'=>$key])) }}" @if($filters['estado']===$key) aria-current="page" @endif>{{ $label }} <b>{{ $counts[$key] }}</b></a>
        @endforeach
    </nav>
    @if(session('epp_status'))<p role="status">{{ session('epp_status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @forelse($requests as $r)
        <button type="button" class="epp-request epp-open" data-epp-panel="pedido-{{ $r->id }}" aria-haspopup="dialog">
            <span><strong>Pedido #{{ $r->id }} · {{ $r->centro }}</strong><small>{{ $r->nombre }} · {{ \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y') }}</small></span>
            <span>{{ $r->estado }}　›</span>
        </button>
        <dialog class="epp-panel" id="pedido-{{ $r->id }}" aria-labelledby="titulo-{{ $r->id }}" data-open="{{ request('pedido') == $r->id ? '1' : '0' }}">
            <header><img class="epp-brand" src="{{ asset('brand/wp/Logo_Saep.svg') }}" alt="SAEP"><h2 id="titulo-{{ $r->id }}">Pedido #{{ $r->id }}</h2><button type="button" data-close aria-label="Cerrar detalle">Cerrar ×</button></header>
            <div><div class="epp-order-summary"><strong>{{ $r->centro }}</strong><span>{{ $r->estado }}</span></div>
            <p>{{ $r->nombre }} · {{ $r->email }}<br>Mes solicitado {{ $r->mes }}</p>
            @php($canManage = !$r->completada_en && auth()->user()->tieneAcceso('solicitudes_epp','puede_editar'))
            @if($r->items)
                <div class="epp-scroll"><table>
                    <caption>Disponibilidad actual en Sede Central SAEP</caption>
                    <thead><tr><th>Artículo / talla</th><th>Pedido</th><th>Stock actual</th><th>Cobertura</th></tr></thead>
                    <tbody>@foreach($r->items as $line => $item)
                        @php($balance = (float) $stock->get($item['id'], 0))
                        @php($needed = $r->demand[$item['id']])
                        <tr><td><strong>{{ $item['nombre'] }}</strong><small>{{ $item['talla'] }}</small></td>
                            <td>@if($canManage && !$r->pending)
                                <input class="epp-quantity" form="gestion-{{ $r->id }}" aria-label="Cantidad de {{ $item['nombre'] }} {{ $item['talla'] }}" type="number" min="1" max="99999" step="1" required name="cantidades[{{ $line }}]" value="{{ $item['cantidad'] }}">
                                @else {{ $item['cantidad'] }} @endif</td><td>{{ $central ? $balance : '—' }}</td>
                            <td><span class="{{ $central && $balance >= $needed ? 'epp-ok' : 'epp-warn' }}">{{ !$central ? 'Sin ubicación activa' : ($balance >= $needed ? 'Disponible' : 'Faltan '.($needed - max(0, $balance))) }}</span></td></tr>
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
            @include('epp.timeline')
            @if(!$r->pending && !$r->completada_en && auth()->user()->tieneAcceso('solicitudes_epp','puede_editar'))
                <form method="post" action="{{ route('inventario-bodega.epp.complete', $r->id) }}">@csrf @method('PATCH')
                    <p>Completa la solicitud cuando hayas terminado su gestión. La salida de stock se registra en Inventario.</p>
                    <button class="epp-action">Marcar como completada</button>
                </form>
            @endif
            </div>
        </dialog>
    @empty
        <div class="epp-empty"><h3>No hay pedidos con estos filtros</h3><p>Prueba otro mes o revisa las demás categorías.</p></div>
    @endforelse
    {{ $requests->links() }}
</div>
<script defer src="{{ asset('js/epp-inbox.js') }}?v=20261120"></script>
@endsection
