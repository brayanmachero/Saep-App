@foreach($entries as $label => $count)
    <li>
        <span>{{ $label }}</span>
        <strong>{{ $count }}</strong>
        <div class="insp-rank-track" aria-hidden="true"><div style="width:{{ 100 * $count / $max }}%"></div></div>
    </li>
@endforeach
