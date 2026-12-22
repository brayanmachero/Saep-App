@php($max = max([1, ...array_values($items)]))

<section class="glass-card insp-card insp-columns" style="--column-color:{{ $color }}">
    <h3><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $title }}</h3>
    @if(!empty($note))
        <p class="insp-muted">{{ $note }}</p>
    @endif
    @if(array_sum($items))
        <ul class="insp-column-plot" aria-label="{{ $title }}">
            @foreach($items as $label => $count)
                <li title="{{ $label }} · {{ $count }} inspecciones">
                    <span class="insp-column-track" aria-hidden="true">
                        <span style="height:{{ $count / $max * 100 }}%">
                            <strong>{{ $count }}</strong>
                        </span>
                    </span>
                    <span aria-hidden="true" class="insp-column-label">{{ $ticks[$label] ?? $label }}</span>
                    <span class="insp-sr">{{ $label }} · {{ $count }}</span>
                </li>
            @endforeach
        </ul>
    @else
        <p class="insp-muted">{{ $empty }}</p>
    @endif
</section>
