<?php

namespace App\Services;

use App\Models\TalanaContrato;
use App\Models\TalanaKizeoPersonalItem;
use App\Models\TalanaPersona;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PersonnelReviewService
{
    public const STATUSES = [
        'ok' => 'Sincronizado · al día', 'missing' => 'No está en Kizeo',
        'changed' => 'En Kizeo · requiere actualizar', 'excluded_present' => 'En Kizeo · fuera de la regla',
        'excluded' => 'No está en Kizeo · fuera de la regla', 'duplicate' => 'En Kizeo · duplicado',
        'error' => 'Último intento con error', 'unknown' => 'Sin consulta de Kizeo disponible',
    ];

    public function __construct(private KizeoService $kizeo, private TalanaKizeoPersonalSyncService $sync) {}

    public function snapshot(): ?object
    {
        return DB::table('kizeo_personnel_snapshots')->where('list_id', config('services.kizeo.personal_cdd_list_id'))->first();
    }

    public function refreshSnapshot(): void
    {
        $lock = Cache::lock('personnel-review-reading', 300);
        if (! $lock->get()) {
            return;
        }
        $list = (string) config('services.kizeo.personal_cdd_list_id');
        try {
            DB::table('kizeo_personnel_snapshots')->updateOrInsert(['list_id' => $list], ['attempted_at' => now()]);
            Cache::forget('kizeo_list_def_'.$list);
            $definition = $this->kizeo->getListDefinition($list);
            $this->sync->reviewProjection($definition); // Validar que el catálogo permite una comparación fiel.
            $items = $this->kizeo->getListItems($list, true);
            $this->storeObservation($list,$definition,$items);
        } catch (\Throwable $e) {
            DB::table('kizeo_personnel_snapshots')->where('list_id', $list)->update(['last_error' => mb_substr($e->getMessage(), 0, 2000)]);
            throw $e;
        } finally {
            $lock->release();
        }
    }

    public function storeObservation(string $listId,array $definition,array $items): void
    {
        if($listId!==(string)config('services.kizeo.personal_cdd_list_id'))throw new \RuntimeException('La lista de personal configurada cambió.');
        DB::table('kizeo_personnel_snapshots')->updateOrInsert(['list_id'=>$listId],[
            'definition'=>json_encode($definition,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            'items'=>json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            'fetched_at'=>now(),'attempted_at'=>now(),'last_error'=>null,
        ]);
    }

    public function rows(): Collection
    {
        $snapshot = $this->snapshot();
        $fingerprint = [
            config('services.kizeo.personal_cdd_list_id'), now('America/Santiago')->toDateString(),
            $snapshot?->fetched_at, $snapshot?->last_error,
            TalanaContrato::max('updated_at'), TalanaPersona::max('updated_at'),
            TalanaKizeoPersonalItem::where('kizeo_list_id', config('services.kizeo.personal_cdd_list_id'))->max('updated_at'),
            \Illuminate\Support\Facades\Schema::hasTable('talana_kizeo_personal_continuities') ? DB::table('talana_kizeo_personal_continuities')->max('updated_at') : null,
        ];
        $sourceHash=hash('sha256',json_encode($fingerprint));
        $key = 'personnel-review-v6-'.config('services.kizeo.personal_cdd_list_id');
        $cache = Cache::store(app()->environment('testing') ? 'array' : 'file');
        $cached = $cache->get($key);
        if (is_array($cached) && ($cached['fingerprint']??null)===$sourceHash) {
            $data = json_decode(gzdecode($cached['payload']), true, 512, JSON_THROW_ON_ERROR);

            return collect($data);
        }
        $rows = $this->buildRows($snapshot);
        gc_collect_cycles();
        gc_mem_caches();
        $cache->put($key, ['fingerprint'=>$sourceHash,'payload'=>gzencode(json_encode($rows->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 1)], 120);

        return $rows;
    }

    private function buildRows(?object $snapshot): Collection
    {
        $definition = $snapshot?->definition ? json_decode($snapshot->definition, true) : null;
        $eligible = $this->sync->reviewProjection($definition);
        $people = DB::table('talana_personas')->get(['talana_id', 'rut', 'nombre', 'apellido_paterno', 'apellido_materno', 'activo', 'synced_at'])->keyBy('talana_id');
        $contracts = DB::table('talana_contratos')->orderByDesc('desde')->orderByDesc('id')
            ->get(['persona_talana_id', 'persona_rut', 'persona_nombre', 'desde', 'hasta', 'finiquitado','activo_talana','estado_talana_leido_en', 'centro_costo_nombre', 'empresa_nombre', 'cargo_nombre', 'synced_at'])->groupBy(
                fn ($c) => $this->rutKey($people->get($c->persona_talana_id)?->rut ?: $c->persona_rut)
            );
        $remote = collect($snapshot?->items ? json_decode($snapshot->items, true) : [])
            ->groupBy(fn ($r) => $this->rutKey($r['label'] ?? ''));
        $mappings = TalanaKizeoPersonalItem::where('kizeo_list_id', config('services.kizeo.personal_cdd_list_id'))->get()->keyBy('rut');
        $personByRut = $people->groupBy(fn ($p) => $this->rutKey($p->rut))->map(fn ($g) => $g->sortByDesc('activo')->first());
        $keys = $contracts->keys()->merge($personByRut->keys())->merge($remote->keys())->unique()->filter(fn ($key) => preg_match('/^\d{7,8}[0-9K]$/', $key));
        $today = now('America/Santiago')->toDateString();

        return $keys->map(function ($key) use ($contracts, $personByRut, $people, $remote, $mappings, $eligible, $snapshot, $today) {
            $source = $eligible->get($key);
            $history = $contracts->get($key, collect());
            $c = $source['contrato'] ?? $history->first();
            $p = $c ? ($people->get($c->persona_talana_id) ?? $personByRut->get($key)) : $personByRut->get($key);
            $items = $remote->get($key, collect());
            $mapping = $mappings->get($key);
            $from = $this->dateString($c?->desde);
            $until = $this->dateString($c?->hasta);
            $vigente = $source !== null;
            $renewalPending=$vigente && $until && $until < $today;
            $reason = $vigente ? 'Contrato vigente: incluido en la publicación a Kizeo.' : 'Sin contrato registrado en SAEP.';
            if($renewalPending)$reason='Último contrato iniciado no finiquitado; fecha contractual vencida el '.$this->displayDate($until).'. Se mantiene incluido en Kizeo; renovación por revisar.';
            if (! $vigente && $c) {
                $reason = $c->finiquitado ? 'Contrato marcado como finiquitado en Talana.'
                    : ($from > $today ? 'Contrato con inicio futuro: '.$this->displayDate($from).'.'
                    : ($until && $until < $today ? 'Contrato vencido el '.$this->displayDate($until).'. No implica finiquito.'
                    : 'No incluido en la selección de contratos vigentes.'));
            }
            $status = 'unknown';
            if ($snapshot?->fetched_at) {
                $status = $items->count() > 1 ? 'duplicate' : (! $vigente ? ($items->isEmpty() ? 'excluded' : 'excluded_present')
                    : ($items->isEmpty() ? 'missing' : (($source['payload'] && $this->sync->reviewPayloadMatches($items->first(), $source['payload'])) ? 'ok' : 'changed')));
                if ($mapping?->ultimo_error && ! in_array($status, ['ok', 'excluded', 'duplicate'])) {
                    $status = 'error';
                }
            }
            $dates = collect([$p?->synced_at, $c?->synced_at])->filter()->map(fn ($d) => $this->timestampString($d))->sort();
            $personName = trim(implode(' ', [$p?->nombre, $p?->apellido_paterno, $p?->apellido_materno]));

            return [
                'key' => $key, 'rut' => substr($key, 0, -1).'-'.substr($key, -1),
                'name' => $source['persona']['nombre_completo'] ?? ($personName ?: $c?->persona_nombre ?: 'Sin nombre local'),
                'center' => $c?->centro_costo_nombre ?: 'Sin centro', 'company' => $c?->empresa_nombre ?: 'Sin empresa',
                'job' => $c?->cargo_nombre ?: 'Sin cargo', 'vigente' => $vigente, 'reason' => $reason,'renewal_pending'=>(bool)$renewalPending,
                'desde' => $from, 'hasta' => $until, 'status' => $status,
                'talana_active'=>$c?->activo_talana===null ? null : (bool)$c->activo_talana,
                'talana_terminated'=>$c===null ? null : (bool)$c->finiquitado,
                'talana_status_read'=>$this->timestampString($c?->estado_talana_leido_en),
                'remote_count' => $items->count(),
                'kizeo_present'=>$snapshot?->fetched_at ? $items->isNotEmpty() : null,
                'last_source_read' => $dates->last(), 'last_sync' => $this->timestampString($mapping?->sincronizado_en),
                'error' => $mapping?->ultimo_error, 'retry' => $this->timestampString($mapping?->proximo_intento_en),
                'history' => $history->take(5)->map(fn ($h) => ($h->desde ? $this->displayDate($h->desde) : 'Sin inicio').' al '.($h->hasta ? $this->displayDate($h->hasta) : 'Sin vencimiento')
                    .' · '.($h->finiquitado ? 'Finiquitado' : 'No finiquitado').' · '.$h->centro_costo_nombre
                )->all(),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    private function rutKey(?string $value): string
    {
        return strtoupper(preg_replace('/[^0-9kK]/', '', $value ?? ''));
    }

    private function dateString(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value ? substr((string) $value, 0, 10) : null);
    }

    private function timestampString(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : ($value ?: null);
    }

    private function displayDate(string $value): string
    {
        return substr($value, 8, 2).'/'.substr($value, 5, 2).'/'.substr($value, 0, 4);
    }
}
