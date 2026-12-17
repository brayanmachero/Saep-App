@php
    $pendientes = $retornos->where('estado', '!=', 'DEVUELTA');
    $enUso = $pendientes->filter(fn ($r) => $r->estado === 'EN_USO' || $r->entregada_at);
    $atrasos = $enUso->filter(fn ($r) => $r->termino->lte(now()));
    $dias = $diasCalendario->map(fn ($dia) => $agendaCalendario->filter(
        fn ($r) => $r->inicio < $dia->copy()->addDay() && $r->termino > $dia
    ));
    $foco = $diasCalendario->search(fn ($dia) => $dia->isToday());
    if ($foco === false) $foco = $dias->search(fn ($items) => $items->isNotEmpty()) ?: 0;
@endphp
<header class="op-head">
    <div>
        <small>Bodega SAEP</small>
        <h2>Reservas y retornos</h2>
        <p>Central · {{ now()->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') }}</p>
    </div>
    <div>
        <a href="{{ route('reservas-vehiculos.inicio') }}" target="_blank" rel="noopener">Portal de reservas ↗</a>
        @if($canCreate)
            <button type="button" data-fleet-drawer-open="nueva-reserva" aria-controls="fleet-drawer-nueva-reserva">＋ Nueva reserva</button>
        @endif
    </div>
</header>
<div class="op-summary">
    @foreach([
        ['calendario','En la semana',$agendaCalendario->count(),'M4 6h16v15H4z M8 3v6m8-6v6M4 11h16'],
        ['retornos-central','En uso dentro de plazo',$enUso->count()-$atrasos->count(),'M3 11l3-6h12l3 6v8h-3v-2H6v2H3z M3 11h18 M6 14h2m8 0h2'],
        ['retornos-central','Retornos vencidos',$atrasos->count(),'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0 M12 7v6l3 2'],
        ['retornos-central','Devueltos hoy',$retornos->where('estado','DEVUELTA')->count(),'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0 M8 12l3 3 5-6']
    ] as [$id, $label, $count, $path])
        <a href="#{{ $id }}" data-fleet-link>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>
            <span>{{ $label }}</span><strong>{{ $count }}</strong>
        </a>
    @endforeach
</div>
<nav class="op-tabs" aria-label="Secciones de vehículos">
    <a data-fleet-link href="#calendario">Calendario</a>
    <a data-fleet-link href="#retornos-central">Retornos <b>{{ $pendientes->count() }}</b></a>
    <a data-fleet-link href="#reservas">Por gestionar</a>
    <a data-fleet-link href="#historial">Historial</a>
    <a data-fleet-link href="#flota">Flota</a>
    <a data-fleet-link href="#catalogos">Catálogos</a>
</nav>

<section id="calendario" class="glass-card fleet-panel op-calendar" data-fleet-panel>
    <div class="op-tools">
        <div>
            <h3>Calendario de reservas</h3>
            <span>Semana del {{ $semanaCalendario->format('d/m') }} al {{ $semanaCalendario->copy()->addDays(6)->format('d/m/Y') }}</span>
        </div>
        <div class="op-week">
            <a href="{{ $enlaceSemana($semanaCalendario->copy()->subWeek()) }}" aria-label="Semana anterior">‹</a>
            <a href="{{ $enlaceSemana(now()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)) }}">Esta semana</a>
            <a href="{{ $enlaceSemana($semanaCalendario->copy()->addWeek()) }}" aria-label="Semana siguiente">›</a>
        </div>
    </div>
    <div class="op-filter" hidden>
        <input type="search" placeholder="Buscar por patente, nombre o código" aria-label="Buscar en el calendario">
        <select aria-label="Estado de la reserva">
            <option value="">Todos los estados</option>
            @foreach(\App\Models\ReservaVehiculo::ESTADOS_VISIBLES_EN_AGENDA as $estadoAgenda)
                <option value="{{ $estadoAgenda }}">{{ \App\Models\ReservaVehiculo::ESTADOS[$estadoAgenda] }}</option>
            @endforeach
        </select>
        <div class="op-mode">
            <button type="button" data-mode="week">Semana</button>
            <button type="button" data-mode="day">Día</button>
        </div>
    </div>
    <div class="op-days" hidden>
        @foreach($diasCalendario as $i => $dia)
            <button type="button" data-day="{{ $i }}" aria-pressed="{{ $i === $foco ? 'true' : 'false' }}" aria-label="{{ $dia->locale('es')->isoFormat('dddd D [de] MMMM') }}">
                {{ $dia->locale('es')->isoFormat('dd') }}<strong>{{ $dia->format('d') }}</strong>
            </button>
        @endforeach
    </div>
    <div class="fleet-calendar">
        @foreach($diasCalendario as $i => $dia)
            <article class="fleet-calendar-day {{ $dia->isToday() ? 'today' : '' }}">
                <div class="fleet-calendar-day-head">
                    <strong>{{ $dia->locale('es')->isoFormat('ddd D') }}</strong>
                    <small>{{ $dia->isToday() ? 'Hoy' : $dia->locale('es')->isoFormat('MMM') }}</small>
                </div>
                @foreach($dias[$i] as $reserva)
                    <div class="op-event" data-id="{{ $reserva->id }}" data-state="{{ $reserva->estado }}" data-code="{{ $reserva->codigo }}">
                        <div class="op-when">
                            <time>
                                @if($reserva->inicio->isSameDay($reserva->termino))
                                    {{ $reserva->inicio->format('H:i') }} – {{ $reserva->termino->format('H:i') }}
                                @elseif($reserva->inicio->isSameDay($dia))
                                    Desde {{ $reserva->inicio->format('H:i') }}
                                @elseif($reserva->termino->isSameDay($dia))
                                    Hasta {{ $reserva->termino->format('H:i') }}
                                @else
                                    Continúa · día completo
                                @endif
                            </time>
                            <span>{{ \App\Models\ReservaVehiculo::ESTADOS[$reserva->estado] }}</span>
                        </div>
                        <div class="op-who">
                            <strong>{{ $reserva->vehiculo?->patente }}</strong>
                            <span>{{ $reserva->solicitante_nombre }}</span>
                            <small>{{ $reserva->vehiculo?->nombre_operativo }}</small>
                        </div>
                        <div class="op-docs">@include('gestion_vehiculos._actas_saep', ['reserva' => $reserva, 'compacta' => true])</div>
                        @if(($canEdit || $canDelete) && in_array($reserva->estado, \App\Models\ReservaVehiculo::ESTADOS_BLOQUEANTES, true))
                            <button type="button" class="fleet-manage-button" data-fleet-drawer-open="reserva-{{ $reserva->id }}" aria-controls="fleet-drawer-reserva-{{ $reserva->id }}">Gestionar</button>
                        @endif
                    </div>
                @endforeach
                <div class="fleet-calendar-empty" @if($dias[$i]->isNotEmpty()) hidden @endif>Sin reservas</div>
            </article>
        @endforeach
    </div>
    <p class="op-result" role="status" hidden></p>
</section>
