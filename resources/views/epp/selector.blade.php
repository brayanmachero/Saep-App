<div class="epp-picker" id="picker-{{ $key }}">
    <label for="{{ $key }}-search">{{ $title }}</label>
    <div class="picker-control">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="6.5"/><path d="m15 15 6 6"/></svg>
        <input id="{{ $key }}-search" type="text" role="combobox" aria-autocomplete="list" aria-haspopup="listbox"
            aria-expanded="false" aria-controls="{{ $key }}-list" autocomplete="off" placeholder="{{ $placeholder }}"
            @required($key !== 'variante')>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </div>
    <div class="picker-panel" hidden>
        @if($key === 'variante')
        <div class="picker-filters">
            <select id="categoria" aria-label="Categoría"><option value="">Categoría</option></select>
            <select id="talla" aria-label="Talla"><option value="">Talla</option></select>
        </div>
        @endif
        <div id="{{ $key }}-list" class="picker-list" role="listbox" aria-label="{{ $title }}"></div>
        <div class="picker-empty" role="status" hidden>Sin coincidencias. Prueba con otro término.</div>
    </div>
</div>
