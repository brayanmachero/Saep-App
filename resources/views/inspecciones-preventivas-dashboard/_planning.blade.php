<section class="glass-card insp-card insp-planning" aria-labelledby="insp-plan-title">
    <h3 id="insp-plan-title"><i class="bi bi-buildings" aria-hidden="true"></i> Planificación por centro</h3>
    @if($analytics['planificacion_centros'])
        @php($maxCenter = max($analytics['centros']))
        <div class="insp-trend-legend">
            @foreach($planningLabels as $key => $label)
                <span class="insp-plan-{{ $key }}"><i aria-hidden="true"></i>{{ $label }}</span>
            @endforeach
        </div>
        <ul>
            @foreach($analytics['planificacion_centros'] as $center => $breakdown)
                <li>
                    <div class="insp-plan-head">
                        <a href="{{ route('pdr-inspecciones-dashboard.index', array_replace($filters, ['centro' => $center])) }}">{{ $center }}</a>
                        <strong>{{ $breakdown['total'] }}</strong>
                    </div>
                    <div class="insp-plan-bar" role="img" aria-label="{{ $breakdown['planeadas'] }} planeadas, {{ $breakdown['no_planeadas'] }} no planeadas y {{ $breakdown['otros'] }} con otro objetivo o sin dato">
                        @foreach($planningLabels as $key => $label)
                            <span class="insp-plan-{{ $key }}" style="width:{{ 100 * $breakdown[$key] / $maxCenter }}%" title="{{ $label }} · {{ $breakdown[$key] }}"></span>
                        @endforeach
                    </div>
                    <small>
                        {{ $breakdown['planeadas'] }} planeadas · {{ $breakdown['no_planeadas'] }} no planeadas
                        @if($breakdown['otros'])
                            · {{ $breakdown['otros'] }} otras o sin dato
                        @endif
                    </small>
                </li>
            @endforeach
        </ul>
        @if($analytics['centros_activos'] > count($analytics['centros']) || $analytics['sin_centro'])
            <p class="insp-muted">
                @if($analytics['centros_activos'] > count($analytics['centros'])) Se muestran los 10 centros con más inspecciones. @endif
                @if($analytics['sin_centro']) {{ $analytics['sin_centro'] }} sin centro identificado. @endif
            </p>
        @endif
    @else
        <p class="insp-muted">Sin centros identificados para la selección.</p>
    @endif
</section>
