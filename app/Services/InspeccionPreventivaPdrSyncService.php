<?php

namespace App\Services;

use App\Models\InspeccionPreventivaPdr;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InspeccionPreventivaPdrSyncService
{
    private const FORM_ID = '973787';

    public function __construct(
        private readonly KizeoService $kizeo,
        private readonly KizeoAutomationService $labels,
    ) {
    }

    public function sync(int $limit = 250, bool $force = false): array
    {
        $formId = $this->formId();
        $metadata = array_values(array_filter(
            $this->kizeo->getFormData($formId, $force),
            fn (array $record) => !empty($record['id']),
        ));

        usort($metadata, fn (array $a, array $b) => strcmp(
            (string) ($b['update_time'] ?? $b['create_time'] ?? ''),
            (string) ($a['update_time'] ?? $a['create_time'] ?? ''),
        ));

        $knownIds = InspeccionPreventivaPdr::query()
            ->whereIn('kizeo_data_id', array_map(fn (array $record) => (string) $record['id'], $metadata))
            ->pluck('kizeo_data_id')
            ->flip()
            ->all();

        $pending = $force
            ? $metadata
            : array_values(array_filter($metadata, fn (array $record) => !isset($knownIds[(string) $record['id']])));
        $pending = array_slice($pending, 0, max(1, $limit));

        $created = 0;
        $updated = 0;
        $failed = 0;

        foreach ($pending as $metadataRecord) {
            $dataId = (string) $metadataRecord['id'];

            try {
                if ($force) {
                    Cache::forget("kizeo_record_{$formId}_{$dataId}");
                }

                $record = $this->kizeo->getRecord($formId, $dataId);
                if (empty($record['fields'])) {
                    $failed++;
                    continue;
                }

                $exists = isset($knownIds[$dataId]);
                $attributes = $this->normalizeRecord($formId, $record, $metadataRecord);
                if ($exists && Str::isUuid($attributes['centro'] ?? '')) {
                    // A temporarily unavailable catalog must not replace an existing center label.
                    unset($attributes['centro']);
                }
                InspeccionPreventivaPdr::updateOrCreate(['kizeo_data_id' => $dataId], $attributes);
                $exists ? $updated++ : $created++;
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('No se pudo sincronizar una inspección preventiva PDR desde Kizeo.', [
                    'form_id' => $formId,
                    'data_id' => $dataId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'total_source' => count($metadata),
            'pending' => count($pending),
            'created' => $created,
            'updated' => $updated,
            'failed' => $failed,
            'remaining' => max(0, count($metadata) - count($pending) - ($force ? 0 : count($knownIds))),
        ];
    }

    public function repairLabels(int $limit): array
    {
        $formId = $this->formId();
        $candidates = InspeccionPreventivaPdr::query()
            ->latest('fecha_inspeccion')->latest('id')->cursor()
            ->filter(fn (InspeccionPreventivaPdr $inspection) =>
                Str::isUuid($inspection->getRawOriginal('centro') ?? '')
                || blank($inspection->inspector_nombre))
            ->values()->collect();
        $updated = 0;
        $failed = 0;

        foreach ($candidates->take($limit) as $inspection) {
            try {
                $record = $this->kizeo->getRecord($formId, $inspection->kizeo_data_id);
                if (empty($record['fields'])) {
                    $failed++;
                    continue;
                }

                $labels = array_filter($this->recordLabels($formId, $record['fields']),
                    fn (?string $label) => $label !== null && !Str::isUuid($label));
                $inspection->fill($labels);
                if ($inspection->isDirty()) {
                    $inspection->save();
                    $updated++;
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('No se pudieron recuperar las etiquetas de una inspección PDR.', [
                    'data_id' => $inspection->kizeo_data_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'updated' => $updated,
            'failed' => $failed,
            'checked' => min($limit, $candidates->count()),
            'remaining' => max(0, $candidates->count() - $limit),
        ];
    }

    public function backfillDetail(int $limit): array
    {
        $formId = $this->formId();
        $pending = InspeccionPreventivaPdr::query()->whereNull('detalle_medidas');
        $updated = 0;
        $failed = 0;

        $candidates = (clone $pending)->latest('fecha_inspeccion')->latest('id')->limit($limit)
            ->get(['id', 'kizeo_data_id']);
        foreach ($candidates->chunk(75) as $chunk) {
            $records = $this->readDetailBatch($formId, $chunk->pluck('kizeo_data_id')->all());
            foreach ($chunk as $inspection) {
                try {
                    $record = $records[$inspection->kizeo_data_id] ?? $this->kizeo->getRecord($formId, $inspection->kizeo_data_id);
                    if (empty($record['fields'])) {
                        $failed++;
                        continue;
                    }

                    $inspection->fill($this->detailFields($record['fields']));
                    // Do not replace a record already updated by the regular synchronization.
                    $updated += InspeccionPreventivaPdr::whereKey($inspection->id)->whereNull('detalle_medidas')
                        ->update($inspection->getDirty());
                } catch (\Throwable $e) {
                    $failed++;
                    Log::warning('No se pudo recuperar el detalle de una inspección PDR.', [
                        'data_id' => $inspection->kizeo_data_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return ['updated' => $updated, 'failed' => $failed, 'remaining' => $pending->count()];
    }

    private function readDetailBatch(string $formId, array $ids): array
    {
        try {
            $response = $this->kizeo->rawPost("forms/{$formId}/data/advanced?format=basic", [
                'format' => 'basic',
                'start' => 0,
                'length' => count($ids),
                'filters' => [[
                    'type' => 'OR',
                    'components' => array_map(fn (string $id) => [
                        'field' => '_id',
                        'operator' => '=',
                        'type' => 'simple',
                        'val' => $id,
                    ], $ids),
                ]],
            ]);

            return collect($response['data'] ?? [])
                ->filter(fn ($record) => is_array($record) && isset($record['id'], $record['fields']['inspeccion1'], $record['fields']['medidas_correctivas_y_o_p1']))
                ->keyBy('id')
                ->all();
        } catch (\Exception) {
            Log::warning('No se pudo consultar el lote de inspecciones PDR. Se reintentará por registro.', [
                'form_id' => $formId,
                'cantidad' => count($ids),
            ]);

            return [];
        }
    }

    private function formId(): string
    {
        return trim((string) config('services.kizeo.inspeccion_form_id')) ?: self::FORM_ID;
    }

    private function recordLabels(string $formId, array $fields): array
    {
        $center = $this->fieldValue($fields, 'centro_de_distribucion');
        if ($center && Str::isUuid($center)) {
            // La referencia «cd» puede perder distinciones como SUB o EST.
            $center = $this->labels->fieldDisplayValue($formId, $fields, 'centro_de_distribucion') ?: $center;
        }

        return [
            'centro' => $this->limit($center, 160),
            'inspector_nombre' => $this->limit($this->firstVisibleValue($fields, 'atributo', 'inspeccion_efectuada_por_'), 200),
            'inspector_cargo' => $this->limit($this->firstVisibleValue($fields, 'atributo1', 'cargo_'), 180),
            'inspector_secundario_nombre' => $this->limit($this->firstVisibleValue($fields, 'nombre', 'inspeccion_efectuada_por1'), 200),
            'inspector_secundario_cargo' => $this->limit($this->firstVisibleValue($fields, 'cargo', 'cargo_de_quien_inspecciona1'), 180),
        ];
    }

    private function firstVisibleValue(array $fields, string ...$keys): ?string
    {
        foreach ($keys as $key) {
            $field = $fields[$key] ?? null;
            $hidden = is_array($field) && filter_var($field['hidden'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $value = $hidden ? null : $this->fieldValue($fields, $key);
            if ($value !== null && !Str::isUuid($value)) {
                return $value;
            }
        }

        return null;
    }

    private function normalizeRecord(string $formId, array $record, array $metadata): array
    {
        $fields = $record['fields'] ?? [];
        return [
            'kizeo_record_number' => $this->integerValue($record['record_number'] ?? $metadata['record_number'] ?? null),
            'kizeo_created_at' => $this->dateTimeValue($record['create_time'] ?? $metadata['create_time'] ?? null),
            'kizeo_updated_at' => $this->dateTimeValue($record['update_time'] ?? $metadata['update_time'] ?? null),
            'fecha_inspeccion' => $this->dateValue($this->fieldValue($fields, 'fecha_'))
                ?? $this->dateValue($record['answer_time'] ?? $metadata['answer_time'] ?? null),
            'hora_inspeccion' => $this->limit($this->fieldValue($fields, 'hora_'), 10),
            ...$this->recordLabels($formId, $fields),
            'responsable_area' => $this->limit($this->fieldValue($fields, 'responsable_area_'), 200),
            'area_inspeccionada' => $this->limit($this->fieldValue($fields, 'areas_inspeccionadas_'), 255),
            'objetivo' => $this->limit($this->fieldValue($fields, 'objetivo_1'), 100),
            ...$this->detailFields($fields),
            'synced_at' => now(),
        ];
    }

    private function subformRows(array $fields, string $key): array
    {
        $value = $fields[$key]['value'] ?? $fields[$key]['result'] ?? $fields[$key]['values'] ?? [];

        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    private function detailFields(array $fields): array
    {
        $conditions = $this->subformRows($fields, 'inspeccion1');
        $conditionTexts = array_values(array_filter(array_map(
            fn (array $row) => $this->fieldValue($row, 'descripcion_de_la_accion_o_co'),
            $conditions,
        )));
        $measures = [];
        foreach ($this->subformRows($fields, 'medidas_correctivas_y_o_p1') as $row) {
            $description = $this->fieldValue($row, 'medidas_correctivas_preventiv');
            if (blank($description)) {
                continue;
            }

            $measures[] = [
                'descripcion' => $description,
                'frecuencia' => $this->fieldValue($row, 'frecuencia'),
                'verificacion' => $this->fieldValue($row, 'verificacion'),
                'responsable' => $this->limit($this->fieldValue($row, 'responsable_de_ejecucion'), 200),
                'aplica' => !$this->isPlaceholder($description, true),
            ];
        }

        return [
            'acompanada' => $this->participation($fields),
            'condiciones_count' => count(array_filter($conditionTexts, fn (string $text) => !$this->isPlaceholder($text))),
            'condiciones_resumen' => $this->summary($conditionTexts),
            'evidencias_count' => array_sum(array_map(
                fn (array $row) => $this->mediaCount($this->fieldValue($row, 'registro_fotografico_en_cas')),
                $conditions,
            )),
            ...InspeccionPreventivaPdr::resumenDeMedidas($measures),
        ];
    }

    private function participation(array $fields): ?bool
    {
        return match (strtolower(Str::ascii($this->fieldValue($fields, 'participo_otra_persona_en_la') ?? ''))) {
            'si', 'yes', 'true', '1' => true,
            'no', 'false', '0' => false,
            default => null,
        };
    }

    private function isPlaceholder(string $text, bool $measure = false): bool
    {
        $value = trim(strtolower(Str::ascii($text)), " .!¿?\t\n\r");
        if (preg_match('/^(?:sin (?:novedad(?:es)?|observacion(?:es)?|hallazgos?|condicion(?:es)?(?: inseguras?)?)|no aplica|no aplicable|n\/?a|[-–]+)$/u', $value)) {
            return true;
        }

        return $measure && preg_match('/^(?:sin medidas?|sin accion(?:es)?|ningun[ao]s?)$/', $value) === 1;
    }

    private function fieldValue(array $fields, string $key): ?string
    {
        $field = $fields[$key] ?? null;
        $value = is_array($field) ? ($field['value'] ?? $field['result'] ?? $field['values'] ?? null) : $field;

        return $this->stringValue($value);
    }

    private function stringValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            foreach (['label', 'name', 'caption', 'value', 'code', 'date'] as $key) {
                if (array_key_exists($key, $value)) {
                    return $this->stringValue($value[$key]);
                }
            }

            if (array_is_list($value)) {
                $values = array_filter(array_map(fn ($item) => $this->stringValue($item), $value));
                return $values ? implode(', ', $values) : null;
            }

            return null;
        }

        $value = trim(strip_tags((string) $value));
        return $value === '' ? null : preg_replace('/\s+/u', ' ', $value);
    }

    private function dateValue(?string $value): ?string
    {
        try {
            return $value ? Carbon::parse($value)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function dateTimeValue(mixed $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse((string) $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function integerValue(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function mediaCount(?string $value): int
    {
        return $value ? count(array_filter(array_map('trim', explode(',', $value)))) : 0;
    }

    private function summary(array $values): ?string
    {
        return $values ? mb_substr(implode("\n", $values), 0, 4000) : null;
    }

    private function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
