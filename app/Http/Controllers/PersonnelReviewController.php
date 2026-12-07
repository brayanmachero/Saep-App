<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshPersonnelReview;
use App\Jobs\SyncSelectedPersonnel;
use App\Models\TalanaContrato;
use App\Models\TalanaKizeoPersonalItem;
use App\Models\TalanaPersona;
use App\Services\PersonnelReviewService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PersonnelReviewController extends Controller
{
    public function index(Request $request, PersonnelReviewService $service)
    {
        abort_unless($request->user()?->puedeRevisarPersonalKizeo(), 403);
        // Presupuesto acotado para construir la comparación histórica privada.
        // Los filtros reutilizan después la lectura compacta durante dos minutos.
        $memory = ini_parse_quantity(ini_get('memory_limit'));
        if ($memory > 0 && $memory < 256 * 1024 * 1024) {
            ini_set('memory_limit', '256M');
        }
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'vigencia' => 'nullable|in:vigente,no_vigente,renovacion',
            'estado' => 'nullable|in:'.implode(',', array_keys(PersonnelReviewService::STATUSES)),
            'talana'=>'nullable|in:active,inactive,unknown',
            'presencia'=>'nullable|in:present,absent,unknown',
            'centro' => 'nullable|string|max:160', 'empresa' => 'nullable|string|max:160',
            'page' => 'nullable|integer|min:1', 'export' => 'nullable|in:csv',
        ]);
        $all = $service->rows();
        $rows = $all->filter(function ($r) use ($filters) {
            $q = trim($filters['q'] ?? '');
            if(($filters['presencia']??'')!=='' && $r['kizeo_present']!==['present'=>true,'absent'=>false,'unknown'=>null][$filters['presencia']])return false;
            if(($filters['talana']??'')!=='' && $r['talana_active']!==['active'=>true,'inactive'=>false,'unknown'=>null][$filters['talana']])return false;
            $rutQuery = preg_match('/^[0-9.kK\s-]+$/', $q) && preg_match('/\d/', $q) ? strtoupper(preg_replace('/[^0-9kK]/', '', $q)) : null;
            if ($q !== '' && ! str_contains(Str::lower(Str::ascii($r['name'])), Str::lower(Str::ascii($q)))
                && ! ($rutQuery && str_contains($r['key'], $rutQuery))) {
                return false;
            }
            if (($filters['vigencia']??'')==='renovacion' && !$r['renewal_pending'])return false;
            if (($filters['vigencia'] ?? '') !== '' && $filters['vigencia']!=='renovacion' && $r['vigente'] !== ($filters['vigencia'] === 'vigente')) {
                return false;
            }
            foreach (['centro' => 'center', 'empresa' => 'company', 'estado' => 'status'] as $f => $key) {
                if (($filters[$f] ?? '') !== '' && $r[$key] !== $filters[$f]) {
                    return false;
                }
            }

            return true;
        })->values();
        if (($filters['export'] ?? '') === 'csv') {
            return response()->streamDownload(function () use ($rows) {
                $file = fopen('php://output', 'w');
                fwrite($file, "\xEF\xBB\xBF");
                $format = fn ($v) => $v ? Carbon::parse($v)->timezone('America/Santiago')->format('d/m/Y H:i') : '';
                fputcsv($file, ['RUT', 'Nombre', 'Empresa', 'CD', 'Cargo', 'Inclusión por regla','Activo Talana','Finiquitado registrado','Lectura estado activo','Estado Kizeo', 'Motivo', 'Última lectura Talana', 'Última sincronización comprobada', 'Error'], ';');
                foreach ($rows as $r) {
                    $values = [$r['rut'], $r['name'], $r['company'], $r['center'], $r['job'], $r['vigente'] ? 'Incluido' : 'No incluido',$r['talana_active']===null?'Sin verificar':($r['talana_active']?'Sí':'No'),$r['talana_terminated']===null?'Sin dato':($r['talana_terminated']?'Sí':'No'),$format($r['talana_status_read']),PersonnelReviewService::STATUSES[$r['status']], $r['reason'], $format($r['last_source_read']), $format($r['last_sync']), $r['error']];
                    fputcsv($file, array_map(fn ($v) => preg_match('/^[=+@\-]/', (string) $v) ? "'".$v : $v, $values), ';');
                }fclose($file);
            }, 'revision-personal-'.now('America/Santiago')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }
        $stats = ['total' => $all->count(), 'vigentes' => $all->where('vigente', true)->count(), 'no_vigentes' => $all->where('vigente', false)->count(),'renovaciones'=>$all->where('renewal_pending',true)->count(),
            'present'=>$all->whereStrict('kizeo_present',true)->count(),'absent'=>$all->whereStrict('kizeo_present',false)->count(),
            'ok' => $all->where('status', 'ok')->count(), 'revisar' => $all->whereIn('status', ['missing', 'changed', 'excluded_present', 'duplicate', 'error'])->count()];
        $data = [
            'rows' => new LengthAwarePaginator($rows->forPage((int) ($filters['page'] ?? 1), 50)->values(), $rows->count(), 50, (int) ($filters['page'] ?? 1), ['path' => $request->url(), 'query' => $request->except('page')]),
            'stats' => $stats, 'filters' => $filters, 'snapshot' => $service->snapshot(),
            'centers' => $all->pluck('center')->unique()->sort()->values(), 'companies' => $all->pluck('company')->unique()->sort()->values(),
            'statuses' => PersonnelReviewService::STATUSES,
            'latestRun' => DB::table('talana_kizeo_sync_runs')->where('list_id', config('services.kizeo.personal_cdd_list_id'))->latest('id')->first(),
            'lastTalana' => TalanaContrato::max('synced_at'), 'lastPersonas' => TalanaPersona::max('synced_at'),
            'lastConfirmed' => TalanaKizeoPersonalItem::where('kizeo_list_id', config('services.kizeo.personal_cdd_list_id'))->max('sincronizado_en'),
            'selectionBatches'=>DB::table('personnel_selection_batches')->where('requested_by',$request->user()->id)->latest('created_at')->limit(5)->get(),
        ];

        return response()->view('personnel_review.index', $data)->header('Cache-Control', 'private, no-store');
    }

    public function refresh(Request $request)
    {
        abort_unless($request->user()?->puedeRevisarPersonalKizeo(), 403);
        RefreshPersonnelReview::dispatch();

        return redirect()->route('personnel-review.index', $request->only(['q', 'vigencia', 'estado', 'centro', 'empresa', 'talana','presencia']))
            ->with('success', 'Consulta de Kizeo solicitada. Actualiza esta página en unos momentos para ver la nueva fecha de comprobación.');
    }

    public function syncSelected(Request $request,\App\Services\TalanaKizeoPersonalSyncService $sync)
    {
        abort_unless($request->user()?->puedeRevisarPersonalKizeo(),403);
        ini_set('memory_limit','256M');
        $validated=$request->validate(['ruts'=>'required|array|min:1|max:50','ruts.*'=>['required','string','distinct','regex:/^\d{7,8}[0-9K]$/']]);
        $eligible=$sync->reviewProjection(null);
        $invalid=array_filter($validated['ruts'],fn($rut)=>!$eligible->has($rut));
        if($invalid)throw \Illuminate\Validation\ValidationException::withMessages(['ruts'=>'La selección incluye registros que no cumplen la regla de publicación. Revisa los contratos y vuelve a seleccionar.']);
        $lock=Cache::lock('personnel-selection-request-'.$request->user()->id,20);
        if(!$lock->get())return back()->with('warning','Ya estamos recibiendo una selección. Espera unos momentos.');
        try{
            $active=DB::table('personnel_selection_batches')->where('requested_by',$request->user()->id)->whereIn('status',['queued','running'])->exists();
            if($active)return back()->with('warning','Ya tienes una selección en curso. Su resultado aparece al inicio de la vista.');
            $id=(string)Str::uuid();
            DB::table('personnel_selection_batches')->insert(['id'=>$id,'requested_by'=>$request->user()->id,'list_id'=>(string)config('services.kizeo.personal_cdd_list_id'),'status'=>'queued','requested_ruts'=>json_encode(array_values($validated['ruts'])),'created_at'=>now(),'updated_at'=>now()]);
            try{SyncSelectedPersonnel::dispatch($id);}catch(\Throwable$e){DB::table('personnel_selection_batches')->where('id',$id)->update(['status'=>'failed','error'=>'No se pudo iniciar la solicitud.','finished_at'=>now(),'updated_at'=>now()]);throw$e;}
        }finally{$lock->release();}
        return redirect()->route('personnel-review.index',$request->only(['q','vigencia','estado','centro','empresa','talana','presencia']))
            ->with('success',count($validated['ruts']).' trabajador(es) seleccionados. La sincronización está en cola; el resultado se mostrará por persona.')
            ->with('selection_queued',true);
    }
}
