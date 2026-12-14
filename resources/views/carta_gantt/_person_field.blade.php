<div class="form-group" data-person-field>
    <label for="{{ $fieldId }}">{{ $label }}</label>
    @if(!empty($help))
        <small class="gantt-field-help" id="{{ $fieldId }}-help">{{ $help }}</small>
    @endif
    <div class="gantt-person-fields">
        <input type="search" class="form-input gantt-person-search" placeholder="Buscar por nombre o correo"
               aria-label="Buscar en {{ mb_strtolower($label) }}" aria-controls="{{ $fieldId }}" data-person-query hidden>
        <select id="{{ $fieldId }}" name="responsable_id" class="form-input" @required($required ?? false)
                @if(!empty($help)) aria-describedby="{{ $fieldId }}-help" @endif>
            <option value="">{{ $emptyLabel ?? 'Selecciona una persona' }}</option>
            @foreach($usuarios as $usuario)
                <option value="{{ $usuario->id }}" @selected((int) ($selected ?? 0) === (int) $usuario->id)>
                    {{ $usuario->nombre_completo ?: $usuario->name }} · {{ $usuario->email }}
                </option>
            @endforeach
        </select>
    </div>
    <small class="gantt-field-help" data-person-result role="status" hidden></small>
</div>
