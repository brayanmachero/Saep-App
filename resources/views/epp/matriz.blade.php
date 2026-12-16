@extends('layouts.app')
@section('title','Matriz de EPP por centro')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/epp-matriz.css') }}?v=20261216">
@endpush
@section('content')
@php
    $editar = auth()->user()->tieneAcceso('inventario_bodega','puede_editar') && auth()->user()->tieneAcceso('solicitudes_epp','puede_editar');
    $activa = $vigentes[$centro->id] ?? null;
    $marcados = (array) ($errors->any() && !$errors->has('version') ? old('variantes',[]) : $seleccion);
    $nombreCentro = trim($centro->codigo_origen.' '.$centro->nombre);
    $borrador = $ultima?->accion === 'borrador';
    $centrosPicker = $centros->map(fn($c)=>[
        'id'=>$c->id, 'name'=>trim($c->codigo_origen.' '.$c->nombre).
            (isset($vigentes[$c->id]) ? ' · Publicada' : (isset($base[$c->codigo_origen]) ? ' · Con referencia' : ' · General'))
    ]);
    $categorias = $catalogo->map(fn($grupo)=>$grupo->first()->producto->categoria ?: 'Otros')->unique()->sort();
    $ordenados = $catalogo->sortBy(fn($grupo)=>$grupo->whereIn('id',$marcados)->isNotEmpty() ? 0 : 1);
