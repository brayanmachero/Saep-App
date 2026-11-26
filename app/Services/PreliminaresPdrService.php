<?php

namespace App\Services;

use App\Models\PreliminarPdr;
use App\Support\PdrHistoricalLabels;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PreliminaresPdrService
{
    public const FORM = '973785';

    public const CHARTS = ['centro' => 'Centro de distribución', 'antiguedad_tramo' => 'Antigüedad en el cargo', 'edad_tramo' => 'Edad', 'tipo' => 'Tipo de incidente', 'lugar' => 'Lugar donde pasó', 'maquina' => 'Máquina', 'mes' => 'Fecha del evento · por mes', 'contacto' => 'Tipo de contacto', 'cuerpo' => 'Parte del cuerpo afectada', 'lesion' => 'Tipo de lesión', 'causa' => 'Acción / condición declarada', 'reportante' => 'Quién realiza el reporte'];

    public function __construct(private KizeoService $api, private KizeoAutomationService $labels) {}

    public static function ageBand(string $raw): string
    {
        if ($raw === 'Sin dato') {
            return 'Sin dato';
        }
        if (! preg_match('/^(\d{1,3})(?:\s*años?)?$/iu', trim($raw), $m) || (int) $m[1] > 120) {
            return 'Sin rango calculable';
        }
        $age = (int) $m[1];

        return match (true) {
            $age < 18 => 'Menor de 18', $age < 25 => '18–24', $age < 35 => '25–34', $age < 45 => '35–44', $age < 55 => '45–54', default => '55 o más'
        };
    }

    public static function tenureBand(string $raw): string
    {
        if ($raw === 'Sin dato') {
            return 'Sin dato';
        }
        $value = Str::lower(Str::ascii(trim($raw)));
        if ($value === 'menos de 1 mes') {
            return 'Menos de 1 mes';
        }
        // Only explicit units: a bare number or unrecognized text must not become years.
        if (! preg_match('/^(?:(\d+)\s*anos?)?(?:\s*(?:y\s*)?(\d+)\s*mes(?:es)?)?(?:\s*(?:y\s*)?(\d+)\s*dias?)?$/', $value, $m) || ! preg_match('/\d/', $value)) {
            return 'Sin rango calculable';
        }
        $months = ((int) ($m[1] ?? 0)) * 12 + (int) ($m[2] ?? 0) + ((int) ($m[3] ?? 0)) / 30.4375;

        return match (true) {
            $months < 1 => 'Menos de 1 mes', $months < 3 => '1 a menos de 3 meses', $months < 6 => '3 a menos de 6 meses', $months < 12 => '6 a menos de 12 meses', $months < 36 => '1 a menos de 3 años', $months < 60 => '3 a menos de 5 años', default => '5 años o más'
        };
    }

    public function normalize(array $record): array
    {
        $fields = $record['fields'];
        $historicalLabels = new PdrHistoricalLabels($this->api);
        $value = function (array $keys, bool $allowHistorical = false) use ($fields, $historicalLabels): string {
            foreach ($keys as $key) {
                $field = $fields[$key] ?? [];
                if (! $allowHistorical && in_array($field['hidden'] ?? false, [true, 'true', 1, '1'], true)) {
                    continue;
                }
                $text = trim($this->labels->fieldDisplayValue(self::FORM, $fields, $key));
                $text = $historicalLabels->resolve($key, $text);
                if ($text !== '' && $text !== '-') {
                    return Str::limit(preg_replace('/\s+/u', ' ', $text), 490, '');
                }
            }

            return 'Sin dato';
        };
        $manual = Str::lower($value(['trabajador_en_talana'])) === 'no';
        $age = $value($manual ? ['edad1'] : ['edad', 'edad1']);
        $tenure = $value($manual ? ['antiguedad_en_el_cargo1'] : ['antiguedad_en_el_cargo', 'antiguedad_en_el_cargo1']);
        $date = substr((string) ($fields['fecha_del_accidente']['value'] ?? ''), 0, 10);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return [
            'fecha' => $parsed && $parsed->format('Y-m-d') === $date ? $date : null,
            'centro' => $value($manual ? ['cd', 'centro_de_distribucion'] : ['centro_de_trabajo', 'centro_de_distribucion', 'cd']),
            'reportante' => $value(['nombre', 'responsable_de_informe'], true),
            'tipo' => $value(['tipo_de_incidente']),
            'lugar' => $value(['lugar_donde_paso', 'area_o_linea_donde_ocurrio']),
            'maquina' => $value(['maquina_si_aplica', 'maquina_si_aplica_'], true),
            'contacto' => $value(['tipo_de_contacto']),
            'cuerpo' => $value(['parte_cuerpo_afectada', 'parte_especifica_del_cuerpo_a', 'parte_de_cuerpo_afectada'], true),
            'lesion' => $value(['tipo_de_lesion']),
            'causa' => $value(['accidente_ocurrio_por_accion1']),
            'edad' => $age, 'antiguedad' => $tenure, 'edad_tramo' => self::ageBand($age), 'antiguedad_tramo' => self::tenureBand($tenure), 'synced_at' => now(),
        ];
    }

    public function sync(): array
    {
        $lock = Cache::lock('preliminares-pdr-import', 900);
        if (! $lock->get()) {
            throw new RuntimeException('Ya existe una sincronización en curso.');
        }
        try {
            $items = retry(3, fn () => $this->api->getFormData(self::FORM, true), 500);
            if (! array_is_list($items)) {
                throw new RuntimeException('Respuesta de Kizeo no válida.');
            }
            $staged = [];
            $excluded = 0;
            foreach ($items as $item) {
                if (empty($item['id'])) {
                    throw new RuntimeException('Registro sin identificador.');
                }
                if (($item['direction'] ?? '') !== 'Terminado') {
                    $excluded++;

                    continue;
                }
                $record = retry(3, fn () => $this->api->rawGet('forms/'.self::FORM.'/data/'.$item['id']), 500)['data'] ?? null;
                if (! is_array($record) || ! isset($record['fields'])) {
                    throw new RuntimeException('No se pudo recuperar un reporte completo.');
                }
                $staged[] = ['record_id' => (string) $item['id'], ...$this->normalize($record)];
            }
            DB::transaction(function () use ($staged) {
                PreliminarPdr::query()->delete();
                foreach ($staged as $row) {
                    PreliminarPdr::create($row);
                }
            });
            $summary = ['total' => count($staged), 'excluded' => $excluded, 'at' => now()->toIso8601String()];
            Cache::forever('preliminares-pdr-last-sync', $summary);

            return $summary;
        } finally {
            $lock->release();
        }
    }

    public function query(array $filters)
    {
        $q = PreliminarPdr::query();
        foreach (['centro', 'reportante', 'tipo'] as $key) {
            if (! empty($filters[$key])) {
                $q->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['desde'])) {
            $q->whereDate('fecha', '>=', $filters['desde']);
        }
        if (! empty($filters['hasta'])) {
            $q->whereDate('fecha', '<=', $filters['hasta']);
        }

        return $q;
    }

    public function analytics(array $filters): array
    {
        $rows = $this->query($filters)->get();
        $charts = [];
        foreach (self::CHARTS as $key => $label) {
            $counts = $key === 'mes' ? $rows->countBy(fn ($r) => $r->fecha?->format('Y-m') ?? 'Sin fecha')->sortKeys() : $rows->countBy(fn ($r) => PdrHistoricalLabels::display((string) $r->$key))->sortDesc();
            if ($key === 'mes') {
                $dated = $counts->except('Sin fecha');
                if ($dated->isNotEmpty()) {
                    foreach (CarbonPeriod::create($dated->keys()->first().'-01', '1 month', $dated->keys()->last().'-01') as $month) {
                        if (! $counts->has($month->format('Y-m'))) {
                            $counts->put($month->format('Y-m'), 0);
                        }
                    }
                    $counts = $counts->sortKeys();
                }
            }
            $charts[$key] = ['label' => $label, 'counts' => $counts];
        }

        return ['total' => $rows->count(), 'centros' => $rows->pluck('centro')->reject(fn ($v) => $v === 'Sin dato')->unique()->count(), 'reportantes' => $rows->pluck('reportante')->reject(fn ($v) => $v === 'Sin dato')->unique()->count(), 'undated' => PreliminarPdr::whereNull('fecha')->count(), 'charts' => $charts];
    }
}
