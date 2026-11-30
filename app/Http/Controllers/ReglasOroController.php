<?php

namespace App\Http\Controllers;

use App\Jobs\DashboardSyncJob;
use App\Services\ReglasOroService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class ReglasOroController extends Controller
{
    public function index(Request $request, ReglasOroService $service)
    {
        $filters = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.ReglasOroService::METRICS_START],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.ReglasOroService::METRICS_START, ...($request->filled('desde') ? ['after_or_equal:desde'] : [])],
            'form_id' => ['nullable', Rule::in(array_keys(ReglasOroService::FORMS))],
            'centro' => ['nullable', 'string', 'max:255'], 'observador' => ['nullable', 'string', 'max:255'],
        ]);

        return view('reglas-oro.index', [
            'filters' => $filters, 'analytics' => $service->analytics($filters),
            'records' => $service->query($filters)->orderByDesc('fecha')->orderBy('form_id')->orderBy('record_id')->paginate(30)->withQueryString(),
            'centros' => $service->query([])->distinct()->orderBy('centro')->pluck('centro'),
            'observadores' => $service->query([])->distinct()->orderBy('observador')->pluck('observador'),
            'lastSync' => Cache::get('reglas-oro-last-sync'),
            'syncRunning' => (bool) Cache::get(DashboardSyncJob::runningKey('reglas-oro')),
            'syncStatus' => Cache::get('dashboard_sync:reglas-oro:status'),
        ]);
    }

    public function sync()
    {
        try {
            $queued = DashboardSyncJob::dispatchOnce('reglas-oro', 'kizeo:sync-reglas-oro');

            return back()->with($queued ? 'success' : 'error', $queued ? 'Sincronización iniciada. Actualiza la página al finalizar.' : 'Ya hay una sincronización en curso.');
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'No se pudo iniciar la sincronización. Los datos anteriores se conservan.');
        }
    }
}