@endphp
<div class="mx-epp">
    @if(session('matriz'))<div class="mx-flash" role="status">{{ session('matriz') }}</div>@endif
    @if($errors->any())<div class="mx-flash" role="alert">{{ $errors->first() }}</div>@endif
    <div class="mx-card mx-bar">
        <form id="mx-change" action="{{ route('inventario-bodega.epp.matriz') }}">
            <input type="hidden" id="mx-center" name="centro" value="{{ $centro->id }}">
            @include('epp.selector',['key'=>'gestion','title'=>'Centro de costo','placeholder'=>'Buscar por nombre o código'])
        </form>
        <div class="mx-live">
            <span>Formulario público</span>
            <strong>{{ $activa !== null ? 'Lista publicada · '.count($activa).(count($activa)===1 ? ' variante' : ' variantes') : ($sugeridos ? 'Catálogo general · '.count($sugeridos).(count($sugeridos)===1 ? ' sugerencia' : ' sugerencias') : 'Catálogo general') }}</strong>
        </div>
        <a href="{{ route('inventario-bodega.epp.index') }}">← Volver a solicitudes</a>
    </div>

    <form class="mx-work" id="mx-editor" method="post" action="{{ route('inventario-bodega.epp.matriz.guardar',$centro->id) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $ultima?->id ?? 0 }}">
        <div class="mx-card mx-main">
            <nav aria-label="Secciones del centro">
                <button type="button" data-pane="catalogo" aria-pressed="true">Catálogo</button>
                <button type="button" data-pane="referencia" aria-pressed="false">Referencia <span>{{ $filas->count() }}</span></button>
                <button type="button" data-pane="historial" aria-pressed="false">Historial <span>{{ $historial->count() }}</span></button>
            </nav>
            <section id="catalogo">
                <div class="mx-tools">
                    <div class="mx-fields">
                        <input type="search" id="mx-search" aria-label="Buscar artículo, código o talla" placeholder="Buscar artículo, código o talla">
                        <select id="mx-category" aria-label="Filtrar por categoría">
                            <option value="">Todas las categorías</option>
                            @foreach($categorias as $category)<option>{{ $category }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mx-line">
                        <span id="mx-results" role="status"></span>
                        <label><input type="checkbox" id="mx-only"> Solo seleccionados</label>
                    </div>
                </div>
                <div class="mx-scroll">
                    @foreach($ordenados as $codigo=>$grupo)
                        <article data-code="{{ $codigo }}" data-category="{{ $grupo->first()->producto->categoria ?: 'Otros' }}">
                            <div>
                                <strong>{{ $grupo->first()->producto->nombre }}</strong>
                                <small>{{ $grupo->first()->producto->categoria ?: 'Otros' }}</small>
                            </div>
                            <div class="mx-sizes">
                                @foreach($grupo->sortBy('talla', SORT_NATURAL) as $v)
                                    <label>
                                        <input type="checkbox" name="variantes[]" value="{{ $v->id }}"
                                            data-size="{{ $v->talla ?: 'Única' }}" @checked(in_array($v->id,$marcados))
                                            aria-label="{{ $v->producto->nombre }} · {{ $v->talla ?: 'Única' }}"
                                            @disabled(!$editar)>
                                        <span>{{ strtoupper($v->talla ?? '')==='ESTANDAR' ? 'Estándar' : ($v->talla ?: 'Única') }}</span>
                                        @if(in_array($v->id,$activa ?? []))
                                            <small>Vigente</small>
                                        @elseif(in_array($v->id,$sugeridos))
                                            <small>Sugerida</small>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                    <div class="mx-empty" id="mx-none" hidden>
                        <strong>Sin artículos para estos filtros</strong>
                        <button type="button" id="mx-reset">Ver todo el catálogo</button>
                    </div>
                </div>
            </section>

            <section id="referencia" class="mx-secondary" hidden>
                @if($referencia)
                    <h3>{{ $referencia['nombre'] }} · {{ $referencia['personas'] }} personas</h3>
                    <p>Excel del 21/10/2026 · Revisión 01. Las cantidades son orientativas y no modifican las existencias.</p>
                    @if($referencia['nota'])<p class="mx-alert">{{ $referencia['nota'] }}</p>@endif
                    @if($filas->isNotEmpty())
                        <div class="mx-scroll">
                            <table>
                                <thead><tr><th>Artículo</th><th>Personas</th><th>Entrega</th><th>Emergencia</th><th>Revisión</th></tr></thead>
                                <tbody>
                                @foreach($filas as $f)
                                    <tr>
                                        <td><strong>{{ $f['nombre'] }}</strong><small>Fila {{ $f['fila'] }} · {{ $f['duracion'] }} @if($f['tallas']) · {{ implode(', ', $f['tallas']) }} @endif</small></td>
                                        <td data-title="Personas">{{ $f['personas'] }}</td>
                                        <td data-title="Entrega">{{ $f['cantidad'] ?? 'Pendiente' }}<small>{{ $f['frecuencia'] }}</small></td>
                                        <td data-title="Emergencia">{{ $f['reserva'] ?? '—' }}</td>
                                        <td>{{ !$f['cantidad'] ? 'Incompleta' : ($catalogo->has($f['codigo']) ? 'En catálogo' : (str_starts_with($f['codigo'] ?? '', 'LENTE-SPY-') ? 'Elegir modelo de lente' : 'Fuera del catálogo público')) }}
                                            @if($f['nota'])<small class="mx-alert">{{ $f['nota'] }}</small>@endif
                                            @if($catalogo->has($f['codigo']))
                                                <button type="button" data-find="{{ $f['codigo'] }}">Ver tallas →</button>
                                            @elseif(str_starts_with($f['codigo'] ?? '', 'LENTE-SPY-'))
                                                <button type="button" data-query="lente spy">Ver modelos →</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @else
                    <p>Este centro no figura en la revisión 01. Puedes preparar su lista desde el catálogo.</p>
                @endif
            </section>

            <section class="mx-secondary" id="historial" hidden>
                <h3>Historial de cambios</h3>
                <div class="mx-scroll">
                    @forelse($historial as $h)
                        <details>
                            <summary>
                                <strong>{{ ['general'=>'Catálogo general','publicar'=>'Publicación','borrador'=>'Borrador'][$h->accion] }}</strong>
                                · {{ \Illuminate\Support\Carbon::parse($h->created_at)->format('d/m/Y · H:i') }} · {{ $h->autor }}
                            </summary>
                            @if(filled($h->motivo))<p>{{ $h->motivo }}</p>@endif
                            <small>{{ $catalogo->flatten(1)->whereIn('id',json_decode($h->variantes,true))->map(fn($v)=>$v->producto->nombre.' '.$v->talla)->implode(', ') }}</small>
                        </details>
                    @empty
                        <p>Aún no hay cambios guardados para este centro.</p>
                    @endforelse
                </div>
            </section>
        </div>
        <section class="mx-card mx-side">
            <header>
                <div class="mx-line"><h3>Selección del centro</h3><span id="mx-count" aria-live="polite"></span></div>
                <p>{{ $nombreCentro }}</p>
            </header>
            <div class="mx-body">
                @if($borrador)<strong class="mx-alert">Borrador sin publicar</strong>@endif
                @if(!$editar)<p>Solo consulta</p>@endif
                <div class="mx-line">
                    <strong id="mx-product-count"></strong>
                    <button id="mx-expand" type="button" aria-expanded="false" aria-controls="mx-selected" hidden>Ver todos</button>
                    <span id="mx-dirty" hidden>Sin guardar</span>
                </div>
                <div id="mx-selected"></div>
                <p id="mx-help">
                    @if(!$ultima && !empty($referencia['nota']))
                        {{ $referencia['nota'] }}
                    @elseif(!$ultima && $sugeridos)
                        Selección inicial según el Excel. Revisa las notas y los modelos en Referencia antes de publicar.
                    @elseif($activa !== null)
                        Las tallas marcadas como vigentes están disponibles en el formulario público.
                    @else
                        El catálogo general seguirá disponible hasta que se publique una lista.
                    @endif
                </p>
                @if($editar)
                    <label for="mx-reason">Motivo del cambio (opcional)</label>
                    <textarea id="mx-reason" name="motivo" rows="2" maxlength="500" placeholder="Describe el ajuste para este centro">{{ old('motivo') }}</textarea>
                    <div class="mx-actions">
                        <button name="accion" value="borrador">Guardar borrador</button>
                        <button name="accion" value="publicar">Publicar lista</button>
                    </div>
                    @if($activa!==null)<button class="mx-general" name="accion" value="general">Restablecer catálogo general</button>@endif
                @endif
            </div>
        </section>
    </form>
</div>
<script src="{{ asset('js/epp-picker.js') }}?v=20261216d"></script>
<script type="application/json" id="mx-centers">{!! Illuminate\Support\Js::encode($centrosPicker->values()) !!}</script>
<script src="{{ asset('js/epp-matriz.js') }}?v=20261216"></script>
@endsection
