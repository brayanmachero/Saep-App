@if($reserva->cierre_sin_inspeccion)
<section class="fleet-drawer-section">
    <h4>Devuelta · Sin inspección de respaldo</h4>
    <p>Este cierre confirma la recepción del vehículo. No acredita su estado ni reemplaza una inspección o un acta firmada.</p>
    <dl class="fleet-drawer-summary">
        <div><dt>Devolución real</dt><dd>{{ $reserva->devuelta_at?->format('d/m/Y H:i') }}</dd></div>
        <div><dt>Registrado por</dt><dd>{{ $reserva->cierre_sin_inspeccion['nombre'] }}</dd></div>
        <div><dt>Fecha de registro</dt><dd>{{ \Illuminate\Support\Carbon::parse($reserva->cierre_sin_inspeccion['registrado_at'])->format('d/m/Y H:i') }}</dd></div>
    </dl>
    <p style="white-space:pre-line"><strong>Motivo:</strong> {{ $reserva->cierre_sin_inspeccion['motivo'] }}</p>
</section>
@elseif(auth()->user()->puedeCerrarVehiculoSinInspeccion() && in_array($reserva->estado, ['CONFIRMADA','EN_USO','VENCIDA']) && !$reserva->devuelta_at && $reserva->inicio->isPast())
<section class="fleet-drawer-section">
    <details><summary style="cursor:pointer;font-weight:700;padding:12px 0">Registrar devolución sin inspección</summary>
    <p>Solo para un vehículo que Bodega ya recibió. La reserva quedará Devuelta con la advertencia «Sin inspección de respaldo». Se conservarán los documentos existentes y no se generarán firmas ni fotos.</p>
    <form method="POST" action="{{ route('gestion-vehiculos.reservas.cierre-sin-inspeccion', $reserva) }}" class="fleet-drawer-form">
        @csrf
        <div class="fleet-field"><label for="cierre-fecha-{{ $reserva->id }}">Fecha y hora real de devolución</label>
        <input id="cierre-fecha-{{ $reserva->id }}" type="datetime-local" name="fecha_devolucion" required min="{{ ($reserva->entregada_at ?: $reserva->inicio)->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}"></div>
        <div class="fleet-field"><label for="cierre-motivo-{{ $reserva->id }}">Motivo de la falta de inspección</label>
        <textarea id="cierre-motivo-{{ $reserva->id }}" name="motivo" required minlength="10" maxlength="2000" placeholder="Explica por qué no se pudo realizar la inspección."></textarea></div>
        <label style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="confirmacion" value="1" required><span>Confirmo que Bodega recibió el vehículo en la fecha indicada y que no se cuenta con inspección de devolución.</span></label>
        <button type="submit" class="btn-premium">Confirmar devolución sin inspección</button>
    </form></details>
</section>
@endif
