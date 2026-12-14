@extends('layouts.app')
@section('title','Nuevo Programa SST')
@section('content')
<div class="page-container">

    <div class="page-header">
        <div>
            <h2 class="page-heading"><i class="bi bi-plus-circle-fill" style="color:var(--primary-color)"></i> Nuevo Programa SST</h2>
            <p class="page-subheading">El código se generará automáticamente al crear el programa</p>
        </div>
        <a href="{{ route('carta-gantt.index') }}" class="btn-ghost"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @include('partials._alerts')

    <form method="POST" action="{{ route('carta-gantt.store') }}">
        @csrf

        <div class="glass-card" style="margin-bottom:1.25rem;">
            <h3 style="font-size:0.82rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.06em;margin-bottom:1.25rem;font-weight:700;">
                <i class="bi bi-file-earmark-text"></i> Información del Programa
            </h3>
            <div class="form-grid-2">
                <div class="form-group">
                    <label for="gantt-create-anio">Año *</label>
                    <input type="number" id="gantt-create-anio" name="anio" value="{{ old('anio', $anioSugerido) }}"
                           class="form-input @error('anio') is-invalid @enderror" min="2020" max="2099" required>
                    @error('anio') <span class="error-msg">{{ $message }}</span> @enderror
                </div>
                <div class="form-group">
                    <label>Estado</label>
                    <select name="estado" class="form-input">
                        <option value="ACTIVO" {{ old('estado','ACTIVO') === 'ACTIVO' ? 'selected' : '' }}>Activo</option>
                        <option value="BORRADOR" {{ old('estado') === 'BORRADOR' ? 'selected' : '' }}>Borrador</option>
                    </select>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="form-group">
                    <label>Vista inicial *</label>
                    <select name="vista_inicial" class="form-input" required>
                        @foreach(\App\Models\ProgramaSst::vistasInicialesMap() as $codigoVista => $nombreVista)
                        <option value="{{ $codigoVista }}" {{ old('vista_inicial', 'ANUAL') === $codigoVista ? 'selected' : '' }}>{{ $nombreVista }}</option>
                        @endforeach
                    </select>
                    <small style="color:var(--text-muted)">Define cómo se abrirá el programa para su equipo.</small>
                </div>
                <div class="form-group">
                    <label>Mes inicial</label>
                    <select name="mes_inicial" class="form-input">
                        @php $mesInicialSeleccionado = old('mes_inicial'); @endphp
                        <option value="" {{ $mesInicialSeleccionado === null || $mesInicialSeleccionado === '' ? 'selected' : '' }}>Mes actual</option>
                        @foreach(['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $indiceMes => $nombreMes)
                        <option value="{{ $indiceMes + 1 }}" {{ (int) $mesInicialSeleccionado === $indiceMes + 1 ? 'selected' : '' }}>{{ $nombreMes }}</option>
                        @endforeach
                    </select>
                    <small style="color:var(--text-muted)">Útil para programas mensuales o semanales.</small>
                </div>
            </div>
            <div class="form-group">
                <label>Nombre del Programa *</label>
                <input type="text" name="nombre" value="{{ old('nombre') }}"
                       class="form-input @error('nombre') is-invalid @enderror"
                       placeholder="Ej: Programa Anual de SST {{ old('anio', $anioSugerido) }}" required>
                @error('nombre') <span class="error-msg">{{ $message }}</span> @enderror
            </div>
            <div class="form-group">
                <label>Descripción</label>
                <textarea name="descripcion" class="form-input" rows="3"
                          placeholder="Descripción general del programa...">{{ old('descripcion') }}</textarea>
            </div>
        </div>

        @include('carta_gantt._program_assignment')

        <div class="glass-card gantt-create-actions">
            <p class="gantt-field-help">Si ya tienes el archivo de actividades, puedes abrir el importador justo después de guardar el programa.</p>
            <div>
                <a href="{{ route('carta-gantt.index') }}" class="btn-ghost">Cancelar</a>
                <button type="submit" class="btn-ghost"><i class="bi bi-check-lg" aria-hidden="true"></i> Crear programa</button>
                <button type="submit" class="btn-premium" name="siguiente" value="importar"><i class="bi bi-cloud-upload" aria-hidden="true"></i> Crear y abrir importador CSV</button>
            </div>
        </div>
    </form>
</div>
@include('carta_gantt._assignment_ui')
@endsection
