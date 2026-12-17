@extends('layouts.app')
@section('title','Excel · Contenedores')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/contenedores-excel.css') }}?v={{ filemtime(public_path('css/contenedores-excel.css')) }}">
@endpush
@section('content')
<div class="page-container excel-page">
    <div class="page-header">
        <div>
            <h2 class="page-heading">Exportar a Excel</h2>
            <p class="page-subheading">Elige un informe y revisa los registros incluidos antes de descargar.</p>
        </div>
    </div>
    @include('descarga_contenedores._nav')
    @if($jornadas)
        <form method="POST" action="{{ route('descarga-contenedores.excel.descargar') }}" id="excel-jornada" data-saep-skip-navigation-state>
            @csrf
            <input type="hidden" name="tipo" value="produccion">
        </form>
    @endif
    @if($lotes->isNotEmpty())
        <form method="POST" action="{{ route('descarga-contenedores.excel.descargar') }}" id="excel-lote" data-saep-skip-navigation-state>
            @csrf
            <input type="hidden" name="tipo" value="proforma">
        </form>
    @endif
    <form method="POST" action="{{ route('descarga-contenedores.excel.descargar') }}" id="excel-cont"
          data-conteo="{{ route('descarga-contenedores.excel.conteo') }}" data-saep-skip-navigation-state>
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
        @if($jornadas)
            <section class="excel-panel" data-tipo="produccion" @if(old('tipo', request('tipo')) !== 'produccion') hidden @endif>
                <h3>Simulación por jornada y equipo</h3>
                <p class="excel-help">Usa el volumen de CTRL y la nómina de ASIST del mes indicado. Las descargas sin nómina quedan pendientes. Esta simulación es independiente de los filtros de abajo y no modifica pagos ni asignaciones.</p>
                <div class="excel-lotes">
                    @foreach($jornadas as $clave => $opcion)
                        <button type="submit" form="excel-jornada" name="jornada" value="{{ $clave }}">
                            <strong>{{ $opcion['grupo'] }} · {{ $opcion['periodo'] }} <i class="bi bi-download" aria-hidden="true"></i></strong>
                            <span>{{ $opcion['incluidas'] }} descargas con nómina · {{ $opcion['pendientes'] }} pendientes</span>
                            <small>Descargar simulación en Excel</small>
                        </button>
                    @endforeach
                </div>
            </section>
        @endif
        @if($lotes->isNotEmpty())
            <section class="excel-panel" data-tipo="proforma" @if(old('tipo', request('tipo')) !== 'proforma') hidden @endif>
                <h3>Proformas conciliadas por lote</h3>
                <p class="excel-help">Descarga el período completo, incluidos los borradores. El neto se muestra sin descuentos. Los filtros de abajo no afectan estas descargas.</p>
                <div class="excel-lotes">
                    @foreach($lotes as $lote)
                        @php($info = $lote->raw_payload['proforma'])
                        <button type="submit" form="excel-lote" name="carga_id" value="{{ $lote->id }}">
                            <strong>{{ $info['grupo'] }} <i class="bi bi-download" aria-hidden="true"></i></strong>
                            <span>{{ $info['periodo'] }} · {{ $lote->filas_creadas }} {{ $lote->filas_creadas == 1 ? 'descarga' : 'descargas' }}</span>
                            <span>Neto {{ '$'.number_format($info['neto'], 0, ',', '.') }}</span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endif
        <section class="excel-panel">
            <h3>Centro y fechas de descarga</h3>
            <div class="excel-fields">
                <label>Centro de costo
                    <select class="form-control" name="centro_costo_id" required>
                        <option value="">Elegir centro</option>
                        @foreach($centros as $centro)
                            <option value="{{ $centro->id }}" data-format="{{ \App\Services\Contenedores\TablaDescargas::formato($centro->nombre) }}" @selected(old('centro_costo_id', request('centro_costo_id')) == $centro->id)>{{ $centro->nombre }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Operación de origen
                    <select name="grupo" class="form-control">
                        <option value="">Todas las del centro</option>
                        @foreach($grupos as $item)
                            <option value="{{ $item->grupo }}" data-centro="{{ $item->centro_costo_id }}" data-format="{{ \App\Services\Contenedores\TablaDescargas::formatoGrupo($item->grupo) }}" @selected(old('grupo') === $item->grupo && old('centro_costo_id') == $item->centro_costo_id)>{{ $item->grupo }}</option>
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
                <label>Fecha de descarga desde<input type="date" name="desde" class="form-control" value="{{ old('desde', request('fecha_desde') ?: now()->startOfMonth()->toDateString()) }}" required></label>
                <label>Fecha de descarga hasta<input type="date" name="hasta" class="form-control" value="{{ old('hasta', request('fecha_hasta') ?: now()->endOfMonth()->toDateString()) }}" required></label>
                <label>Mes del informe<input type="month" name="periodo" required class="form-control" value="{{ old('periodo', is_string(request('fecha_hasta')) && request('fecha_hasta') ? substr(request('fecha_hasta'), 0, 7) : now()->format('Y-m')) }}"></label>
            </div>
            <div class="excel-periodo">
                <button class="btn btn-sm btn-outline-primary" type="button" id="excel-mes-completo">Usar mes completo</button>
                <span class="excel-help" id="excel-rango" role="status"></span>
            </div>
            <p class="excel-help">El mes identifica el informe. El botón ajusta las fechas al mes elegido y conserva el estado y los demás filtros. Para un cierre entre dos meses puedes editar las fechas.</p>
            <details id="excel-filtros" @if(old('cliente') || old('facturacion_mes') || old('formato', 'auto') !== 'auto') open @endif>
                <summary><span id="excel-leyenda">Cliente, facturación y formato</span> <span id="excel-activos"></span></summary>
                <div class="excel-fields">
                    <label>Cliente
                        <select name="cliente" class="form-control">
                            <option value="">Todos los clientes</option>
                            @foreach($clientes as $cliente)
                                <option @selected(old('cliente') === $cliente)>{{ $cliente }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Facturación registrada
                        <select name="facturacion_mes" class="form-control">
                            <option value="">Todas las del rango</option>
                            @foreach($meses as $mes)
                                <option @selected(old('facturacion_mes') === $mes)>{{ $mes }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label id="formato-excel">Formato del centro
                        <select name="formato" class="form-control">
                            <option value="auto">Automático</option>
                            @foreach($formatos as $key => $nombre)
                                <option value="{{ $key }}" @selected(old('formato') === $key)>{{ $nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </details>
        </section>
        <section class="excel-panel" data-tipo="proforma" @if(old('tipo', request('tipo')) !== 'proforma') hidden @endif>
            <h3>Descuento manual en Excel</h3>
            <p class="excel-help">La proforma se descarga sin descuentos. Si corresponde, escribe el porcentaje en la celda amarilla de GLOSA_CLIENTE. Excel actualizará el neto, el IVA y el total. En El Peñón, si hay apoyo Hauler, el porcentaje se aplica solo a ese servicio.</p>
        </section>
        <section class="excel-panel" data-tipo="produccion" @if(old('tipo', request('tipo')) !== 'produccion') hidden @endif>
            <h3>Simulación de producción</h3>
            <p class="excel-help">FORMATO_CENTRO muestra el resumen para coordinación. Revisa la nómina en ASIST y los parámetros en RESUMEN_GENERAL. Los cambios en esas hojas recalculan los importes. PENDIENTES identifica exclusiones y posibles repeticiones cuando corresponda.</p>
            <div class="excel-fields">
                <label>Alcance
                    <select name="parcial" class="form-control">
                        <option value="0">Completo · exigir todas las filas</option>
                        <option value="1" @selected(old('parcial') == '1')>Parcial · solo con equipo y monto</option>
                    </select>
                </label>
                <label>Base del reparto
                    <select name="base_reparto" class="form-control">
                        <option value="descarga" @selected(old('base_reparto', 'descarga') === 'descarga')>Por descarga · coincide con SAEP</option>
                        <option value="diaria" @selected(old('base_reparto') === 'diaria')>Por equipo y turno diario · simulación</option>
                    </select>
                </label>
                <label>Productividad (%)<input name="variable" type="number" step="any" class="form-control" min="0" max="100" value="{{ old('variable', '9.09090909') }}" required></label>
                <label>Ingreso anterior al corte (opcional)<input name="corte" type="date" value="{{ old('corte') }}" class="form-control"></label>
                <label>Bono mensual en pesos<input type="number" name="bono" min="0" max="99999999" value="{{ old('bono', 0) }}" class="form-control"></label>
                <label>Divisor de días<input name="divisor" type="number" min="1" max="31" required class="form-control" value="{{ old('divisor', 31) }}"></label>
            </div>
            <p class="excel-help">Solo reparto igual, con dotación coincidente por día, equipo y turno. El reparto diario puede cambiar los saldos por redondeo. Si la fecha de ingreso es posterior al trabajo, se busca el contrato de ese período. Revisa la columna R del resumen antes de validar. En ASIST puedes indicar días de bono verificados antes de confirmar. En blanco se usan los días con dotación. Una falta o licencia lo deja en cero.</p>
        </section>
        <div class="excel-actions">
            <div id="excel-scope" role="status" aria-live="polite" aria-atomic="true">
                <strong id="excel-total">Selecciona un centro de costo</strong>
                <span id="excel-ayuda">Verás cuántas descargas coinciden.</span>
            </div>
            <button id="excel-alternativa" type="button" hidden>Ver borradores</button>
            <button type="submit" class="excel-descargar">
                <i class="bi bi-download" aria-hidden="true"></i> <span>Descargar Excel</span>
            </button>
        </div>
        @if($errors->any())
            <p class="excel-error" role="alert">{{ $errors->first() }}</p>
        @endif
    </form>
</div>
<script src="{{ asset('js/contenedores-excel.js') }}?v={{ filemtime(public_path('js/contenedores-excel.js')) }}" defer></script>
@endsection
