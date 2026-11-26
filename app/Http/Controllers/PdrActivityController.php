<?php

namespace App\Http\Controllers;

use App\Jobs\DashboardSyncJob;
use App\Models\PdrCphsRequirement;
use App\Services\PdrActivityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PdrActivityController extends Controller
{
    public function index(Request $request, string $view, PdrActivityService $service)
    {
        abort_unless(isset(PdrActivityService::VIEWS[$view]), 404);
        $filters = $request->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('desde') ? ['after_or_equal:desde'] : [])], 'centro' => ['nullable', 'string', 'max:250'], 'persona' => ['nullable', 'string', 'max:250'], 'form_id' => ['nullable', Rule::in(PdrActivityService::VIEWS[$view])]]);
        if ($view === 'cphs') {
            $filters['desde'] = $filters['desde'] ?? now()->startOfMonth()->toDateString();
            $filters['hasta'] = $filters['hasta'] ?? now()->endOfMonth()->toDateString();
            if (Carbon::parse($filters['hasta'])->lt(Carbon::parse($filters['desde'])) || Carbon::parse($filters['desde'])->diffInMonths(Carbon::parse($filters['hasta'])) > 36) {
                throw ValidationException::withMessages(['hasta' => 'Selecciona un período ordenado de hasta 36 meses.']);
            }
        }
        $sync = [];
        foreach (PdrActivityService::VIEWS[$view] as $form) {
            $sync[$form] = ['summary' => Cache::get('pdr-activity-sync-'.$form), 'running' => Cache::get(DashboardSyncJob::runningKey('pdr-activity-'.$form)), 'status' => Cache::get('dashboard_sync:pdr-activity-'.$form.':status')];
        }

        return view('indicadores-pdr.activity', ['viewKey' => $view, 'filters' => $filters, 'analytics' => $service->analytics($view, $filters), 'records' => $service->query($view, $filters)->orderByDesc('fecha')->orderBy('record_id')->paginate(30)->withQueryString(), 'sync' => $sync, 'matrix' => $view === 'cphs' ? $service->cphsMatrix($filters) : [], 'requirements' => $view === 'cphs' ? PdrCphsRequirement::orderBy('centro')->orderBy('desde')->get() : collect(), 'centerOptions' => $view === 'cphs' ? $service->centerOptions() : [], 'unassignedPeriods' => $view === 'cphs' ? $service->query('cphs', array_intersect_key($filters, ['centro' => true]))->whereNull('periodo')->get() : collect()]);
    }

    public function sync(string $view)
    {
        abort_unless(isset(PdrActivityService::VIEWS[$view]), 404);
        $queued = 0;
        foreach (PdrActivityService::VIEWS[$view] as $form) {
            if (DashboardSyncJob::dispatchOnce('pdr-activity-'.$form, 'kizeo:sync-actividades-pdr', ['form' => $form])) {
                $queued++;
            }
        }

        return back()->with('success', $queued ? 'Actualización solicitada en segundo plano.' : 'Ya existe una actualización en curso.');
    }

    public function saveRequirement(Request $r, PdrActivityService $service)
    {
        $data = $r->validate(['id' => ['nullable', 'integer', 'exists:pdr_cphs_requirements,id'], 'centro' => ['required', 'string', Rule::in($service->centerOptions())], 'desde' => ['required', 'date_format:Y-m'], 'hasta' => ['nullable', 'date_format:Y-m', 'after_or_equal:desde']]);
        $start = $data['desde'].'-01';
        $end = empty($data['hasta']) ? null : $data['hasta'].'-01';
        $lock = Cache::lock('pdr-cphs-requirements', 15);

        return $lock->block(5, function () use ($data, $start, $end, $r) {
            $overlap = PdrCphsRequirement::where('centro', $data['centro'])->when(! empty($data['id']), fn ($q) => $q->where('id', '!=', $data['id']))->where('desde', '<=', $end ?? '9999-12-01')->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', $start))->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['centro' => 'Este CD ya tiene una obligación para parte de ese período. Ajusta la existente.']);
            }PdrCphsRequirement::updateOrCreate(['id' => $data['id'] ?? null], ['centro' => $data['centro'], 'desde' => $start, 'hasta' => $end, 'updated_by' => $r->user()->id]);

            return back()->with('success', 'Configuración mensual de CPHS guardada.');
        });
    }
}
