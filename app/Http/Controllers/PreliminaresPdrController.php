<?php

namespace App\Http\Controllers;

use App\Jobs\DashboardSyncJob;
use App\Models\PreliminarPdr;
use App\Services\PreliminaresPdrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PreliminaresPdrController extends Controller
{
    public function index(Request $request, PreliminaresPdrService $service)
    {
        $filters = $request->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('desde') ? ['after_or_equal:desde'] : [])], 'centro' => ['nullable', 'string', 'max:500'], 'reportante' => ['nullable', 'string', 'max:500'], 'tipo' => ['nullable', 'string', 'max:500']]);
        $options = [];
        foreach (['centro', 'reportante', 'tipo'] as $key) {
            $options[$key] = PreliminarPdr::distinct()->orderBy($key)->pluck($key);
        }

        return view('preliminares-pdr.index', ['filters' => $filters, 'options' => $options, 'analytics' => $service->analytics($filters), 'records' => $service->query($filters)->orderByDesc('fecha')->orderBy('record_id')->paginate(30)->withQueryString(), 'lastSync' => Cache::get('preliminares-pdr-last-sync'), 'syncRunning' => (bool) Cache::get(DashboardSyncJob::runningKey('preliminares-pdr')), 'syncStatus' => Cache::get('dashboard_sync:preliminares-pdr:status')]);
    }

    public function sync()
    {
        try {
            $queued = DashboardSyncJob::dispatchOnce('preliminares-pdr', 'kizeo:sync-preliminares-pdr');

            return back()->with($queued ? 'success' : 'error', $queued ? 'Sincronización iniciada en segundo plano.' : 'Ya hay una sincronización en curso.');
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'No se pudo iniciar la sincronización. Los datos anteriores se conservan.');
        }
    }
}
