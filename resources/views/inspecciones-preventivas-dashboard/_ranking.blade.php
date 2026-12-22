@php
    $max = max([1, ...array_values($items)]);
    $visible = $limit ?? count($items);
    $extra = count($items) - $visible;
@endphp

<section class="glass-card insp-card insp-ranking" style="--rank-color:{{ $color }}">
    <h3><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $title }}</h3>
    @if(!empty($note))
        <p class="insp-muted">{{ $note }}</p>
    @endif
    @if($items)
        <ul>
            @include('inspecciones-preventivas-dashboard._rank_items', ['entries' => array_slice($items, 0, $visible, true)])
        </ul>
        @if($extra > 0)
            <details class="insp-ranking-more">
                <summary>{{ $extra === 1 ? 'Ver 1 resultado más' : 'Ver '.$extra.' resultados más' }}</summary>
                <ul>
                    @include('inspecciones-preventivas-dashboard._rank_items', ['entries' => array_slice($items, $visible, null, true)])
                </ul>
            </details>
        @endif
    @else
        <p class="insp-muted">{{ $empty }}</p>
    @endif
</section>
