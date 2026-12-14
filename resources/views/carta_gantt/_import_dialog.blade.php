<dialog id="importModal" class="gantt-dialog" aria-labelledby="ganttImportTitle" style="max-width:560px">
    <form id="ganttImportForm" method="POST" action="{{ route('carta-gantt.importar', $cartaGantt) }}" enctype="multipart/form-data">
        @csrf
        <div class="sst-modal-header">
            <div>
                <h3 id="ganttImportTitle">Importar actividades</h3>
                <p>{{ $cartaGantt->nombre }} · {{ $cartaGantt->anio }}</p>
            </div>
            <button type="button" class="sst-icon-btn" onclick="this.closest('dialog').close()" aria-label="Cerrar importación"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="sst-modal-body">
            <div class="form-group">
                <label for="csvFileInput">Archivo CSV o TXT</label>
                <input type="file" id="csvFileInput" name="archivo" accept=".csv,.txt" class="form-input gantt-file-input" required aria-describedby="ganttCsvHint ganttCsvResult">
                <small class="gantt-field-help" id="ganttCsvHint">Hasta 5 MB · UTF-8 · separado por punto y coma.</small>
                <p class="gantt-field-help" id="ganttCsvResult" role="status"></p>
                @error('archivo') <p class="error-msg">{{ $message }}</p> @enderror
            </div>
            <div class="gantt-import-help">
                <a class="sst-btn sst-btn-outline" href="{{ route('carta-gantt.plantilla') }}"><i class="bi bi-download" aria-hidden="true"></i> Descargar plantilla</a>
                <details class="gantt-edit-details">
                    <summary>Revisar columnas y ejemplos</summary>
                    <dl class="gantt-csv-fields">
                        <dt><code>categoria</code> y <code>nombre</code></dt>
                        <dd>Obligatorios. Una actividad por fila. Las categorías nuevas se crean al importar.</dd>
                        <dt><code>responsable_email</code></dt>
                        <dd>Correo del usuario. Puedes completar la asignación después de importar.</dd>
                        <dt><code>meses_programados</code> y <code>periodicidad</code></dt>
                        <dd>Usa meses separados por coma, como <code>3,8</code>, o una periodicidad, como <code>MENSUAL</code>.</dd>
                        <dt><code>cantidad</code>, <code>prioridad</code> y fechas</dt>
                        <dd>Por defecto, una ejecución por mes y prioridad media. Usa fechas como <code>{{ $cartaGantt->anio }}-03-15</code>.</dd>
                    </dl>
                </details>
            </div>
            <p class="gantt-import-note" id="ganttImportNotice"><i class="bi bi-info-circle" aria-hidden="true"></i> Cada importación agrega actividades. Si cargas el mismo archivo otra vez, se duplicarán.</p>
        </div>
        <div class="gantt-dialog-footer">
            <button type="button" class="sst-btn sst-btn-outline" onclick="this.closest('dialog').close()">Cancelar</button>
            <button type="submit" class="sst-btn sst-btn-primary" id="ganttImportSubmit" aria-describedby="ganttImportNotice">
                <i class="bi bi-cloud-upload" aria-hidden="true"></i> Importar actividades
            </button>
        </div>
    </form>
</dialog>
<script>
(() => {
    const form = document.getElementById('ganttImportForm');
    const input = document.getElementById('csvFileInput');
    const submit = document.getElementById('ganttImportSubmit');
    const status = document.getElementById('ganttCsvResult');
    let submitting = false;
    const checkFile = () => {
        const file = input.files[0];
        const error = file && file.size > 5 * 1024 * 1024 ? 'El archivo supera el límite de 5 MB.' : '';
        input.setCustomValidity(error);
        status.textContent = error || (file ? 'Archivo listo para importar.' : '');
        submit.disabled = !file || Boolean(error) || submitting;
    };
    input.addEventListener('change', checkFile);
    form.addEventListener('submit', event => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        submitting = true;
        submit.disabled = true;
        submit.textContent = 'Importando…';
        status.textContent = 'Procesando el archivo.';
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            submitting = false;
            submit.textContent = 'Importar actividades';
            checkFile();
        }
    });
    checkFile();

    const url = new URL(window.location.href);
    if (url.searchParams.get('importar') === '1') {
        url.searchParams.delete('importar');
        window.history.replaceState(window.history.state, '', url);
        form.closest('dialog').showModal();
    }
})();
</script>
