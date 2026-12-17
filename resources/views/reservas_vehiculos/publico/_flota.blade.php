<div class="rv-head">
    <h2 class="rv-step"><span aria-hidden="true">2</span>Vehículos disponibles</h2>
    @if($consultaDisponibilidad)<span class="rv-total">{{ $vehiculos->count() }} de {{ $vehiculos->count()+count($bloqueos) }}</span>@endif
</div>
@if($consultaDisponibilidad)
    <p class="rv-caption">{{ $modalidad === 'semana' ? $inicio->format('d/m').' al '.$termino->format('d/m/Y').' · 08:00 a 17:00 cada día' : $inicio->format('d/m/Y · H:i').' a '.$termino->format('H:i') }}</p>
    <div class="rv-fleet">
    @forelse($vehiculos as $auto)
        <button class="rv-car" type="button" data-car="{{ $auto->id }}" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10l2-5h14l2 5v9h-3v-2H6v2H3zM3 10h18M5 13h3m8 0h3"/></svg>
            <span><strong>{{ $auto->nombre_operativo }}</strong><small><b class="rv-plate">{{ $auto->patente }}</b> · {{ $auto->capacidad ? $auto->capacidad.' personas' : $auto->tipo }}</small>
                @if($auto->retorno_pendiente)<small class="rv-pending">Bodega debe verificar el retorno anterior antes de entregar.</small>@endif
            </span>
        </button>
    @empty
        <p class="rv-notice">No hay vehículos disponibles para {{ $modalidad === 'semana' ? 'las cinco jornadas' : 'este horario' }}. Prueba otro tramo o consulta con Bodega.</p>
    @endforelse
    </div>
    @if($bloqueos)
        <details class="rv-blocks" @if(!$vehiculos->count()) open @endif>
            <summary>Bloqueos del rango consultado ({{ count($bloqueos) }})</summary>
            @foreach($bloqueos as $item)
                <div class="rv-notice"><strong>{{ $item['patente'] }} · {{ $item['motivo'] }}</strong>
                    <small>Reserva del {{ $item['ocupado'] }}@if($modalidad === 'semana') · Primer cruce el {{ $item['dia'] }}@endif</small>
                    @if($item['alternativa'])
                        <button type="button" data-slot="{{ implode(',', $item['alternativa']) }}">Consultar {{ implode(' – ', $item['alternativa']) }} →</button>
                    @endif
                </div>
            @endforeach
        </details>
    @else
        <small class="rv-caption">Bloqueos del rango consultado · Ninguno</small>
    @endif
@endif
