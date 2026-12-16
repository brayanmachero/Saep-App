@extends('layouts.app')
@section('title','Matriz de EPP por centro')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/epp-inbox.css') }}?v=20261216">
<style>
.mx-epp{max-width:1240px;margin:auto}.mx-epp p{margin:10px 0;line-height:1.5}.mx-epp label{line-height:1.45}.mx-epp select,.mx-epp input:not([type=checkbox]){box-sizing:border-box;width:100%;min-width:0;min-height:42px;color:#142349;border:1px solid #bcc8dc;border-radius:8px;padding:9px;background:white;font:inherit}
.mx-epp .mx-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(295px,100%),1fr));gap:10px}
.mx-grid article{padding:14px;border:1px solid #dbe2ed;border-radius:10px}.mx-grid article:has(:checked){background:#eef6ff;border-color:#759ad0}
.mx-grid label{display:inline-flex;align-items:center;gap:7px;padding:9px 10px 9px 0;cursor:pointer}.mx-grid input{width:18px;height:18px;accent-color:#183669}
.mx-epp .mx-actions{display:flex;gap:10px;flex-wrap:wrap}.mx-epp .epp-action.light{background:white;color:#16284e}.mx-epp h3{margin:0 0 10px}.mx-epp summary{padding:6px 0}.mx-epp [hidden]{display:none}
.mx-epp .epp-picker{position:relative;flex:1 1 280px;min-width:0}
.mx-epp .picker-control{position:relative;margin-top:5px}
.mx-epp .picker-control input{padding:10px 40px;text-overflow:ellipsis}
.mx-epp .picker-control svg{position:absolute;top:12px;left:12px;width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8;pointer-events:none}
.mx-epp .picker-control svg:last-child{left:auto;right:12px}
.mx-epp .picker-panel{position:absolute;top:calc(100% + 4px);z-index:8;width:100%;background:white;border:1px solid #cbd4e1;border-radius:10px;box-shadow:0 10px 35px #13244822}
.mx-epp .picker-list{max-height:35vh;overflow:auto}
.mx-epp [role=option],.mx-epp .picker-empty{padding:12px;cursor:pointer}
.mx-epp [role=option]:hover,.mx-epp [aria-selected=true]{background:#edf2fc}
</style>
@endpush
@section('content')
@php
$editar=auth()->user()->tieneAcceso('inventario_bodega','puede_editar') && auth()->user()->tieneAcceso('solicitudes_epp','puede_editar');
$activa=$vigentes[$centro->id] ?? null;
$marcados=$errors->any() && !$errors->has('version') ? old('variantes',[]) : $seleccion;
@endphp
<div class="epp-inbox mx-epp">
<header class="epp-heading"><div><p>Bodega SAEP</p><h2>Matriz de EPP por centro</h2></div><a class="epp-action light" href="{{ route('inventario-bodega.epp.index') }}">Volver a solicitudes</a></header>
@if(session('matriz'))<section class="epp-request" role="status">{{ session('matriz') }}</section>@endif
@if($errors->any())<section class="epp-request" role="alert">{{ $errors->first() }}</section>@endif
<form class="epp-filters">
<input type="hidden" id="mx-center" name="centro" value="{{ $centro->id }}">
@include('epp.selector',['key'=>'gestion','title'=>'Centro de costo','placeholder'=>'Buscar por nombre o código'])
<button class="epp-action">Ver centro</button>
</form>
<section class="epp-request">
<h3>{{ $centro->codigo_origen }} {{ $centro->nombre }}</h3>
<p>Formulario actual <strong class="epp-ok">{{ $activa===null ? ($sugeridos ? count($sugeridos).' sugerencias y catálogo general' : 'Catálogo general') : count($activa).' variantes asignadas' }}</strong>
@if($ultima?->accion==='borrador') <span class="epp-warn">Borrador sin publicar</span>@endif</p>
@if($referencia)
<details open><summary><strong>Referencia del 21/10/2026 · {{ $referencia['nombre'] }} · {{ $referencia['personas'] }} personas</strong></summary>
<p>{{ $referencia['nota'] }} Las cantidades de entrega y emergencia son orientativas. No limitan el pedido ni modifican existencias.</p>
<div class="epp-scroll"><table><thead><tr><th>Artículo y fila del Excel</th><th>Personas</th><th>Entrega</th><th>Emergencia</th><th>Revisión</th></tr></thead><tbody>
@foreach($filas as $f)
<tr><td>{{ $f['nombre'] }}<small>Fila {{ $f['fila'] }} · {{ $f['duracion'] }} @if($f['tallas']) · {{ implode(', ', $f['tallas']) }} @endif</small></td><td>{{ $f['personas'] }}</td>
<td>{{ $f['cantidad'] ?? 'Pendiente' }}<small>{{ $f['frecuencia'] }}</small></td><td>{{ $f['reserva'] ?? '—' }}</td>
<td>{{ !$f['cantidad'] ? 'Incompleta' : ($catalogo->has($f['codigo']) ? 'En catálogo' : (str_starts_with($f['codigo'] ?? '', 'LENTE-SPY-') ? 'Elegir modelo de lente' : 'Fuera del catálogo público')) }}
@if($f['nota'])<small style="color:#893900">{{ $f['nota'] }}</small>@endif</td></tr>
@endforeach
</tbody></table></div></details>
@else<p>Este centro no figura en la revisión 01. Puedes preparar su propia lista.</p>@endif
</section>
<form class="epp-request" method="post" action="{{ route('inventario-bodega.epp.matriz.guardar',$centro->id) }}">
@csrf
<input type="hidden" name="version" value="{{ $ultima?->id ?? 0 }}">
<h3>Artículos y tallas <span id="mx-count" class="epp-ok"></span></h3>
<p>{{ $ultima ? 'Última selección guardada.' : 'Propuesta inicial por código exacto. Revisa las notas y los lentes agrupados antes de publicar.' }} La marca «Vigente» identifica las tallas de la lista publicada.</p>
<label>Buscar artículo, código o talla<input type="search" id="mx-search" placeholder="Ej. guante, casco, XL"></label>
<div class="mx-grid">
@foreach($catalogo as $codigo=>$grupo)
<article data-code="{{ $codigo }}"><strong>{{ $grupo->first()->producto->nombre }}</strong><small>{{ $grupo->first()->producto->categoria }}</small>
@foreach($grupo as $v)
<label><input type="checkbox" name="variantes[]" value="{{ $v->id }}" @checked(in_array($v->id,(array)$marcados)) @disabled(!$editar)>{{ $v->talla ?: 'Única' }} @if(in_array($v->id,$activa ?? [])) · Vigente @endif</label>
@endforeach</article>
@endforeach
</div>
@if($editar)
<div><label>Motivo del cambio<input name="motivo" maxlength="500" required value="{{ old('motivo') }}" placeholder="Indica qué se revisó o acordó para este centro"></label></div>
<div class="mx-actions">
<button class="epp-action light" name="accion" value="borrador">Guardar borrador</button>
<button class="epp-action" name="accion" value="publicar" onclick="return confirm('¿Aplicar esta selección al formulario de este centro?')">Publicar lista del centro</button>
@if($activa!==null)<button class="epp-action light" name="accion" value="general" onclick="return confirm('¿Volver al catálogo general para este centro?')">Restablecer catálogo general</button>@endif
</div>
@endif
</form>
@if($ultima)
<details class="epp-request"><summary>Historial de cambios ({{ $historial->count() }})</summary>
@foreach($historial as $h)
<p><strong>{{ $h->created_at }} · {{ $h->autor }} · {{ ['general'=>'Catálogo general','publicar'=>'Publicación','borrador'=>'Borrador'][$h->accion] }}</strong><br>{{ $h->motivo }}</p>
<small>{{ $catalogo->flatten(1)->whereIn('id',json_decode($h->variantes,true))->map(fn($v)=>$v->producto->nombre.' '.$v->talla)->implode(', ') }}</small>
@endforeach</details>
@endif
</div>
<script src="{{ asset('js/epp-picker.js') }}?v=20261216c"></script>
<script>
(()=>{
const byId=id=>document.getElementById(id), select=byId('mx-center');
const norm=s=>s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
const centers={{ Illuminate\Support\Js::from($centros->map(fn($c)=>['id'=>$c->id,'name'=>trim($c->codigo_origen.' '.$c->nombre).(isset($vigentes[$c->id]) ? ' · Publicada' : (isset($base[$c->codigo_origen]) ? ' · Con referencia' : ''))])) }};
window.eppPicker('gestion',()=>centers,c=>{ select.value=c.id; select.form.requestSubmit(); },centers.find(c=>String(c.id)===select.value));
byId('mx-search').oninput=e=>document.querySelectorAll('.mx-grid article').forEach(el=>el.hidden=!norm(el.textContent+' '+el.dataset.code).includes(norm(e.target.value)));
let modified=false;
const editor=document.querySelector('form.epp-request');
editor.addEventListener('input',e=>{ if(e.target.name) modified=true; });
editor.addEventListener('submit',()=>modified=false);
window.addEventListener('beforeunload',e=>{ if(modified) {e.preventDefault();e.returnValue='';} });
const count=()=>byId('mx-count').textContent=document.querySelectorAll('.mx-grid input:checked').length+' seleccionadas';
document.querySelector('.mx-grid').addEventListener('change',count);count();
})();
</script>
@endsection
