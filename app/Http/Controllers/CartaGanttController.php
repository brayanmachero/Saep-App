<?php

namespace App\Http\Controllers;

use App\Models\ProgramaSst;
use App\Models\Rol;
use App\Models\Configuracion;
use App\Models\SstCategoria;
use App\Models\SstActividad;
use App\Models\SstNotificacionLog;
use App\Models\SstSeguimiento;
use App\Models\SstSeguimientoOcurrencia;
use App\Models\SstPlanAccion;
use App\Models\SstReprogramacion;
use App\Models\SstActividadComentario;
use App\Models\SstActividadLog;
use App\Models\CentroCosto;
use App\Models\User;
use App\Http\Controllers\Controller;
use App\Mail\SstActividadAlertaMail;
use App\Notifications\AppNotification;
use App\Services\CartaGanttPdfReportData;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class CartaGanttController extends Controller
{
    // =====================================================
    // PROGRAMA SST (CRUD)
    // =====================================================

    public function index(Request $request)
    {
        $user = $request->user();
        $puedeAccesoGlobal = $this->canAccessAllProgramas($user);
        $query = ProgramaSst::with([
            'creador',
            'centroCosto',
            'responsable',
            'asignados',
            'categorias.actividades.seguimiento',
        ]);
        $this->scopeVisibleProgramas($query, $user);

        $programasVisibles = ProgramaSst::query();
        $this->scopeVisibleProgramas($programasVisibles, $user);
        $anios = (clone $programasVisibles)->distinct()->orderByDesc('anio')->pluck('anio');
        $anioTrabajo = (int) ((clone $programasVisibles)->whereIn('estado', ['ACTIVO', 'BORRADOR'])->max('anio') ?? $anios->first());

        if ($request->filled('anio')) {
            $query->where('anio', $request->anio);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }
        if ($request->filled('centro_costo_id')) {
            $query->where('centro_costo_id', $request->centro_costo_id);
        }

        $programas = $query->orderByDesc('anio')->orderByDesc('created_at')->get();
        $programas->each(function (ProgramaSst $programa) use ($user, $puedeAccesoGlobal) {
            $programa->setAttribute('resumen_operativo', $this->resumenOperativoPrograma($programa, $user, $puedeAccesoGlobal));
        });

        $hayFiltros = $request->filled('anio') || $request->filled('estado') || $request->filled('centro_costo_id');
        $anioAbierto = $programas->contains('anio', $anioTrabajo)
            ? $anioTrabajo
            : (int) $programas->first()?->anio;
        $programasResumen = $hayFiltros ? $programas : $programas->where('anio', $anioAbierto);
        $hoy = today();
        $actividadesFiltradas = $programasResumen->flatMap(fn (ProgramaSst $programa) =>
            $programa->categorias->flatMap(fn (SstCategoria $categoria) => $categoria->actividades)
        );
        $stats = [
            'total' => $programasResumen->count(),
            'activos' => $programasResumen->where('estado', 'ACTIVO')->count(),
            'vencidas' => $actividadesFiltradas
                ->whereNotIn('estado', ['COMPLETADA', 'CANCELADA'])
                ->filter(fn (SstActividad $actividad) => $actividad->fecha_fin?->lt($hoy))
                ->count(),
        ];

        $centros = CentroCosto::orderBy('nombre')->get();
        return view('carta_gantt.index', compact(
            'programas', 'stats', 'centros', 'anios', 'puedeAccesoGlobal',
            'anioTrabajo', 'anioAbierto', 'hayFiltros'
        ));
    }

    /**
     * Tablero ejecutivo para coordinación: compara el avance registrado con la
     * carga que debía estar ejecutada a la fecha de corte.
     */
    public function dashboard(Request $request)
    {
        $user = $request->user();
        abort_unless($user?->tieneAcceso('carta_gantt', 'puede_ver') && $this->canAccessAllProgramas($user), 403);

        $anios = ProgramaSst::query()
            ->distinct()
            ->orderByDesc('anio')
            ->pluck('anio');
        $estado = $request->input('estado', 'ACTIVO');
        $anio = $request->integer('anio') ?: (int) (
            ProgramaSst::when($estado !== '', fn ($query) => $query->where('estado', $estado))->max('anio')
            ?? $anios->first()
            ?? today()->year
        );

        $programasDisponibles = ProgramaSst::with('responsable')
            ->where('anio', $anio)
            ->orderBy('titulo')
            ->get();
        $responsablesGantt = $programasDisponibles
            ->filter(fn (ProgramaSst $programa) => $programa->responsable)
            ->pluck('responsable')
            ->unique('id')
            ->sortBy('nombre_completo')
            ->values();

        $query = ProgramaSst::with([
            'responsable',
            'categorias.actividades.responsableUser',
            'categorias.actividades.seguimiento',
            'categorias.actividades.ocurrencias',
        ])->where('anio', $anio);

        if ($estado !== '') {
            $query->where('estado', $estado);
        }
        if ($request->filled('programa_id')) {
            $query->whereKey($request->integer('programa_id'));
        }
        if ($request->filled('responsable_gantt_id')) {
            $query->where('responsable_id', $request->integer('responsable_gantt_id'));
        }

        $programas = $query->orderBy('titulo')->get();
        $dashboard = $this->construirDashboardGantt($programas, $anio, now()->startOfDay());

        return view('carta_gantt.dashboard', compact(
            'anios',
            'anio',
            'estado',
            'programasDisponibles',
            'responsablesGantt',
            'programas',
            'dashboard'
        ));
    }

    public function misTareas(Request $request)
    {
        $user = $request->user();
        abort_unless($user?->tieneAcceso('carta_gantt', 'puede_ver'), 403);

        $puedeAccesoGlobal = $this->canAccessAllProgramas($user);

        $programasQuery = ProgramaSst::with(['responsable', 'asignados'])
            ->orderByDesc('anio')
            ->orderBy('titulo');
        $this->scopeVisibleProgramas($programasQuery, $user);
        $programas = $programasQuery->get();

        $actividadesQuery = SstActividad::with([
            'categoria.programa',
            'responsableUser',
            'seguimiento',
        ])->whereNotIn('estado', ['COMPLETADA', 'CANCELADA'])
            ->whereHas('categoria.programa', function ($q) use ($user) {
                $this->scopeVisibleProgramas($q, $user);
            });

        if ($request->filled('programa_id')) {
            $actividadesQuery->whereHas('categoria.programa', fn ($q) => $q->whereKey($request->integer('programa_id')));
        }

        if ($puedeAccesoGlobal && $request->filled('responsable_id')) {
            $actividadesQuery->where('responsable_id', $request->integer('responsable_id'));
        }

        if (!$puedeAccesoGlobal && $request->input('alcance') === 'responsable') {
            $actividadesQuery->where('responsable_id', $user->id);
        }

        $actividades = $actividadesQuery->get()
            ->map(function (SstActividad $actividad) {
                $actividad->setAttribute('estado_operativo', $this->estadoOperativoActividad($actividad));
                return $actividad;
            });

        if ($request->filled('estado_operativo')) {
            $estado = $request->input('estado_operativo');
            $actividades = $actividades->filter(fn (SstActividad $actividad) => ($actividad->estado_operativo['clave'] ?? null) === $estado);
        }

        if ($request->filled('prioridad')) {
            $prioridad = strtoupper((string) $request->input('prioridad'));
            $actividades = $actividades->filter(fn (SstActividad $actividad) => $actividad->prioridad === $prioridad);
        }

        if ($request->filled('buscar')) {
            $buscar = mb_strtolower(trim((string) $request->input('buscar')));
            $actividades = $actividades->filter(function (SstActividad $actividad) use ($buscar) {
                $texto = mb_strtolower(collect([
                    $actividad->nombre,
                    $actividad->descripcion,
                    $actividad->responsableUser?->nombre_completo,
                    $actividad->responsableUser?->email,
                    $actividad->categoria?->nombre,
                    $actividad->categoria?->programa?->nombre,
                    $actividad->categoria?->programa?->codigo,
                ])->filter()->join(' '));

                return str_contains($texto, $buscar);
            });
        }

        $prioridadOrden = ['vencida' => 1, 'proxima' => 2, 'pendiente_mes' => 3, 'parcial_mes' => 4, 'al_dia' => 5];
        $actividades = $actividades
            ->sortBy(function (SstActividad $actividad) use ($prioridadOrden) {
                return [
                    $prioridadOrden[$actividad->estado_operativo['clave'] ?? 'al_dia'] ?? 99,
                    $actividad->fecha_fin?->timestamp ?? PHP_INT_MAX,
                    $actividad->categoria?->programa?->titulo ?? '',
                    $actividad->id,
                ];
            })
            ->values();

        $stats = [
            'total' => $actividades->count(),
            'vencidas' => $actividades->where('estado_operativo.clave', 'vencida')->count(),
            'proximas' => $actividades->where('estado_operativo.clave', 'proxima')->count(),
            'pendientes_mes' => $actividades->where('estado_operativo.clave', 'pendiente_mes')->count(),
            'parciales_mes' => $actividades->where('estado_operativo.clave', 'parcial_mes')->count(),
        ];

        $responsables = collect();
        if ($puedeAccesoGlobal) {
            $responsableIds = (clone $actividadesQuery)
                ->whereNotNull('responsable_id')
                ->distinct()
                ->pluck('responsable_id');
            $responsables = User::whereIn('id', $responsableIds)->orderBy('name')->get();
        }

        $porPagina = 40;
        $pagina = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($stats['total'] / $porPagina)));
        $tareasPagina = $actividades->forPage($pagina, $porPagina)->values();
        $tareasPagina->loadMissing(['categoria.programa.asignados', 'ultimoLog']);
        $tareasPagina->each(function (SstActividad $actividad) {
            $actividad->setAttribute('puede_gestionar', $this->canManageActividadStructure($actividad));
        });
        $actividades = (new LengthAwarePaginator($tareasPagina, $stats['total'], $porPagina, $pagina, [
            'path' => $request->url(),
        ]))->appends($request->query());

        return view('carta_gantt.mis_tareas', compact(
            'actividades',
            'programas',
            'responsables',
            'stats',
            'puedeAccesoGlobal'
        ));
    }

    public function notificaciones(Request $request)
    {
        $user = $request->user();
        abort_unless($user?->tieneAcceso('carta_gantt', 'puede_ver'), 403);

        $puedeAccesoGlobal = $this->canAccessAllProgramas($user);

        $logsQuery = SstNotificacionLog::with([
            'user',
            'actividad.responsableUser',
            'actividad.categoria.programa',
        ])->whereHas('actividad.categoria.programa', function ($q) use ($user) {
            $this->scopeVisibleProgramas($q, $user);
        });

        if (!$puedeAccesoGlobal) {
            $logsQuery->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            });
        }

        if ($request->filled('tipo')) {
            $logsQuery->where('tipo', $request->input('tipo'));
        }

        if ($request->filled('email')) {
            $logsQuery->where('email', 'like', '%' . trim((string) $request->input('email')) . '%');
        }

        if ($request->filled('programa_id')) {
            $logsQuery->whereHas('actividad.categoria.programa', fn ($q) => $q->whereKey($request->integer('programa_id')));
        }

        if ($request->filled('desde')) {
            $logsQuery->whereDate('created_at', '>=', $request->date('desde'));
        }

        if ($request->filled('hasta')) {
            $logsQuery->whereDate('created_at', '<=', $request->date('hasta'));
        }

        $logs = $logsQuery->latest()->paginate(40)->withQueryString();

        $programasQuery = ProgramaSst::orderByDesc('anio')->orderBy('titulo');
        $this->scopeVisibleProgramas($programasQuery, $user);
        $programas = $programasQuery->get();

        $statsQuery = SstNotificacionLog::whereHas('actividad.categoria.programa', function ($q) use ($user) {
            $this->scopeVisibleProgramas($q, $user);
        });

        if (!$puedeAccesoGlobal) {
            $statsQuery->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            });
        }

        $stats = [
            'hoy' => (clone $statsQuery)->whereDate('created_at', now()->toDateString())->count(),
            'semana' => (clone $statsQuery)->where('created_at', '>=', now()->subDays(7))->count(),
            'vencidas' => (clone $statsQuery)->where('tipo', 'vencida')->count(),
            'total' => (clone $statsQuery)->count(),
        ];

        return view('carta_gantt.notificaciones', compact('logs', 'programas', 'stats', 'puedeAccesoGlobal'));
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()?->tieneAcceso('carta_gantt', 'puede_crear'), 403);

        $anioSolicitado = $request->integer('anio');
        $hoy = today();
        $anioSugerido = $anioSolicitado >= 2020 && $anioSolicitado <= 2099
            ? $anioSolicitado
            : min(2099, $hoy->month === 12 ? $hoy->year + 1 : $hoy->year);
        $centros = CentroCosto::where('activo', true)->orderBy('nombre')->get();
        $usuarios = User::orderBy('name')->get();

        return view('carta_gantt.create', compact('centros', 'usuarios', 'anioSugerido'));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()?->tieneAcceso('carta_gantt', 'puede_crear'), 403);

        $request->validate([
            'anio'            => 'required|integer|min:2020|max:2099',
            'nombre'          => 'required|string|max:300',
            'descripcion'     => 'nullable|string',
            'estado'          => 'required|string|in:BORRADOR,ACTIVO,CERRADO',
            'centro_costo_id' => 'nullable|exists:centros_costo,id',
            'responsable_id'  => 'nullable|exists:users,id',
            'vista_inicial'   => 'required|string|in:ANUAL,SEMESTRAL,MENSUAL,SEMANAL',
            'mes_inicial'     => 'nullable|integer|min:1|max:12',
            'asignados'       => 'nullable|array',
            'asignados.*'     => 'integer|exists:users,id',
            'siguiente'       => 'nullable|in:importar',
        ]);

        $programa = ProgramaSst::create([
            'anio'            => $request->anio,
            'titulo'          => $request->nombre,
            'descripcion'     => $request->descripcion,
            'estado'          => $request->estado,
            'centro_costo_id' => $request->centro_costo_id,
            'responsable_id'  => $request->responsable_id,
            'vista_inicial'   => $request->vista_inicial,
            'mes_inicial'     => $request->mes_inicial,
            'creado_por'      => auth()->id(),
        ]);

        $asignacion = $this->syncProgramaAsignados($programa, $request);
        $this->registrarProgramaLog($programa, 'programa_creado', 'Programa creado.', [
            'programa' => $this->programaSnapshot($programa->fresh('asignados')),
            'equipo_asignado' => $asignacion['despues'] ?? [],
        ], $request);

        $destino = ['cartaGantt' => $programa];
        if ($request->input('siguiente') === 'importar') {
            $destino['importar'] = 1;
        }

        return redirect()->route('carta-gantt.show', $destino)
            ->with('success', "Programa SST creado — Código: {$programa->codigo}");
    }

    public function show(ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanViewPrograma($cartaGantt);

        $cartaGantt->load([
            'categorias.actividades.seguimiento',
            'categorias.actividades.seguimientoSemanas',
            'categorias.actividades.ocurrencias',
            'categorias.actividades.responsableUser',
            'categorias.actividades.planesAccion',
            'categorias.actividades.reprogramaciones.usuario',
            'categorias.actividades.comentarios.usuario',
            'categorias.actividades.logs.usuario',
            'centroCosto', 'responsable', 'creador', 'asignados', 'logs.usuario',
        ]);
        $usuarios = User::orderBy('name')->get();

        $puedeCrear = $this->canAdministratePrograma($cartaGantt, 'puede_crear');
        $puedeEditar = $this->canManageProgramaStructure($cartaGantt, 'puede_editar');
        $puedeEliminar = $this->canManageProgramaStructure($cartaGantt, 'puede_eliminar');
        $puedeAdministrarPrograma = $this->canAdministratePrograma($cartaGantt, 'puede_editar');
        $puedeGestionarActividades = $puedeEditar;
        $puedeEliminarEstructura = $puedeEliminar;

        $puedeAccesoGlobal = $this->canAccessAllProgramas(auth()->user());

        return view('carta_gantt.show', compact(
            'puedeAccesoGlobal',
            'cartaGantt',
            'usuarios',
            'puedeCrear',
            'puedeEditar',
            'puedeEliminar',
            'puedeAdministrarPrograma',
            'puedeGestionarActividades',
            'puedeEliminarEstructura'
        ));
    }

    public function duplicate(Request $request, ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanAdministratePrograma($cartaGantt, 'puede_crear');

        $data = $request->validate([
            'nombre' => 'required|string|max:300',
        ]);

        $cartaGantt->load([
            'asignados',
            'categorias' => fn ($categories) => $categories->orderBy('orden')->with([
                'actividades' => fn ($activities) => $activities->orderBy('orden')->with([
                    'seguimiento' => fn ($tracking) => $tracking->orderBy('mes'),
                    'planesAccion' => fn ($plans) => $plans->orderBy('id'),
                ]),
            ]),
        ]);

        $copy = DB::transaction(function () use ($cartaGantt, $data, $request) {
            $copy = ProgramaSst::create([
                'anio' => $cartaGantt->anio,
                'titulo' => trim($data['nombre']),
                'descripcion' => $cartaGantt->descripcion,
                'estado' => 'BORRADOR',
                'centro_costo_id' => $cartaGantt->centro_costo_id,
                'responsable_id' => $cartaGantt->responsable_id,
                'vista_inicial' => $cartaGantt->vista_inicial,
                'mes_inicial' => $cartaGantt->mes_inicial,
                'creado_por' => $request->user()->id,
            ]);

            $copy->asignados()->sync($cartaGantt->asignados->pluck('id')->all());

            $summary = ['categorias' => 0, 'actividades' => 0, 'planes_accion' => 0, 'meses_programados' => 0];

            foreach ($cartaGantt->categorias->sortBy('orden') as $categoria) {
                $newCategory = $copy->categorias()->create([
                    'nombre' => $categoria->nombre,
                    'orden' => $categoria->orden,
                ]);
                $summary['categorias']++;

                foreach ($categoria->actividades->sortBy('orden') as $actividad) {
                    $newActivity = $newCategory->actividades()->create([
                        'nombre' => $actividad->nombre,
                        'descripcion' => $actividad->descripcion,
                        'responsable' => $actividad->responsable,
                        'responsable_id' => $actividad->responsable_id,
                        'orden' => $actividad->orden,
                        'fecha_inicio' => $actividad->fecha_inicio,
                        'fecha_fin' => $actividad->fecha_fin,
                        'prioridad' => $actividad->prioridad,
                        'estado' => 'PENDIENTE',
                        'periodicidad' => $actividad->periodicidad,
                        'cantidad_programada' => $actividad->cantidad_programada,
                        'permitir_exceder_meta' => $actividad->permitir_exceder_meta,
                    ]);
                    $summary['actividades']++;

                    foreach ($actividad->seguimiento->where('programado', true) as $seguimiento) {
                        $newActivity->seguimiento()->create([
                            'mes' => $seguimiento->mes,
                            'programado' => true,
                            'realizado' => false,
                            'observacion' => null,
                            'actualizado_por' => null,
                            'fecha_actualizacion' => null,
                            'cantidad_realizada' => 0,
                        ]);
                        $summary['meses_programados']++;
                    }

                    $newActivity->sincronizarOcurrencias();

                    foreach ($actividad->planesAccion as $plan) {
                        $newActivity->planesAccion()->create([
                            'accion' => $plan->accion,
                            'responsable' => $plan->responsable,
                            'fecha_compromiso' => $plan->fecha_compromiso,
                            'estado' => 'PENDIENTE',
                            'observacion' => null,
                            'creado_por' => $request->user()->id,
                        ]);
                        $summary['planes_accion']++;
                    }
                }
            }

            $origin = ['programa_id' => $cartaGantt->id, 'codigo' => $cartaGantt->codigo, 'titulo' => $cartaGantt->titulo];
            $this->registrarProgramaLog($copy, 'programa_duplicado', 'Programa creado desde una copia en borrador.', [
                'origen' => $origin,
                'estructura_copiada' => $summary,
                'avance_reiniciado' => true,
            ], $request);
            $this->registrarProgramaLog($cartaGantt, 'programa_duplicado_como_plantilla', 'Se creó una copia en borrador de este programa.', [
                'copia_id' => $copy->id,
                'copia_codigo' => $copy->codigo,
                'copia_titulo' => $copy->titulo,
            ], $request);

            return $copy;
        });

        return redirect()->route('carta-gantt.edit', $copy)
            ->with('success', 'Programa duplicado como borrador. Revisa y ajusta los datos antes de activarlo.');
    }

    public function exportPdf(Request $request, ProgramaSst $cartaGantt, CartaGanttPdfReportData $reportData)
    {
        $this->abortUnlessCanViewPrograma($cartaGantt);

        $tipo = (string) $request->query('tipo', 'anual');
        $parametros = validator([
            'tipo' => $tipo,
            'mes' => $request->query('mes'),
            'semestre' => $request->query('semestre'),
        ], [
            'tipo' => 'required|in:anual,semestral,mensual',
            'mes' => 'required_if:tipo,mensual|nullable|integer|between:1,12',
            'semestre' => 'required_if:tipo,semestral|nullable|integer|between:1,2',
        ])->validate();
        $mes = $tipo === 'mensual' ? (int) $parametros['mes'] : null;
        $semestre = $tipo === 'semestral' ? (int) $parametros['semestre'] : null;

        $cartaGantt->load([
            'categorias.actividades.seguimiento',
            'categorias.actividades.seguimientoSemanas',
            'categorias.actividades.ocurrencias',
            'categorias.actividades.responsableUser',
            'categorias.actividades.planesAccion',
            'categorias.actividades.reprogramaciones.usuario',
            'centroCosto', 'responsable', 'creador', 'asignados',
        ]);

        $datosReporte = $reportData->build($cartaGantt, $tipo, $mes, $semestre);
        $actividades = $datosReporte['actividadesPeriodo'];
        $resumenes = $datosReporte['resumenActividades'];
        $mesesSeleccionados = $datosReporte['mesesSeleccionados'];
        $estados = collect($resumenes)->pluck('estado');
        $vencidas = $actividades->filter(fn ($a) => $resumenes[$a->id]['vencida'])->values();
        $reprogramaciones = SstReprogramacion::whereIn('actividad_id', $actividades->pluck('id'))
            ->where(fn ($q) => $q->whereIn('mes_original', $mesesSeleccionados)->orWhereIn('mes_nuevo', $mesesSeleccionados))
            ->with(['actividad', 'usuario'])
            ->orderByDesc('created_at')
            ->get();
        $prioridades = [
            'ALTA' => $actividades->where('prioridad', 'ALTA')->count(),
            'MEDIA' => $actividades->where('prioridad', 'MEDIA')->count(),
            'BAJA' => $actividades->where('prioridad', 'BAJA')->count(),
        ];

        $pdf = Pdf::loadView('pdf.carta_gantt_reporte', array_merge($datosReporte, [
            'cartaGantt' => $cartaGantt,
            'mesActual' => (int) now()->month,
            'totalAct' => $actividades->count(),
            'completadas' => $estados->filter(fn ($estado) => $estado === 'COMPLETADA')->count(),
            'enProgreso' => $estados->filter(fn ($estado) => $estado === 'EN_PROGRESO')->count(),
            'canceladas' => $estados->filter(fn ($estado) => $estado === 'CANCELADA')->count(),
            'pendientes' => $estados->filter(fn ($estado) => $estado === 'PENDIENTE')->count(),
            'vencidas' => $vencidas,
            'reprogramaciones' => $reprogramaciones,
            'prioridades' => $prioridades,
        ]))->setPaper('a4', 'landscape')->setOptions([
            'isRemoteEnabled'      => true,
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled'         => true,
            'defaultFont'          => 'DejaVu Sans',
            'dpi'                  => 96,
        ]);

        // Apply pagination after every page has been rendered so it appears on all sheets.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'bold');
        $canvas->page_text($canvas->get_width() - 105, $canvas->get_height() - 18, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 6.5, [0.29, 0.33, 0.41]);

        $sufijo = match ($tipo) {
            'mensual' => sprintf('Mensual_%02d', $mes),
            'semestral' => 'Semestral_' . $semestre,
            default => 'Anual',
        };
        $filename = "Reporte_{$cartaGantt->codigo}_{$sufijo}_{$cartaGantt->anio}.pdf";
        return $pdf->download($filename);
    }

    public function edit(ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanAdministratePrograma($cartaGantt);

        $cartaGantt->load('asignados');
        $centros  = CentroCosto::where('activo', true)->orderBy('nombre')->get();
        $usuarios = User::orderBy('name')->get();
        return view('carta_gantt.edit', compact('cartaGantt', 'centros', 'usuarios'));
    }

    public function update(Request $request, ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanAdministratePrograma($cartaGantt);
        $cartaGantt->loadMissing('asignados');
        $antes = $this->programaSnapshot($cartaGantt);

        $request->validate([
            'nombre'          => 'required|string|max:300',
            'anio'            => 'required|integer|min:2020|max:2099',
            'estado'          => 'required|string|in:BORRADOR,ACTIVO,CERRADO',
            'centro_costo_id' => 'nullable|exists:centros_costo,id',
            'responsable_id'  => 'nullable|exists:users,id',
            'vista_inicial'   => 'required|string|in:ANUAL,SEMESTRAL,MENSUAL,SEMANAL',
            'mes_inicial'     => 'nullable|integer|min:1|max:12',
            'asignados'       => 'nullable|array',
            'asignados.*'     => 'integer|exists:users,id',
        ]);

        $cartaGantt->update([
            'titulo'          => $request->nombre,
            'anio'            => $request->anio,
            'descripcion'     => $request->descripcion,
            'estado'          => $request->estado,
            'centro_costo_id' => $request->centro_costo_id,
            'responsable_id'  => $request->responsable_id,
            'vista_inicial'   => $request->vista_inicial,
            'mes_inicial'     => $request->mes_inicial,
        ]);

        $asignacion = $this->syncProgramaAsignados($cartaGantt, $request);
        $cartaGantt->refresh()->load('asignados');
        $this->registrarProgramaLog($cartaGantt, 'programa_actualizado', 'Programa actualizado.', [
            'campos' => $this->diffCambios($antes, $this->programaSnapshot($cartaGantt)),
            'equipo_asignado' => $asignacion['cambio'] ? $asignacion : null,
        ], $request);

        return redirect()->route('carta-gantt.show', $cartaGantt)
            ->with('success', 'Programa actualizado.');
    }

    public function destroy(ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanAdministratePrograma($cartaGantt, 'puede_eliminar');

        $cartaGantt->update(['estado' => 'CERRADO']);
        $this->registrarProgramaLog($cartaGantt, 'programa_cerrado', 'Programa cerrado.', [
            'estado' => 'CERRADO',
        ], request());
        return redirect()->route('carta-gantt.index')
            ->with('success', 'Programa cerrado correctamente.');
    }

    // =====================================================
    // CATEGORÍAS
    // =====================================================

    public function storeCategoria(Request $request, ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanAdministratePrograma($cartaGantt, 'puede_crear');

        $request->validate([
            'nombre' => 'required|string|max:200',
            'orden'  => 'nullable|integer|min:1',
        ]);
        $categoria = $cartaGantt->categorias()->create([
            'nombre' => $request->nombre,
            'orden'  => $request->orden ?? ($cartaGantt->categorias()->max('orden') + 1),
        ]);
        $this->registrarProgramaLog($cartaGantt, 'categoria_creada', 'Categoria creada.', [
            'categoria_id' => $categoria->id,
            'nombre' => $categoria->nombre,
            'orden' => $categoria->orden,
        ], $request);
        return back()->with('success', 'Categoría agregada.');
    }

    public function destroyCategoria(SstCategoria $categoria)
    {
        $categoria->loadMissing('programa');
        $this->abortUnlessCanManageProgramaStructure($categoria->programa, 'puede_eliminar');

        $this->registrarProgramaLog($categoria->programa, 'categoria_eliminada', 'Categoria eliminada.', [
            'categoria_id' => $categoria->id,
            'nombre' => $categoria->nombre,
            'orden' => $categoria->orden,
        ], request());

        $categoria->delete();
        return back()->with('success', 'Categoría eliminada.');
    }

    // =====================================================
    // ACTIVIDADES
    // =====================================================

    public function storeActividad(Request $request, SstCategoria $categoria)
    {
        $categoria->loadMissing('programa');
        $this->abortUnlessCanAdministratePrograma($categoria->programa, 'puede_crear');

        $request->validate([
            'nombre'              => 'required|string|max:300',
            'responsable_id'      => 'nullable|exists:users,id',
            'fecha_inicio'        => 'nullable|date',
            'fecha_fin'           => 'nullable|date|after_or_equal:fecha_inicio',
            'prioridad'           => 'nullable|string|in:ALTA,MEDIA,BAJA',
            'periodicidad'        => 'nullable|string|in:' . implode(',', array_keys(SstActividad::periodicidadesMap())),
            'meses_prog'          => 'nullable|array',
            'meses_prog.*'        => 'integer|min:1|max:12',
            'cantidad_programada' => 'nullable|integer|min:1|max:999',
            'permitir_exceder_meta' => 'nullable|boolean',
        ]);

        $actividad = $categoria->actividades()->create([
            'nombre'              => $request->nombre,
            'descripcion'         => $request->descripcion,
            'responsable'         => $request->responsable_id
                ? User::find($request->responsable_id)?->nombre_completo
                : $request->responsable_nombre,
            'responsable_id'      => $request->responsable_id,
            'fecha_inicio'        => $request->fecha_inicio,
            'fecha_fin'           => $request->fecha_fin,
            'prioridad'           => $request->prioridad ?? 'MEDIA',
            'periodicidad'        => $request->periodicidad,
            'cantidad_programada' => $request->cantidad_programada ?? 1,
            'permitir_exceder_meta' => $request->boolean('permitir_exceder_meta'),
            'orden'               => $categoria->actividades()->max('orden') + 1,
        ]);

        // Si hay periodicidad sin meses manuales: auto-calcular meses programados
        $mesesProg = $request->get('meses_prog', []);
        if (empty($mesesProg) && $request->periodicidad) {
            $mesesProg = SstActividad::mesesProgramadosPorPeriodicidad($request->periodicidad);
        }

        // Auto-asignar fecha_fin basada en el último mes programado si no se especificó
        if (!$request->fecha_fin && !empty($mesesProg)) {
            $anio = $categoria->programa->anio ?? date('Y');
            $ultimoMes = max($mesesProg);
            $actividad->update([
                'fecha_fin' => \Carbon\Carbon::create($anio, $ultimoMes)->endOfMonth()->toDateString(),
            ]);
        }

        // Auto-asignar fecha_inicio si no se especificó
        if (!$request->fecha_inicio && !empty($mesesProg)) {
            $anio = $categoria->programa->anio ?? date('Y');
            $primerMes = min($mesesProg);
            $actividad->update([
                'fecha_inicio' => \Carbon\Carbon::create($anio, $primerMes, 1)->toDateString(),
            ]);
        }

        // Crear seguimiento para meses programados
        foreach ($mesesProg as $mes) {
            $actividad->seguimiento()->updateOrCreate(
                ['mes' => (int) $mes],
                ['programado' => true]
            );
        }

        $actividad->fresh()->sincronizarOcurrencias();

        // Notificar al responsable + CC jefe del programa + superadmins
        $this->enviarNotificacionActividad($actividad, 'asignacion');
        $this->registrarActividadLog($actividad, 'actividad_creada', 'Actividad creada.', [
            'actividad' => $this->actividadSnapshot($actividad->fresh(['seguimiento'])),
            'meses_programados' => collect($mesesProg)->map(fn ($mes) => (int) $mes)->values()->all(),
        ], $request);

        return back()->with('success', 'Actividad agregada.');
    }

    public function updateActividad(Request $request, SstActividad $actividad)
    {
        $this->abortUnlessCanManageActividadStructure($actividad);
        $actividad->loadMissing('seguimiento');
        $usabaSeguimientoPorOcurrencia = $actividad->usaSeguimientoPorOcurrencia();
        $antes = $this->actividadSnapshot($actividad);
        $mesesAntes = $actividad->seguimiento
            ->where('programado', true)
            ->pluck('mes')
            ->map(fn ($mes) => (int) $mes)
            ->values()
            ->all();

        $request->validate([
            'nombre'              => 'required|string|max:300',
            'responsable_id'      => 'nullable|exists:users,id',
            'fecha_inicio'        => 'nullable|date',
            'fecha_fin'           => 'nullable|date|after_or_equal:fecha_inicio',
            'prioridad'           => 'nullable|string|in:ALTA,MEDIA,BAJA',
            'estado'              => 'nullable|string|in:' . implode(',', array_keys(SstActividad::estadosMap())),
            'periodicidad'        => 'nullable|string|in:' . implode(',', array_keys(SstActividad::periodicidadesMap())),
            'meses_prog'          => 'nullable|array',
            'meses_prog.*'        => 'integer|min:1|max:12',
            'cantidad_programada' => 'nullable|integer|min:1|max:999',
            'permitir_exceder_meta' => 'nullable|boolean',
        ]);

        $actividad->update([
            'nombre'              => $request->nombre,
            'descripcion'         => $request->descripcion,
            'responsable'         => $request->responsable_id
                ? User::find($request->responsable_id)?->nombre_completo
                : ($request->responsable_nombre ?? $actividad->responsable),
            'responsable_id'      => $request->responsable_id,
            'fecha_inicio'        => $request->fecha_inicio,
            'fecha_fin'           => $request->fecha_fin,
            'prioridad'           => $request->prioridad ?? $actividad->prioridad,
            'estado'              => $request->estado ?? $actividad->estado,
            'periodicidad'        => $request->periodicidad,
            'cantidad_programada' => $request->cantidad_programada ?? $actividad->cantidad_programada,
            'permitir_exceder_meta' => $request->has('permitir_exceder_meta') ? $request->boolean('permitir_exceder_meta') : $actividad->permitir_exceder_meta,
        ]);

        // Actualizar meses programados si se enviaron checkboxes
        if ($request->has('has_meses_prog')) {
            $mesesSeleccionados = collect($request->get('meses_prog', []))->map(fn($m) => (int) $m)->filter(fn($m) => $m >= 1 && $m <= 12);

            for ($m = 1; $m <= 12; $m++) {
                if ($mesesSeleccionados->contains($m)) {
                    $actividad->seguimiento()->updateOrCreate(
                        ['mes' => $m],
                        ['programado' => true]
                    );
                } else {
                    // Desprogramar (pero conservar si ya fue realizado)
                    $seg = $actividad->seguimiento()->where('mes', $m)->first();
                    if ($seg && !$seg->realizado) {
                        $seg->update(['programado' => false]);
                    }
                }
            }
        }

        $actividad->refresh();
        if ($actividad->usaSeguimientoPorOcurrencia()) {
            $actividad->sincronizarOcurrencias();
        } elseif ($usabaSeguimientoPorOcurrencia) {
            $actividad->ocurrencias()->where('programado', true)->update(['programado' => false]);
        }

        $this->recalcularEstadoActividad($actividad);
        $actividad->refresh()->load('seguimiento');
        $despues = $this->actividadSnapshot($actividad);
        $mesesDespues = $actividad->seguimiento
            ->where('programado', true)
            ->pluck('mes')
            ->map(fn ($mes) => (int) $mes)
            ->values()
            ->all();

        $this->registrarActividadLog($actividad, 'actividad_actualizada', 'Actividad actualizada.', [
            'campos' => $this->diffCambios($antes, $despues),
            'meses_programados' => $this->diffCambios(['meses' => $mesesAntes], ['meses' => $mesesDespues])['meses'] ?? null,
        ], $request);

        return back()->with('success', 'Actividad actualizada.');
    }

    public function asignarResponsableActividades(Request $request, ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanAdministratePrograma($cartaGantt);

        $data = $request->validate([
            'actividad_ids' => ['required', 'array', 'min:1', 'max:500'],
            'actividad_ids.*' => ['required', 'integer', 'distinct'],
            'responsable_id' => ['required', 'integer', Rule::exists('users', 'id')->where('activo', true)->withoutTrashed()],
        ], [
            'actividad_ids.required' => 'Selecciona al menos una actividad.',
            'actividad_ids.max' => 'Selecciona hasta 500 actividades por asignación.',
            'responsable_id.required' => 'Selecciona un responsable.',
            'responsable_id.exists' => 'Selecciona una persona con cuenta activa.',
        ]);

        $responsable = User::where('activo', true)->findOrFail($data['responsable_id']);
        $cambios = DB::transaction(function () use ($cartaGantt, $data, $responsable, $request) {
            $actividades = SstActividad::whereKey($data['actividad_ids'])
                ->whereHas('categoria', fn ($query) => $query->where('programa_id', $cartaGantt->id))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($actividades->count() !== count($data['actividad_ids'])) {
                throw ValidationException::withMessages([
                    'actividad_ids' => 'Alguna actividad ya no está disponible en este programa. Revisa la selección.',
                ]);
            }

            $actualizadas = 0;
            foreach ($actividades as $actividad) {
                if ((int) $actividad->responsable_id === (int) $responsable->id) {
                    continue;
                }

                $antes = ['id' => $actividad->responsable_id, 'nombre' => $actividad->responsable];
                $actividad->update([
                    'responsable_id' => $responsable->id,
                    'responsable' => $responsable->nombre_completo ?: $responsable->name,
                ]);

                $this->registrarActividadLog($actividad, 'responsable_asignado', 'Responsable actualizado desde el cronograma.', [
                    'responsable' => ['antes' => $antes, 'despues' => ['id' => $responsable->id, 'nombre' => $actividad->responsable]],
                ], $request);
                $actualizadas++;
            }

            return $actualizadas;
        }, 3);

        $mensaje = match ($cambios) {
            0 => 'La selección ya tenía ese responsable.',
            1 => 'Responsable actualizado en 1 actividad.',
            default => "Responsable actualizado en {$cambios} actividades.",
        };

        return redirect()->to(route('carta-gantt.show', $cartaGantt) . '#cronograma')->with('success', $mensaje);
    }

    public function destroyActividad(SstActividad $actividad)
    {
        $this->abortUnlessCanManageActividadStructure($actividad, 'puede_eliminar');
        $actividad->loadMissing('seguimiento');
        $this->registrarActividadLog($actividad, 'actividad_eliminada', 'Actividad eliminada.', [
            'actividad' => $this->actividadSnapshot($actividad),
        ], request());

        $actividad->delete();
        return back()->with('success', 'Actividad eliminada.');
    }

    // =====================================================
    // SEGUIMIENTO (AJAX)
    // =====================================================

    public function updateSeguimiento(Request $request, SstActividad $actividad)
    {
        if (!$this->canManageActividadStructure($actividad)) {
            return response()->json(['error' => 'No tiene permiso para editar seguimiento.'], 403);
        }

        if ($actividad->usaSeguimientoPorOcurrencia()) {
            return response()->json([
                'error' => 'Las actividades diarias y semanales se actualizan por cada ocurrencia del calendario.',
            ], 422);
        }

        if ($actividad->periodicidad === 'MENSUAL') {
            return response()->json([
                'error' => 'Las actividades mensuales se registran desde la semana en que se realizaron.',
            ], 422);
        }

        $request->validate([
            'mes'         => 'required|integer|min:1|max:12',
            'observacion' => 'nullable|string|max:1000',
        ]);

        $cantProg = max(1, (int) $actividad->cantidad_programada);
        $seg = $actividad->seguimiento()->where('mes', $request->mes)->first();
        $antes = $seg ? $seg->only(['programado', 'realizado', 'cantidad_realizada', 'observacion']) : null;

        if ($cantProg <= 1) {
            // Comportamiento original: toggle binario
            $nuevoRealizado = $seg ? !$seg->realizado : true;
            $nuevaCantReal  = $nuevoRealizado ? 1 : 0;
        } else {
            // Contador: incrementar, si llega al máximo → resetear a 0
            $cantActual    = $seg ? (int) $seg->cantidad_realizada : 0;
            $nuevaCantReal = $cantActual >= $cantProg ? 0 : $cantActual + 1;
            $nuevoRealizado = $nuevaCantReal >= $cantProg;
        }

        $segActualizado = $actividad->seguimiento()->updateOrCreate(
            ['mes' => $request->mes],
            [
                'programado'          => true,
                'realizado'           => $nuevoRealizado,
                'cantidad_realizada'  => $nuevaCantReal,
                'observacion'         => $request->observacion,
                'actualizado_por'     => auth()->id(),
                'fecha_actualizacion' => now(),
            ]
        );

        $this->recalcularEstadoActividad($actividad);
        $this->registrarActividadLog($actividad, 'seguimiento_actualizado', "Seguimiento actualizado para mes {$request->mes}.", [
            'mes' => (int) $request->mes,
            'antes' => $antes,
            'despues' => $segActualizado->only(['programado', 'realizado', 'cantidad_realizada', 'observacion']),
        ], $request);

        return response()->json([
            'success'            => true,
            'realizado'          => $nuevoRealizado,
            'cantidad_realizada' => $nuevaCantReal,
            'cantidad_programada'=> $cantProg,
            'estado'             => $actividad->fresh()->estado,
        ]);
    }

    public function updateSeguimientoSemana(Request $request, SstActividad $actividad)
    {
        if (!$this->canManageActividadStructure($actividad)) {
            return response()->json(['error' => 'No tiene permiso para editar seguimiento.'], 403);
        }

        abort_unless($actividad->periodicidad === 'MENSUAL', 404);

        $datos = $request->validate([
            'mes' => 'required|integer|min:1|max:12',
            'semana_inicio' => 'required|date_format:Y-m-d',
            'direccion' => 'required|integer|in:-1,1',
        ]);

        $mes = (int) $datos['mes'];
        $inicio = Carbon::createFromFormat('Y-m-d', $datos['semana_inicio'])->startOfDay();
        $actividad->loadMissing('categoria.programa');
        $anio = (int) $actividad->categoria->programa->anio;
        if ($inicio->year !== $anio || $inicio->month !== $mes || ($inicio->day !== 1 && $inicio->dayOfWeek !== Carbon::MONDAY)) {
            return response()->json(['error' => 'La semana seleccionada no corresponde a este mes.'], 422);
        }

        return DB::transaction(function () use ($actividad, $datos, $mes, $inicio, $request) {
            $seguimiento = $actividad->seguimiento()->where('mes', $mes)->lockForUpdate()->first();
            if (!$seguimiento?->programado) {
                return response()->json(['error' => 'Esta actividad no está programada para el mes seleccionado.'], 422);
            }

            $meta = max(1, (int) $actividad->cantidad_programada);
            $totalAnterior = max(0, (int) $seguimiento->cantidad_realizada);
            $semana = $actividad->seguimientoSemanas()
                ->where('mes', $mes)
                ->whereDate('semana_inicio', $inicio->toDateString())
                ->lockForUpdate()
                ->first();
            $avanceSemanaAnterior = (int) ($semana?->cantidad_realizada ?? 0);

            if ($meta === 1 && !$actividad->permitir_exceder_meta && $totalAnterior <= 1) {
                if ($totalAnterior > 0) {
                    $actividad->seguimientoSemanas()->where('mes', $mes)->update([
                        'cantidad_realizada' => 0,
                        'actualizado_por' => $request->user()->id,
                        'fecha_actualizacion' => now(),
                    ]);
                    $totalNuevo = 0;
                } else {
                    $actividad->seguimientoSemanas()->where('mes', $mes)->update([
                        'cantidad_realizada' => 0,
                        'actualizado_por' => $request->user()->id,
                        'fecha_actualizacion' => now(),
                    ]);
                    $semana ??= $actividad->seguimientoSemanas()->firstOrNew([
                        'mes' => $mes,
                        'semana_inicio' => $inicio->toDateString(),
                    ]);
                    $semana->fill([
                        'cantidad_realizada' => 1,
                        'actualizado_por' => $request->user()->id,
                        'fecha_actualizacion' => now(),
                    ])->save();
                    $totalNuevo = 1;
                }
            } elseif ((int) $datos['direccion'] === 1) {
                if ($totalAnterior >= $meta && !$actividad->permitir_exceder_meta) {
                    return response()->json(['error' => 'La meta mensual ya está completa.'], 422);
                }
                $semana ??= $actividad->seguimientoSemanas()->firstOrNew([
                    'mes' => $mes,
                    'semana_inicio' => $inicio->toDateString(),
                ]);
                $semana->fill([
                    'cantidad_realizada' => $avanceSemanaAnterior + 1,
                    'actualizado_por' => $request->user()->id,
                    'fecha_actualizacion' => now(),
                ])->save();
                $totalNuevo = $totalAnterior + 1;
            } else {
                if (!$semana || $avanceSemanaAnterior === 0) {
                    return response()->json(['error' => 'No hay avances registrados en esta semana para quitar.'], 422);
                }
                $semana->update([
                    'cantidad_realizada' => $avanceSemanaAnterior - 1,
                    'actualizado_por' => $request->user()->id,
                    'fecha_actualizacion' => now(),
                ]);
                $totalNuevo = max(0, $totalAnterior - 1);
            }

            $seguimiento->update([
                'cantidad_realizada' => $totalNuevo,
                'realizado' => $totalNuevo >= $meta,
                'actualizado_por' => $request->user()->id,
                'fecha_actualizacion' => now(),
            ]);
            $this->recalcularEstadoActividad($actividad);

            $this->registrarActividadLog($actividad, 'seguimiento_semanal_actualizado', 'Avance mensual registrado por semana.', [
                'mes' => $mes,
                'semana_inicio' => $inicio->toDateString(),
                'total_antes' => $totalAnterior,
                'total_despues' => $totalNuevo,
                'semana_antes' => $avanceSemanaAnterior,
                'semana_despues' => $meta === 1 && $totalNuevo === 0 ? 0 : (int) $semana?->fresh()?->cantidad_realizada,
            ], $request);

            $actividadActual = $actividad->fresh(['seguimiento', 'seguimientoSemanas']);
            $semanas = $actividadActual->seguimientoSemanas->where('mes', $mes);

            return response()->json([
                'success' => true,
                'seguimiento' => $actividadActual->seguimiento_por_mes[$mes],
                'semanas' => $semanas->map(fn ($item) => [
                    'mes' => $mes,
                    'semana_inicio' => $item->semana_inicio->toDateString(),
                    'cantidad_realizada' => (int) $item->cantidad_realizada,
                ])->values(),
                'sin_semana' => max(0, $totalNuevo - $semanas->sum('cantidad_realizada')),
                'estado' => $actividadActual->estado,
            ]);
        });
    }

    public function toggleOcurrencia(Request $request, SstActividad $actividad, SstSeguimientoOcurrencia $ocurrencia)
    {
        if (!$this->canManageActividadStructure($actividad)) {
            return response()->json(['error' => 'No tiene permiso para editar seguimiento.'], 403);
        }

        abort_unless($ocurrencia->actividad_id === $actividad->id && $ocurrencia->programado && $actividad->usaSeguimientoPorOcurrencia(), 404);

        $ocurrencia->update([
            'realizado' => !$ocurrencia->realizado,
            'actualizado_por' => $request->user()->id,
            'fecha_actualizacion' => now(),
        ]);

        $actividad->sincronizarResumenDesdeOcurrencias($ocurrencia->fecha_programada->month, $request->user()->id);
        $this->recalcularEstadoActividad($actividad);
        $resumen = $actividad->fresh(['ocurrencias', 'seguimiento'])->seguimiento_por_mes[$ocurrencia->fecha_programada->month];

        $this->registrarActividadLog($actividad, 'ocurrencia_actualizada', 'Seguimiento de ocurrencia actualizado.', [
            'fecha' => $ocurrencia->fecha_programada->toDateString(),
            'tipo' => $ocurrencia->tipo,
            'realizado' => (bool) $ocurrencia->fresh()->realizado,
        ], $request);

        return response()->json([
            'success' => true,
            'ocurrencia' => $ocurrencia->fresh(),
            'resumen' => $resumen,
            'estado' => $actividad->fresh()->estado,
        ]);
    }

    public function resetOcurrencias(Request $request, SstActividad $actividad)
    {
        if (!$this->canManageActividadStructure($actividad)) {
            return response()->json(['error' => 'No tiene permiso para editar seguimiento.'], 403);
        }

        abort_unless($actividad->usaSeguimientoPorOcurrencia(), 404);

        $datos = $request->validate([
            'ocurrencia_ids' => 'required|array|min:1|max:31',
            'ocurrencia_ids.*' => 'required|integer|distinct',
        ]);

        return DB::transaction(function () use ($actividad, $datos, $request) {
            $ocurrencias = $actividad->ocurrencias()
                ->whereIn('id', $datos['ocurrencia_ids'])
                ->where('programado', true)
                ->lockForUpdate()
                ->get();

            if ($ocurrencias->count() !== count($datos['ocurrencia_ids'])) {
                return response()->json(['error' => 'Una o más fechas ya no pertenecen a esta actividad.'], 422);
            }

            $marcadas = $ocurrencias->where('realizado', true);
            if ($marcadas->isNotEmpty()) {
                $actividad->ocurrencias()->whereIn('id', $marcadas->pluck('id'))->update([
                    'realizado' => false,
                    'actualizado_por' => $request->user()->id,
                    'fecha_actualizacion' => now(),
                ]);

                $meses = $ocurrencias->map(fn ($o) => $o->fecha_programada->month)->unique();
                foreach ($meses as $mes) {
                    $actividad->sincronizarResumenDesdeOcurrencias($mes, $request->user()->id);
                }
                $this->recalcularEstadoActividad($actividad);

                $this->registrarActividadLog($actividad, 'ocurrencias_reiniciadas', 'Avance del período reiniciado.', [
                    'fechas_desmarcadas' => $marcadas->pluck('fecha_programada')->map(fn ($fecha) => $fecha->toDateString())->values()->all(),
                ], $request);
            }

            $actividadActual = $actividad->fresh(['ocurrencias', 'seguimiento']);
            $resumenes = [];
            foreach ($ocurrencias->map(fn ($o) => $o->fecha_programada->month)->unique() as $mes) {
                $resumenes[$mes] = $actividadActual->seguimiento_por_mes[$mes];
            }

            return response()->json([
                'success' => true,
                'ocurrencias' => $ocurrencias->pluck('id')->map(fn ($id) => ['id' => $id, 'realizado' => false])->values(),
                'resumenes' => $resumenes,
                'estado' => $actividadActual->estado,
            ]);
        });
    }

    // =====================================================
    // PLAN DE ACCIÓN
    // =====================================================

    public function storePlanAccion(Request $request, SstActividad $actividad)
    {
        $this->abortUnlessCanManageActividadStructure($actividad);

        $request->validate([
            'accion'            => 'required|string|max:500',
            'responsable'       => 'nullable|string|max:200',
            'fecha_compromiso'  => 'nullable|date',
        ]);

        $plan = $actividad->planesAccion()->create([
            'accion'           => $request->accion,
            'responsable'      => $request->responsable,
            'fecha_compromiso' => $request->fecha_compromiso,
            'estado'           => 'PENDIENTE',
            'observacion'      => $request->observacion,
            'creado_por'       => auth()->id(),
        ]);
        $this->registrarActividadLog($actividad, 'plan_creado', 'Plan de accion creado.', [
            'plan_id' => $plan->id,
            'plan' => $plan->only(['accion', 'responsable', 'fecha_compromiso', 'estado', 'observacion']),
        ], $request);

        return back()->with('success', 'Plan de acción creado.');
    }

    public function updatePlanAccion(Request $request, SstPlanAccion $plan)
    {
        $plan->loadMissing('actividad.categoria.programa');
        $this->abortUnlessCanManageActividadStructure($plan->actividad);
        $antes = $plan->only(['estado', 'observacion']);

        $request->validate([
            'estado'      => 'required|string|in:' . implode(',', array_keys(SstPlanAccion::estadosMap())),
            'observacion' => 'nullable|string',
        ]);

        $plan->update([
            'estado'      => $request->estado,
            'observacion' => $request->observacion,
        ]);
        $plan->refresh();
        $this->registrarActividadLog($plan->actividad, 'plan_actualizado', 'Plan de accion actualizado.', [
            'plan_id' => $plan->id,
            'campos' => $this->diffCambios($antes, $plan->only(['estado', 'observacion'])),
        ], $request);

        return back()->with('success', 'Plan de acción actualizado.');
    }

    public function destroyPlanAccion(SstPlanAccion $plan)
    {
        $plan->loadMissing('actividad.categoria.programa');
        $this->abortUnlessCanManageActividadStructure($plan->actividad, 'puede_eliminar');
        $this->registrarActividadLog($plan->actividad, 'plan_eliminado', 'Plan de accion eliminado.', [
            'plan_id' => $plan->id,
            'plan' => $plan->only(['accion', 'responsable', 'fecha_compromiso', 'estado', 'observacion']),
        ], request());

        $plan->delete();
        return back()->with('success', 'Plan de acción eliminado.');
    }

    // =====================================================
    // COMENTARIOS OPERATIVOS
    // =====================================================

    public function storeComentario(Request $request, SstActividad $actividad)
    {
        $this->abortUnlessCanManageActividadStructure($actividad);

        $request->validate([
            'comentario' => 'required|string|max:1000',
        ]);

        $comentario = $actividad->comentarios()->create([
            'user_id' => auth()->id(),
            'comentario' => trim($request->comentario),
        ]);
        $this->registrarActividadLog($actividad, 'comentario_creado', 'Comentario agregado.', [
            'comentario_id' => $comentario->id,
            'comentario' => $comentario->comentario,
        ], $request);

        return back()->with('success', 'Comentario agregado.');
    }

    public function destroyComentario(SstActividadComentario $comentario)
    {
        $comentario->loadMissing('actividad.categoria.programa');
        $actividad = $comentario->actividad;
        $programa = $actividad?->categoria?->programa;
        $user = auth()->user();

        $esAutor = $user && (int) $comentario->user_id === (int) $user->id;
        $puedeEliminar = ($esAutor && $this->canManageActividadStructure($actividad))
            || ($programa && $this->canAdministratePrograma($programa, 'puede_eliminar'));

        abort_unless($puedeEliminar, 403);
        $this->registrarActividadLog($actividad, 'comentario_eliminado', 'Comentario eliminado.', [
            'comentario_id' => $comentario->id,
            'comentario' => $comentario->comentario,
            'autor_id' => $comentario->user_id,
        ], request());

        $comentario->delete();

        return back()->with('success', 'Comentario eliminado.');
    }

    // =====================================================
    // REPROGRAMACIÓN
    // =====================================================

    public function reprogramarActividad(Request $request, SstActividad $actividad)
    {
        $actividad->loadMissing('categoria.programa');
        $this->abortUnlessCanManageActividadStructure($actividad);

        $request->validate([
            'mes_original' => 'required|integer|min:1|max:12',
            'mes_nuevo'    => 'required|integer|min:1|max:12|different:mes_original',
            'motivo'       => 'required|string|max:500',
        ]);

        $mesOrig = (int) $request->mes_original;
        $mesNuevo = (int) $request->mes_nuevo;
        $anioPrograma = (int) ($actividad->categoria?->programa?->anio ?? now()->year);
        $anioActual = (int) now()->year;
        $mesActual = (int) now()->month;

        if ($anioPrograma < $anioActual) {
            return back()->withErrors([
                'mes_nuevo' => 'No se puede reprogramar una actividad de un programa de años anteriores.',
            ]);
        }

        if ($anioPrograma === $anioActual && $mesNuevo < $mesActual) {
            return back()->withErrors([
                'mes_nuevo' => 'El nuevo mes debe ser el mes actual o uno posterior.',
            ]);
        }

        $seguimientoOriginal = $actividad->seguimiento()->where('mes', $mesOrig)->first();
        if (!$seguimientoOriginal || !$seguimientoOriginal->programado) {
            return back()->withErrors([
                'mes_original' => 'El mes seleccionado no está programado para esta actividad.',
            ]);
        }

        if ($seguimientoOriginal->realizado || (int) $seguimientoOriginal->cantidad_realizada > 0) {
            return back()->withErrors([
                'mes_original' => 'No se puede reprogramar un mes con avance registrado. Revise el seguimiento antes de moverlo.',
            ]);
        }

        DB::transaction(function () use ($actividad, $mesOrig, $mesNuevo, $request) {
            // Log the reprogramming
            SstReprogramacion::create([
                'actividad_id'     => $actividad->id,
                'mes_original'     => $mesOrig,
                'mes_nuevo'        => $mesNuevo,
                'motivo'           => $request->motivo,
                'reprogramado_por' => auth()->id(),
            ]);

            // Remove seguimiento from original month (mark as not programmed)
            $actividad->seguimiento()->where('mes', $mesOrig)->update([
                'programado'          => false,
                'actualizado_por'     => auth()->id(),
                'fecha_actualizacion' => now(),
            ]);

            // Create/update seguimiento for new month as programmed
            $actividad->seguimiento()->updateOrCreate(
                ['mes' => $mesNuevo],
                [
                    'programado'          => true,
                    'actualizado_por'     => auth()->id(),
                    'fecha_actualizacion' => now(),
                ]
            );
        });

        $this->recalcularEstadoActividad($actividad);
        $this->registrarActividadLog($actividad, 'actividad_reprogramada', 'Actividad reprogramada.', [
            'mes_original' => $mesOrig,
            'mes_nuevo' => $mesNuevo,
            'motivo' => $request->motivo,
        ], $request);

        $meses = ['','Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
        return back()->with('success', "Actividad reprogramada de {$meses[$mesOrig]} a {$meses[$mesNuevo]}.");
    }

    // =====================================================
    // HELPERS
    // =====================================================

    private function syncProgramaAsignados(ProgramaSst $programa, Request $request): array
    {
        $programa->loadMissing('asignados');
        $antesIds = $programa->asignados
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $asignados = collect($request->input('asignados', []))
            ->push($request->input('responsable_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $programa->asignados()->sync($asignados);
        $despuesIds = collect($asignados)->sort()->values()->all();

        return [
            'antes' => $this->usuariosResumenPorIds($antesIds),
            'despues' => $this->usuariosResumenPorIds($despuesIds),
            'agregados' => $this->usuariosResumenPorIds(array_values(array_diff($despuesIds, $antesIds))),
            'removidos' => $this->usuariosResumenPorIds(array_values(array_diff($antesIds, $despuesIds))),
            'cambio' => $antesIds !== $despuesIds,
        ];
    }

    private function usuariosResumenPorIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        return User::whereIn('id', $ids)
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'nombre' => $user->nombre_completo,
                'email' => $user->email,
            ])
            ->values()
            ->all();
    }

    private function canAccessAllProgramas(?User $user): bool
    {
        if (!$user || !$user->rol) {
            return false;
        }

        if ($user->esSuperAdmin() || $user->esAdminSistema()) {
            return true;
        }

        $codigo = strtoupper((string) ($user->rol->codigo ?? ''));
        $nombre = strtoupper((string) ($user->rol->nombre ?? ''));

        return str_contains($codigo, 'COORDIN')
            || str_contains($nombre, 'COORDIN')
            || str_contains($codigo, 'JEFE')
            || str_contains($nombre, 'JEFE')
            || str_contains($codigo, 'PREVENCION')
            || str_contains($nombre, 'PREVENCION');
    }

    private function scopeVisibleProgramas($query, User $user): void
    {
        if ($this->canAccessAllProgramas($user)) {
            return;
        }

        $query->where(function ($q) use ($user) {
            $q->where('creado_por', $user->id)
                ->orWhere('responsable_id', $user->id)
                ->orWhereHas('asignados', fn ($asignados) => $asignados->where('users.id', $user->id))
                ->orWhereHas('categorias.actividades', fn ($actividad) => $actividad->where('responsable_id', $user->id));
        });
    }

    /**
     * Construye métricas ponderadas por la cantidad programada de cada actividad.
     * Los meses cerrados cuentan al 100% y el mes vigente se prorratea según el
     * día de corte; así la meta refleja el plan real, no un porcentaje fijo anual.
     */
    private function construirDashboardGantt($programas, int $anio, Carbon $fechaCorte): array
    {
        $meses = collect(range(1, 12))->mapWithKeys(fn (int $mes) => [$mes => [
            'mes' => $mes,
            'esperado' => 0.0,
            'real' => 0.0,
            'planificado' => 0.0,
        ]])->all();
        $resumen = $this->metricasDashboardVacias();
        $porResponsable = [];
        $porPrograma = [];

        foreach ($programas as $programa) {
            $metricasPrograma = $this->metricasDashboardVacias();
            $metricasPrograma['programa'] = $programa;

            foreach ($programa->categorias as $categoria) {
                foreach ($categoria->actividades as $actividad) {
                    if ($actividad->estado === 'CANCELADA') {
                        continue;
                    }

                    $responsableId = $actividad->responsable_id ?: 0;
                    $responsableNombre = $actividad->responsableUser?->nombre_completo
                        ?? $actividad->responsable
                        ?? 'Sin responsable asignado';
                    $responsableClave = $responsableId ?: 'texto:' . mb_strtolower(trim($responsableNombre));
                    if (!isset($porResponsable[$responsableClave])) {
                        $porResponsable[$responsableClave] = $this->metricasDashboardVacias();
                        $porResponsable[$responsableClave]['responsable_id'] = $responsableId ?: null;
                        $porResponsable[$responsableClave]['responsable'] = $responsableNombre;
                        $porResponsable[$responsableClave]['programas'] = [];
                    }

                    foreach ($actividad->seguimiento_por_mes as $mes => $seguimiento) {
                        if (!$seguimiento['programado']) {
                            continue;
                        }

                        $cantidadProgramada = max(1, (int) $seguimiento['cantidad_programada']);
                        $factorEsperado = $this->factorEsperadoDashboard($anio, $mes, $fechaCorte);
                        $cantidadReal = max(0, (int) $seguimiento['cantidad_realizada']);

                        $this->acumularMetricasDashboard($resumen, $mes, $cantidadProgramada, $cantidadReal, $factorEsperado);
                        $this->acumularMetricasDashboard($metricasPrograma, $mes, $cantidadProgramada, $cantidadReal, $factorEsperado);
                        $this->acumularMetricasDashboard($porResponsable[$responsableClave], $mes, $cantidadProgramada, $cantidadReal, $factorEsperado);

                        $meses[$mes]['planificado'] += $cantidadProgramada;
                        $meses[$mes]['esperado'] += $cantidadProgramada * $factorEsperado;
                        $meses[$mes]['real'] += $cantidadReal;
                    }

                    $porResponsable[$responsableClave]['programas'][$programa->id] = $programa->titulo;
                }
            }

            $porPrograma[] = $this->finalizarMetricasDashboard($metricasPrograma, $fechaCorte);
        }

        $resumen = $this->finalizarMetricasDashboard($resumen, $fechaCorte);
        $responsables = collect($porResponsable)
            ->map(fn (array $metricas) => $this->finalizarMetricasDashboard($metricas, $fechaCorte))
            ->filter(fn (array $metricas) => $metricas['planificado'] > 0)
            ->sortByDesc(fn (array $metricas) => ($metricas['brecha_unidades'] * 100000) + $metricas['esperado'])
            ->values();
        $programasMetricas = collect($porPrograma)
            ->filter(fn (array $metricas) => $metricas['planificado'] > 0)
            ->sortByDesc(fn (array $metricas) => ($metricas['brecha_unidades'] * 100000) + $metricas['esperado'])
            ->values();

        $acumuladoEsperado = 0.0;
        $acumuladoReal = 0.0;
        $serieMensual = collect($meses)->map(function (array $mes) use (&$acumuladoEsperado, &$acumuladoReal) {
            $acumuladoEsperado += $mes['esperado'];
            $acumuladoReal += $mes['real'];

            return [
                'mes' => $mes['mes'],
                'planificado' => $mes['planificado'],
                'esperado' => $mes['esperado'],
                'real' => $mes['real'],
                'esperado_acumulado' => $acumuladoEsperado,
                'real_acumulado' => $acumuladoReal,
                'brecha' => max(0, $mes['esperado'] - $mes['real']),
            ];
        })->values();
        $mesCritico = $serieMensual
            ->filter(fn (array $mes) => $mes['esperado'] > 0)
            ->sortByDesc('brecha')
            ->first();

        return [
            'fecha_corte' => $fechaCorte,
            'resumen' => $resumen,
            'responsables' => $responsables,
            'programas' => $programasMetricas,
            'serie_mensual' => $serieMensual,
            'mes_critico' => $mesCritico,
            'responsables_en_riesgo' => $responsables->filter(fn (array $fila) => $fila['estado'] !== 'al_dia')->count(),
            'programas_en_riesgo' => $programasMetricas->filter(fn (array $fila) => $fila['estado'] !== 'al_dia')->count(),
        ];
    }

    private function metricasDashboardVacias(): array
    {
        return [
            'planificado' => 0.0,
            'esperado' => 0.0,
            'real' => 0.0,
            'mensual' => collect(range(1, 12))->mapWithKeys(fn (int $mes) => [$mes => [
                'esperado' => 0.0,
                'real' => 0.0,
            ]])->all(),
        ];
    }

    private function factorEsperadoDashboard(int $anio, int $mes, Carbon $fechaCorte): float
    {
        if ($anio < $fechaCorte->year || ($anio === $fechaCorte->year && $mes < $fechaCorte->month)) {
            return 1.0;
        }
        if ($anio > $fechaCorte->year || $mes > $fechaCorte->month) {
            return 0.0;
        }

        return round($fechaCorte->day / $fechaCorte->daysInMonth, 4);
    }

    private function acumularMetricasDashboard(array &$metricas, int $mes, int $planificado, int $real, float $factorEsperado): void
    {
        $esperado = $planificado * $factorEsperado;
        $metricas['planificado'] += $planificado;
        $metricas['esperado'] += $esperado;
        $metricas['real'] += $real;
        $metricas['mensual'][$mes]['esperado'] += $esperado;
        $metricas['mensual'][$mes]['real'] += $real;
    }

    private function finalizarMetricasDashboard(array $metricas, Carbon $fechaCorte): array
    {
        $planificado = (float) $metricas['planificado'];
        $esperado = (float) $metricas['esperado'];
        $real = (float) $metricas['real'];
        $esperadoPorcentaje = $planificado > 0 ? round(($esperado / $planificado) * 100, 1) : 0.0;
        $realPorcentaje = $planificado > 0 ? round(($real / $planificado) * 100, 1) : 0.0;
        $brechaPuntos = round($realPorcentaje - $esperadoPorcentaje, 1);
        $brechaUnidades = max(0, $esperado - $real);
        $cumplimiento = $esperado > 0 ? round(($real / $esperado) * 100, 1) : null;

        $mesCritico = collect($metricas['mensual'])
            ->map(function (array $mes, int $numero) {
                return [
                    'mes' => $numero,
                    'esperado' => $mes['esperado'],
                    'real' => $mes['real'],
                    'brecha' => max(0, $mes['esperado'] - $mes['real']),
                ];
            })
            ->filter(fn (array $mes) => $mes['esperado'] > 0)
            ->sortByDesc('brecha')
            ->first();

        $estado = $esperado <= 0
            ? 'sin_meta'
            : ($cumplimiento >= 95 ? 'al_dia' : ($cumplimiento >= 75 ? 'en_riesgo' : 'critico'));

        return array_merge($metricas, [
            'planificado' => $planificado,
            'esperado' => $esperado,
            'real' => $real,
            'esperado_porcentaje' => $esperadoPorcentaje,
            'real_porcentaje' => $realPorcentaje,
            'brecha_puntos' => $brechaPuntos,
            'brecha_unidades' => $brechaUnidades,
            'cumplimiento' => $cumplimiento,
            'estado' => $estado,
            'mes_critico' => $mesCritico,
            'fecha_corte' => $fechaCorte,
        ]);
    }

    private function resumenOperativoPrograma(ProgramaSst $programa, User $user, bool $puedeAccesoGlobal): array
    {
        $anioActual = (int) now()->format('Y');
        $mesActual = (int) now()->format('n');
        $anioPrograma = (int) $programa->anio;

        $actividades = $programa->categorias
            ->flatMap(fn (SstCategoria $categoria) => $categoria->actividades);

        $pendientesMes = 0;
        $parcialesMes = 0;
        $vencidas = 0;

        foreach ($actividades as $actividad) {
            foreach ($actividad->seguimiento as $seguimiento) {
                if (!$seguimiento->programado || $seguimiento->realizado) {
                    continue;
                }

                $mes = (int) $seguimiento->mes;
                $cantidadRealizada = (int) ($seguimiento->cantidad_realizada ?? 0);

                if ($anioPrograma === $anioActual && $mes === $mesActual) {
                    $cantidadRealizada > 0 ? $parcialesMes++ : $pendientesMes++;
                }

                $mesVencido = $anioPrograma < $anioActual || ($anioPrograma === $anioActual && $mes < $mesActual);
                if ($mesVencido && $cantidadRealizada === 0) {
                    $vencidas++;
                }
            }
        }

        $rol = null;
        if ($puedeAccesoGlobal || (int) $programa->creado_por === (int) $user->id) {
            $rol = 'Coordinador';
        } elseif ((int) $programa->responsable_id === (int) $user->id) {
            $rol = 'Responsable';
        } elseif ($programa->estaAsignadoA($user)) {
            $rol = 'Equipo asignado';
        } elseif ($actividades->contains(fn ($actividad) => (int) $actividad->responsable_id === (int) $user->id)) {
            $rol = 'Responsable de actividad';
        }

        return [
            'rol' => $rol,
            'total_actividades' => $actividades->count(),
            'pendientes_mes' => $pendientesMes,
            'parciales_mes' => $parcialesMes,
            'vencidas' => $vencidas,
        ];
    }

    private function estadoOperativoActividad(SstActividad $actividad): array
    {
        $actividad->loadMissing(['seguimiento', 'categoria.programa']);

        $hoy = now()->startOfDay();
        $mesActual = (int) now()->format('n');
        $anioActual = (int) now()->format('Y');
        $anioPrograma = (int) ($actividad->categoria?->programa?->anio ?? $anioActual);
        $fechaFin = $actividad->fecha_fin?->copy()->startOfDay();
        $diasFechaFin = $fechaFin ? (int) $hoy->diffInDays($fechaFin, false) : null;

        $mesesVencidos = $actividad->seguimiento
            ->filter(function ($seguimiento) use ($anioPrograma, $anioActual, $mesActual) {
                $mes = (int) $seguimiento->mes;
                $mesVencido = $anioPrograma < $anioActual || ($anioPrograma === $anioActual && $mes < $mesActual);

                return $seguimiento->programado
                    && !$seguimiento->realizado
                    && $mesVencido
                    && (int) ($seguimiento->cantidad_realizada ?? 0) === 0;
            })
            ->pluck('mes')
            ->map(fn ($mes) => (int) $mes)
            ->values();

        $seguimientoMesActual = $actividad->seguimiento->firstWhere('mes', $mesActual);
        $pendienteMesActual = $seguimientoMesActual
            && $seguimientoMesActual->programado
            && !$seguimientoMesActual->realizado;
        $cantidadRealizada = $pendienteMesActual ? (int) ($seguimientoMesActual->cantidad_realizada ?? 0) : 0;
        $cantidadProgramada = max(1, (int) ($actividad->cantidad_programada ?? 1));

        if (($diasFechaFin !== null && $diasFechaFin < 0) || $mesesVencidos->isNotEmpty()) {
            return [
                'clave' => 'vencida',
                'label' => 'Vencida',
                'badge' => 'danger',
                'icono' => 'bi-exclamation-triangle-fill',
                'detalle' => $mesesVencidos->isNotEmpty()
                    ? 'Mes(es) vencidos sin avance: ' . $mesesVencidos->join(', ')
                    : 'Fecha limite vencida hace ' . abs($diasFechaFin) . ' dia(s)',
                'dias' => $diasFechaFin,
                'meses_vencidos' => $mesesVencidos,
                'avance_mes' => $pendienteMesActual ? "{$cantidadRealizada}/{$cantidadProgramada}" : null,
            ];
        }

        if ($diasFechaFin !== null && $diasFechaFin <= 7) {
            return [
                'clave' => 'proxima',
                'label' => $diasFechaFin === 0 ? 'Vence hoy' : 'Por vencer',
                'badge' => 'warning',
                'icono' => 'bi-clock-fill',
                'detalle' => $diasFechaFin === 0 ? 'Vence hoy' : "Quedan {$diasFechaFin} dia(s)",
                'dias' => $diasFechaFin,
                'meses_vencidos' => collect(),
                'avance_mes' => $pendienteMesActual ? "{$cantidadRealizada}/{$cantidadProgramada}" : null,
            ];
        }

        if ($pendienteMesActual && $cantidadRealizada > 0) {
            return [
                'clave' => 'parcial_mes',
                'label' => 'Parcial',
                'badge' => 'warning',
                'icono' => 'bi-hourglass-split',
                'detalle' => "Avance parcial del mes: {$cantidadRealizada}/{$cantidadProgramada}",
                'dias' => $diasFechaFin,
                'meses_vencidos' => collect(),
                'avance_mes' => "{$cantidadRealizada}/{$cantidadProgramada}",
            ];
        }

        if ($pendienteMesActual) {
            return [
                'clave' => 'pendiente_mes',
                'label' => 'Mes actual',
                'badge' => 'info',
                'icono' => 'bi-calendar-check-fill',
                'detalle' => 'Pendiente de registrar en el mes actual',
                'dias' => $diasFechaFin,
                'meses_vencidos' => collect(),
                'avance_mes' => "0/{$cantidadProgramada}",
            ];
        }

        return [
            'clave' => 'al_dia',
            'label' => 'Sin criticos',
            'badge' => 'success',
            'icono' => 'bi-check2-circle',
            'detalle' => 'Sin alertas operativas inmediatas',
            'dias' => $diasFechaFin,
            'meses_vencidos' => collect(),
            'avance_mes' => null,
        ];
    }

    private function canViewPrograma(ProgramaSst $programa): bool
    {
        $user = auth()->user();

        if (!$user || !$user->tieneAcceso('carta_gantt', 'puede_ver')) {
            return false;
        }

        return $this->canAccessAllProgramas($user)
            || (int) $programa->creado_por === (int) $user->id
            || $programa->estaAsignadoA($user)
            || $this->hasResponsibleActivity($programa, $user);
    }

    private function abortUnlessCanViewPrograma(ProgramaSst $programa): void
    {
        abort_unless($this->canViewPrograma($programa), 403);
    }

    private function hasResponsibleActivity(ProgramaSst $programa, User $user): bool
    {
        return $programa->categorias()
            ->whereHas('actividades', fn ($actividad) => $actividad->where('responsable_id', $user->id))
            ->exists();
    }

    private function canAdministratePrograma(ProgramaSst $programa, string $accion = 'puede_editar'): bool
    {
        $user = auth()->user();

        if (!$user || !$user->tieneAcceso('carta_gantt', $accion)) {
            return false;
        }

        return $this->canAccessAllProgramas($user)
            || (int) $programa->creado_por === (int) $user->id;
    }

    private function abortUnlessCanAdministratePrograma(ProgramaSst $programa, string $accion = 'puede_editar'): void
    {
        abort_unless($this->canAdministratePrograma($programa, $accion), 403);
    }

    private function canManageProgramaStructure(?ProgramaSst $programa, string $accion = 'puede_editar'): bool
    {
        if (!$programa) {
            return false;
        }

        $user = auth()->user();

        if (!$user || !$user->tieneAcceso('carta_gantt', 'puede_ver')) {
            return false;
        }

        if ($accion === 'puede_eliminar') {
            return $this->canAdministratePrograma($programa, $accion);
        }

        if ($programa->estaAsignadoA($user)) {
            return true;
        }

        if (!$user->tieneAcceso('carta_gantt', $accion)) {
            return false;
        }

        return $this->canAccessAllProgramas($user)
            || (int) $programa->creado_por === (int) $user->id;
    }

    private function abortUnlessCanManageProgramaStructure(?ProgramaSst $programa, string $accion = 'puede_editar'): void
    {
        abort_unless($this->canManageProgramaStructure($programa, $accion), 403);
    }

    private function canManageActividadStructure(?SstActividad $actividad, string $accion = 'puede_editar'): bool
    {
        if (!$actividad) {
            return false;
        }

        $actividad->loadMissing('categoria.programa.asignados');

        return $this->canManageProgramaStructure($actividad->categoria?->programa, $accion);
    }

    private function abortUnlessCanManageActividadStructure(?SstActividad $actividad, string $accion = 'puede_editar'): void
    {
        abort_unless($this->canManageActividadStructure($actividad, $accion), 403);
    }

    private function registrarProgramaLog(?ProgramaSst $programa, string $accion, string $resumen, array $cambios = [], ?Request $request = null): void
    {
        if (!$programa) {
            return;
        }

        try {
            $request ??= request();

            SstActividadLog::create([
                'programa_id' => $programa->id,
                'actividad_id' => null,
                'user_id' => auth()->id(),
                'accion' => $accion,
                'resumen' => $resumen,
                'cambios' => array_filter($cambios, fn ($value) => $value !== null && $value !== []),
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? substr((string) $request->userAgent(), 0, 500) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Carta Gantt: no se pudo registrar bitacora de programa {$accion}", [
                'programa_id' => $programa->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function registrarActividadLog(?SstActividad $actividad, string $accion, string $resumen, array $cambios = [], ?Request $request = null): void
    {
        if (!$actividad) {
            return;
        }

        try {
            $actividad->loadMissing('categoria.programa');
            $request ??= request();

            SstActividadLog::create([
                'programa_id' => $actividad->categoria?->programa?->id,
                'actividad_id' => $actividad->exists ? $actividad->id : null,
                'user_id' => auth()->id(),
                'accion' => $accion,
                'resumen' => $resumen,
                'cambios' => array_filter($cambios, fn ($value) => $value !== null && $value !== []),
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? substr((string) $request->userAgent(), 0, 500) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Carta Gantt: no se pudo registrar bitacora {$accion}", [
                'actividad_id' => $actividad->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function programaSnapshot(ProgramaSst $programa): array
    {
        return [
            'titulo' => $programa->titulo,
            'anio' => (int) $programa->anio,
            'descripcion' => $programa->descripcion,
            'estado' => $programa->estado,
            'centro_costo_id' => $programa->centro_costo_id,
            'responsable_id' => $programa->responsable_id,
            'asignados' => $programa->relationLoaded('asignados')
                ? $programa->asignados->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all()
                : [],
        ];
    }

    private function actividadSnapshot(SstActividad $actividad): array
    {
        return [
            'nombre' => $actividad->nombre,
            'descripcion' => $actividad->descripcion,
            'responsable_id' => $actividad->responsable_id,
            'responsable' => $actividad->responsable,
            'fecha_inicio' => optional($actividad->fecha_inicio)->toDateString(),
            'fecha_fin' => optional($actividad->fecha_fin)->toDateString(),
            'prioridad' => $actividad->prioridad,
            'estado' => $actividad->estado,
            'periodicidad' => $actividad->periodicidad,
            'cantidad_programada' => (int) ($actividad->cantidad_programada ?? 1),
            'permitir_exceder_meta' => (bool) $actividad->permitir_exceder_meta,
        ];
    }

    private function diffCambios(array $antes, array $despues): array
    {
        $cambios = [];
        foreach (array_unique(array_merge(array_keys($antes), array_keys($despues))) as $campo) {
            $valorAntes = $antes[$campo] ?? null;
            $valorDespues = $despues[$campo] ?? null;

            if ($valorAntes !== $valorDespues) {
                $cambios[$campo] = [
                    'antes' => $valorAntes,
                    'despues' => $valorDespues,
                ];
            }
        }

        return $cambios;
    }

    /**
     * Envía email de actividad al responsable con CC al jefe del programa y superadmins.
     */
    private function enviarNotificacionActividad(SstActividad $actividad, string $tipo, ?int $mes = null): void
    {
        // Verificar si las notificaciones SST están activas
        $notifActiva = Configuracion::get('sst_notif_activa', 'true');
        if ($notifActiva === 'false' || $notifActiva === '0') {
            return;
        }

        // Verificar si el tipo de notificación específico está habilitado
        $tipoConfigMap = [
            'asignacion'            => 'sst_notif_asignacion',
            'vencimiento'           => 'sst_notif_vencimiento',
            'vencida'               => 'sst_notif_vencida',
            'recordatorio'          => 'sst_notif_recordatorio',
            'seguimiento_pendiente' => 'sst_notif_seguimiento',
        ];
        if (isset($tipoConfigMap[$tipo])) {
            $tipoActivo = Configuracion::get($tipoConfigMap[$tipo], 'true');
            if ($tipoActivo === 'false' || $tipoActivo === '0') {
                return;
            }
        }

        $actividad->loadMissing(['responsableUser', 'categoria.programa.responsable']);
        $programa = $actividad->categoria?->programa;

        $responsable = $actividad->responsableUser;
        $responsableEmail = $responsable?->email;

        // Construir lista de CC: jefe del programa + superadmins
        $ccEmails = collect();

        // Jefe del programa (responsable del ProgramaSst)
        if ($programa?->responsable?->email) {
            $ccEmails->push($programa->responsable->email);
        }

        // Todos los superadmins activos
        $superAdmins = User::whereHas('rol', fn ($q) => $q->where('codigo', 'SUPER_ADMIN'))
            ->where('activo', true)
            ->pluck('email')
            ->filter();
        $ccEmails = $ccEmails->merge($superAdmins)->unique()->reject(fn ($e) => $e === $responsableEmail);

        // Agregar CC adicionales desde configuración
        $ccAdicional = Configuracion::get('sst_notif_cc_adicional', '');
        if ($ccAdicional) {
            $extras = collect(preg_split('/[;,]+/', $ccAdicional))
                ->map(fn($e) => trim($e))
                ->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                ->reject(fn($e) => $e === $responsableEmail);
            $ccEmails = $ccEmails->merge($extras)->unique();
        }

        // Si no hay responsable pero sí hay CCs, enviar al primer CC como destinatario principal
        $toEmail = $responsableEmail ?: $ccEmails->shift();
        if (!$toEmail) {
            return; // No hay a quién enviar
        }

        try {
            $mail = Mail::to($toEmail);
            if ($ccEmails->isNotEmpty()) {
                $mail->cc($ccEmails->all());
            }
            $mail->send(new SstActividadAlertaMail($actividad, $tipo));

            // Notificación in-app para cada destinatario
            $tipoMap = ['asignacion' => 'info', 'vencimiento' => 'warning', 'vencida' => 'danger', 'recordatorio' => 'warning', 'seguimiento_pendiente' => 'warning'];
            $tituloMap = ['asignacion' => 'Actividad SST asignada', 'vencimiento' => 'Actividad SST por vencer', 'vencida' => 'Actividad SST vencida', 'recordatorio' => 'Recordatorio SST', 'seguimiento_pendiente' => 'Seguimiento SST pendiente'];
            $allUsers = collect([$toEmail])->merge($ccEmails)->unique();
            foreach ($allUsers as $ue) {
                User::where('email', $ue)->first()?->notify(new AppNotification(
                    $tituloMap[$tipo] ?? 'Alerta SST',
                    $actividad->nombre,
                    $tipoMap[$tipo] ?? 'info',
                    route('carta-gantt.show', $actividad->categoria->programa_id ?? 0)
                ));
            }

            // Registrar en log
            $allRecipients = collect([$toEmail])->merge($ccEmails);
            foreach ($allRecipients as $email) {
                $user = User::where('email', $email)->first();
                $rolDest = 'responsable';
                if ($email !== $responsableEmail) {
                    $isSuperAdmin = $superAdmins->contains($email);
                    $rolDest = $isSuperAdmin ? 'superadmin' : 'jefe';
                }
                SstNotificacionLog::create([
                    'actividad_id'    => $actividad->id,
                    'user_id'         => $user?->id,
                    'email'           => $email,
                    'tipo'            => $tipo,
                    'mes'             => $mes,
                    'rol_destinatario' => $rolDest,
                ]);
            }
        } catch (\Exception $e) {
            Log::warning("SST Notificación ({$tipo}): no se pudo enviar para actividad #{$actividad->id}: {$e->getMessage()}");
        }
    }

    private function recalcularEstadoActividad(SstActividad $actividad): void
    {
        // No auto-cambiar actividades canceladas manualmente
        if ($actividad->estado === 'CANCELADA') {
            return;
        }

        $actividad->load('seguimiento');
        if (!$actividad->usaSeguimientoPorOcurrencia()) {
            $meta = max(1, (int) $actividad->cantidad_programada);
            foreach ($actividad->seguimiento as $seguimiento) {
                $realizado = (int) $seguimiento->cantidad_realizada >= $meta;
                if ($seguimiento->realizado !== $realizado) {
                    $seguimiento->update(['realizado' => $realizado]);
                }
            }
        }
        $programados = $actividad->seguimiento->where('programado', true)->count();
        $realizados  = $actividad->seguimiento->where('programado', true)->where('realizado', true)->count();

        // También considerar progreso parcial (cantidad_realizada > 0 aunque no esté 100% realizado)
        $conProgresoParcial = $actividad->seguimiento
            ->where('programado', true)
            ->filter(fn($s) => (int) $s->cantidad_realizada > 0)
            ->count();

        if ($programados > 0 && $realizados >= $programados) {
            $actividad->update(['estado' => 'COMPLETADA']);
        } elseif ($realizados > 0 || $conProgresoParcial > 0) {
            $actividad->update(['estado' => 'EN_PROGRESO']);
        } elseif ($programados > 0) {
            $actividad->update(['estado' => 'PENDIENTE']);
        }
    }

    // =====================================================
    // IMPORTACIÓN MASIVA CSV
    // =====================================================

    public function descargarPlantilla()
    {
        $headers = ['categoria', 'nombre', 'responsable_email', 'prioridad', 'periodicidad', 'cantidad', 'fecha_inicio', 'fecha_fin', 'meses_programados'];
        $ejemplo = ['Capacitaciones', 'Inducción SST nuevos trabajadores', 'bmachero@saep.cl', 'ALTA', 'MENSUAL', '4', '2026-01-15', '2026-12-31', '1,3,6,9,12'];

        $callback = function () use ($headers, $ejemplo) {
            $f = fopen('php://output', 'w');
            fprintf($f, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8
            fputcsv($f, $headers, ';');
            fputcsv($f, $ejemplo, ';');
            fclose($f);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_actividades_sst.csv"',
        ]);
    }

    public function importarActividades(Request $request, ProgramaSst $cartaGantt)
    {
        $this->abortUnlessCanAdministratePrograma($cartaGantt, 'puede_crear');

        $request->validate([
            'archivo' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $path = $request->file('archivo')->getRealPath();
        $rows = [];
        $errores = [];
        if (($handle = fopen($path, 'r')) !== false) {
            // Detectar BOM
            $bom = fread($handle, 3);
            if ($bom !== chr(0xEF) . chr(0xBB) . chr(0xBF)) {
                rewind($handle);
            }
            $headers = fgetcsv($handle, 0, ';', escape: '') ?: [];
            $headers = array_map(fn ($header) => strtolower(trim((string) $header)), $headers);
            if (!in_array('categoria', $headers, true) || !in_array('nombre', $headers, true)
                || count(array_unique($headers)) !== count($headers)) {
                fclose($handle);

                return back()->with('error', 'Revisa las columnas categoria y nombre. El CSV debe usar punto y coma y tener encabezados únicos.');
            }

            $fila = 1;
            while (($line = fgetcsv($handle, 0, ';', escape: '')) !== false) {
                $fila++;
                if (!array_filter($line, fn ($value) => trim((string) $value) !== '')) {
                    continue;
                }
                if (count($line) !== count($headers)) {
                    $errores[] = "Fila {$fila}: la cantidad de columnas no coincide con los encabezados.";
                    continue;
                }
                $rows[$fila] = array_combine($headers, $line);
            }
            fclose($handle);
        }

        if (empty($rows)) {
            return back()->with('error', $errores[0] ?? 'El archivo no contiene actividades para importar.');
        }

        $creadas = 0;
        $sinResponsable = 0;

        DB::beginTransaction();
        try {
            foreach ($rows as $fila => $row) {

                $catNombre = trim($row['categoria'] ?? '');
                $nombre    = trim($row['nombre'] ?? '');

                if (!$catNombre || !$nombre) {
                    $errores[] = "Fila {$fila}: categoría y nombre son obligatorios.";
                    continue;
                }

                try {
                    $fechaInicio = $this->parseCsvDate($row['fecha_inicio'] ?? null);
                    $fechaFin    = $this->parseCsvDate($row['fecha_fin'] ?? null);
                } catch (\InvalidArgumentException $e) {
                    $errores[] = "Fila {$fila}: {$e->getMessage()}";
                    continue;
                }

                if ($fechaInicio && $fechaFin && $fechaFin < $fechaInicio) {
                    $errores[] = "Fila {$fila}: fecha_fin no puede ser anterior a fecha_inicio.";
                    continue;
                }

                // Buscar o crear categoría
                $categoria = $cartaGantt->categorias()->firstOrCreate(
                    ['nombre' => $catNombre],
                    ['orden' => $cartaGantt->categorias()->max('orden') + 1]
                );

                // Buscar responsable por email
                $responsableId = null;
                $responsableNombre = null;
                $email = trim($row['responsable_email'] ?? '');
                if ($email) {
                    $user = User::where('email', $email)->first();
                    if ($user) {
                        $responsableId = $user->id;
                        $responsableNombre = $user->nombre_completo;
                    } else {
                        $responsableNombre = $email;
                    }
                }

                $prioridad = strtoupper(trim($row['prioridad'] ?? 'MEDIA'));
                if (!in_array($prioridad, ['ALTA', 'MEDIA', 'BAJA'])) $prioridad = 'MEDIA';

                $periodicidad = strtoupper(trim($row['periodicidad'] ?? ''));
                if ($periodicidad && !array_key_exists($periodicidad, SstActividad::periodicidadesMap())) {
                    $periodicidad = null;
                }

                $actividad = $categoria->actividades()->create([
                    'nombre'              => $nombre,
                    'responsable'         => $responsableNombre,
                    'responsable_id'      => $responsableId,
                    'prioridad'           => $prioridad,
                    'periodicidad'        => $periodicidad ?: null,
                    'cantidad_programada' => max(1, (int) ($row['cantidad'] ?? 1)),
                    'fecha_inicio'        => $fechaInicio,
                    'fecha_fin'           => $fechaFin,
                    'orden'               => $categoria->actividades()->max('orden') + 1,
                ]);

                // Meses programados: "1,3,6,9,12" o auto-calcular desde periodicidad
                $mesesStr = trim($row['meses_programados'] ?? '');
                $mesesProg = [];
                if ($mesesStr) {
                    foreach (explode(',', $mesesStr) as $mes) {
                        $mes = (int) trim($mes);
                        if ($mes >= 1 && $mes <= 12) {
                            $mesesProg[] = $mes;
                        }
                    }
                }

                // Si no se especificaron meses pero hay periodicidad: auto-calcular
                if (empty($mesesProg) && $periodicidad) {
                    $mesesProg = SstActividad::mesesProgramadosPorPeriodicidad($periodicidad);
                }

                // Crear seguimiento para meses programados
                foreach ($mesesProg as $mes) {
                    $actividad->seguimiento()->create([
                        'mes' => $mes,
                        'programado' => true,
                    ]);
                }

                // Auto-asignar fechas si no se especificaron
                if (!$fechaInicio && !empty($mesesProg)) {
                    $anio = $cartaGantt->anio ?? date('Y');
                    $actividad->update(['fecha_inicio' => \Carbon\Carbon::create($anio, min($mesesProg), 1)->toDateString()]);
                }
                if (!$fechaFin && !empty($mesesProg)) {
                    $anio = $cartaGantt->anio ?? date('Y');
                    $actividad->update(['fecha_fin' => \Carbon\Carbon::create($anio, max($mesesProg))->endOfMonth()->toDateString()]);
                }

                $actividad->fresh()->sincronizarOcurrencias();

                $this->registrarActividadLog($actividad->fresh(['seguimiento']), 'actividad_importada', 'Actividad importada desde CSV.', [
                    'actividad' => $this->actividadSnapshot($actividad->fresh(['seguimiento'])),
                    'fila_csv' => $fila,
                    'meses_programados' => collect($mesesProg)->map(fn ($mes) => (int) $mes)->values()->all(),
                ], $request);

                $creadas++;
                if ($responsableId === null) {
                    $sinResponsable++;
                }
            }

            $this->registrarProgramaLog($cartaGantt, 'importacion_actividades', 'Importacion de actividades CSV.', [
                'archivo' => $request->file('archivo')?->getClientOriginalName(),
                'filas_leidas' => $creadas + count($errores),
                'actividades_creadas' => $creadas,
                'advertencias' => array_slice($errores, 0, 10),
            ], $request);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error importando actividades SST: ' . $e->getMessage());
            return back()->with('error', 'Error al importar: por favor revise el formato del archivo.');
        }

        $msg = "{$creadas} actividades importadas correctamente.";
        if (!empty($errores)) {
            $msg .= ' Advertencias: ' . implode(' | ', array_slice($errores, 0, 5));
        }

        return back()->with($creadas > 0 ? 'success' : 'warning', $msg)->with('gantt_import_summary', [
            'creadas' => $creadas,
            'omitidas' => count($errores),
            'sin_responsable' => $sinResponsable,
            'advertencias' => array_slice($errores, 0, 10),
        ]);
    }

    private function parseCsvDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $formats = ['Y-m-d', 'Y/m/d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y'];
        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat($format, $value);
                $errors = Carbon::getLastErrors();
                $hasErrors = is_array($errors)
                    && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);

                if (!$hasErrors && $date && $date->format($format) === $value) {
                    return $date->toDateString();
                }
            } catch (\Throwable $e) {
                // Try the next accepted format.
            }
        }

        throw new \InvalidArgumentException("fecha inválida '{$value}'. Use AAAA-MM-DD o DD/MM/AAAA.");
    }

    // =====================================================
    // PREVIEW EMAIL TEMPLATE
    // =====================================================

    public function previewEmail(string $tipo)
    {
        $validTypes = ['asignacion', 'vencimiento', 'vencida', 'recordatorio', 'seguimiento_pendiente'];
        if (!in_array($tipo, $validTypes)) {
            abort(404);
        }

        // Usar una actividad real o crear datos de ejemplo
        $actividad = SstActividad::with(['responsableUser', 'categoria.programa.responsable'])->first();

        if (!$actividad) {
            return response('<p>No hay actividades para previsualizar. Crea al menos una actividad primero.</p>', 200);
        }

        return new SstActividadAlertaMail($actividad, $tipo);
    }
}
