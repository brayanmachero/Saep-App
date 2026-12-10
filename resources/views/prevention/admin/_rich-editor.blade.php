<div class="pva-rich-field">
    <label for="publication-body">Contenido</label>
    <textarea id="publication-body" name="body" rows="14" maxlength="50000" placeholder="Escribe el contenido de la publicación.">{{ old('body',$post->body) }}</textarea>
    <input type="hidden" name="body_format" value="plain" data-body-format>
    <input type="hidden" name="body_html" value="{{ old('body_html',$post->body_html) }}" data-body-html>
    <div class="pva-rich" data-rich-editor hidden>
        <div id="publication-body-toolbar" class="pva-rich-toolbar" aria-label="Formato del contenido">
            <span class="ql-formats">
                <select class="ql-header" aria-label="Estilo del texto"><option value="" selected>Normal</option><option value="2">Subtítulo</option><option value="3">Encabezado</option></select>
            </span>
            <span class="ql-formats">
                <button type="button" class="ql-bold" aria-label="Negrita" title="Negrita (Ctrl+B)"></button>
                <button type="button" class="ql-italic" aria-label="Cursiva" title="Cursiva (Ctrl+I)"></button>
                <button type="button" class="ql-underline" aria-label="Subrayado" title="Subrayado (Ctrl+U)"></button>
                <button type="button" class="ql-strike" aria-label="Tachado" title="Tachado"></button>
            </span>
            <span class="ql-formats">
                <button type="button" class="ql-list" value="bullet" aria-label="Lista con viñetas" title="Lista con viñetas"></button>
                <button type="button" class="ql-list" value="ordered" aria-label="Lista numerada" title="Lista numerada"></button>
                <button type="button" class="ql-blockquote" aria-label="Destacar párrafo" title="Destacar párrafo"></button>
            </span>
            <span class="ql-formats">
                <select class="ql-color" aria-label="Color del texto" title="Color del texto"><option value="" selected></option><option value="#bc453e"></option><option value="#1d747b"></option><option value="#6d4ab0"></option></select>
                <select class="ql-background" aria-label="Resaltar texto" title="Resaltar texto"><option value="" selected></option><option value="#fff3b0"></option><option value="#d3f4de"></option><option value="#d8eaff"></option></select>
                <button type="button" class="ql-link" aria-label="Insertar enlace" title="Insertar enlace"></button>
                <button type="button" class="ql-clean" aria-label="Quitar formato" title="Quitar formato"></button>
            </span>
        </div>
        <div id="publication-body-editor"></div>
        <div class="pva-rich-footer">
            <details class="pva-emoji-picker">
                <summary><i class="bi bi-emoji-smile" aria-hidden="true"></i> Emojis</summary>
                <div class="pva-emoji-grid" aria-label="Elegir emoji">
                    @foreach(['✅'=>'Confirmado','⚠️'=>'Atención','📌'=>'Importante','📢'=>'Comunicado','🦺'=>'Seguridad','💡'=>'Idea','🔎'=>'Revisar','📝'=>'Nota','📅'=>'Fecha','🎯'=>'Objetivo','🚧'=>'Precaución','🤝'=>'Colaboración','📍'=>'Lugar','❤️'=>'Cuidado'] as $emoji=>$name)
                        <button type="button" data-pdr-emoji="{{ $emoji }}" aria-label="Insertar emoji: {{ $name }}">{{ $emoji }}</button>
                    @endforeach
                </div>
            </details>
            <span data-rich-count>0 / 50.000</span>
        </div>
    </div>
    <p class="pva-note">Usa la barra para resaltar lo importante. Puedes pegar texto con formato de la IA o texto con **negritas**, subtítulos y listas. También puedes pegar tus propios emojis.</p>
    <p class="pva-note" data-rich-status role="status"></p>
</div>
