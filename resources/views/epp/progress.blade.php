@php
    $steps = [['label'=>'Solicitud recibida', 'date'=>$r->created_at, 'actor'=>$r->nombre]];
    foreach ($r->events as $event) {
        $gestion = ($event['tipo'] ?? null) === 'gestion';
        $steps[] = [
            'label'=>$gestion ? 'Actualización de Bodega' : (isset($event['respuesta']) ? 'Reemplazo propuesto' : 'Reemplazo por falta de stock'),
            'date'=>$event['fecha'], 'actor'=>$event['gestor'], 'event'=>$event,
        ];
        if (isset($event['respondida_en'])) {
            $steps[] = ['label'=>'Propuesta '.$event['respuesta'], 'date'=>$event['respondida_en'], 'actor'=>$event['respondida_por']];
        }
    }
    if ($r->completada_en) {
        $steps[] = ['label'=>'Completada', 'date'=>$r->completada_en, 'actor'=>$r->gestor_cierre];
    }
    $steps = collect($steps)->sortBy(fn ($step) => \Illuminate\Support\Carbon::parse($step['date'])->timestamp);
@endphp
<ol class="order-steps" tabindex="0" aria-label="Seguimiento del pedido {{ $r->id }}">
    @foreach($steps as $step)
        <li @class(['latest'=>$loop->last && !$r->completada_en])>
            <span class="step-dot" aria-hidden="true">{{ $loop->last && !$r->completada_en ? '•' : '✓' }}</span>
            <strong>{{ $step['label'] }}</strong>
            <time>{{ \Illuminate\Support\Carbon::parse($step['date'])->format('d/m/Y · H:i') }}</time>
            <small>{{ $step['actor'] }}</small>
            @isset($step['event'])
                @php($change = $step['event'])
                @if(($change['tipo'] ?? null) === 'gestion')
                    @foreach($change['cantidades'] as $line)
                        <p>{{ $line['nombre'] }} {{ $line['talla'] }} · {{ $line['anterior'] }} → {{ $line['nueva'] }}</p>
                    @endforeach
                    @if($change['observacion'])<p class="step-note"><b>Observación de Bodega</b>{{ $change['observacion'] }}</p>@endif
                @else
                    <p>{{ $change['anterior']['cantidad'] }} × {{ $change['anterior']['nombre'] }} {{ $change['anterior']['talla'] }} → {{ $change['nuevo']['nombre'] }} {{ $change['nuevo']['talla'] }}</p>
                    @if(($change['respuesta'] ?? '') === 'pendiente')<p>{{ ($internal ?? false) ? 'Esperando respuesta del solicitante' : 'Pendiente de tu respuesta' }}</p>@endif
                @endif
            @endisset
        </li>
    @endforeach
    @unless($r->completada_en)
        <li class="upcoming"><span class="step-dot" aria-hidden="true"></span>
            <strong>{{ $r->pending ? (($internal ?? false) ? 'Respuesta del solicitante' : 'Tu respuesta') : ($r->events ? 'Cierre del pedido' : 'Revisión de Bodega') }}</strong>
            <small>Próximo paso</small>
        </li>
    @endunless
</ol>
