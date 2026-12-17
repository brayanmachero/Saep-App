<section id="retornos-central" data-fleet-panel class="glass-card fleet-panel">
    <details class="fleet-accordion" open>
        <summary>
            <span class="fleet-accordion-title"><i class="bi bi-arrow-return-left"></i>
                <span><h3>Retornos a Central</h3><p>Vehículos en uso, devoluciones de hoy y pendientes de verificación.</p></span>
            </span>
            <span class="fleet-accordion-meta">{{ $retornos->where('estado','!=','DEVUELTA')->count() }} por revisar</span>
        </summary>
        <div class="fleet-accordion-body">
            <p class="fleet-note">Verifica la recepción física en Central antes de entregar nuevamente el vehículo. Un plazo vencido no confirma la devolución.</p>
            <div class="op-list-filter" hidden></div>
            <div class="return-grid">
                @forelse($retornos as $r)
                    @php
                        $retraso = $r->eventos->first(fn ($e) => ($e->cambios['tipo'] ?? null)==='RETRASO_DEVOLUCION');
                        $estimada = $retraso?->cambios['fecha_estimada_devolucion'] ?? null;
                        $aviso = $r->eventos->first();
                        [$estadoRetorno, $estilo] = match (true) {
                            $r->estado==='DEVUELTA' => ['Devuelto en Central', 'recibido'],
                            !$r->entregada_at && $r->estado!=='EN_USO' => ['Sin entrega registrada','revisar'],
                            $r->termino->lte(now()) => ['Retorno vencido','vencido'],
                            $estimada && $estimada > $r->termino->toDateTimeString() => ['Retraso informado', 'revisar'],
                            $r->termino->lte(now()->addMinutes(30)) => ['Próximo a devolver','revisar'],
                            default => ['En uso','uso'],
                        };
                    @endphp
                    <div class="return-row" data-return="{{ $estilo }}">
                        <div><strong>{{ $r->vehiculo?->patente }} · {{ $r->solicitante_nombre }}</strong>
                            <small>{{ $r->codigo }} · Retorno {{ $r->termino->format('d/m H:i') }}</small>
                        </div>
                        <div><span class="return-badge {{ $estilo }}">{{ $estadoRetorno }}</span>
                            @if($r->devuelta_at)<small>Recibido {{ $r->devuelta_at->format('d/m H:i') }}</small>
                            @elseif($estimada)<small>Llegada informada {{ \Illuminate\Support\Carbon::parse($estimada)->format('d/m H:i') }}</small>@endif
                        </div>
                        <div>
                            @if(!$r->devuelta_at && $aviso)
                                <small>{{ $aviso->resumen }}</small>
                                @if($aviso->aviso_estado)<small>Correo · {{ ['PENDIENTE'=>'Pendiente de reintento','ENVIADO'=>'Enviado','SIN_GESTORES'=>'Sin destinatarios de Bodega','SUPERADO'=>'Sin vigencia'][$aviso->aviso_estado] }}</small>@endif
                            @endif
                        </div>
                        @if(!$r->devuelta_at && ($canEdit || $canDelete))
                            <button type="button" class="fleet-manage-button" data-fleet-drawer-open="reserva-{{ $r->id }}" aria-controls="fleet-drawer-reserva-{{ $r->id }}">Gestionar</button>
                        @endif
                    </div>
                @empty
                    <p>Sin retornos por revisar ni devoluciones registradas hoy.</p>
                @endforelse
            </div>
        </div>
    </details>
</section>
<style>
.return-grid{max-height:390px;overflow:auto}
.return-row{display:grid;grid-template-columns:1.2fr 1fr 1.2fr 105px;align-items:center;gap:12px;padding:14px 4px;border-top:1px solid var(--border-color,#dae2ef);font-size:.88rem}
.return-row small{display:block;color:var(--text-muted);margin-top:5px}
.return-badge{display:inline-block;padding:4px 9px;border-radius:14px;font-weight:650;background:#eaf1ff;color:#204a91;font-size:.8rem}
.return-badge.revisar{background:#fff0d8;color:#8a4509}
.return-badge.vencido{background:#ffe6e6;color:#a51e1e}
.return-badge.recibido{background:#def6ea;color:#106447}
@media(max-width:760px){.return-row{grid-template-columns:1fr;gap:8px}.return-grid{max-height:60vh}}
</style>
