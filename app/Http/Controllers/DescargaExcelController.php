<?php

namespace App\Http\Controllers;

use App\Models\CentroCosto;
use App\Models\DescargaContenedor;
use App\Services\Contenedores\ConciliacionProforma;
use App\Services\Contenedores\Libro;
use App\Services\Contenedores\ProduccionPorJornada;
use App\Services\Contenedores\ProduccionVariable;
use App\Services\Contenedores\ProformaRecepcion;
use App\Services\Contenedores\TablaDescargas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DescargaExcelController extends Controller
{
    private const LIMITE = 2000;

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
            'grupos' => DescargaContenedor::whereNotNull('centro_costo_id')->whereNotNull('raw_row->grupo')
                ->select(['centro_costo_id', 'raw_row->grupo as grupo'])->distinct()->orderBy('grupo')->get(),
            'formatos' => TablaDescargas::FORMATOS,
            'jornadas' => (new ProduccionPorJornada())->disponibles(),
            'lotes' => ConciliacionProforma::lotes()->orderByDesc('id')->get()
                ->sortBy(fn ($lote) => $lote->raw_payload['proforma']['grupo']),
        ]);
    }

    private function reglasSeleccion(): array
    {
        return [
            'centro_costo_id' => ['required', 'integer', 'exists:centros_costo,id'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'estado' => ['required', 'in:borrador,validado,liquidado,confirmados,todos'],
            'facturacion_mes' => ['nullable', 'string', 'max:60'],
            'cliente' => ['nullable', 'string', 'max:80'],
            'grupo' => ['nullable', 'string', 'max:100'],
            'parcial' => ['exclude_unless:tipo,produccion', 'nullable', 'boolean'],
        ];
    }

    private function seleccion(array $f): Builder
    {
        $consulta = DescargaContenedor::where('centro_costo_id', $f['centro_costo_id'])
            ->where('fecha', '>=', $f['desde'])
            ->where('fecha', '<', \Carbon\CarbonImmutable::parse($f['hasta'])->addDay()->toDateString())
            ->when(filled($f['facturacion_mes'] ?? null), fn ($q) => $q->where('facturacion_mes', $f['facturacion_mes']))
            ->when(filled($f['grupo'] ?? null), fn ($q) => $q->where('raw_row->grupo', $f['grupo']))
            ->when(!empty($f['parcial']), fn ($q) => $q->has('participantes')
                ->whereDoesntHave('participantes', fn ($p) => $p->whereNull('monto_calculado'))
                ->whereNotNull('pago_colaborador_snapshot')->whereNotNull('pago_unitario_snapshot')
                ->whereNotNull('unidad_pago_snapshot')->where('requiere_revision_tarifa', false)
                ->whereNotNull('equipo_descarga')->where('equipo_descarga', '<>', ''))
            ->when(filled($f['cliente'] ?? null), fn ($q) => $q->where('tarifa_cliente_snapshot', $f['cliente']));

        return match ($f['estado']) {
            'todos' => $consulta,
            'confirmados' => $consulta->whereIn('estado', ['validado', 'liquidado']),
            default => $consulta->where('estado', $f['estado']),
        };
    }

    public function conteo(Request $request): JsonResponse
    {
        abort_unless($request->user()->puedeGestionarCostosDescargaContenedores(), 403);
        $f = $request->validate($this->reglasSeleccion());
        $resumen = $this->seleccion($f)
            ->selectRaw('COUNT(*) as total, COUNT(DISTINCT tarifa_cliente_snapshot) as clientes')->first();
        $total = (int) $resumen->total;
        $borradores = 0;
        if (!$total && !in_array($f['estado'], ['todos', 'borrador'], true)) {
            $borradores = $this->seleccion(['estado' => 'borrador'] + $f)->count();
        }

        return response()->json([
            'total' => $total,
            'borradores' => $borradores,
            'clientes' => (int) $resumen->clientes,
            'limite' => self::LIMITE,
            ...(!empty($f['parcial']) ? ['excluidos' => $this->seleccion(['parcial' => false] + $f)->count() - $total] : []),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function porLote(int $id)
    {
        $lote = ConciliacionProforma::lotes()->findOrFail($id);
        $info = $lote->raw_payload['proforma'];
        $datos = $lote->descargas()->orderBy('fecha')->orderBy('id')->limit(self::LIMITE + 1)->get();
        if (!$datos->count() || $datos->count() > self::LIMITE || $datos->count() !== $lote->filas_creadas) {
            throw ValidationException::withMessages(['tipo' => 'Revisa la cantidad de descargas del lote conciliado.']);
        }
        $f = [
            'tipo' => 'proforma', 'carga_id' => $id, 'centro' => $info['grupo'],
            'formato' => TablaDescargas::formatoGrupo($info['grupo']),
            'periodo' => $info['periodo'], 'prefijo' => 'P'.substr($info['periodo'], 5),
            'desde' => $datos->first()->fecha->toDateString(), 'hasta' => $datos->last()->fecha->toDateString(),
            'estado' => $datos->pluck('estado')->unique()->count() === 1 ? $datos->first()->estado : 'varios estados',
            'facturacion_mes' => $info['periodo'],
        ];

        return $this->archivo((new ProformaRecepcion())->crear($datos, $f), $f);
    }

    public function descargar(Request $request)
    {
        abort_unless($request->user()->puedeGestionarCostosDescargaContenedores(), 403);
        if ($request->has('jornada')) {
            $f = $request->validate([
                'tipo' => 'required|in:produccion', 'jornada' => 'required|string|max:100|regex:/^[a-z0-9-]+$/D',
                'carga_id' => 'prohibited',
            ]);
            $simulador = new ProduccionPorJornada();
            $fuente = $simulador->leer($f['jornada']);

            return $this->archivo($simulador->crear($fuente), [
                'tipo' => 'simulacion', 'centro' => $fuente['grupo'], 'periodo' => $fuente['periodo'],
                'estado' => 'por-jornada',
            ]);
        }
        if ($request->has('carga_id')) {
            $lote = $request->validate([
                'tipo' => 'required|in:proforma', 'carga_id' => 'required|integer|min:1', 'ajuste' => 'prohibited', 'motivo' => 'prohibited',
            ]);

            return $this->porLote((int) $lote['carga_id']);
        }
        $f = $request->validate($this->reglasSeleccion() + [
            'tipo' => ['required', 'in:general,proforma,produccion'],
            'periodo' => ['required', 'date_format:Y-m'],
            'formato' => ['required', Rule::in(['auto', ...array_keys(TablaDescargas::FORMATOS)])],
            'ajuste' => ['prohibited'],
            'motivo' => ['prohibited'],
            'base_reparto' => ['exclude_unless:tipo,produccion', 'nullable', 'in:descarga,diaria'],
            'variable' => ['exclude_unless:tipo,produccion', 'required', 'numeric', 'between:0,100'],
            'bono' => ['exclude_unless:tipo,produccion', 'nullable', 'integer', 'between:0,99999999'],
            'divisor' => ['exclude_unless:tipo,produccion', 'required', 'integer', 'between:1,31'],
            'corte' => ['exclude_unless:tipo,produccion', 'nullable', 'date_format:Y-m-d'],
        ]);
        $produccion = $f['tipo'] === 'produccion';
        if ($produccion && \Carbon\CarbonImmutable::parse($f['desde'])->diffInDays($f['hasta']) >= 31) {
            throw ValidationException::withMessages(['hasta' => 'El calculador admite un máximo de 31 días por período.']);
        }
        $f['centro'] = CentroCosto::findOrFail($f['centro_costo_id'])->nombre;
        if ($f['formato'] === 'auto') {
            $f['formato'] = TablaDescargas::formatoGrupo($f['grupo'] ?? null) ?? TablaDescargas::formato($f['centro']);
        }
        $f['prefijo'] = 'P'.substr($f['periodo'], 5);
        $datos = $this->seleccion($f)
            ->when($produccion, fn ($q) => $q->with('participantes.talanaTrabajador:id,talana_id,fecha_ingreso,fecha_termino,nombre,apellido_paterno,apellido_materno'))
            ->orderBy('fecha')->orderBy('id')->limit(self::LIMITE + 1)->get();
        if ($datos->isEmpty() || $datos->count() > self::LIMITE) {
            throw ValidationException::withMessages(['desde' => $datos->isEmpty()
                ? 'No hay descargas con estos filtros. Revisa el centro, las fechas y el estado.'
                : 'Hay más de 2.000 descargas. Divide el período para generar el Excel.']);
        }
        if (!empty($f['parcial'])) {
            $f['pendientes'] = $this->seleccion(['parcial' => false] + $f)
                ->whereNotIn('id', $datos->modelKeys())->withCount('participantes')
                ->orderBy('fecha')->orderBy('id')->limit(self::LIMITE + 1)->get();
            if ($f['pendientes']->count() > self::LIMITE) {
                throw ValidationException::withMessages(['desde' => 'Hay más de 2.000 pendientes. Acorta el período del informe.']);
            }
            $f['excluidos'] = $f['pendientes']->count();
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

        return $this->archivo($libro, $f);
    }

    private function archivo(Libro $libro, array $f)
    {
        $nombre = $f['tipo'].'-'.$f['periodo'].'-'.Str::slug($f['centro']).'-'.Str::slug($f['estado'])
            .(filled($f['grupo'] ?? null) ? '-'.Str::slug($f['grupo']) : '')
            .(!empty($f['parcial']) ? '-parcial' : '').'.xlsx';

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
