@php($max = max([1, ...array_values($items)]))
<section class="glass-card insp-card insp-ranking" style="--rank-color:{{ $color }}">
    <h3><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $title }}</h3>
    @if(!empty($note))
        <p class="insp-muted">{{ $note }}</p>
    @endif
    @if(!empty($limitNote))
        <p class="insp-muted">{{ $limitNote }}</p>
    @endif
    <ul>
        @forelse($items as $label => $count)
            <li>
                @if(!empty($linkCenter))
                    <a href="{{ route('pdr-inspecciones-dashboard.index', array_replace($filters, ['centro' => $label])) }}">{{ $label }}</a>
                @else
                    <span>{{ $label }}</span>
                @endif
                <strong>{{ $count }}</strong>
                <div class="insp-rank-track" aria-hidden="true"><div style="width:{{ 100 * $count / $max }}%"></div></div>
            </li>
        @empty
            <li class="insp-muted">{{ $empty }}</li>
        @endforelse
    </ul>
</section>
