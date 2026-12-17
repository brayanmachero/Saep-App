<?php

namespace App\Http\Controllers;

use App\Jobs\PrepararActaReservaVehiculoKizeo;
use App\Models\CentroCosto;
use App\Models\ReservaVehiculo;
use App\Models\ReservaVehiculoMotivo;
use App\Services\HorarioReservaPortal;
use App\Services\ReservaVehiculoMicrosoftAuthService;
use Illuminate\Validation\ValidationException;
use App\Services\ReservaVehiculoService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReservaVehiculoPublicoController extends Controller
{
    public function __construct(
        private readonly ReservaVehiculoMicrosoftAuthService $microsoft,
        private readonly ReservaVehiculoService $reservas,
    ) {}

    public function inicio(Request $request)
    {
        $identidad = $this->microsoft->identidad($request);
        $periodo = $this->periodo($request);
        $agendaSemanalInicio = $this->semana($request, $periodo['inicio']);
        $agendaSemanalTermino = $agendaSemanalInicio->copy()->addWeek();

        [$vehiculos, $bloqueos] = $identidad && $periodo['consultada']
            ? $this->reservas->ofertaPortal($periodo['jornadas']) : [collect(), []];
        $datos = [
            'vehiculos' => $vehiculos,
            'bloqueos' => $bloqueos,
            'modalidad' => $periodo['modalidad'],
            'identidad' => $identidad,
            'microsoftConfigurado' => $this->microsoft->estaConfigurado(),
            'inicio' => $periodo['inicio'],
            'termino' => $periodo['termino'],
            'inicioInput' => $periodo['inicio_input'],
            'terminoInput' => $periodo['termino_input'],
            'minimoInicioInput' => $this->reservas->minimoInicioPortal()->format('Y-m-d\\TH:i'),
            'mensajeCortePortal' => $this->reservas->mensajeCortePortal(),
            'duracionReservaPredeterminadaMinutos' => $this->reservas->duracionReservaPredeterminadaMinutos(),
            'rangoPredeterminado' => $periodo['predeterminado'],
            'consultaDisponibilidad' => $periodo['consultada'],
            'errorPeriodo' => $periodo['error'],
            'agendaSemanal' => $identidad
                ? $this->reservas->agendaSemanal($agendaSemanalInicio, $agendaSemanalTermino)
                : collect(),
            'agendaSemanalInicio' => $agendaSemanalInicio,
            'agendaSemanalTermino' => $agendaSemanalTermino,
            'margenReservaMinutos' => $this->reservas->margenReservaMinutos(),
            'calendarioPublicadoUrl' => config('services.reservas_vehiculos.public_calendar_url'),
        ];
        if ($request->expectsJson()) {
            if (!$identidad) return response()->json(['mensaje'=>'Vuelve a iniciar sesión para consultar la flota.'], 401);
            if ($periodo['error']) return response()->json(['mensaje'=>$periodo['error']], 422);

            return response()->json([
                'flota'=>view('reservas_vehiculos.publico._flota', $datos)->render(),
                'agenda'=>view('reservas_vehiculos.publico._agenda_semana', $datos)->render(),
                'autos'=>$vehiculos->map(fn ($v) => ['id'=>$v->id, 'nombre'=>$v->patente.' · '.$v->nombre_operativo]),
            ])->header('Cache-Control', 'private, no-store');
        }

        return view('reservas_vehiculos.publico.inicio', $datos + [
            'centrosDestino' => CentroCosto::query()
                ->where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'codigo', 'nombre']),
            'motivosReserva' => ReservaVehiculoMotivo::query()
                ->where('activo', true)
                ->orderBy('orden')
                ->orderBy('nombre')
                ->get(),
            'misReservas' => $identidad
                ? ReservaVehiculo::query()->with('vehiculo')->where('solicitante_email', strtolower($identidad['email']))
                    ->latest('inicio')->paginate(10, ['*'], 'pagina')->withQueryString()->fragment('mis-reservas')
                : collect(),
            'reservasEnCurso' => $identidad
                ? ReservaVehiculo::query()
                    ->with(['vehiculo', 'eventos' => fn ($query) => $query->latest()->take(4)])
                    ->whereRaw('LOWER(solicitante_email) = ?', [strtolower($identidad['email'])])
                    ->whereIn('estado', ['EN_USO', 'VENCIDA'])
                    ->orderByRaw("CASE WHEN estado = 'VENCIDA' THEN 0 ELSE 1 END")
                    ->orderBy('termino')
                    ->get()
                : collect(),
        ]);
    }

    public function redirectMicrosoft(Request $request)
    {
        try {
            return redirect()->away($this->microsoft->urlAutorizacion($request));
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('reservas-vehiculos.inicio')
                ->with('error', 'El acceso corporativo no esta disponible aun. Solicita a Bodega que revise la configuracion Microsoft.');
        }
    }

    public function callbackMicrosoft(Request $request)
    {
        try {
            $epp = (bool) $request->session()->pull('corporate.oauth.epp', false);
            $this->microsoft->verificarCallback($request, $epp);
            if ($epp) return redirect()->route('epp.portal');

            return redirect()->route('reservas-vehiculos.inicio')
                ->with('success', 'Cuenta corporativa verificada. Ya puedes reservar un vehiculo.');
        } catch (\Throwable $exception) {
            report($exception);
            if ($epp ?? false) return redirect()->route('epp.portal')->withErrors(['login' => 'No se pudo verificar tu cuenta SAEP. Vuelve a iniciar sesión.']);

            return redirect()->route('reservas-vehiculos.inicio')
                ->with('error', $exception->getMessage());
        }
    }

    public function guardar(Request $request)
    {
        $identidad = $this->microsoft->identidad($request);
        if (! $identidad) {
            return redirect()->route('reservas-vehiculos.inicio')
                ->with('error', 'Debes validar tu cuenta corporativa antes de reservar.');
        }

        $data = $request->validate([
            'modalidad' => ['sometimes', 'in:dia,semana'],
            'vehiculo_id' => ['required', 'integer', Rule::exists('vehiculos', 'id')],
            'inicio' => ['required', 'date', 'after_or_equal:now'],
            'termino' => ['required', 'date', 'after:inicio'],
            'solicitante_telefono' => ['nullable', 'string', 'max:50'],
            'destinos' => ['nullable', 'array', 'max:12'],
            'destinos.*' => ['integer', Rule::exists('centros_costo', 'id')->where('activo', true)],
            'destino_otro' => ['nullable', 'string', 'max:300'],
            'motivo_id' => ['required', 'integer', Rule::exists('reserva_vehiculo_motivos', 'id')->where('activo', true)],
            'motivo_detalle' => ['nullable', 'string', 'max:1000'],
            'pasajeros' => ['nullable', 'integer', 'min:1', 'max:99'],
        ], [
            'inicio.after_or_equal' => 'La reserva debe comenzar desde la hora actual en adelante.',
        ]);

        $this->reservas->validarInicioPortal($data['inicio']);
        $data = $this->prepararDatosReserva($data);

        $reservas = $this->reservas->crearEnPortal($data, $identidad);
        $reserva = $reservas->first();
        if (!config('vehiculos_actas.enabled')) {
            foreach ($reservas as $jornada) PrepararActaReservaVehiculoKizeo::dispatch($jornada->id);
        }

        try {
            $this->reservas->enviarConfirmacion($reserva);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return redirect()->route('reservas-vehiculos.inicio', [
            'inicio' => $reserva->inicio->format('Y-m-d\TH:i'),
            'termino' => $reservas->last()->termino->format('Y-m-d\TH:i'),
            'modalidad' => $data['modalidad'] ?? 'dia',
        ])->with('success', $reservas->count() === 5
            ? 'Semana confirmada para '.$reserva->vehiculo->patente.'. Retiro y devolución diarios en Central. Consulta las cinco jornadas en Mis reservas.'
            : 'Reserva '.$reserva->codigo.' confirmada. Retira y devuelve el vehículo en Central con Bodega.');
    }

    public function cancelar(Request $request, ReservaVehiculo $reserva)
    {
        $identidad = $this->microsoft->identidad($request);
        if (! $identidad || strtolower($reserva->solicitante_email) !== strtolower($identidad['email'])) {
            abort(403, 'No puedes cancelar una reserva de otra persona.');
        }

        $data = $request->validate([
            'motivo_cancelacion' => ['nullable', 'string', 'max:1000'],
        ]);

        $reserva = $this->reservas->cancelarReserva($reserva, $identidad, $data['motivo_cancelacion'] ?? null);

        try {
            $this->reservas->enviarActualizacion($reserva, 'cancelacion');
        } catch (\Throwable $exception) {
            report($exception);
        }

        return back()->with('success', 'La reserva '.$reserva->codigo.' fue cancelada.');
    }

    public function reportarEventualidad(Request $request, ReservaVehiculo $reserva)
    {
        $identidad = $this->validarSolicitante($request, $reserva);

        $data = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(ReservaVehiculo::TIPOS_EVENTUALIDAD))],
            'descripcion' => ['required', 'string', 'min:8', 'max:2000'],
            'fecha_estimada_devolucion' => ['nullable', 'date', 'after:now'],
        ], [
            'descripcion.min' => 'Describe la eventualidad en al menos 8 caracteres.',
            'fecha_estimada_devolucion.after' => 'La hora estimada de devolucion debe ser posterior a la hora actual.',
        ]);

        if ($data['tipo'] === 'RETRASO_DEVOLUCION' && empty($data['fecha_estimada_devolucion'])) {
            return back()->withErrors([
                'fecha_estimada_devolucion' => 'Indica la hora estimada de devolucion para informar el retraso.',
            ])->withInput();
        }

        $reserva = $this->reservas->reportarEventualidad($reserva, $data, $identidad);

        $this->reservas->procesarAvisos($reserva->id);

        return back()->with('success', 'Aviso registrado para revisión de Bodega.');
    }

    public function ampliar(Request $request, ReservaVehiculo $reserva)
    {
        $identidad = $this->validarSolicitante($request, $reserva);

        $data = $request->validate([
            'termino' => ['required', 'date'],
            'motivo' => ['required', 'string', 'min:8', 'max:1000'],
        ], [
            'motivo.min' => 'Indica el motivo de la ampliacion en al menos 8 caracteres.',
        ]);

        $reserva = $this->reservas->ampliarReserva($reserva, $data, $identidad);

        $this->reservas->procesarAvisos($reserva->id);

        return back()->with('success', 'Horario ampliado hasta el '.$reserva->termino->format('d/m/Y H:i').'. Cambio registrado para Bodega.');
    }

    public function logout(Request $request)
    {
        $this->microsoft->cerrarSesion($request);

        return redirect()->route('reservas-vehiculos.inicio')
            ->with('success', 'Sesion corporativa cerrada.');
    }

    private function periodo(Request $request): array
    {
        $minimo = $this->reservas->minimoInicioPortal();
        $predeterminado = !$request->hasAny(['inicio', 'termino']);
        $modalidad = $request->input('modalidad', 'dia');
        try {
            if (!in_array($modalidad, ['dia', 'semana'], true)) {
                throw ValidationException::withMessages(['modalidad'=>'Selecciona el tipo de reserva.']);
            }
            if ($predeterminado) {
                $inicio = Carbon::instance($minimo);
                if ($minimo->isToday() && now()->hour >= 8 && $minimo->hour < 16) {
                    $inicio = Carbon::now()->startOfHour()->addHour();
                }
                $termino = $inicio->copy()->addMinutes($this->reservas->duracionReservaPredeterminadaMinutos())
                    ->ceilMinutes(15)->min($inicio->copy()->setTime(17, 0));
            } else {
                $inicio = HorarioReservaPortal::fecha($request->string('inicio')->toString());
                $termino = HorarioReservaPortal::fecha($request->string('termino')->toString());
            }
            $this->reservas->validarInicioPortal($inicio);
            $jornadas = HorarioReservaPortal::jornadas($inicio, $termino, $modalidad === 'semana');

            return compact('inicio', 'termino', 'modalidad', 'predeterminado', 'jornadas') + [
                'inicio_input'=>$inicio->format('Y-m-d\TH:i'), 'termino_input'=>$termino->format('Y-m-d\TH:i'),
                'consultada'=>true, 'error'=>null,
            ];
        } catch (ValidationException $error) {
            return [
                'inicio'=>null, 'termino'=>null, 'modalidad'=>'dia', 'predeterminado'=>false,
                'inicio_input'=>$minimo->format('Y-m-d\TH:i'),
                'termino_input'=>$minimo->copy()->addMinutes(60)->min($minimo->copy()->setTime(17,0))->format('Y-m-d\TH:i'),
                'consultada'=>false, 'error'=>collect($error->errors())->flatten()->first(),
            ];
        }
    }

    private function semana(Request $request, ?Carbon $referencia): Carbon
    {
        $valor = trim((string) $request->input('semana', ''));

        try {
            $fecha = $valor !== '' ? Carbon::parse($valor) : ($referencia ?: now());
        } catch (\Throwable) {
            $fecha = $referencia ?: now();
        }

        return $fecha->copy()->startOfWeek(Carbon::MONDAY);
    }

    private function validarSolicitante(Request $request, ReservaVehiculo $reserva): array
    {
        $identidad = $this->microsoft->identidad($request);
        if (! $identidad || strtolower($reserva->solicitante_email) !== strtolower($identidad['email'])) {
            abort(403, 'No puedes gestionar una reserva de otra persona.');
        }

        return $identidad;
    }

    private function prepararDatosReserva(array $data): array
    {
        $centros = CentroCosto::query()
            ->where('activo', true)
            ->whereIn('id', $data['destinos'] ?? [])
            ->orderBy('nombre')
            ->pluck('nombre');
        $destino = $centros
            ->push(trim((string) ($data['destino_otro'] ?? '')))
            ->filter()
            ->unique()
            ->implode(' · ');
        $motivo = ReservaVehiculoMotivo::query()->where('activo', true)->findOrFail($data['motivo_id']);
        $detalle = trim((string) ($data['motivo_detalle'] ?? ''));

        $data['destino'] = $destino !== '' ? $destino : null;
        $data['motivo'] = $motivo->nombre.($detalle !== '' ? ' — '.$detalle : '');

        return $data;
    }
}
