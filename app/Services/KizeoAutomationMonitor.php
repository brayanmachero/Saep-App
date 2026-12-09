<?php

namespace App\Services;

use App\Models\KizeoAutomationRule;
use App\Models\KizeoAutomationRun;
use App\Support\KizeoAutomationDisplay as Display;
use App\Support\PdrArchiveCatalog;
use Illuminate\Support\Facades\DB;

class KizeoAutomationMonitor
{
    public function recordsQuery(array $f)
    {
        $latest = KizeoAutomationRun::selectRaw('max(id)')->groupBy('form_id', 'data_id');
        $q = KizeoAutomationRun::with('rule')->whereIn('id', $latest);
        if ($f['from'] ?? null) {
            $q->whereDate('created_at', '>=', $f['from']);
        }
        if ($f['to'] ?? null) {
            $q->whereDate('created_at', '<=', $f['to']);
        }
        if ($f['form_id'] ?? null) {
            $q->where('form_id', $f['form_id']);
        }
        if ($f['category'] ?? null) {
            $ids = $this->formOptions()->filter(fn ($r) => $r['category'] === $f['category'])->keys();
            $q->whereIn('form_id', $ids);
        }
        if ($f['q'] ?? null) {
            $s = '%'.$f['q'].'%';
            $q->where(fn ($q) => $q->where('data_id', 'like', $s)->orWhere('form_id', 'like', $s)->orWhere('filename', 'like', $s)->orWhere('sharepoint_path', 'like', $s)->orWhereHas('rule', fn ($q) => $q->where('name', 'like', $s)->orWhere('form_name', 'like', $s)));
        }

        return $q;
    }

    private function withRecoveryEvidence($query): void
    {
        $query->whereExists(fn ($q) => $q->selectRaw('1')->from('kizeo_automation_runs as older')
            ->whereColumn('older.form_id', 'kizeo_automation_runs.form_id')->whereColumn('older.data_id', 'kizeo_automation_runs.data_id')
            ->where(fn ($q) => $q->where('older.status', 'error')->orWhere('older.context->trigger_source', 'recovery'))->whereColumn('older.id', '<=', 'kizeo_automation_runs.id'));
    }

    public function formOptions()
    {
        $forms = KizeoAutomationRule::orderBy('name')->get()->mapWithKeys(fn ($r) => [$r->form_id => ['name' => $r->form_name ?: $r->name, 'category' => Display::category($r->form_id, $r->name)]]);
        foreach (PdrArchiveCatalog::forms() as $id => $cfg) {
            $forms->put((string) $id, ['name' => $cfg[0], 'category' => Display::category((string) $id)]);
        }

        return $forms->sortBy('name');
    }

