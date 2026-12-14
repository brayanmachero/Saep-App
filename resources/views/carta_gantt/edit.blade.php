@extends('layouts.app')
@section('title','Editar Programa SST')
@section('content')
<div class="page-container">

    <div class="page-header">
        <div>
            <h2 class="page-heading"><i class="bi bi-pencil-fill" style="color:var(--primary-color)"></i> Editar Programa SST</h2>
            <p class="page-subheading">Código: <code style="background:var(--surface-bg);padding:.15rem .5rem;border-radius:6px;font-weight:600;font-size:.85rem;">{{ $cartaGantt->codigo ?? '—' }}</code></p>
        </div>
        <a href="{{ route('carta-gantt.show', $cartaGantt) }}" class="btn-ghost"><i class="bi bi-arrow-left"></i> Volver al Gantt</a>
    </div>

    @include('partials._alerts')

    <form method="POST" action="{{ route('carta-gantt.update', $cartaGantt) }}">
        @csrf @method('PUT')

        <div class="glass-card" style="margin-bottom:1.25rem;">
            <h3 style="font-size:0.82rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.06em;margin-bottom:1.25rem;font-weight:700;">
                <i class="bi bi-file-earmark-text"></i> Información del Programa
            </h3>
            <div class="form-grid-2">
                <div class="form-group">
                    <label>Año *</label>
                    <input type="number" name="anio" value="{{ old('anio', $cartaGantt->anio) }}"
                           class="form-input @error('anio') is-invalid @enderror" min="2020" max="2099" required>
                    @error('anio') <span class="error-msg">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label>Estado</label>
                    <select name="estado" class="form-input">
                        @foreach(['ACTIVO','BORRADOR','CERRADO'] as $e)
                        <option value="{{ $e }}" {{ old('estado', $cartaGantt->estado) === $e ? 'selected' : '' }}>{{ ucfirst(strtolower($e)) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="form-group">
                    <label>Vista inicial *</label>
                    <select name="vista_inicial" class="form-input" required>
                        @foreach(\App\Models\ProgramaSst::vistasInicialesMap() as $codigoVista => $nombreVista)
                        <option value="{{ $codigoVista }}" {{ old('vista_inicial', $cartaGantt->vista_inicial ?? 'ANUAL') === $codigoVista ? 'selected' : '' }}>{{ $nombreVista }}</option>
                        @endforeach
                    </select>
                    <small style="color:var(--text-muted)">Define cómo se abrirá el programa para su equipo.</small>
                </div>
                <div class="form-group">
                    <label>Mes inicial</label>
                    <select name="mes_inicial" class="form-input">
                        @php $mesInicialSeleccionado = old('mes_inicial', $cartaGantt->mes_inicial); @endphp
                        <option value="" {{ $mesInicialSeleccionado === null || $mesInicialSeleccionado === '' ? 'selected' : '' }}>Mes actual</option>
                        @foreach(['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $indiceMes => $nombreMes)
                        <option value="{{ $indiceMes + 1 }}" {{ (int) $mesInicialSeleccionado === $indiceMes + 1 ? 'selected' : '' }}>{{ $nombreMes }}</option>
                        @endforeach
                    </select>
                    <small style="color:var(--text-muted)">Útil para programas mensuales o semanales.</small>
                </div>
            </div>
            <div class="form-group">
                <label>Nombre *</label>
                <input type="text" name="nombre" value="{{ old('nombre', $cartaGantt->nombre) }}"
                       class="form-input @error('nombre') is-invalid @enderror" required>
                @error('nombre') <span class="error-msg">{{ $message }}</span> @enderror
            </div>
            <div class="form-group">
                <label>Descripción</label>
                <textarea name="descripcion" class="form-input" rows="3">{{ old('descripcion', $cartaGantt->descripcion) }}</textarea>
            </div>
        </div>

        @include('carta_gantt._program_assignment', ['programa' => $cartaGantt])

        <div style="display:flex;gap:1rem;justify-content:flex-end;">
            <a href="{{ route('carta-gantt.show', $cartaGantt) }}" class="btn-ghost">Cancelar</a>
            <button type="submit" class="btn-premium">
                <i class="bi bi-check-lg"></i> Actualizar Programa
            </button>
        </div>
    </form>
</div>
@include('carta_gantt._assignment_ui')
@endsection
