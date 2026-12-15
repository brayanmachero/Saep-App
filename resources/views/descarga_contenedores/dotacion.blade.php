@extends('layouts.app')
@section('title','Dotación Contenedores')
@section('content')
<div class="page-container">
    <div class="page-header">
        <div>
            <h2 class="page-heading">Dotación</h2>
            <p class="page-subheading">Trabajadores disponibles para descargas y programación.
                @if($ultimaSync = cache('contenedores_dotacion_sync'))
                    Última actualización desde Talana · {{ $ultimaSync }}
                @endif
            </p>
        </div>
    </div>

    @include('partials._alerts')
    @include('descarga_contenedores._nav')
    @include('descarga_contenedores._context_help', [
        'title' => 'Lectura de dotación',
        'items' => [
            'La nómina viene de Talana y está acotada a los centros gestionados por la operación de contenedores.',
            'Al filtrar por centro, el selector de cargo muestra sólo cargos disponibles en ese centro.',
            'Centro costo real es un ajuste propio de Contenedores: permite mover operativamente a una persona sin modificar su dato Talana.',
            'Los montos son referenciales y se calculan desde registros donde el trabajador participó.',
        ],
    ])

    <div class="stats-grid">
        <div class="glass-card stat-item">
            <div class="stat-icon success"><i class="bi bi-person-check"></i></div>
            <div class="stat-info"><h3>{{ $stats['activos'] }}</h3><p>Activos Talana</p></div>
        </div>
        <div class="glass-card stat-item">
            <div class="stat-icon warning"><i class="bi bi-person-dash"></i></div>
            <div class="stat-info"><h3>{{ $stats['inactivos'] }}</h3><p>Inactivos Talana</p></div>
        </div>
        <div class="glass-card stat-item">
            <div class="stat-icon primary"><i class="bi bi-building"></i></div>
            <div class="stat-info"><h3>{{ $stats['centros'] }}</h3><p>Centros con dotación</p></div>
        </div>
        <div class="glass-card stat-item">
            <div class="stat-icon primary"><i class="bi bi-person-badge"></i></div>
            <div class="stat-info"><h3>{{ $stats['cargos'] }}</h3><p>Cargos clasificados</p></div>
        </div>
        <div class="glass-card stat-item">
            <div class="stat-icon warning"><i class="bi bi-arrow-left-right"></i></div>
            <div class="stat-info"><h3>{{ $stats['ajustes_reales'] }}</h3><p>Ajustes reales</p></div>
        </div>
        <div class="glass-card stat-item">
            <div class="stat-icon primary"><i class="bi bi-people"></i></div>
            <div class="stat-info"><h3>{{ $stats['participantes'] }}</h3><p>Usados en descargas</p></div>
        </div>
    </div>

    <div class="glass-card" style="margin-bottom:1rem;padding:.75rem 1rem">
        <form method="GET" action="{{ route('descarga-contenedores.dotacion') }}" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:flex-end">
            <div style="flex:1;min-width:220px">
                <label style="font-size:.75rem;color:var(--text-muted)">Buscar</label>
                <input type="text" id="worker-search" name="buscar" value="{{ request('buscar') }}" class="form-control" placeholder="Nombre, RUT, cargo o centro. Puedes pegar varios RUT.">
            </div>
            <div>
                <label style="font-size:.75rem;color:var(--text-muted)">Centro</label>
                <select name="centro_costo_id" class="form-control">
                    <option value="">Todos</option>
                    @foreach($centros as $centro)
                        <option value="{{ $centro->id }}" {{ request('centro_costo_id') == $centro->id ? 'selected' : '' }}>{{ $centro->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size:.75rem;color:var(--text-muted)">Cargo @include('descarga_contenedores._help_icon', ['text' => 'Si seleccionas un centro, aquí aparecen sólo cargos disponibles en ese centro.'])</label>
                <select name="cargo" class="form-control">
                    <option value="">Todos</option>
                    @foreach($cargos as $cargo)
                        <option value="{{ $cargo }}" {{ request('cargo') === $cargo ? 'selected' : '' }}>{{ $cargo }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size:.75rem;color:var(--text-muted)">Estado</label>
                <select name="estado" class="form-control">
                    <option value="">Todos</option>
                    <option value="activos" {{ request('estado') === 'activos' ? 'selected' : '' }}>Activos</option>
                    <option value="inactivos" {{ request('estado') === 'inactivos' ? 'selected' : '' }}>Inactivos</option>
                </select>
            </div>
            <button type="submit" class="btn-premium"><i class="bi bi-search"></i> Filtrar</button>
            @if(request()->hasAny(['buscar','centro_costo_id','cargo','estado']))
                <a href="{{ route('descarga-contenedores.dotacion') }}" class="btn-secondary"><i class="bi bi-x-lg"></i> Limpiar</a>
            @endif
        </form>
    </div>

    <div class="glass-card" style="margin-bottom:1rem">
        <h4 class="section-title">Agregar trabajador operativo</h4>
        <p class="helper-text">Usa esta alta sólo para Contenedores cuando la persona no aparece correctamente en la nómina Talana. Si existe en Talana, prefiere ajustar su centro costo real en la tabla; ese dato no modifica la nómina Talana.</p>
        <form method="POST" action="{{ route('descarga-contenedores.dotacion.trabajadores.store') }}" class="worker-create-grid">
            @csrf
            <div>
                <label>Nombre</label>
                <input type="text" name="nombre" class="form-control" value="{{ old('nombre') }}" required>
            </div>
            <div>
                <label>Apellido paterno</label>
                <input type="text" name="apellido_paterno" class="form-control" value="{{ old('apellido_paterno') }}">
            </div>
            <div>
                <label>RUT</label>
                <input type="text" name="rut" class="form-control" value="{{ old('rut') }}" placeholder="18202202-K">
            </div>
            <div>
                <label>Cargo</label>
                <input type="text" name="cargo_nombre" class="form-control" value="{{ old('cargo_nombre', 'Operario Descarga') }}" required>
            </div>
            <div>
                <label>Centro Talana/origen</label>
                <select name="centro_costo_id" class="form-control">
                    <option value="">Sin origen Talana</option>
                    @foreach($centros as $centro)
                        <option value="{{ $centro->id }}" {{ old('centro_costo_id') == $centro->id ? 'selected' : '' }}>{{ $centro->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Centro costo real</label>
                <select name="centro_operativo_id" class="form-control" required>
                    <option value="">Seleccionar</option>
                    @foreach($centros as $centro)
                        <option value="{{ $centro->id }}" {{ old('centro_operativo_id') == $centro->id ? 'selected' : '' }}>{{ $centro->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div style="display:flex;align-items:flex-end;justify-content:flex-end">
                <button class="btn-premium" type="submit"><i class="bi bi-person-plus"></i> Agregar</button>
            </div>
        </form>
    </div>

    <div class="glass-card">
        @include('descarga_contenedores._rut')
        <script type="application/json" id="rut-directory">@json($listaRut)</script>
        <div id="rut-filter"></div>
        <form method="POST" action="{{ route('descarga-contenedores.dotacion.trabajadores.bulk-update') }}" id="bulk-center-form" class="bulk-center-form">
            @csrf
            @method('PATCH')
            <div>
                <strong>Ajuste masivo de centro costo real</strong>
                <span id="rut-ids"></span>
                <p class="helper-text">Selecciona trabajadores de la tabla y aplica un centro real sólo para Contenedores. El centro Talana/origen queda intacto.</p>
            </div>
            <div class="bulk-center-actions">
                <select name="centro_operativo_id" class="form-control">
                    <option value="">Usar centro Talana/origen</option>
                    @foreach($centros as $centro)
                        <option value="{{ $centro->id }}">{{ $centro->nombre }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-premium"><i class="bi bi-check2-square"></i> Aplicar a seleccionados</button>
            </div>
        </form>
        <div id="workers-page">
        <div style="overflow-x:auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:42px">
                            <input type="checkbox" id="select-all-workers" title="Seleccionar todos los visibles">
                        </th>
                        <th>Trabajador</th>
                        <th>RUT</th>
                        <th>Cargo</th>
                        <th>Centro Talana</th>
                        <th>Centro costo real</th>
                        <th>Estado</th>
                        <th>Descargas</th>
                        <th>Monto ref.</th>
                        <th>Última</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($trabajadores as $trabajador)
                    @php($uso = $participacion->get($trabajador->id))
                    <tr>
                        <td>
                            <input type="checkbox" name="trabajadores[]" value="{{ $trabajador->id }}" form="bulk-center-form" class="worker-bulk-check" aria-label="Seleccionar {{ $trabajador->nombre_completo ?: $trabajador->nombre }}">
                        </td>
                        <td><strong>{{ $trabajador->nombre_completo ?: $trabajador->nombre }}</strong></td>
                        <td>{{ $trabajador->rut ?: '—' }}</td>
                        <td>{{ $trabajador->cargo?->nombre ?: $trabajador->cargo_nombre ?: '—' }}</td>
                        <td>{{ $trabajador->centroCosto?->nombre ?: $trabajador->centro_costo_nombre ?: '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('descarga-contenedores.dotacion.trabajadores.update', $trabajador) }}" class="inline-center-form">
                                @csrf
                                @method('PATCH')
                                <select name="centro_operativo_id" class="form-control mini-center">
                                    <option value="">Usar Talana</option>
                                    @foreach($centros as $centro)
                                        <option value="{{ $centro->id }}" {{ $trabajador->centro_operativo_id == $centro->id ? 'selected' : '' }}>
                                            {{ $centro->nombre }}
                                        </option>
                                    @endforeach
                                </select>
                                <button class="icon-btn" title="Guardar centro costo real"><i class="bi bi-save-fill"></i></button>
                            </form>
                            @if($trabajador->centro_operativo_id)
                                <small class="muted-inline">Real: {{ $trabajador->centroOperativo?->nombre ?: $trabajador->centro_operativo_nombre }}</small>
                            @else
                                <small class="muted-inline">Usa centro Talana; no hay ajuste real para Contenedores</small>
                            @endif
                        </td>
                        <td>
                            <span class="{{ $trabajador->activo ? 'badge-success' : 'badge-warning' }}">
                                {{ $trabajador->activo ? 'Activo' : 'Inactivo' }}
                            </span>
                        </td>
                        <td>{{ $uso?->descargas ?? 0 }} <span style="color:var(--text-muted);font-size:.75rem">({{ $uso?->participaciones ?? 0 }} part.)</span></td>
                        <td>${{ number_format((float) ($uso?->monto_total ?? 0), 0, ',', '.') }}</td>
                        <td>{{ $uso?->ultima_descarga ? \Carbon\Carbon::parse($uso->ultima_descarga)->format('d/m/Y') : '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="10" style="text-align:center;padding:2rem;color:var(--text-muted)">No hay trabajadores para el filtro seleccionado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($trabajadores->hasPages())
            <div style="padding:1rem 0">{{ $trabajadores->links() }}</div>
        @endif
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const selectAll = document.getElementById('select-all-workers');
    const checks = [...document.querySelectorAll('.worker-bulk-check')];
    const bulkForm = document.getElementById('bulk-center-form');

    const ids = document.getElementById('rut-ids');
    const page = document.getElementById('workers-page');
    const rutPicker = ContenedoresRut.mount(document.getElementById('rut-filter'), {
        workers: JSON.parse(document.getElementById('rut-directory').textContent),
        onToggle(active) {
            page.hidden = active;
            checks.forEach(box => { box.disabled = active; });
        },
        onSelection(list) {
            ids.replaceChildren(...list.map(worker => {
                const id = document.createElement('input');
                id.type = 'hidden';
                id.name = 'trabajadores[]';
                id.value = worker.id;
                return id;
            }));
        },
    });

    rutPicker.bindSearch(document.getElementById('worker-search'));

    selectAll?.addEventListener('change', () => {
        checks.forEach(check => check.checked = selectAll.checked);
    });

    checks.forEach(check => {
        check.addEventListener('change', () => {
            if (!selectAll) return;
            const selected = checks.filter(item => item.checked).length;
            selectAll.checked = selected === checks.length && checks.length > 0;
            selectAll.indeterminate = selected > 0 && selected < checks.length;
        });
    });

    bulkForm?.addEventListener('submit', event => {
        const count = page.hidden ? ids.childElementCount : checks.filter(check => check.checked).length;
        if (count > 200) {
            event.preventDefault();
            window.alert('Selecciona hasta 200 trabajadores por ajuste.');
            return;
        }
        if (count) return;

        event.preventDefault();
        if (window.showToast) {
            window.showToast('Selecciona al menos un trabajador para aplicar el ajuste.', 'warning');
            return;
        }
        window.alert('Selecciona al menos un trabajador para aplicar el ajuste.');
    });
});
</script>
<style>
.section-title {
    margin: 0 0 .75rem;
    color: var(--text-muted);
    font-size: .8rem;
    text-transform: uppercase;
    letter-spacing: .06em;
    font-weight: 700;
    padding-bottom: .5rem;
    border-bottom: 1px solid var(--surface-border);
}
.helper-text { color: var(--text-muted); font-size: .86rem; line-height: 1.45; margin: 0 0 .75rem; }
.bulk-center-form {
    display: flex;
    justify-content: space-between;
    gap: .75rem;
    align-items: flex-end;
    margin-bottom: .85rem;
    padding: .75rem;
    border: 1px solid var(--surface-border);
    border-radius: 8px;
    background: rgba(15, 27, 76, .04);
}
.bulk-center-form strong { color: var(--text-main); }
.bulk-center-form .helper-text { margin: .25rem 0 0; max-width: 640px; }
.bulk-center-actions {
    display: flex;
    gap: .5rem;
    align-items: center;
    flex-wrap: wrap;
    justify-content: flex-end;
}
.bulk-center-actions select { min-width: 250px; }
.worker-create-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)) auto; gap: .65rem; align-items: end; }
.worker-create-grid label { font-size: .75rem; color: var(--text-muted); }
.inline-center-form { display: flex; gap: .35rem; align-items: center; min-width: 260px; }
.mini-center { min-width: 210px; }
.muted-inline { display:block; margin-top:.25rem; color:var(--text-muted); font-size:.72rem; }
@media (max-width: 1180px) {
    .worker-create-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .bulk-center-form { align-items: stretch; flex-direction: column; }
    .bulk-center-actions { justify-content: flex-start; }
}
@media (max-width: 640px) {
    .worker-create-grid { grid-template-columns: 1fr; }
    .bulk-center-actions select,
    .bulk-center-actions button { width: 100%; }
}
</style>
@endsection
