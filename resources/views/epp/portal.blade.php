<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Solicitud de EPP | SAEP</title>
    <link rel="stylesheet" href="{{ asset('css/epp-portal.css') }}?v=20261216c">
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="display:none">
    <symbol id="box" viewBox="0 0 24 24"><path d="m12 2 9 5v10l-9 5-9-5V7zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5"/></symbol>
    <symbol id="clock" viewBox="0 0 24 24"><path d="M3 11a9 9 0 1 1 2 7M3 5v6h6M12 7v5l4 2"/></symbol>
    <symbol id="send" viewBox="0 0 24 24"><path d="m3 10 18-7-7 18-3-8zM11 13 21 3"/></symbol>
</svg>
<header><div class="wrap top">
    <img src="{{ asset('brand/wp/Logo_Saep.svg') }}" alt="SAEP"><span class="division">Bodega</span>
    @if($identity)
        <a href="#historial"><svg><use href="#clock"/></svg>Mis solicitudes</a>
        <details class="profile"><summary aria-label="Mi cuenta">{{ mb_strtoupper(mb_substr($identity['name'],0,1)) }}</summary>
            <div><strong>{{ $identity['name'] }}</strong><small>{{ $identity['email'] }}</small>
            @unless(auth()->check())<form method="post" action="{{ route('epp.logout') }}">@csrf<button class="secondary">Cerrar sesión</button></form>@endunless</div>
        </details>
    @endif
</div></header>
<main class="wrap">
<div class="hero"><h1>Solicitud de EPP</h1><p>Equipos de protección e insumos para tu centro de trabajo.</p></div>
@if($errors->any())
    <section role="alert"><strong>Revisa la solicitud</strong><ul>
    @foreach($errors->messages() as $field => $messages)
        @php($item = str_starts_with($field, 'cantidades.') ? $catalog->firstWhere('id', substr($field, strlen('cantidades.'))) : null)
        @foreach($messages as $error)<li>@if($item){{ $item['nombre'] }} {{ $item['talla'] }} · @endif{{ $error }}</li>@endforeach
    @endforeach</ul></section>
@endif
@if(!$identity)
    <section><h2>Ingresa con tu cuenta SAEP</h2><p>Tu nombre y correo se completarán con tu cuenta corporativa.</p><a class="button" href="{{ route('epp.login') }}">Continuar con Microsoft</a></section>
@else
    @if(session('pedido_ok'))<section class="success" role="status"><strong>Bodega recibió tu solicitud #{{ session('pedido_ok') }}.</strong> <a href="#pedido-{{ session('pedido_ok') }}">Ver seguimiento</a></section>@endif
    <form method="post" action="{{ route('epp.store') }}" id="pedido">
        @csrf<input type="hidden" name="folio" value="{{ old('folio', (string) Illuminate\Support\Str::uuid()) }}">
        <div class="fields">
            <section>
                <h2><b>1</b>Datos de la solicitud</h2>
                <div class="person"><span>Solicitante</span><strong>{{ $identity['name'] }}</strong><small>{{ $identity['email'] }}</small></div>
                <div class="destination">
                    <input type="hidden" id="centro" name="centro_id" value="{{ old('centro_id') }}">
                    @include('epp.selector',['key'=>'centro','title'=>'Centro de costo','placeholder'=>'Buscar por nombre o código'])
                    <label>Mes del pedido<input type="month" name="mes" required value="{{ old('mes', now()->format('Y-m')) }}"></label>
                </div>
            </section>
            <section>
                <h2><b>2</b>Artículos de protección</h2>
                @include('epp.selector',['key'=>'variante','title'=>'Agregar artículo','placeholder'=>'Nombre, código o talla'])
                <p id="alcance" class="hint" role="status"></p>
                <p id="aviso" role="status"></p>
            </section>
            <section>
                <h2><b>3</b>Insumos generales <small>Opcional</small></h2>
                <label for="insumos">Insumos y cantidades</label>
                <textarea id="insumos" name="insumos" maxlength="3000" rows="3" placeholder="Ej. 2 resmas de papel tamaño carta">{{ old('insumos') }}</textarea>
            </section>
        </div>
        <section class="cart">
            <h2><svg><use href="#box"/></svg>Tu pedido <span id="count">0</span></h2>
            <div id="lineas"></div>
            <div id="vacio"><svg><use href="#box"/></svg><strong>Tu pedido está vacío</strong><small>Los artículos que elijas aparecerán aquí.</small></div>
            <div id="extras" hidden><strong>Insumos generales</strong><p></p></div>
            <div class="total"><span>Unidades de EPP</span><strong id="units">0</strong></div>
            <button class="button" id="enviar" type="submit">Enviar solicitud a Bodega <svg><use href="#send"/></svg></button>
        </section>
    </form>
    <section id="historial"><h2><svg><use href="#clock"/></svg>Mis solicitudes recientes</h2>
    @forelse($history as $r)
        <details id="pedido-{{ $r->id }}" @if(request('pedido') == $r->id || session('pedido_ok') == $r->id) open @endif>
            <summary>Pedido #{{ $r->id }} · {{ $r->mes }} · {{ $r->centro }} <strong>{{ $r->estado }}</strong></summary>
            @include('epp.lines',['r'=>$r])
        </details>
    @empty<p class="hint">Aún no tienes solicitudes registradas.</p>@endforelse
    </section>
    <script>
        window.eppCenters={{ Illuminate\Support\Js::from($centers) }};
        window.eppMatrices={{ Illuminate\Support\Js::from($matrices) }};
        window.eppCatalog={{ Illuminate\Support\Js::from($catalog) }};
        window.eppOld={{ Illuminate\Support\Js::from(old('cantidades', [])) }};
    </script>
    <script src="{{ asset('js/epp-picker.js') }}?v=20261216c"></script>
    <script src="{{ asset('js/epp-portal.js') }}?v=20261216c"></script>
@endif
</main>
</body></html>
