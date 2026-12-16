@extends('layouts.app')
@section('title','Excel · Contenedores')
@section('content')
<div class="page-container">
    <div class="page-header">
        <div>
            <h2 class="page-heading">Exportar a Excel</h2>
            <p class="page-subheading">Un libro por centro de costo. La descarga del archivo conserva los registros y liquidaciones actuales.</p>
        </div>
    </div>
    @include('descarga_contenedores._nav')
    @if ($errors->any())
        <div role="alert" class="excel-error">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('descarga-contenedores.excel.descargar') }}" id="excel-cont">
        @csrf
        <fieldset class="excel-types">
            <legend>¿Qué necesitas descargar?</legend>
            @foreach([
                'general' => ['Tabla general', 'Detalle operativo, fechas, cantidades y código FACT.', 'bi-table'],
                'proforma' => ['Proforma de recepción', 'Glosa de cobro, respaldo por servicio e IVA del 19 %.', 'bi-receipt'],
                'produccion' => ['Producción y variable', 'Simulación diaria por equipo, trabajador y asistencia.', 'bi-people'],
            ] as $tipo => [$titulo, $texto, $icono])
            <label>
                <input type="radio" name="tipo" value="{{ $tipo }}" required @checked(old('tipo', request('tipo','general')) === $tipo)>
                <span><strong><i class="bi {{ $icono }}"></i> {{ $titulo }}</strong><small>{{ $texto }}</small></span>
            </label>
            @endforeach
        </fieldset>
        <section class="excel-panel">
            <h3>Selección de registros</h3>
            <div class="excel-fields">
                <label>Centro de costo
                    <select class="form-control" name="centro_costo_id" required>
                        <option value="">Seleccionar centro con descargas</option>
                        @foreach($centros as $centro)
                            <option value="{{ $centro->id }}" data-format="{{ \App\Services\Contenedores\TablaDescargas::formato($centro->nombre) }}" @selected(old('centro_costo_id', request('centro_costo_id')) == $centro->id)>{{ $centro->nombre }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Estado
                    <select name="estado" class="form-control">
                        @foreach(['confirmados'=>'Validados y liquidados','validado'=>'Validados','liquidado'=>'Liquidados','borrador'=>'Borradores','todos'=>'Todos, incluidos borradores'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('estado', request('estado','confirmados')) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Cliente
                    <select name="cliente" class="form-control">
                        <option value="">Todos los clientes</option>
                        @foreach($clientes as $cliente)
                            <option @selected(old('cliente') === $cliente)>{{ $cliente }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Fecha de descarga desde<input type="date" name="desde" class="form-control" value="{{ old('desde', request('fecha_desde') ?: now()->startOfMonth()->toDateString()) }}" required></label>
                <label>Fecha de descarga hasta<input type="date" name="hasta" class="form-control" value="{{ old('hasta', request('fecha_hasta') ?: now()->endOfMonth()->toDateString()) }}" required></label>
                <label>Facturación registrada
                    <select name="facturacion_mes" class="form-control">
                        <option value="">Todas las del rango</option>
                        @foreach($meses as $mes)
                            <option @selected(old('facturacion_mes') === $mes)>{{ $mes }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Período del encabezado<input type="month" name="periodo" required class="form-control" value="{{ old('periodo', now()->format('Y-m')) }}"></label>
                <label id="formato-excel">Formato del centro
                    <select name="formato" class="form-control">
                        <option value="auto">Automático según centro</option>
                        @foreach($formatos as $key => $nombre)
                            <option value="{{ $key }}" @selected(old('formato') === $key)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p class="excel-help">Las fechas y la facturación seleccionan las filas. El período solo identifica el archivo. Para probar datos en preparación, elige Borradores.</p>
        </section>
        <section class="excel-panel" data-tipo="proforma">
            <h3>Ajuste opcional del cliente</h3>
            <div class="excel-fields">
                <label>Ajuste neto en pesos<input type="number" class="form-control" name="ajuste" value="{{ old('ajuste') }}" placeholder="Ej. -15000"></label>
                <label>Motivo visible en la glosa<input name="motivo" maxlength="140" class="form-control" value="{{ old('motivo') }}"></label>
            </div>
            <p class="excel-help">El ajuste afecta solo este Excel. En El Peñón se incluyen las hojas por servicio. Las notas internas y los pagos del equipo quedan fuera de la proforma.</p>
        </section>
        <section class="excel-panel" data-tipo="produccion">
            <h3>Simulación de producción</h3>
            <div class="excel-fields">
                <label>Productividad (%)<input name="variable" type="number" step="any" class="form-control" min="0" max="100" value="{{ old('variable', '9.09090909') }}" required></label>
                <label>Ingreso anterior al corte (opcional)<input name="corte" type="date" value="{{ old('corte') }}" class="form-control"></label>
                <label>Bono mensual en pesos<input type="number" name="bono" min="0" value="{{ old('bono', 0) }}" class="form-control"></label>
                <label>Divisor de días<input name="divisor" type="number" min="1" max="31" required class="form-control" value="{{ old('divisor', 31) }}"></label>
            </div>
            <p class="excel-help">Solo reparto igual, con dotación coincidente por día, equipo y turno. La base diaria se reparte en pesos enteros. El bono se activa al confirmar asistencia en la hoja ASIST. Una falta o licencia lo deja en cero.</p>
        </section>
        <div class="excel-actions"><span id="excel-scope" aria-live="polite"></span>
            <button class="btn-primary" type="submit"><i class="bi bi-download"></i> Descargar Excel</button>
        </div>
    </form>
</div>
<style>
#excel-cont{display:grid;gap:1rem;max-width:1260px}
.excel-error{padding:1rem;margin-bottom:1rem;background:#fff1e4;color:#813e0b;border-left:4px solid #b65709}
.excel-types,.excel-fields{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;border:0;padding:0;margin:0}
.excel-types legend,.excel-panel h3{font-weight:700;font-size:1rem;margin:0 0 .85rem}
.excel-types label,.excel-panel{padding:1.2rem;background:var(--surface-card);border:1px solid var(--surface-border);border-radius:12px}
.excel-types label{display:flex;align-items:flex-start;gap:.7rem;cursor:pointer}
.excel-types label:has(:checked){border-color:#128579;box-shadow:inset 0 0 0 1px #128579}
.excel-types input{accent-color:#087468}
.excel-types small,.excel-help,#excel-scope{display:block;margin:.4rem 0 0;color:var(--text-muted);font-size:.86rem}
.excel-fields label{font-size:.86rem;font-weight:600}
.excel-fields .form-control{display:block;width:100%;margin-top:.4rem;min-height:38px}
.excel-help{margin-top:1rem}
.excel-actions{display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap}
#excel-cont [hidden]{display:none}
@media(max-width:800px){.excel-types,.excel-fields{grid-template-columns:1fr}}
</style>
<script>
(() => {
    const form = document.getElementById('excel-cont');
    const campos = form.elements;
    function actualizar() {
        const tipo = campos.tipo.value;
        form.querySelectorAll('[data-tipo]').forEach(section => {
            section.hidden = section.dataset.tipo !== tipo;
            section.querySelectorAll('input').forEach(el => el.disabled = section.hidden);
        });
        const centro = campos.centro_costo_id.selectedOptions[0];
        const auto = campos.formato.options[0];
        const perfil = Array.from(campos.formato.options).find(opt => opt.value === centro?.dataset.format);
        auto.textContent = perfil ? 'Automático · ' + perfil.textContent : 'Automático según centro';
        document.getElementById('formato-excel').hidden = tipo === 'produccion';
        document.getElementById('excel-scope').textContent = tipo === 'proforma'
            ? 'Vista previa para revisar antes de enviar al cliente.'
            : 'Uso interno · Puede incluir información de pagos.';
    }
    form.addEventListener('change', actualizar);
    actualizar();
})();
</script>
@endsection
