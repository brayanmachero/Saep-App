<section class="vr-card rv-planner" id="rv-period" data-url="{{ route('reservas-vehiculos.inicio') }}"
    data-min="{{ $minimoInicioInput }}" data-mode="{{ $modalidad }}" data-duration="{{ $duracionReservaPredeterminadaMinutos }}">
    <h2 class="rv-step"><span aria-hidden="true">1</span>Fecha y horario</h2>
    <div class="rv-tabs">
        <button type="button" data-mode="dia" aria-pressed="{{ $modalidad==='dia'?'true':'false' }}">Por horario</button>
        <button type="button" data-mode="semana" aria-pressed="{{ $modalidad==='semana'?'true':'false' }}">Semana completa</button>
    </div>
    <div class="rv-head"><label for="rv-day">Fecha de salida</label><small>Hora de Chile</small></div>
    <input id="rv-day" type="date" min="{{ substr($minimoInicioInput,0,10) }}" value="{{ substr($inicioInput,0,10) }}" required>
    <div class="rv-days" id="rv-days"></div>
    <div class="rv-hours" id="rv-hours">
        <label>Salida<select id="vr-inicio" data-time="{{ substr($inicioInput,11,5) }}"></select></label>
        <label>Retorno a Central<select id="vr-termino" data-time="{{ substr($terminoInput,11,5) }}"></select></label>
    </div>
    <p id="rv-week" hidden></p>
    <div class="rv-policy">
        <small class="rv-caption">{{ $mensajeCortePortal }}</small>
        <small class="rv-caption">Margen entre reservas de {{ $margenReservaMinutos }} minutos.</small>
    </div>
    @if($rangoPredeterminado)<small id="rv-initial">Franja inicial sugerida</small>@endif
    <noscript>Activa JavaScript para consultar y confirmar el horario.</noscript>
</section>
<section class="vr-card rv-results">
    <div id="rv-message" role="status"></div>
    <button type="button" id="rv-retry" hidden>Volver a consultar</button>
    <div id="rv-options">@include('reservas_vehiculos.publico._flota')</div>
</section>
