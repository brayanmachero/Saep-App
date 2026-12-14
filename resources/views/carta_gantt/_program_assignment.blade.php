@php
    $programa = $programa ?? null;
    $responsablePrograma = old('responsable_id', $programa?->responsable_id);
    $equipoPrograma = collect(old('equipo_enviado') ? old('asignados', []) : ($programa?->asignados->modelKeys() ?? []))->map(fn ($id) => (int) $id);
@endphp
<section class="glass-card gantt-assignment-panel" id="asignacion" aria-labelledby="gantt-team-heading">
    <h3 id="gantt-team-heading">Responsable y equipo del programa</h3>
    <div class="form-grid-2">
        <div class="form-group">
            <label for="gantt-program-center">Centro de costo</label>
            <select id="gantt-program-center" name="centro_costo_id" class="form-input">
                <option value="">Todos los centros</option>
                @foreach($centros as $cc)
                    <option value="{{ $cc->id }}" @selected((int) old('centro_costo_id', $programa?->centro_costo_id) === (int) $cc->id)>{{ $cc->nombre }}</option>
                @endforeach
            </select>
        </div>
        @include('carta_gantt._person_field', [
            'fieldId' => 'gantt-program-lead',
            'label' => 'Responsable del programa',
            'help' => 'Coordina el plan y se incorpora al equipo al guardar.',
            'emptyLabel' => 'Sin responsable del programa',
            'selected' => $responsablePrograma,
        ])
    </div>

    <div class="gantt-team" data-team-field>
        <input type="hidden" name="equipo_enviado" value="1">
        <div class="gantt-team-title">
            <h4 id="gantt-team-roster-label">Equipo colaborador</h4>
            <span class="gantt-field-help" role="status" data-team-count></span>
        </div>
        <p class="gantt-field-help">Marca a las personas que trabajarán en este plan. Podrán editar actividades y registrar avances si tienen acceso a Carta Gantt.</p>
        <ul class="gantt-team-selected" data-team-selected aria-label="Personas seleccionadas"></ul>
        <input type="search" class="form-input gantt-person-search" data-team-query hidden
               placeholder="Buscar por nombre o correo" aria-label="Buscar integrantes del equipo" aria-controls="gantt-team-roster">
        <div class="gantt-team-roster" id="gantt-team-roster" role="group" aria-labelledby="gantt-team-roster-label">
            @foreach($usuarios as $usuario)
                <label class="gantt-team-person">
                    <input type="checkbox" name="asignados[]" value="{{ $usuario->id }}" @checked($equipoPrograma->contains((int) $usuario->id))>
                    <span>
                        <strong>{{ $usuario->nombre_completo ?: $usuario->name }}</strong>
                        <small>{{ $usuario->email }}</small>
                        <small data-lead-mark hidden>Incluido por ser responsable del programa</small>
                    </span>
                </label>
            @endforeach
            <p class="gantt-field-help" data-team-results hidden>No se encontraron personas.</p>
        </div>
        @error('asignados') <span class="error-msg">{{ $message }}</span> @enderror
        @error('asignados.*') <span class="error-msg">{{ $message }}</span> @enderror
    </div>
    <p class="gantt-field-help">Cada actividad tiene su propio responsable, que puedes asignar desde el cronograma.</p>
</section>
