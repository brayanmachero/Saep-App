@php
    $items = array_filter($items, fn ($count) => $count > 0);
    $total = array_sum($items);
    $palette = ['#2563eb', '#0f766e', '#7c3aed', '#b45309', '#64748b'];
    $segments = [];
    foreach ($items as $label => $count) {
        $segments[] = [
            'label' => $label,
            'count' => $count,
            'share' => 100 * $count / $total,
            'color' => ($colors ?? [])[$label] ?? $palette[count($segments) % count($palette)],
        ];
    }
@endphp

<section class="glass-card insp-card insp-composition">
    <div class="insp-section-head">
        <h3><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $title }}</h3>
        @if($total)
            <span class="insp-muted">{{ $total }} {{ $unit }}</span>
        @endif
    </div>
    @if($segments)
        <div class="insp-composition-track" aria-hidden="true">
            @foreach($segments as $segment)
                <span style="--segment-color:{{ $segment['color'] }}; width:{{ $segment['share'] }}%"></span>
            @endforeach
        </div>
        <ul class="insp-composition-list">
            @foreach($segments as $segment)
                <li style="--segment-color:{{ $segment['color'] }}">
                    <span class="insp-composition-label"><i aria-hidden="true"></i>{{ $segment['label'] }}</span>
                    <strong>{{ $segment['count'] }}</strong>
                    <span class="insp-composition-share">{{ number_format($segment['share'], 1, ',', '.') }} %</span>
                </li>
            @endforeach
        </ul>
    @else
        <p class="insp-muted">{{ $empty }}</p>
    @endif
</section>
