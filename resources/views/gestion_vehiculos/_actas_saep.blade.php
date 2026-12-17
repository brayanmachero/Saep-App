@if($reserva->cierre_sin_inspeccion)<span class="fleet-badge off">Sin inspección de respaldo</span>@endif
@if(config('vehiculos_actas.enabled'))
    @php $actasLocales = $reserva->actasSaep; $entregaLocal = $actasLocales->firstWhere('tipo', 'entrega'); $devolucionLocal = $actasLocales->firstWhere('tipo', 'devolucion'); @endphp
    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">
        @if($actasLocales->isEmpty() && ($reserva->estado === 'EN_USO' || ($reserva->estado === 'VENCIDA' && $reserva->entregada_at)))
            <span class="fleet-badge off">Entrega anterior · devolución por flujo existente</span>
        @endif
        @foreach($actasLocales as $actaLocal)
            <a class="fleet-badge {{ $actaLocal->estado === 'FIRMADA' ? '' : 'off' }}" style="text-decoration:none" href="{{ $actaLocal->estado === 'BORRADOR' && !$reserva->cierre_sin_inspeccion && auth()->user()->tieneAcceso('gestion_vehiculos','puede_editar') ? route('vehiculos-actas.editar', [$reserva, $actaLocal->tipo]) : route('vehiculos-actas.show', $actaLocal) }}">{{ ucfirst($actaLocal->tipo) }} · {{ $actaLocal->etiqueta_estado }}</a>
        @endforeach
        @if(auth()->user()->tieneAcceso('gestion_vehiculos','puede_editar'))
            @if(!$entregaLocal && in_array($reserva->estado, ['CONFIRMADA', 'VENCIDA']) && !$reserva->entregada_at && !$reserva->devuelta_at)
                <a class="fleet-badge" style="text-decoration:none;background:#fff0e7;color:#a34522" href="{{ route('vehiculos-actas.editar', [$reserva, 'entrega']) }}" aria-label="Inspección y firma de entrega">{{ ($compacta ?? false) ? 'Firmar entrega' : '✎ Inspección y firma de entrega' }}</a>
            @elseif($entregaLocal?->estado === 'FIRMADA' && !$devolucionLocal && in_array($reserva->estado,['EN_USO','VENCIDA']))
                <a class="fleet-badge" style="text-decoration:none;background:#fff0e7;color:#a34522" href="{{ route('vehiculos-actas.editar', [$reserva, 'devolucion']) }}">Registrar devolución</a>
            @endif
        @endif
    </div>
@endif
