<?php

namespace App\Services;

use App\Models\PdrActivityRecord;
use App\Models\PdrCphsRequirement;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PdrActivityService
{
    public const FORMS = ['1213824' => 'Charlas integrales', '1179842' => 'Carta de compromiso', '1179881' => 'Retroalimentación', '1121217' => 'Reunión CPHS'];

    public const VIEWS = ['integrales' => ['1213824'], 'compromisos' => ['1179842', '1179881'], 'cphs' => ['1121217']];

    public function __construct(private KizeoService $api, private KizeoAutomationService $labels) {}

    public static function dateValue(?string $raw): ?string
    {
        $value = substr(trim($raw ?? ''), 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    public static function meetingPeriod(string $declared, ?string $date): ?string
    {
        if (trim($declared) === '') {
            return $date ? substr($date, 0, 7).'-01' : null;
        }
        $text = Str::lower(Str::ascii(trim($declared)));
        if (preg_match('/^(20\d{2})[-\/]([01]?\d)$/', $text, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return sprintf('%s-%02d-01', $m[1], $m[2]);
        }
        $months = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];
        if (preg_match('/^(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre)(?:\s+(?:de\s+)?(20\d{2}))?$/', $text, $m)) {
            $year = $m[2] ?? ($date ? substr($date, 0, 4) : null);

            return $year ? sprintf('%s-%02d-01', $year, $months[$m[1]]) : null;
        }

        // The Kizeo month field is free text: accept a single unambiguous named month.
        preg_match_all('/\b('.implode('|', array_keys($months)).')\b/', $text, $names);
        preg_match_all('/\b20\d{2}\b/', $text, $years);
        $namedMonths = array_unique(array_map(fn ($name) => $months[$name], $names[1]));
        $namedYears = array_unique($years[0]);
        if (count($namedMonths) === 1 && count($namedYears) <= 1) {
            $year = $namedYears ? reset($namedYears) : ($date ? substr($date, 0, 4) : null);

            return $year ? sprintf('%s-%02d-01', $year, reset($namedMonths)) : null;
        }

        return null;
    }

    public function normalize(string $form, array $r): array
    {
        $f = $r['fields'];
        $value = function (array $keys) use ($f, $form) {
            foreach ($keys as $key) {
                $field = $f[$key] ?? [];
                if (in_array($field['hidden'] ?? false, [true, 'true', 1, '1'], true)) {
                    continue;
                }$text = trim($this->labels->fieldDisplayValue($form, $f, $key));
                if ($text !== '' && $text !== '-') {
                    return preg_replace('/\s+/u', ' ', $text);
                }
            }

            return 'Sin dato';
        };
        $keys = match ($form) {
            '1213824' => ['fecha_de_actividad_', ['lugar_de_la_capacitacion'], ['nombre_relator', 'nombre_relator_'], ['titulo_actividad']],'1121217' => ['fecha_y_hora_reunion', ['centro_de_trabajo'], [], []],default => ['fecha', ['centro_de_distribucion'], ['nombre_trabajador_observado'], []]
        };
        $date = self::dateValue((string) ($f[$keys[0]]['value'] ?? ''));
        $declared = $form === '1121217' ? $value(['mes_de_reunion']) : 'Sin dato';
        $declared = $declared === 'Sin dato' ? '' : $declared;
        $answer = $r['answer_time'] ?? null;
        $submitted = null;
        if ($answer && self::dateValue($answer)) {
            try {
                $submitted = Carbon::parse($answer, 'America/Santiago');
            } catch (\Throwable) {
            }
        }

        return ['fecha' => $date, 'periodo' => $form === '1121217' ? self::meetingPeriod($declared, $date) : ($date ? substr($date, 0, 7).'-01' : null), 'centro' => Str::limit($value($keys[1]), 250, ''), 'persona' => Str::limit($value($keys[2]), 250, ''), 'tema' => Str::limit($value($keys[3]), 500, ''), 'mes_declarado' => Str::limit($declared, 250, ''), 'submitted_at' => $submitted, 'synced_at' => now()];
    }

    public function sync(string $form): array
    {
        if (! isset(self::FORMS[$form])) {
            throw new RuntimeException('Formulario no admitido.');
        }
        $lock = Cache::lock('pdr-activities-'.$form, 900);
        if (! $lock->get()) {
            throw new RuntimeException('Ya existe una sincronización en curso.');
        }
        try {
            $items = retry(3, fn () => $this->api->getFormData($form, true), 500);
            if (! array_is_list($items)) {
                throw new RuntimeException('Respuesta de Kizeo no válida.');
            }$staged = [];
            $excluded = 0;
            foreach ($items as $item) {
                if (empty($item['id'])) {
                    throw new RuntimeException('Registro sin identificador.');
                }if (($item['direction'] ?? '') !== 'Terminado') {
                    $excluded++;

                    continue;
                }$r = retry(3, fn () => $this->api->rawGet('forms/'.$form.'/data/'.$item['id']), 500)['data'] ?? null;
                if (! is_array($r) || ! isset($r['fields'])) {
                    throw new RuntimeException('Respuesta incompleta.');
                }$staged[] = ['form_id' => $form, 'record_id' => (string) $item['id'], ...$this->normalize($form, $r)];
            }
            DB::transaction(function () use ($form, $staged) {
                PdrActivityRecord::where('form_id', $form)->delete();
                foreach ($staged as $row) {
                    PdrActivityRecord::create($row);
                }
            });
            $summary = ['total' => count($staged), 'excluded' => $excluded, 'at' => now()->toIso8601String()];
            Cache::forever('pdr-activity-sync-'.$form, $summary);

            return $summary;
        } finally {
            $lock->release();
        }
    }

    public function query(string $view, array $filters = [])
    {
        $q = PdrActivityRecord::whereIn('form_id', self::VIEWS[$view]);
        foreach (['centro', 'persona', 'form_id'] as $key) {
            if (! empty($filters[$key])) {
                $q->where($key, $filters[$key]);
            }
        }
        $column = $view === 'cphs' ? 'periodo' : 'fecha';
        if (! empty($filters['desde'])) {
            $q->whereDate($column, '>=', $view === 'cphs' ? substr($filters['desde'], 0, 7).'-01' : $filters['desde']);
        }if (! empty($filters['hasta'])) {
            $q->whereDate($column, '<=', $view === 'cphs' ? substr($filters['hasta'], 0, 7).'-01' : $filters['hasta']);
        }

        return $q;
    }

    public function analytics(string $view, array $filters): array
    {
        $rows = $this->query($view, $filters)->get();
        $all = $this->query($view)->get();
        $months = $rows->filter(fn ($r) => $r->periodo)->countBy(fn ($r) => $r->periodo->format('Y-m'))->sortKeys();
        if ($months->isNotEmpty()) {
            foreach (CarbonPeriod::create($months->keys()->first().'-01', '1 month', $months->keys()->last().'-01') as $month) {
                if (! $months->has($month->format('Y-m'))) {
                    $months->put($month->format('Y-m'), 0);
                }
            }
            $months = $months->sortKeys();
        }

        return ['total' => $rows->count(), 'centros' => $rows->countBy('centro')->sortDesc(), 'personas' => $rows->countBy('persona')->sortDesc(), 'tipos' => $rows->countBy(fn ($r) => self::FORMS[$r->form_id]), 'months' => $months, 'options' => ['centro' => $all->pluck('centro')->unique()->sort()->values(), 'persona' => $all->pluck('persona')->unique()->sort()->values()], 'missing_date' => $all->whereNull('periodo')->count()];
    }

    public function centerOptions(): array
    {
        $cached = Cache::get('pdr-cphs-center-options', []);

        return collect($cached)->merge(PdrActivityRecord::where('form_id', '1121217')->pluck('centro'))->merge(PdrCphsRequirement::pluck('centro'))->filter(fn ($v) => $v && $v !== 'Sin dato')->unique()->sort()->values()->all();
    }

    public function syncCenters(): void
    {
        $items = $this->api->getListItems('507253');
        $values = collect($items)->map(fn ($i) => Str::limit(preg_replace('/\s+/u', ' ', trim($i['label'] ?? '')), 250, ''))->filter()->values()->all();
        if ($values) {
            Cache::forever('pdr-cphs-center-options', $values);
        }
    }

    public function cphsMatrix(array $filters): array
    {
        $start = Carbon::parse($filters['desde'])->startOfMonth();
        $end = Carbon::parse($filters['hasta'])->startOfMonth();
        $requirements = PdrCphsRequirement::whereDate('desde', '<=', $end)->where(fn ($q) => $q->whereNull('hasta')->orWhereDate('hasta', '>=', $start))->get();
        if (! empty($filters['centro'])) {
            $requirements = $requirements->where('centro', $filters['centro']);
        }
        $records = $this->query('cphs', $filters)->get();
        $matrix = [];
        foreach (CarbonPeriod::create($start, '1 month', $end) as $month) {
            foreach ($requirements->filter(fn ($r) => $r->desde <= $month && (! $r->hasta || $r->hasta >= $month))->unique('centro') as $req) {
                $matches = $records->filter(fn ($r) => $r->centro === $req->centro && $r->periodo?->format('Y-m') === $month->format('Y-m'));
                $timely = $matches->filter(fn ($r) => $r->submitted_at && $r->submitted_at->format('Y-m') <= $month->format('Y-m'));
                $late = $matches->filter(fn ($r) => $r->submitted_at && $r->submitted_at->format('Y-m') > $month->format('Y-m'));
                $status = $matches->isEmpty() ? ($month->copy()->endOfMonth()->isPast() ? 'Pendiente' : 'En plazo') : ($timely->isNotEmpty() ? 'Cumple' : ($late->count() === $matches->count() ? 'Cumple · carga tardía' : 'Cumple · carga sin fecha'));
                $matrix[] = ['centro' => $req->centro, 'mes' => $month->format('Y-m'), 'total' => $matches->count(), 'tardias' => $late->count(), 'estado' => $status];
            }
        }

        return $matrix;
    }
}
