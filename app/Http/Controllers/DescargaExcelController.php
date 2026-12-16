<?php

namespace App\Http\Controllers;

use App\Models\CentroCosto;
use App\Models\DescargaContenedor;
use App\Services\Contenedores\Libro;
use App\Services\Contenedores\ProduccionVariable;
use App\Services\Contenedores\ProformaRecepcion;
use App\Services\Contenedores\TablaDescargas;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DescargaExcelController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->puedeGestionarCostosDescargaContenedores(), 403);

        return view('descarga_contenedores.excel', [
            'centros' => CentroCosto::whereIn('id', DescargaContenedor::select('centro_costo_id'))
                ->orderBy('nombre')->get(['id', 'nombre']),
            'meses' => DescargaContenedor::whereNotNull('facturacion_mes')->distinct()
                ->orderBy('facturacion_mes')->pluck('facturacion_mes'),
            'clientes' => DescargaContenedor::whereNotNull('tarifa_cliente_snapshot')->distinct()
                ->orderBy('tarifa_cliente_snapshot')->pluck('tarifa_cliente_snapshot'),
            'formatos' => TablaDescargas::FORMATOS,
        ]);
    }

    public function descargar(Request $request)
    {
        abort_unless($request->user()->puedeGestionarCostosDescargaContenedores(), 403);
        $f = $request->validate([
            'tipo' => ['required', 'in:general,proforma,produccion'],
            'centro_costo_id' => ['required', 'integer', 'exists:centros_costo,id'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'periodo' => ['required', 'date_format:Y-m'],
            'estado' => ['required', 'in:borrador,validado,liquidado,confirmados,todos'],
            'formato' => ['required', Rule::in(['auto', ...array_keys(TablaDescargas::FORMATOS)])],
            'facturacion_mes' => ['nullable', 'string', 'max:60'],
            'cliente' => ['nullable', 'string', 'max:80'],
            'ajuste' => ['exclude_unless:tipo,proforma', 'nullable', 'integer', 'between:-999999999,999999999'],
            'motivo' => ['exclude_unless:tipo,proforma', 'nullable', 'string', 'max:140'],
            'variable' => ['exclude_unless:tipo,produccion', 'required', 'numeric', 'between:0,100'],
            'bono' => ['exclude_unless:tipo,produccion', 'nullable', 'integer', 'between:0,99999999'],
            'divisor' => ['exclude_unless:tipo,produccion', 'required', 'integer', 'between:1,31'],
            'corte' => ['exclude_unless:tipo,produccion', 'nullable', 'date_format:Y-m-d'],
        ]);
        if (!empty($f['ajuste']) && empty($f['motivo'])) {
            throw ValidationException::withMessages(['motivo' => 'Indica el motivo del ajuste de la proforma.']);
        }
        $produccion = $f['tipo'] === 'produccion';
        if ($produccion && \Carbon\CarbonImmutable::parse($f['desde'])->diffInDays($f['hasta']) >= 31) {
            throw ValidationException::withMessages(['hasta' => 'El calculador admite un máximo de 31 días por período.']);
        }
        $f['centro'] = CentroCosto::findOrFail($f['centro_costo_id'])->nombre;
        if ($f['formato'] === 'auto') {
            $f['formato'] = TablaDescargas::formato($f['centro']);
        }
        $f['prefijo'] = 'P'.substr($f['periodo'], 5);
        $consulta = DescargaContenedor::where('centro_costo_id', $f['centro_costo_id'])
            ->whereBetween('fecha', [$f['desde'], $f['hasta']])
            ->when($request->filled('facturacion_mes'), fn ($q) => $q->where('facturacion_mes', $f['facturacion_mes']))
            ->when($request->filled('cliente'), fn ($q) => $q->where('tarifa_cliente_snapshot', $f['cliente']))
            ->when($produccion, fn ($q) => $q->with('participantes.talanaTrabajador:id,fecha_ingreso'));
        if ($f['estado'] === 'confirmados') {
            $consulta->whereIn('estado', ['validado', 'liquidado']);
        } elseif ($f['estado'] !== 'todos') {
            $consulta->where('estado', $f['estado']);
        }
        $datos = $consulta->orderBy('fecha')->orderBy('id')->limit(2001)->get();
        if ($datos->isEmpty() || $datos->count() > 2000) {
            throw ValidationException::withMessages(['desde' => $datos->isEmpty()
                ? 'No hay descargas con estos filtros. Revisa el centro, las fechas y el estado.'
                : 'Hay más de 2.000 descargas. Divide el período para generar el Excel.']);
        }
        if ($f['tipo'] === 'proforma') {
            $libro = (new ProformaRecepcion())->crear($datos, $f);
        } elseif ($produccion) {
            $libro = (new ProduccionVariable())->crear($datos, $f);
        } else {
            $libro = new Libro();
            (new TablaDescargas())->agregar($libro, $datos, $f['prefijo'].'_'.substr($f['periodo'], 0, 4), $f['formato']);
            $libro->excel->setActiveSheetIndex(0);
        }

        $nombre = $f['tipo'].'-'.$f['periodo'].'-'.Str::slug($f['centro']).'-'.$f['estado'].'.xlsx';

        return response()->streamDownload(function () use ($libro) {
            try {
                (new Xlsx($libro->excel))->save('php://output');
            } finally {
                $libro->excel->disconnectWorksheets();
            }
        }, $nombre, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