    public function dashboard(array $f): array
    {
        $forms = $this->formOptions();
        $allRules = KizeoAutomationRule::withCount('runs')->with('latestRun')->orderBy('priority')->orderBy('name')->get();
        foreach ($allRules as $r) {
            $r->display_category = Display::category($r->form_id, $r->name);
            $r->display_type = Display::ruleType($r);
        }
        $rules = $allRules->filter(function ($r) use ($f) {
            if (($f['form_id'] ?? '') !== '' && $r->form_id !== $f['form_id']) {
                return false;
            }
            if (($f['category'] ?? '') !== '' && $r->display_category !== $f['category']) {
                return false;
            }
            if (($f['type'] ?? '') !== '' && $r->display_type !== $f['type']) {
                return false;
            }
            if (($f['status'] ?? '') === 'active' && ! $r->enabled || ($f['status'] ?? '') === 'paused' && $r->enabled) {
                return false;
            }

            return ! ($f['q'] ?? '') || str_contains(mb_strtolower($r->name.' '.$r->form_id.' '.$r->form_name.' '.$r->sharepoint_folder), mb_strtolower($f['q']));
        })->values();
        $query = $this->recordsQuery($f);
        $categoryTotals = (clone $query)->get(['form_id'])->groupBy(fn ($r) => Display::category($r->form_id, $forms->get($r->form_id)['name'] ?? ''))->map->count();
        $recovered = clone $query;
        $recovered->where('status', 'success');
        $this->withRecoveryEvidence($recovered);
        $stats = ['records' => (clone $query)->count(), 'saved' => (clone $query)->where('status', 'success')->count(), 'errors' => (clone $query)->where('status', 'error')->count(), 'recovered' => $recovered->count(), 'rules' => $allRules->count(), 'current_rules' => $allRules->where('display_type', 'current')->count()];
        $stats['outside_scope'] = (clone $query)->where('status', 'error')->whereIn('form_id', array_keys(PdrArchiveCatalog::forms()))->where('context->source_created_at', '<', '2026-11-01')->count();
        $stats['errors'] -= $stats['outside_scope'];
        $status = $f['status'] ?? '';
        if ($status === 'recovered') {
            $query->where('status', 'success');
            $this->withRecoveryEvidence($query);
        } elseif ($status === 'outside_scope') {
            $query->where('status', 'error')->whereIn('form_id', array_keys(PdrArchiveCatalog::forms()))->where('context->source_created_at', '<', '2026-11-01');
        } elseif (in_array($status, ['success', 'error', 'processing'])) {
            $query->where('status', $status);
            if ($status === 'error') {
                $query->where(fn ($q) => $q->whereNull('context->source_created_at')->orWhere('context->source_created_at', '>=', '2026-11-01')->orWhereNotIn('form_id', array_keys(PdrArchiveCatalog::forms())));
            }
        } elseif ($status === 'stalled') {
            $query->where('status', 'processing')->where('created_at', '<', now()->subMinutes(15));
        }
        $records = $query->latest('id')->paginate(20, ['*'], 'records_page')->withQueryString();
        $history = KizeoAutomationRun::whereIn('data_id', $records->pluck('data_id'))->orderByDesc('id')->get()->groupBy(fn ($r) => $r->form_id.':'.$r->data_id);
        foreach ($records as $r) {
            $r->attempt_history = $history->get($r->form_id.':'.$r->data_id, collect());
            $r->display_status = $r->status === 'success' && $r->attempt_history->contains(fn ($a) => $a->status === 'error' || ($a->context['trigger_source'] ?? '') === 'recovery') ? 'recovered' : ($r->status === 'processing' && $r->created_at->lt(now()->subMinutes(15)) ? 'stalled' : $r->status);
            $r->display_center = $r->context['pdr_cd'] ?? Display::center($r->sharepoint_path);
            if ($r->status === 'error' && Display::beforeRecoveryScope($r)) {
                $r->display_status = 'outside_scope';
            }
        }
        $queue = $this->queueRows($forms);
        $stats['queued'] = $queue->whereNotIn('status', ['failed', 'recovered'])->count();
        $stats['failed'] = $queue->where('status', 'failed')->count();
        $queue = $queue->filter(function ($r) use ($f) {
            return (! ($f['form_id'] ?? '') || $r['form_id'] === $f['form_id']) && (! ($f['category'] ?? '') || $r['category'] === $f['category']) && (! ($f['q'] ?? '') || str_contains(mb_strtolower($r['name'].' '.$r['form_id'].' '.$r['data_id']), mb_strtolower($f['q']))) && (! in_array($f['status'] ?? '', ['queued', 'processing', 'retry', 'failed', 'recovered']) || $r['status'] === $f['status']);
        })->values();
        $checks = DB::table('kizeo_archive_checks')->latest('id')->limit(12)->get();
        $selectedCheck = isset($f['check_id']) ? DB::table('kizeo_archive_checks')->find($f['check_id']) : ($checks->first(fn ($c) => in_array($c->status, ['completed', 'partial'])) ?? $checks->first());
        $items = DB::table('kizeo_archive_check_items')->where('check_id', $selectedCheck?->id ?? 0);
        if ($f['form_id'] ?? null) {
            $items->where('form_id', $f['form_id']);
        }
        if ($f['category'] ?? null) {
            $items->where('category', $f['category']);
        }
        if (in_array($status, ['verified', 'missing', 'unverified'])) {
            $items->where('status', $status);
        }
        if ($f['q'] ?? null) {
            $s = '%'.$f['q'].'%';
            $items->where(fn ($q) => $q->where('data_id', 'like', $s)->orWhere('form_name', 'like', $s)->orWhere('center', 'like', $s)->orWhere('sharepoint_path', 'like', $s));
        }
        $checkItems = $items->orderBy('form_name')->orderBy('data_id')->paginate(20, ['*'], 'checks_page')->withQueryString();

        return compact('forms', 'allRules', 'rules', 'records', 'stats', 'queue', 'checks', 'selectedCheck', 'checkItems', 'categoryTotals');
    }

    private function queueRows($forms)
    {
        $out = collect();
        foreach (['jobs', 'failed_jobs'] as $table) {
            $jobs = DB::table($table)->where('payload', 'like', '%ArchivePdrKizeoRecord%')->orderByDesc('id')->limit(100)->get();
            foreach ($jobs as $j) {
                $payload = json_decode($j->payload, true);
                $serialized = $payload['data']['command'] ?? '';
                // Leer sólo identificadores; jamás deserializar objetos desde una fila de cola.
                if (! preg_match('/s:6:"formId";s:\d+:"(\d+)";/', $serialized, $form) || ! preg_match('/s:6:"dataId";s:\d+:"(\d+)";/', $serialized, $data)) {
                    continue;
                }
                $form = $form[1];
                $data = $data[1];
                $status = $table === 'failed_jobs' ? 'failed' : ($j->reserved_at ? 'processing' : ($j->attempts > 0 ? 'retry' : 'queued'));
                $created = $table === 'failed_jobs' ? $j->failed_at : date('Y-m-d H:i:s', $j->created_at);
                if ($table === 'failed_jobs' && KizeoAutomationRun::where('form_id', $form)->where('data_id', $data)->where('status', 'success')->where('processed_at', '>=', $created)->exists()) {
                    $status = 'recovered';
                }
                $out->push(['form_id' => $form, 'data_id' => $data, 'name' => $forms->get($form)['name'] ?? $form, 'category' => $forms->get($form)['category'] ?? 'otros', 'status' => $status, 'created_at' => $created, 'attempts' => $j->attempts ?? null, 'available_at' => $table === 'jobs' ? date('Y-m-d H:i:s', $j->available_at) : null, 'error' => $table === 'failed_jobs' ? mb_substr(strtok($j->exception, "\n"), 0, 500) : null]);
            }
        }

        return $out;
    }
}
