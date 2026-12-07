<?php

namespace App\Jobs;

use App\Models\TalanaKizeoPersonalItem;
use App\Services\KizeoService;
use App\Services\PersonnelReviewService;
use App\Services\TalanaKizeoPersonalSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SyncSelectedPersonnel implements ShouldQueue
{
    use Queueable;

    public $timeout = 600;

    public $tries = 20;

    public $failOnTimeout = true;

    public function __construct(public string $batchId) {}

    public function handle(TalanaKizeoPersonalSyncService $sync, KizeoService $kizeo, PersonnelReviewService $review): void
    {
        $batch = DB::table('personnel_selection_batches')->where('id', $this->batchId)->first();
        if (! $batch || in_array($batch->status, ['completed', 'partial', 'failed'])) {
            return;
        }
        $lock = Cache::lock('talana-kizeo-personal-publishing', 900);
        if (! $lock->get()) {
            $this->release(30);

            return;
        }
        $results = [];
        try {
            if ($batch->list_id !== (string) config('services.kizeo.personal_cdd_list_id')) {
                throw new \RuntimeException('La lista configurada cambió; vuelve a solicitar la selección.');
            }
            DB::table('personnel_selection_batches')->where('id', $this->batchId)->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]);
            $eligible = $sync->reviewProjection(null);
            $requested = json_decode($batch->requested_ruts, true);
            $accepted = [];
            foreach ($requested as $rut) {
                $row = $eligible->get($rut);
                $results[$rut] = ['rut' => $rut, 'name' => $row['persona']['nombre_completo'] ?? $rut, 'status' => 'skipped', 'message' => 'Ya no cumple la regla de publicación.'];
                if ($row) {
                    $accepted[] = $rut;
                }
            }
            if ($accepted) {
                $summary = $sync->synchronize(false, count($accepted), false, $accepted);
                // Lectura real posterior: un registro de intento no acredita presencia.
                $definition = $kizeo->getListDefinition($batch->list_id);
                $projection = $sync->reviewProjection($definition);
                $observed = $kizeo->getListItems($batch->list_id, true);
                $items = collect($observed)->groupBy(fn ($i) => strtoupper(preg_replace('/[^0-9Kk]/', '', $i['label'] ?? '')));
                foreach ($accepted as $rut) {
                    $matches = $items->get($rut, collect());
                    $row = $projection->get($rut);
                    $mapping = TalanaKizeoPersonalItem::where('rut', $rut)->where('kizeo_list_id', $batch->list_id)->first();
                    $confirmed = $row && $matches->count() === 1 && $sync->reviewPayloadMatches($matches->first(), $row['payload']);
                    $outcome = $summary['outcomes'][$rut] ?? 'unchanged';
                    $results[$rut] = ['rut' => $rut, 'name' => $results[$rut]['name'], 'status' => $confirmed ? 'success' : 'error',
                        'message' => $confirmed ? (['created' => 'Incorporado y comprobado en Kizeo.', 'updated' => 'Actualizado y comprobado en Kizeo.', 'unchanged' => 'Ya estaba al día; presencia comprobada.'][$outcome] ?? 'Presencia y datos comprobados en Kizeo.')
                            : ($mapping?->ultimo_error ?: ($matches->count() > 1 ? 'Kizeo tiene registros duplicados para este RUT.' : 'No se pudo confirmar un registro único con los datos actuales.')),
                        'verified_at' => now()->toIso8601String(), 'item_id' => $confirmed ? $matches->first()['id'] : null];
                }
                $review->storeObservation($batch->list_id, $definition, $observed);
            }
            $errors = collect($results)->contains(fn ($r) => $r['status'] !== 'success');
            DB::table('personnel_selection_batches')->where('id', $this->batchId)->update([
                'status' => $errors ? 'partial' : 'completed', 'results' => json_encode(array_values($results), JSON_UNESCAPED_UNICODE),
                'finished_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable$e) {
            foreach (json_decode($batch->requested_ruts, true) as $rut) {
                if (($results[$rut]['status'] ?? '') !== 'success') {
                    $results[$rut] = ['rut' => $rut, 'name' => $results[$rut]['name'] ?? $rut, 'status' => 'error', 'message' => 'No se confirmó el resultado. '.$e->getMessage()];
                }
            }
            DB::table('personnel_selection_batches')->where('id', $this->batchId)->update(['status' => 'failed', 'results' => json_encode(array_values($results), JSON_UNESCAPED_UNICODE), 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now(), 'updated_at' => now()]);
            report($e);
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $e): void
    {
        DB::table('personnel_selection_batches')->where('id', $this->batchId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed', 'error' => 'La ejecución se interrumpió; revisa el estado actual antes de reintentar.', 'finished_at' => now(), 'updated_at' => now(),
        ]);
    }
}
