<?php

namespace App\Services;

use App\Models\ReglaOroObservacion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ReglasOroService
{
    public const FORMS = ['1183405' => 'SOP', '1218848' => 'PDR'];

    public const DIMENSIONS = [
        's_siempre_utiliza_tus_epp_uti' => 'S · Utiliza tus EPP',
        'a_atento_a_los_equipos_movile' => 'A · Atento a equipos móviles',
        'e_elimina_los_elementos_distr' => 'E · Elimina distractores',
        'p_para_y_verifica_antes_de_ac' => 'P · Para y verifica antes de actuar',
    ];

    public const LEGACY = 'p_practica_los_procedimientos';

    public function __construct(private KizeoService $kizeo, private KizeoAutomationService $labels) {}

    public static function answer(mixed $value): string
    {
        $value = Str::lower(Str::ascii(trim((string) $value)));

        return match ($value) {
            'si' => 'SI', 'no' => 'NO', 'no aplica', 'na', 'n/a' => 'NA', default => 'SIN_DATO',
        };
    }

    public function normalize(string $formId, array $record): array
    {
        $fields = $record['fields'] ?? [];
        $display = function (array $keys) use ($formId, $fields): string {
            foreach ($keys as $key) {
                $value = trim($this->labels->fieldDisplayValue($formId, $fields, $key));
                if ($value !== '') {
                    return Str::limit($value, 250, '');
                }
            }

            return 'Sin dato';
        };
        $answers = [];
        foreach ([...array_keys(self::DIMENSIONS), self::LEGACY] as $key) {
            $field = $fields[$key] ?? [];
            $hidden = in_array($field['hidden'] ?? false, [true, 'true', 1, '1'], true);
            $answers[$key] = $hidden ? 'SIN_DATO' : self::answer($field['value'] ?? '');
        }
        $date = substr((string) ($fields['fecha']['value'] ?? ''), 0, 10);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return [
            'fecha' => $parsed && $parsed->format('Y-m-d') === $date ? $date : null,
            'centro' => $display(['centro_de_distribucion', 'cd']),
            'observador' => $display(['nombre_observador', 'nombre_del_observador']),
            'trabajador' => $display(['nombre_trabajador_observado']),
            'respuestas' => $answers, 'synced_at' => now(),
        ];
    }

    public function sync(): array
    {
        $lock = Cache::lock('reglas-oro-import', 900);
        if (! $lock->get()) {
            throw new RuntimeException('Ya existe una sincronización en curso.');
        }
        try {
            $staged = [];
            $counts = [];
            foreach (self::FORMS as $formId => $source) {
                $formId = (string) $formId;
                $metadata = $this->kizeo->getFormData($formId, true);
                if (! array_is_list($metadata)) {
                    throw new RuntimeException('Respuesta de Kizeo no válida.');
                }
                $counts[$source] = 0;
                foreach ($metadata as $item) {
                    if (empty($item['id'])) {
                        throw new RuntimeException('Registro Kizeo sin identificador.');
                    }
                    if (empty($item['answer_time'])) {
                        continue;
                    }
                    // Read fresh details so edits to existing observations are reflected immediately.
                    $record = $this->kizeo->rawGet("forms/{$formId}/data/{$item['id']}")['data'] ?? null;
                    if (! is_array($record) || ! isset($record['fields'])) {
                        throw new RuntimeException('No se pudo recuperar una observación completa.');
                    }
                    $staged[] = ['form_id' => $formId, 'record_id' => (string) $item['id'], ...$this->normalize($formId, $record)];
                    $counts[$source]++;
                }
            }
            // Publish one complete snapshot; an API failure leaves the previous snapshot intact.
            DB::transaction(function () use ($staged) {
                ReglaOroObservacion::query()->delete();
                foreach ($staged as $row) {
                    ReglaOroObservacion::create($row);
                }
            });
            Cache::forever('reglas-oro-last-sync', ['at' => now()->toIso8601String(), 'counts' => $counts]);

            return $counts;
        } finally {
            $lock->release();
        }
    }

    public function query(array $filters)
    {
        $query = ReglaOroObservacion::query();
        foreach (['centro', 'observador', 'form_id'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['desde'])) {
            $query->whereDate('fecha', '>=', $filters['desde']);
        }
        if (! empty($filters['hasta'])) {
            $query->whereDate('fecha', '<=', $filters['hasta']);
        }

        return $query;
    }

    public function analytics(array $filters): array
    {
        $rows = $this->query($filters)->get();
        $matrix = [];
        foreach ([...self::DIMENSIONS, self::LEGACY => 'Histórico · Practica los procedimientos'] as $key => $label) {
            $counts = ['SI' => 0, 'NO' => 0, 'NA' => 0, 'SIN_DATO' => 0];
            foreach ($rows as $row) {
                $counts[$row->respuestas[$key] ?? 'SIN_DATO']++;
            }
            $base = $counts['SI'] + $counts['NO'];
            $matrix[$key] = ['label' => $label, 'counts' => $counts, 'percentage' => $base ? round(100 * $counts['SI'] / $base, 1) : null];
        }

        return [
            'total' => $rows->count(), 'sources' => $rows->countBy('form_id'), 'matrix' => $matrix,
            'centros' => $rows->countBy('centro')->sortDesc(),
            'observadores' => $rows->countBy('observador')->sortDesc(),
            'months' => $rows->filter(fn ($r) => $r->fecha)->countBy(fn ($r) => $r->fecha->format('Y-m'))->sortKeys(),
            'undated' => ReglaOroObservacion::whereNull('fecha')->count(),
        ];
    }
}
