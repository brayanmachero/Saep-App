<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Solicitud de EPP | SAEP</title>
    <link rel="stylesheet" href="{{ asset('css/epp-portal.css') }}?v=20261216g">
</head>
<body class="{{ $identity ? 'signed' : 'guest' }}">
<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="display:none">
    <symbol id="box" viewBox="0 0 24 24"><path d="m12 2 9 5v10l-9 5-9-5V7zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5"/></symbol>
    <symbol id="clock" viewBox="0 0 24 24"><path d="M3 11a9 9 0 1 1 2 7M3 5v6h6M12 7v5l4 2"/></symbol>
    <symbol id="send" viewBox="0 0 24 24"><path d="m3 10 18-7-7 18-3-8zM11 13 21 3"/></symbol>
</svg>
@if($identity)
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
@endif
<main class="wrap">
@if($identity)
<div class="hero"><h1>Solicitud de EPP</h1><p>Equipos de protección e insumos para tu centro de trabajo.</p></div>
@else
<div class="login-photo"><div><span>Bodega SAEP</span><h1>Solicitud de EPP</h1><p>Solicita equipos de protección para tu centro y revisa el estado de tus pedidos.</p></div></div>
<div class="login-panel"><div class="login-content">
    <img src="{{ asset('brand/wp/Logo_Saep.svg') }}" alt="SAEP" width="145">
    <h2>Inicia sesión</h2>
    <p>Usa tu cuenta corporativa <strong>@saep.cl</strong> para acceder a Bodega.</p>
@endif
@if($errors->any())
    <section role="alert"><strong>Revisa la solicitud</strong><ul>
    @foreach($errors->messages() as $field => $messages)
        @php $item = str_starts_with($field, 'cantidades.') ? $catalog->firstWhere('id', substr($field, strlen('cantidades.'))) : null; @endphp
        @foreach($messages as $error)<li>@if($item){{ $item['nombre'] }} {{ $item['talla'] }} · @endif{{ $error }}</li>@endforeach
    @endforeach</ul></section>
@endif
@if(!$identity)
    <a class="ms-signin" href="{{ route('epp.login') }}">
        <svg viewBox="0 0 21 21" aria-hidden="true" style="stroke:none">
            <path fill="#f25022" d="M0 0h10v10H0z"/><path fill="#7fba00" d="M11 0h10v10H11z"/>
            <path fill="#00a4ef" d="M0 11h10v10H0z"/><path fill="#ffb900" d="M11 11h10v10H11z"/>
        </svg>Iniciar sesión con Microsoft
    </a>
</div></div>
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
                    @php
                        $periodo = old('mes');
                        if (!is_string($periodo) || !preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $periodo)) {
                            $periodo = now()->format('Y-m');
                        }
                        $meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
                    @endphp
                    <div class="order-period">
                        <label>Mes del pedido
                            <select name="mes_numero" required>
                                @foreach($meses as $numero => $nombre)
                                    <option value="{{ sprintf('%02d', $numero + 1) }}" @selected((int) substr($periodo, 5) === $numero + 1)>{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Año
                            <input type="number" name="anio" inputmode="numeric" min="1000" max="9999" required value="{{ substr($periodo, 0, 4) }}">
                        </label>
                    </div>
                </div>
            </section>
            <section class="products">
                <h2><b>2</b>Artículos de protección</h2>
                <p id="alcance" class="hint" role="status"></p>
                <div class="scope" id="scope" hidden>
                    <button type="button" id="suggested" aria-pressed="true">Sugeridos</button>
                    <button type="button" id="all" aria-pressed="false">Catálogo completo</button>
                </div>
                @include('epp.selector',['key'=>'variante','title'=>'Agregar artículo','placeholder'=>'Nombre, código o talla'])
                <div id="pick-center"><svg><use href="#box"/></svg>Elige un centro de costo para ver los artículos.</div>
                <p id="aviso" role="status"></p>
            </section>
            <section class="supplies">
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
        @php
            $focus = request('pedido') ?: session('pedido_ok');
            $state = $r->completada_en ? 'done' : ($r->pending ? 'reply' : ($r->events ? 'working' : 'waiting'));
            $period = $meses[(int) substr($r->mes, 5, 2) - 1] ?? '';
        @endphp
        <details class="order-card" id="pedido-{{ $r->id }}" @if($focus ? $focus == $r->id : $loop->first) open @endif>
            <summary>
                <span class="order-number">Pedido #{{ $r->id }}</span>
                <span class="order-center">{{ $r->centro }}</span>
                <span class="order-period-label">{{ $period }} {{ substr($r->mes,0,4) }}</span>
                <span class="order-state {{ $state }}">{{ $r->pending ? 'Requiere tu respuesta' : $r->estado }}</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            </summary>
            @include('epp.lines',['r'=>$r])
        </details>
    @empty<p class="hint">Aún no tienes solicitudes registradas.</p>@endforelse
    </section>
    <script>
        window.eppCenters={{ Illuminate\Support\Js::from($centers) }};
        window.eppSuggestions={{ Illuminate\Support\Js::from($suggestions) }};
        window.eppMatrices={{ Illuminate\Support\Js::from($matrices) }};
        window.eppCatalog={{ Illuminate\Support\Js::from($catalog) }};
        window.eppOld={{ Illuminate\Support\Js::from(old('cantidades', [])) }};
    </script>
    <script src="{{ asset('js/epp-picker.js') }}?v=20261216e"></script>
    <script src="{{ asset('js/epp-portal.js') }}?v=20261216g"></script>
@endif
</main>
</body></html>
