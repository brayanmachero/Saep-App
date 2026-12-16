<div class="order-content">
    <div class="order-items">
        <h3>Detalle del pedido</h3>
        @foreach($r->items as $item)
            <div class="order-line">
                <b>{{ $item['cantidad'] }} ×</b>
                <span>{{ $item['nombre'] }}</span>
                @if(!in_array(strtoupper(trim($item['talla'] ?? '')), ['', 'ESTANDAR', 'ESTÁNDAR', 'NA', 'N/A']))
                    <small>Talla {{ $item['talla'] }}</small>
                @endif
            </div>
        @endforeach
        @if($r->insumos)<div class="order-extras"><strong>Insumos generales</strong><p>{{ $r->insumos }}</p></div>@endif
    </div>
    <div class="order-progress">
        <div class="step-heading">
            <h3>Seguimiento</h3>
            <div hidden class="step-nav">
                <button type="button" aria-label="Ver etapas anteriores">←</button>
                <button type="button" aria-label="Ver etapas siguientes">→</button>
            </div>
        </div>
        @include('epp.progress')
    </div>
</div>
@foreach($r->pending as $proposal)
<form class="order-reply" method="post" action="{{ route('epp.respond', [$r->id, $proposal['id']]) }}">
    @csrf
    <p>¿Aceptas reemplazar {{ $proposal['anterior']['cantidad'] }} × {{ $proposal['anterior']['nombre'] }} {{ $proposal['anterior']['talla'] }} por {{ $proposal['nuevo']['nombre'] }} {{ $proposal['nuevo']['talla'] }}?</p>
    <button type="submit" name="respuesta" value="aceptada">Aceptar reemplazo</button>
    <button class="secondary" type="submit" name="respuesta" value="rechazada">Rechazar reemplazo</button>
</form>
@endforeach
