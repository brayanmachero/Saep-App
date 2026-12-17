<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Reservas de vehículos | SAEP</title>
    <link rel="icon" href="{{ asset('brand/wp/saep_favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root{--ink:#152238;--muted:#627088;--line:#d9e0ea;--soft:#f5f7fb;--orange:#ff6b35;--navy:#210a5a;--green:#07866b;--red:#c2413d}.vr-body{margin:0;background:#eef2f7;color:var(--ink);font-family:Inter,Arial,sans-serif}.vr-shell{width:min(1180px,calc(100% - 32px));margin:0 auto}.vr-top{background:var(--navy);border-bottom:4px solid var(--orange)}.vr-top-inner{min-height:74px;display:flex;align-items:center;justify-content:space-between;gap:1rem}.vr-brand{display:flex;align-items:center;gap:.9rem;color:#fff;text-decoration:none}.vr-brand img{display:block;width:110px;max-height:38px;object-fit:contain}.vr-brand span{padding-left:.9rem;border-left:1px solid rgba(255,255,255,.3);font-size:.82rem;font-weight:700}.vr-user{display:flex;align-items:center;gap:.75rem;color:#fff;font-size:.82rem}.vr-user strong{display:block}.vr-user small{display:block;margin-top:.12rem;color:#d7d0ee}.vr-page{padding:32px 0 48px}.vr-hero{display:flex;align-items:flex-end;justify-content:space-between;gap:1.25rem;margin-bottom:20px}.vr-eyebrow{margin:0 0 .45rem;color:var(--orange);font-size:.73rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase}.vr-hero h1{margin:0;font-size:2rem;line-height:1.1}.vr-hero p{max-width:650px;margin:.7rem 0 0;color:var(--muted);font-size:.94rem;line-height:1.55}.vr-card{background:#fff;border:1px solid var(--line);border-radius:8px;box-shadow:0 8px 24px rgba(35,50,75,.06)}.vr-alert{margin-bottom:16px;padding:13px 16px;border-radius:7px;font-size:.86rem;line-height:1.45}.vr-alert.success{background:#ecfdf5;border:1px solid #a7f3d0;color:#056c57}.vr-alert.error{background:#fff2f2;border:1px solid #fecaca;color:#a52c2a}.vr-auth{display:grid;grid-template-columns:1.35fr .85fr;overflow:hidden}.vr-auth-main{padding:30px}.vr-auth-main h2{margin:0 0 .55rem;font-size:1.2rem}.vr-auth-main p{margin:0 0 1.2rem;color:var(--muted);font-size:.88rem;line-height:1.55}.vr-auth-aside{padding:28px;background:var(--soft);border-left:1px solid var(--line)}.vr-auth-aside h3{margin:0 0 .75rem;font-size:.94rem}.vr-auth-aside ul{display:grid;gap:.65rem;padding:0;margin:0;list-style:none;color:var(--muted);font-size:.8rem;line-height:1.4}.vr-auth-aside li{display:flex;gap:.5rem}.vr-auth-aside i{color:var(--green)}.vr-button{display:inline-flex;min-height:40px;align-items:center;justify-content:center;gap:.5rem;border:0;border-radius:6px;padding:.62rem .92rem;background:var(--navy);color:#fff;font-size:.82rem;font-weight:800;text-decoration:none;cursor:pointer}.vr-button:hover{filter:brightness(1.08)}.vr-button.secondary{border:1px solid var(--line);background:#fff;color:var(--ink)}.vr-button.danger{background:#fff;border:1px solid #fecaca;color:var(--red)}.vr-period{padding:18px;margin-bottom:18px}.vr-period-head{display:flex;align-items:baseline;justify-content:space-between;gap:.75rem;margin-bottom:.8rem}.vr-period h2{margin:0;font-size:1rem}.vr-period p{margin:0;color:var(--muted);font-size:.76rem}.vr-period-grid{display:grid;grid-template-columns:1fr 1fr auto;gap:.75rem;align-items:end}.vr-field label{display:block;margin:0 0 .35rem;color:var(--muted);font-size:.7rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase}.vr-field input,.vr-field textarea,.vr-field select{box-sizing:border-box;width:100%;border:1px solid var(--line);border-radius:6px;padding:.63rem .7rem;background:#fff;color:var(--ink);font:inherit;font-size:.84rem}.vr-field textarea{min-height:86px;resize:vertical}.vr-field input:focus,.vr-field textarea:focus,.vr-field select:focus{outline:2px solid rgba(255,107,53,.24);border-color:var(--orange)}.vr-section-title{display:flex;align-items:center;justify-content:space-between;gap:1rem;margin:26px 0 12px}.vr-section-title h2{margin:0;font-size:1.15rem}.vr-section-title p{margin:.3rem 0 0;color:var(--muted);font-size:.78rem}.vr-range-empty{margin-top:22px}.vr-vehicle-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:30px}.vr-vehicle{min-width:0;min-height:128px;padding:16px;cursor:pointer;transition:transform .15s,border-color .15s,box-shadow .15s;position:relative;text-align:left}.vr-vehicle:hover{border-color:var(--orange);box-shadow:0 12px 24px rgba(255,107,53,.12);transform:translateY(-2px)}.vr-vehicle.is-selected{border:2px solid var(--orange);padding:15px}.vr-vehicle-top{display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem}.vr-vehicle h3{margin:0;color:var(--ink);font-size:1rem}.vr-vehicle .patente{margin-top:.25rem;color:var(--orange);font-size:.79rem;font-weight:900;letter-spacing:.07em}.vr-vehicle .vehicle-meta{display:grid;gap:.35rem;margin-top:1rem;color:var(--muted);font-size:.78rem}.vr-vehicle .vehicle-meta i{width:16px;color:var(--green)}.vr-tag{display:inline-flex;align-items:center;border-radius:999px;background:#eafaf4;color:#05745e;padding:.23rem .45rem;font-size:.64rem;font-weight:900;white-space:nowrap}.vr-calendar{margin:0 0 30px;padding:18px}.vr-calendar-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;margin-bottom:14px}.vr-calendar-head h2{margin:0;font-size:1rem}.vr-calendar-head p{margin:.35rem 0 0;color:var(--muted);font-size:.78rem;line-height:1.4}.vr-calendar-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.vr-calendar-day{overflow:hidden;border:1px solid var(--line);border-radius:7px;background:var(--soft)}.vr-calendar-day h3{margin:0;padding:.65rem .8rem;background:#edf0f6;font-size:.77rem}.vr-calendar-event{display:grid;grid-template-columns:auto 1fr;gap:.6rem;padding:.72rem .8rem;border-top:1px solid var(--line);background:#fff}.vr-calendar-event time{color:var(--orange);font-size:.72rem;font-weight:900}.vr-calendar-event strong{display:block;font-size:.8rem}.vr-calendar-event small{display:block;margin-top:.18rem;color:var(--muted);font-size:.72rem}.vr-calendar-empty{grid-column:1/-1;padding:15px;border:1px dashed var(--line);border-radius:7px;color:var(--muted);font-size:.8rem;text-align:center}.vr-booking{display:grid;grid-template-columns:1.1fr .9fr;gap:18px;margin-top:0;padding:22px}.vr-booking h2{margin:0 0 .25rem;font-size:1.1rem}.vr-booking-intro{margin:0 0 1rem;color:var(--muted);font-size:.8rem;line-height:1.45}.vr-booking-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.8rem}.vr-booking-grid .wide{grid-column:1/-1}.vr-resume{padding:18px;border-radius:7px;background:var(--soft);border:1px solid var(--line)}.vr-resume h3{margin:0 0 .8rem;font-size:.94rem}.vr-resume dl{display:grid;gap:.72rem;margin:0}.vr-resume div{display:grid;gap:.14rem}.vr-resume dt{color:var(--muted);font-size:.66rem;font-weight:800;letter-spacing:.045em;text-transform:uppercase}.vr-resume dd{margin:0;font-size:.82rem;line-height:1.35}.vr-help{margin-top:1rem;padding:.8rem .85rem;border-left:3px solid var(--orange);background:#fff7ed;color:#7c3e1e;font-size:.75rem;line-height:1.45}.vr-empty{padding:30px;text-align:center;color:var(--muted);font-size:.84rem}.vr-empty i{display:block;margin-bottom:.7rem;color:var(--orange);font-size:1.65rem}.vr-my-reservations{margin-top:28px;overflow:hidden}.vr-table-wrap{overflow-x:auto}.vr-table{width:100%;min-width:740px;border-collapse:collapse}.vr-table th{padding:.7rem .9rem;border-bottom:1px solid var(--line);background:var(--soft);color:var(--muted);font-size:.66rem;letter-spacing:.045em;text-align:left;text-transform:uppercase}.vr-table td{padding:.82rem .9rem;border-bottom:1px solid var(--line);font-size:.79rem;vertical-align:middle}.vr-table tr:last-child td{border-bottom:0}.vr-reservation-cards{display:none}.vr-state{display:inline-flex;padding:.25rem .46rem;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:.65rem;font-weight:800}.vr-state.CANCELADA{background:#fff1f2;color:#be123c}.vr-state.EN_USO{background:#ecfeff;color:#0f766e}.vr-state.VENCIDA{background:#fff7ed;color:#c2410c}.vr-footer{padding:18px 0;color:var(--muted);font-size:.72rem;text-align:center}.vr-hidden{display:none!important}@media(max-width:850px){.vr-vehicle-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.vr-booking,.vr-auth{grid-template-columns:1fr}.vr-auth-aside{border-top:1px solid var(--line);border-left:0}.vr-period-grid{grid-template-columns:1fr 1fr}.vr-period-grid .vr-button{grid-column:1/-1}.vr-hero{align-items:flex-start;flex-direction:column}}@media(max-width:560px){.vr-shell{width:min(100% - 24px,1180px)}.vr-top-inner{min-height:64px;gap:.5rem}.vr-brand img{width:92px}.vr-brand span{display:none}.vr-user{min-width:0;gap:.45rem;font-size:.72rem}.vr-user>div{min-width:0;max-width:132px}.vr-user strong,.vr-user small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.vr-user .vr-button{min-height:40px!important}.vr-page{padding-top:22px}.vr-hero h1{font-size:1.55rem}.vr-period-grid,.vr-vehicle-grid,.vr-booking-grid{grid-template-columns:1fr}.vr-booking-grid .wide{grid-column:auto}.vr-vehicle-grid{gap:10px;margin-bottom:24px}.vr-booking{padding:15px}.vr-auth-main,.vr-auth-aside{padding:20px}.vr-calendar{padding:15px}.vr-calendar-head{flex-direction:column;gap:.35rem}.vr-field input,.vr-field textarea,.vr-field select{font-size:16px}.vr-field input,.vr-field select{min-height:44px}.vr-button{min-height:44px;font-size:.86rem}.vr-my-reservations .vr-table-wrap{display:none}.vr-reservation-cards{display:grid;gap:.7rem;padding:0 12px 12px}.vr-reservation-card{padding:.85rem;border:1px solid var(--line);border-radius:7px;background:#fff}.vr-reservation-card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:.7rem;margin-bottom:.7rem}.vr-reservation-card-code{font-size:.85rem}.vr-reservation-card dl{display:grid;grid-template-columns:1fr 1fr;gap:.7rem;margin:0}.vr-reservation-card dl>div.wide{grid-column:1/-1}.vr-reservation-card dt{margin:0 0 .16rem;color:var(--muted);font-size:.64rem;font-weight:800;letter-spacing:.045em;text-transform:uppercase}.vr-reservation-card dd{margin:0;font-size:.8rem;line-height:1.4}.vr-reservation-card form{margin-top:.8rem}.vr-reservation-card form .vr-button{width:100%}}
    </style>
    <style>
        @media (max-width:560px){
            .vr-my-reservations .vr-table-wrap{display:block}
            .vr-table{min-width:0;table-layout:fixed}
            .vr-table th:nth-child(4),.vr-table td:nth-child(4){display:none}
            .vr-table th,.vr-table td{padding:.68rem .42rem;font-size:.72rem;overflow-wrap:anywhere}
            .vr-table th{font-size:.6rem}
            .vr-table th:nth-child(1){width:23%}
            .vr-table th:nth-child(2){width:25%}
            .vr-table th:nth-child(3){width:23%}
            .vr-table th:nth-child(5){width:19%}
            .vr-table th:nth-child(6){width:10%}
        }
    </style>
    <style>
        .vr-active-reservations{margin-top:28px}.vr-active-grid{display:grid;gap:14px}.vr-active-card{overflow:hidden;border-top:4px solid var(--green)}.vr-active-card.is-overdue{border-top-color:var(--red)}.vr-active-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;padding:18px 18px 0}.vr-active-head h2{margin:0;font-size:1.08rem}.vr-active-head p{margin:.32rem 0 0;color:var(--muted);font-size:.78rem;line-height:1.45}.vr-active-badge{display:inline-flex;align-items:center;gap:.35rem;flex:none;border-radius:999px;background:#eafaf4;color:#05745e;padding:.35rem .55rem;font-size:.68rem;font-weight:900;white-space:nowrap}.is-overdue .vr-active-badge{background:#fff1f2;color:#be123c}.vr-active-body{padding:16px 18px 18px}.vr-active-facts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:0}.vr-active-facts div{min-width:0;padding:.76rem .8rem;border:1px solid var(--line);border-radius:7px;background:var(--soft)}.vr-active-facts dt{margin:0 0 .22rem;color:var(--muted);font-size:.64rem;font-weight:800;letter-spacing:.045em;text-transform:uppercase}.vr-active-facts dd{margin:0;font-size:.82rem;font-weight:700;line-height:1.35}.vr-active-facts dd small{display:block;margin-top:.13rem;color:var(--muted);font-size:.72rem;font-weight:400}.vr-active-facts .vr-return-time{border-color:#f7c7b6;background:#fff7ed}.vr-active-facts .vr-return-time dd{color:#9a3412}.vr-active-alert{display:flex;gap:.6rem;margin-top:12px;padding:.76rem .85rem;border-radius:7px;background:#fff1f2;color:#9f1239;font-size:.78rem;line-height:1.45}.vr-active-actions{display:flex;gap:.7rem;flex-wrap:wrap;margin-top:14px}.vr-button.warning{background:#fff7ed;border:1px solid #fed7aa;color:#9a3412}.vr-button.info{background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8}.vr-action-panel{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:14px;padding:15px;border:1px solid var(--line);border-radius:7px;background:#f8fafc}.vr-action-panel[hidden]{display:none}.vr-action-panel h3{grid-column:1/-1;margin:0;font-size:.94rem}.vr-action-panel p{grid-column:1/-1;margin:-.38rem 0 .1rem;color:var(--muted);font-size:.76rem;line-height:1.45}.vr-action-panel .wide{grid-column:1/-1}.vr-action-panel-actions{display:flex;gap:.65rem;flex-wrap:wrap}.vr-active-timeline{display:grid;gap:.45rem;margin-top:14px;padding-top:14px;border-top:1px solid var(--line)}.vr-active-timeline h3{margin:0 0 .1rem;font-size:.78rem}.vr-timeline-item{display:flex;align-items:baseline;gap:.48rem;color:var(--muted);font-size:.73rem;line-height:1.4}.vr-timeline-item time{flex:none;color:var(--ink);font-weight:800}.vr-timeline-item strong{color:var(--ink)}
        @media(max-width:850px){.vr-active-facts{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:560px){.vr-active-reservations{margin-top:22px}.vr-active-head{padding:15px 15px 0;align-items:flex-start}.vr-active-head h2{font-size:1rem}.vr-active-head p{font-size:.75rem}.vr-active-badge{font-size:.62rem}.vr-active-body{padding:13px 15px 15px}.vr-active-facts{grid-template-columns:1fr 1fr;gap:8px}.vr-active-facts div{padding:.68rem}.vr-active-facts dd{font-size:.77rem}.vr-active-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px}.vr-active-actions .vr-button{width:100%;padding:.55rem .45rem;font-size:.75rem}.vr-action-panel{grid-template-columns:1fr;padding:13px}.vr-action-panel h3,.vr-action-panel p,.vr-action-panel .wide{grid-column:auto}.vr-action-panel-actions{display:grid;grid-template-columns:1fr 1fr}.vr-action-panel-actions .vr-button{width:100%}.vr-active-timeline{margin-top:12px;padding-top:12px}}
    </style>
    <style>
        .vr-multi-select{position:relative}.vr-multi-select summary{display:flex;align-items:center;justify-content:space-between;min-height:42px;box-sizing:border-box;border:1px solid var(--line);border-radius:6px;padding:.63rem .7rem;background:#fff;color:var(--ink);font-size:.84rem;cursor:pointer;list-style:none}.vr-multi-select summary::-webkit-details-marker{display:none}.vr-multi-select summary::after{content:'⌄';color:var(--muted);font-size:1.1rem}.vr-multi-select[open] summary{border-color:var(--orange);border-bottom-left-radius:0;border-bottom-right-radius:0}.vr-multi-options{position:absolute;z-index:5;top:100%;left:0;right:0;padding:.65rem;border:1px solid var(--orange);border-top:0;border-radius:0 0 6px 6px;background:#fff;box-shadow:0 12px 25px rgba(30,41,59,.16)}.vr-multi-options input[type="search"]{width:100%;box-sizing:border-box;margin-bottom:.55rem;border:1px solid var(--line);border-radius:5px;padding:.55rem .62rem;font:inherit;font-size:.8rem}.vr-multi-list{display:grid;max-height:184px;overflow:auto}.vr-multi-option{display:flex;align-items:flex-start;gap:.55rem;padding:.5rem;border-radius:5px;color:var(--ink);font-size:.8rem;line-height:1.35;cursor:pointer}.vr-multi-option.is-filtered-out,.vr-field-help[hidden]{display:none!important}.vr-multi-option:hover{background:var(--soft)}.vr-multi-option input{margin:.12rem 0 0}.vr-multi-option small{display:block;color:var(--muted);font-size:.68rem}.vr-field-help{display:block;margin-top:.32rem;color:var(--muted);font-size:.7rem;line-height:1.4}@media(max-width:560px){.vr-multi-select summary{min-height:44px;font-size:16px}.vr-multi-options{position:relative}.vr-multi-options input[type="search"]{font-size:16px}.vr-multi-list{max-height:210px}}
    </style>
    <link rel="stylesheet" href="{{ asset('css/reservas-central.css') }}?v=20261217-2">
</head>
<body class="vr-body{{ $identidad ? ' rv-portal' : '' }}">
<header class="vr-top"><div class="vr-shell vr-top-inner"><a class="vr-brand" href="{{ route('reservas-vehiculos.inicio') }}"><img src="{{ asset('brand/wp/Logo_Saep.svg') }}" alt="SAEP"><span>Reservas de vehículos</span></a>@if($identidad)<div class="vr-user"><i class="bi bi-person-circle" style="font-size:1.45rem"></i><div><strong>{{ $identidad['name'] }}</strong><small>{{ $identidad['email'] }}</small></div><form method="POST" action="{{ route('reservas-vehiculos.logout') }}">@csrf<button class="vr-button secondary" style="min-height:34px;padding:.4rem .55rem" title="Cerrar sesion corporativa">Salir</button></form></div>@endif</div></header>
<main class="vr-shell vr-page">
    <div class="vr-hero"><div><p class="vr-eyebrow">Bodega SAEP</p><h1>Reserva de vehículos</h1><p>Salida y retorno en Central · 08:00 a 17:00</p></div>@if($identidad)<div style="display:flex;gap:.6rem;flex-wrap:wrap">@if($reservasEnCurso->isNotEmpty())<a href="#reserva-en-curso" class="vr-button"><i class="bi bi-car-front-fill"></i> En curso</a>@endif<a href="#agenda" class="vr-button secondary"><i class="bi bi-calendar3"></i> Agenda</a><a href="#mis-reservas" class="vr-button secondary"><i class="bi bi-calendar-check"></i> Mis reservas</a></div>@endif</div>
    @if(session('success'))<div class="vr-alert success" style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap"><span><i class="bi bi-check-circle-fill"></i> {{ session('success') }}</span>@if($consultaDisponibilidad)<a href="#agenda" class="vr-button secondary" style="min-height:34px;padding:.42rem .65rem"><i class="bi bi-calendar3"></i> Ver agenda de reservas</a>@endif</div>@endif
    @if(session('error'))<div class="vr-alert error"><i class="bi bi-exclamation-triangle-fill"></i> {{ session('error') }}</div>@endif
    @if($errorPeriodo)<div class="vr-alert error"><i class="bi bi-calendar-x"></i> {{ $errorPeriodo }}</div>@endif
    @if($errors->any())<div class="vr-alert error"><strong>Revisa los datos de la reserva:</strong><ul style="margin:.45rem 0 0;padding-left:1rem">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if(! $identidad)
        <section class="vr-card vr-auth"><div class="vr-auth-main"><h2>Acceso con cuenta corporativa</h2><p>Ingresa con tu cuenta Microsoft de SAEP para consultar disponibilidad y reservar. El nombre y correo se completan desde esa cuenta para mantener trazabilidad.</p>@if($microsoftConfigurado)<a href="{{ route('reservas-vehiculos.microsoft.redirect') }}" class="vr-button"><i class="bi bi-microsoft"></i> Continuar con Microsoft</a>@else<div class="vr-alert error" style="margin:0">El portal esta listo, pero falta conectar la aplicacion Microsoft corporativa. Bodega debe completar esa configuracion antes de recibir reservas.</div>@endif</div><aside class="vr-auth-aside"><h3>Que protege este acceso</h3><ul><li><i class="bi bi-shield-check"></i><span>Solo direcciones <strong>@saep.cl</strong> pueden crear solicitudes.</span></li><li><i class="bi bi-person-check"></i><span>La reserva conserva quien la solicito y cuando se modifico.</span></li><li><i class="bi bi-calendar-range"></i><span>Un vehiculo ocupado no aparece disponible en el mismo horario.</span></li></ul></aside></section>
    @else
        <div class="rv-layout">
            <div class="rv-left">
                @include('reservas_vehiculos.publico._horario')
            </div>
                <section class="vr-card rv-trip" id="reservar">
                    <div>
                        <div class="rv-summary"><h2 class="rv-step"><span aria-hidden="true">3</span>Tu recorrido</h2>
                            <strong id="vr-selected-vehicle">Elige un vehículo disponible</strong>
                            <p id="rv-summary-time"></p>
                            <small>Retiro y devolución en Central con Bodega.</small>
                        </div>
                        <form method="POST" action="{{ route('reservas-vehiculos.store') }}" id="vr-booking-form">
                            @csrf
                            <input type="hidden" name="inicio" value="{{ $inicioInput }}">
                            <input type="hidden" name="termino" value="{{ $terminoInput }}">
                            <input type="hidden" name="modalidad" value="{{ $modalidad }}">
                            <div class="vr-booking-grid">
                                <div hidden><label for="vr-vehiculo">Vehiculo</label><select name="vehiculo_id" id="vr-vehiculo" ><option value="">Selecciona un vehiculo</option>@foreach($vehiculos as $vehiculo)<option value="{{ $vehiculo->id }}" >{{ $vehiculo->patente }} - {{ $vehiculo->nombre_operativo }}</option>@endforeach</select></div>
                                <div class="vr-field"><label for="vr-phone">Teléfono</label><input id="vr-phone" name="solicitante_telefono" value="{{ old('solicitante_telefono') }}" maxlength="50" placeholder="Ej: +56 9 1234 5678"></div>
                                <div class="vr-field"><label for="vr-passengers">Pasajeros</label><input id="vr-passengers" type="number" name="pasajeros" min="1" max="99" value="{{ old('pasajeros', 1) }}"></div>
                                <div class="vr-field wide">
                                    <label>Centros de destino</label>
                                    <details class="vr-multi-select" data-destination-select>
                                        <summary><span data-destination-label>Selecciona uno o más centros</span></summary>
                                        <div class="vr-multi-options">
                                            <input type="search" placeholder="Buscar centro..." aria-label="Buscar centro de destino" data-destination-search>
                                            <div class="vr-multi-list">
                                                @forelse($centrosDestino as $centro)
                                                    <label class="vr-multi-option" data-destination-option data-destination-search-text="{{ $centro->nombre }} {{ $centro->codigo }}">
                                                        <input type="checkbox" name="destinos[]" value="{{ $centro->id }}" @checked(in_array($centro->id, old('destinos', []))) data-destination-check>
                                                        <span>{{ $centro->nombre }}@if($centro->codigo)<small>{{ $centro->codigo }}</small>@endif</span>
                                                    </label>
                                                @empty
                                                    <span class="vr-field-help">No hay centros activos cargados todavia. Puedes informar la referencia manual abajo.</span>
                                                @endforelse
                                            </div>
                                            <span class="vr-field-help" data-destination-empty hidden>No se encontraron centros con esa búsqueda.</span>
                                        </div>
                                    </details>
                                    <small class="vr-field-help">Busca por nombre o código. Puedes elegir varios centros.</small>
                                </div>
                                <div class="vr-field wide"><label for="vr-destino-otro">Otra referencia de destino</label><input id="vr-destino-otro" name="destino_otro" value="{{ old('destino_otro') }}" maxlength="300" placeholder="Ruta, dirección u otra referencia"></div>
                                <div class="vr-field"><label for="vr-motivo">Motivo de la reserva</label><select id="vr-motivo" name="motivo_id" required><option value="">Selecciona un motivo</option>@foreach($motivosReserva as $motivo)<option value="{{ $motivo->id }}" @selected((string) old('motivo_id') === (string) $motivo->id)>{{ $motivo->nombre }}</option>@endforeach</select></div>
                                <div class="vr-field"><label for="vr-motivo-detalle">Detalle del motivo</label><input id="vr-motivo-detalle" name="motivo_detalle" value="{{ old('motivo_detalle') }}" maxlength="1000" placeholder="Actividad o carga"></div>
                                <div class="wide">
                                    <p class="rv-caption" id="rv-review-hint">Selecciona el vehículo para continuar.</p>
                                    <button class="vr-button" type="submit" disabled id="rv-review">Revisar reserva →</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </section>
        </div>
        <dialog id="rv-check" aria-labelledby="rv-check-title">
            <h2 id="rv-check-title">Confirma tu reserva</h2>
            <strong id="rv-confirm-car"></strong>
            <p id="rv-confirm-time"></p>
            <p id="rv-confirm-details"></p>
            <p class="rv-notice">Salida y retorno en Central. Bodega confirmará la recepción de cada jornada.</p>
            <button class="vr-button" id="rv-send" type="button">Confirmar reserva</button>
            <button class="vr-button secondary" id="rv-back" type="button">Volver a editar</button>
        </dialog>
        <div id="rv-calendar">@include('reservas_vehiculos.publico._agenda_semana')</div>
        @if($reservasEnCurso->isNotEmpty())
            <section class="vr-active-reservations" id="reserva-en-curso" aria-label="Reservas de vehículos en curso">
                <div class="vr-section-title"><div><h2>Reserva en curso</h2><p>Gestiona imprevistos o amplía el horario directamente desde tu celular.</p></div><span class="vr-tag">{{ $reservasEnCurso->count() }} activa(s)</span></div>
                <div class="vr-active-grid">
                    @foreach($reservasEnCurso as $reserva)
                        @php
                            $esVencida = $reserva->estado === 'VENCIDA';
                            $minAmpliacion = ($reserva->termino->isFuture() ? $reserva->termino->copy() : now())->addMinute()->ceilMinutes(15);
                            $cierre = $reserva->termino->copy()->setTime(17,0);
                            $puedeAmpliar = $minAmpliacion->lte($cierre) && ($reserva->estado==='EN_USO' || $reserva->entregada_at);
                            $avisos = $reserva->eventos->filter(fn ($evento) => in_array($evento->accion, ['EVENTUALIDAD_REPORTADA', 'RESERVA_AMPLIADA'], true));
                        @endphp
                        <article class="vr-card vr-active-card {{ $esVencida ? 'is-overdue' : '' }}">
                            <div class="vr-active-head"><div><h2><i class="bi bi-car-front-fill"></i> {{ $reserva->vehiculo?->nombre_operativo ?: 'Vehiculo asignado' }}</h2><p>{{ $reserva->codigo }} · El detalle queda asociado a tu cuenta corporativa.</p></div><span class="vr-active-badge"><i class="bi bi-{{ $esVencida ? 'exclamation-triangle-fill' : 'clock-history' }}"></i> {{ $esVencida ? 'Horario vencido' : 'En uso' }}</span></div>
                            <div class="vr-active-body">
                                <dl class="vr-active-facts"><div><dt>Patente</dt><dd>{{ $reserva->vehiculo?->patente }}<small>{{ $reserva->vehiculo?->marca }} {{ $reserva->vehiculo?->modelo }}</small></dd></div><div><dt>Inicio</dt><dd>{{ $reserva->inicio->format('d/m H:i') }}<small>{{ $reserva->inicio->format('Y') }}</small></dd></div><div class="vr-return-time"><dt>Retorno a Central</dt><dd>{{ $reserva->termino->format('d/m H:i') }}<small>{{ $esVencida ? 'Informa tu situacion ahora.' : 'Horario vigente de retorno.' }}</small></dd></div><div><dt>Destino</dt><dd>{{ $reserva->destino ?: 'Sin destino informado' }}<small>{{ $reserva->pasajeros ? $reserva->pasajeros.' pasajero(s)' : 'Pasajeros no informados' }}</small></dd></div></dl>
                                @if($esVencida)<div class="vr-active-alert"><i class="bi bi-exclamation-triangle-fill"></i><span>La hora original de devolucion ya fue superada. Informa el retraso y coordina con Bodega el retorno a Central.</span></div>@endif
                                <div class="vr-active-actions"><button type="button" class="vr-button warning" data-reserva-toggle="eventualidad-{{ $reserva->id }}"><i class="bi bi-exclamation-circle"></i> Reportar eventualidad</button>@if($puedeAmpliar)<button type="button" class="vr-button info" data-reserva-toggle="ampliacion-{{ $reserva->id }}"><i class="bi bi-clock-history"></i> Ampliar horario</button>@else<small>Para regresar después del cierre, informa un retraso a Bodega.</small>@endif</div>
                                <form id="eventualidad-{{ $reserva->id }}" class="vr-action-panel" method="POST" action="{{ route('reservas-vehiculos.eventualidades.store', $reserva) }}" data-eventualidad-form hidden>@csrf<div class="wide"><h3>Reportar eventualidad</h3><p>El aviso queda registrado y no amplía tu reserva. En caso de emergencia, utiliza primero los canales de seguridad definidos por SAEP.</p></div><div class="vr-field"><label for="tipo-{{ $reserva->id }}">Tipo de aviso</label><select id="tipo-{{ $reserva->id }}" name="tipo" required data-eventualidad-type>@foreach(\App\Models\ReservaVehiculo::TIPOS_EVENTUALIDAD as $tipo => $label)<option value="{{ $tipo }}" @selected(old('tipo') === $tipo)>{{ $label }}</option>@endforeach</select></div><div class="vr-field" data-eventualidad-return><label for="devolucion-{{ $reserva->id }}">Devolucion estimada</label><input id="devolucion-{{ $reserva->id }}" type="datetime-local" name="fecha_estimada_devolucion" value="{{ old('fecha_estimada_devolucion') }}" min="{{ now()->addMinute()->format('Y-m-d\\TH:i') }}" data-eventualidad-return-input><small style="display:block;margin-top:.32rem;color:var(--muted);font-size:.68rem">Obligatoria para informar un retraso.</small></div><div class="vr-field wide"><label for="detalle-{{ $reserva->id }}">¿Qué ocurrió?</label><textarea id="detalle-{{ $reserva->id }}" name="descripcion" minlength="8" maxlength="2000" required placeholder="Describe brevemente la situacion y si necesitas apoyo.">{{ old('descripcion') }}</textarea></div><div class="wide vr-action-panel-actions"><button class="vr-button warning" type="submit"><i class="bi bi-send"></i> Registrar eventualidad</button><button class="vr-button secondary" type="button" data-reserva-close="eventualidad-{{ $reserva->id }}">Cancelar</button></div></form>
@if($puedeAmpliar)
                                <form id="ampliacion-{{ $reserva->id }}" class="vr-action-panel" method="POST" action="{{ route('reservas-vehiculos.ampliar', $reserva) }}" hidden>@csrf<div class="wide"><h3>Ampliar horario de reserva</h3><p>La ampliacion se confirma solo si no cruza otra reserva ni su margen operativo. Al confirmarse, se actualiza el calendario y recibirás el comprobante del cambio.</p></div><div class="vr-field"><label for="termino-{{ $reserva->id }}">Nuevo termino</label><select id="termino-{{ $reserva->id }}" name="termino" required>
                                    @for($hora=$minAmpliacion->copy();$hora->lte($cierre);$hora->addMinutes(15))
                                        <option value="{{ $hora->format('Y-m-d\TH:i') }}">{{ $hora->format('H:i') }}</option>
                                    @endfor
                                </select></div><div class="vr-field"><label for="motivo-ampliacion-{{ $reserva->id }}">Motivo de ampliacion</label><input id="motivo-ampliacion-{{ $reserva->id }}" name="motivo" value="{{ old('motivo') }}" minlength="8" maxlength="1000" required placeholder="Ej: retraso en actividad de terreno"></div><div class="wide vr-action-panel-actions"><button class="vr-button info" type="submit"><i class="bi bi-check2-circle"></i> Validar y ampliar</button><button class="vr-button secondary" type="button" data-reserva-close="ampliacion-{{ $reserva->id }}">Cancelar</button></div></form>
@endif
                                @if($avisos->isNotEmpty())<div class="vr-active-timeline"><h3>Ultimos avisos registrados</h3>@foreach($avisos as $aviso)<div class="vr-timeline-item"><time>{{ $aviso->created_at->format('d/m H:i') }}</time><span><strong>{{ $aviso->accion === 'RESERVA_AMPLIADA' ? 'Horario ampliado.' : ($aviso->cambios['tipo_label'] ?? 'Eventualidad reportada.').'.' }}</strong> {{ $aviso->accion === 'RESERVA_AMPLIADA' ? 'Nuevo termino: '.\Illuminate\Support\Carbon::parse($aviso->cambios['termino_nuevo'] ?? $reserva->termino)->format('d/m H:i') : \Illuminate\Support\Str::limit($aviso->cambios['descripcion'] ?? '', 120) }}</span></div>@endforeach</div>@endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
        @if(config('vehiculos_actas.enabled') && $identidad)
        <section class="vr-card" style="padding:20px;margin-bottom:20px"><h2 style="font-size:18px">Inspecciones y firmas pendientes</h2><p>Revisa las condiciones de tu vehículo y firma el acta preparada por Bodega.</p>
        @forelse(\App\Models\VehiculoActa::whereIn('estado', ['PENDIENTE_FIRMA', 'FIRMADA'])->where('datos->conductor_email', strtolower($identidad['email']))->latest()->limit(12)->get() as $miActa)
        <p><a href="{{ route('portal-actas.show', $miActa) }}">{{ $miActa->datos['reserva']['codigo'] }} · {{ ucfirst($miActa->tipo) }} · {{ $miActa->etiqueta_estado }} →</a></p>
        @empty<p>No tienes actas pendientes o firmadas en SAEP.</p>@endforelse</section>
        @endif
        <section class="vr-card vr-my-reservations" id="mis-reservas"><div class="vr-section-title" style="padding:0 18px"><div><h2>Mis reservas recientes</h2><p>Solo se muestran reservas asociadas a tu correo corporativo.</p></div></div><div class="vr-table-wrap"><table class="vr-table"><thead><tr><th>Código</th><th>Vehículo</th><th>Horario</th><th>Destino / motivo</th><th>Estado</th><th></th></tr></thead><tbody>@forelse($misReservas as $reserva)<tr><td><strong>{{ $reserva->codigo }}</strong>@if($reserva->serie_uuid)<small>Semana · {{ $reserva->inicio->locale('es')->translatedFormat('l') }}</small>@endif</td><td>{{ $reserva->vehiculo?->patente }}<br><span style="color:var(--muted)">{{ $reserva->vehiculo?->nombre_operativo }}</span></td><td>{{ $reserva->inicio->format('d/m H:i') }}<br><span style="color:var(--muted)">a {{ $reserva->termino->format('d/m H:i') }}</span></td><td>{{ $reserva->destino ?: 'Sin destino' }}<br><span style="color:var(--muted)">{{ \Illuminate\Support\Str::limit($reserva->motivo, 62) }}</span></td><td><span class="vr-state {{ $reserva->estado }}">{{ \App\Models\ReservaVehiculo::ESTADOS[$reserva->estado] }}</span></td><td>@if(in_array($reserva->estado, ['EN_USO', 'VENCIDA'], true))<a class="vr-button secondary" style="min-height:32px;padding:.35rem .55rem" href="#reserva-en-curso" title="Gestionar reserva en curso">Gestionar</a>@elseif($reserva->estado === 'CONFIRMADA' && $reserva->inicio->isFuture())<form method="POST" action="{{ route('reservas-vehiculos.cancelar', $reserva) }}" onsubmit="return confirm('Se cancelará únicamente esta jornada. ¿Continuar?')">@csrf<button class="vr-button danger" style="min-height:32px;padding:.35rem .55rem" title="Cancelar esta reserva">Cancelar</button></form>@endif</td></tr>@empty<tr><td colspan="6" class="vr-empty"><i class="bi bi-calendar2"></i>Aun no registras reservas de vehiculos.</td></tr>@endforelse</tbody></table></div>
            @if($misReservas->hasPages())
                <nav aria-label="Páginas de mis reservas" style="display:flex;align-items:center;gap:12px;justify-content:center;padding:14px">
                    @if($misReservas->previousPageUrl())<a class="vr-button" href="{{ $misReservas->previousPageUrl() }}">Anterior</a>@endif
                    <span>{{ $misReservas->currentPage() }} de {{ $misReservas->lastPage() }}</span>
                    @if($misReservas->nextPageUrl())<a class="vr-button" href="{{ $misReservas->nextPageUrl() }}">Siguiente</a>@endif
                </nav>
            @endif
        </section>
    @endif
</main><footer class="vr-footer">SAEP Servicios Profesionales · Portal de reservas de vehiculos</footer>
<script defer src="{{ asset('js/reservas-central.js') }}?v=20261217-2"></script>
<script>
    document.querySelectorAll('[data-destination-select]').forEach((select) => {
        const label = select.querySelector('[data-destination-label]');
        const checks = Array.from(select.querySelectorAll('[data-destination-check]'));
        const search = select.querySelector('[data-destination-search]');
        const options = Array.from(select.querySelectorAll('[data-destination-option]'));
        const syncLabel = () => {
            const selected = checks.filter((check) => check.checked).map((check) => check.closest('label')?.innerText.trim().replace(/\s+/g, ' ')).filter(Boolean);
            if (label) label.textContent = selected.length ? `${selected.length} centro(s) seleccionado(s)` : 'Selecciona uno o más centros';
        };
        checks.forEach((check) => check.addEventListener('change', syncLabel));
        const normaliseSearch = (value) => value
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLocaleLowerCase('es');
        const emptyState = select.querySelector('[data-destination-empty]');
        const filterOptions = () => {
            const query = normaliseSearch(search?.value.trim() || '');
            let visible = 0;
            options.forEach((option) => {
                const searchable = normaliseSearch(option.dataset.destinationSearchText || option.textContent || '');
                const matches = query === '' || searchable.includes(query);
                option.classList.toggle('is-filtered-out', !matches);
                option.setAttribute('aria-hidden', matches ? 'false' : 'true');
                if (matches) visible += 1;
            });
            if (emptyState) emptyState.hidden = visible !== 0;
        };
        search?.addEventListener('input', filterOptions);
        filterOptions();
        syncLabel();
    });
    const actionPanels = document.querySelectorAll('.vr-action-panel');
    document.querySelectorAll('[data-reserva-toggle]').forEach((button) => button.addEventListener('click', () => {
        const panel = document.getElementById(button.dataset.reservaToggle);
        if (!panel) return;
        const wasHidden = panel.hidden;
        actionPanels.forEach((item) => { item.hidden = true; });
        panel.hidden = !wasHidden;
        if (wasHidden) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }));
    document.querySelectorAll('[data-reserva-close]').forEach((button) => button.addEventListener('click', () => {
        const panel = document.getElementById(button.dataset.reservaClose);
        if (panel) panel.hidden = true;
    }));
    document.querySelectorAll('[data-eventualidad-form]').forEach((form) => {
        const type = form.querySelector('[data-eventualidad-type]');
        const returnField = form.querySelector('[data-eventualidad-return]');
        const returnInput = form.querySelector('[data-eventualidad-return-input]');
        const syncReturnRequirement = () => {
            const isDelay = type?.value === 'RETRASO_DEVOLUCION';
            if (returnField) returnField.hidden = !isDelay;
            if (returnInput) returnInput.required = isDelay;
        };
        type?.addEventListener('change', syncReturnRequirement);
        syncReturnRequirement();
    });
</script>
</body>
</html>
