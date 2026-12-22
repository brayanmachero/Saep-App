<?php

namespace App\Services;

use App\Models\InspeccionPreventivaPdr;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class InspeccionPreventivaPdrAnalyticsService
{
    public function hasSyncedData(): bool
    {
        return InspeccionPreventivaPdr::query()->exists();
    }

    public function getSyncInfo(): ?array
    {
        $summary = InspeccionPreventivaPdr::query()
            ->selectRaw('COUNT(*) as total, MAX(synced_at) as last_sync, MAX(fecha_inspeccion) as latest_inspection')
            ->first();

        return !$summary || (int) $summary->total === 0 ? null : [
            'total' => (int) $summary->total,
            'last_sync' => $summary->last_sync,
            'latest_inspection' => $summary->latest_inspection,
        ];
    }

    public function getFilteredAnalytics(array $filters = [], ?Collection $rows = null): array
    {
        $rows ??= $this->getFilteredRecords($filters);
        $total = $rows->count();
        $conditions = (int) $rows->sum('condiciones_count');
        $measures = (int) $rows->sum('medidas_count');
        $frequencies = $this->tokenCounts($rows, 'frecuencias_text');
        $verifications = $this->tokenCounts($rows, 'verificaciones_text');

        $centers = $this->groupCount($rows, 'centro', 10);
        $objectives = $rows->countBy(fn (InspeccionPreventivaPdr $row) => $row->objetivo ?: 'Sin objetivo');
        $photos = $rows->where('evidencias_count', '>', 0)->count();
        $legacy = $this->hasMeasureFilters($filters)
            ? $this->filteredQuery($filters)->get()->whereNull('detalle_medidas')->count()
            : $rows->whereNull('detalle_medidas')->count();
        $responsibles = $rows->flatMap(fn (InspeccionPreventivaPdr $row) => collect($row->detalle_medidas)
            ->where('aplica', true)->pluck('responsable')->filter())
            ->groupBy(fn (string $label) => Str::lower(Str::squish($label)))
            ->mapWithKeys(fn (Collection $names) => [$names->first() => $names->count()]);

        return [
            'total' => $total,
            'condiciones' => $conditions,
            'medidas' => $measures,
            'inmediatas' => $frequencies['Inmediata'] ?? 0,
            'porcentaje_inmediata' => $measures > 0 ? round((($frequencies['Inmediata'] ?? 0) / $measures) * 100, 1) : 0,
            'evidencias' => (int) $rows->sum('evidencias_count'),
            'sin_centro' => $rows->filter(fn (InspeccionPreventivaPdr $row) => blank($row->centro))->count(),
            'sin_inspector' => $rows->filter(fn (InspeccionPreventivaPdr $row) => blank($row->inspector_nombre))->count(),
            'centros_activos' => $rows->pluck('centro')->filter()->unique()->count(),
            'evolucion' => $this->timeBreakdown($rows, $filters),
            'centros' => $centers,
            'objetivos' => $objectives->sortDesc()->all(),
            'planificacion_centros' => $this->centerPlanning($rows, $centers),
            'cobertura_fotografica' => [
                'con' => $photos,
                'sin' => $total - $photos,
                'porcentaje' => $total ? round(100 * $photos / $total, 1) : 0,
            ],
            'franjas_horarias' => $this->hourBreakdown($rows),
            'participacion' => $rows->countBy(fn (InspeccionPreventivaPdr $row) => match ($row->acompanada) {
                true => 'Acompañadas',
                false => 'Individuales',
                null => 'Sin dato',
            })->all(),
            'detalle_pendiente' => $legacy,
            'filtro_de_medidas' => $this->hasMeasureFilters($filters),
            'responsables_medida' => $responsibles->sortDesc()->take(8)->all(),
            'cargos_inspectores' => $this->groupCount($rows, 'inspector_cargo', 8),
            'inspectores_cargo' => $this->inspectorRoleBreakdown($rows, 8),
            'dias_inspeccion' => $this->weekdayBreakdown($rows),
            'areas' => $this->groupCount($rows, 'area_inspeccionada', 10),
            'frecuencias' => $frequencies,
            'verificaciones' => $verifications,
            'inspectores' => $this->groupCount($rows, 'inspector_nombre', 10),
            'responsables' => $this->groupCount($rows, 'responsable_area', 10),
            'filter_options' => $this->getFilterOptions(),
        ];
    }

    public function getFilteredRecords(array $filters = []): Collection
    {
        $rows = $this->filteredQuery($filters)->get();
        if (!$this->hasMeasureFilters($filters)) {
            return $rows;
        }

        return $rows->filter(function (InspeccionPreventivaPdr $row) use ($filters) {
            $matches = collect($row->detalle_medidas)->where('aplica', true);
            foreach (['frecuencia', 'verificacion'] as $field) {
                if (filled($filters[$field] ?? null)) {
                    $matches = $matches->whereStrict($field, $filters[$field]);
                }
            }

            if ($matches->isEmpty()) {
                return false;
            }

            $row->fill(InspeccionPreventivaPdr::resumenDeMedidas($matches->values()->all()));

            return true;
        })->values();
    }

    public function paginateRecords(array $filters, ?Collection $rows = null): LengthAwarePaginator
    {
        $rows ??= $this->getFilteredRecords($filters);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return (new LengthAwarePaginator($rows->forPage($page, 15)->values(), $rows->count(), 15, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]))->appends($filters ?: ['todo' => '1']);
    }

    private function hasMeasureFilters(array $filters): bool
    {
        return filled($filters['frecuencia'] ?? null) || filled($filters['verificacion'] ?? null);
    }

    private function filteredQuery(array $filters): Builder
    {
        $query = InspeccionPreventivaPdr::query();
        $this->applyFilters($query, $filters);

        return $query->orderByDesc('fecha_inspeccion')->orderByDesc('id');
    }

    public function getFilterOptions(): array
    {
        $measures = InspeccionPreventivaPdr::query()->get(['frecuencias_text', 'verificaciones_text']);

        return [
            'centros' => $this->distinctValues('centro'),
            'objetivos' => $this->distinctValues('objetivo'),
            'inspectores' => $this->distinctValues('inspector_nombre'),
            'responsables' => $this->distinctValues('responsable_area'),
            'frecuencias' => array_keys($this->tokenCounts($measures, 'frecuencias_text')),
            'verificaciones' => array_keys($this->tokenCounts($measures, 'verificaciones_text')),
        ];
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        foreach (['centro', 'objetivo', 'inspector_nombre', 'responsable_area'] as $field) {
            if (!empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (!empty($filters['fecha_desde'])) {
            $query->whereDate('fecha_inspeccion', '>=', $filters['fecha_desde']);
        }
        if (!empty($filters['fecha_hasta'])) {
            $query->whereDate('fecha_inspeccion', '<=', $filters['fecha_hasta']);
        }
    }

    private function distinctValues(string $field): array
    {
        return InspeccionPreventivaPdr::query()->whereNotNull($field)->where($field, '!=', '')
            ->distinct()->orderBy($field)->pluck($field)->filter()->values()->all();
    }

    private function groupCount(Collection $rows, string $field, int $limit): array
    {
        return $rows->pluck($field)->filter()->countBy()->sortDesc()->take($limit)->all();
    }

    private function tokenCounts(Collection $rows, string $field): array
    {
        return $rows->flatMap(function ($row) use ($field) {
            return array_filter(explode('|', trim((string) $row->{$field}, '|')));
        })->countBy()->sortDesc()->all();
    }

    private function inspectorRoleBreakdown(Collection $rows, int $limit): array
    {
        return $rows
            ->map(function (InspeccionPreventivaPdr $row) {
                $name = trim((string) $row->inspector_nombre);
                $role = trim((string) $row->inspector_cargo);

                return $name === '' ? null : ($role === '' ? $name : "{$name} · {$role}");
            })
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take($limit)
            ->all();
    }

    private function centerPlanning(Collection $rows, array $centers): array
    {
        $centerRows = $rows->groupBy('centro');

        return collect($centers)->map(function (int $total, string $center) use ($centerRows) {
            $counts = $centerRows->get($center)->countBy(fn (InspeccionPreventivaPdr $row) => match (Str::slug($row->objetivo ?? '')) {
                'insp-planeada' => 'planeadas',
                'insp-no-planeada' => 'no_planeadas',
                default => 'otros',
            });

            return [
                'planeadas' => $counts->get('planeadas', 0),
                'no_planeadas' => $counts->get('no_planeadas', 0),
                'otros' => $counts->get('otros', 0),
                'total' => $total,
            ];
        })->all();
    }

    private function hourBreakdown(Collection $rows): array
    {
        $slots = array_fill(0, 4, 0);
        $missing = 0;
        foreach ($rows as $row) {
            if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', trim((string) $row->hora_inspeccion), $time)) {
                $slots[intdiv((int) $time[1], 6)]++;
            } else {
                $missing++;
            }
        }

        return ['tramos' => array_combine(['00:00–05:59', '06:00–11:59', '12:00–17:59', '18:00–23:59'], $slots), 'sin_hora' => $missing];
    }

    private function weekdayBreakdown(Collection $rows): array
    {
        $labels = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

        return $rows
            ->filter(fn (InspeccionPreventivaPdr $row) => $row->fecha_inspeccion)
            ->countBy(fn (InspeccionPreventivaPdr $row) => $row->fecha_inspeccion->dayOfWeekIso)
            ->sortKeys()
            ->mapWithKeys(fn (int $count, int $day) => [$labels[$day] => $count])
            ->all();
    }

    private function timeBreakdown(Collection $rows, array $filters): array
    {
        $from = empty($filters['fecha_desde']) ? null : CarbonImmutable::parse($filters['fecha_desde']);
        $to = empty($filters['fecha_hasta']) ? null : CarbonImmutable::parse($filters['fecha_hasta']);
        $daily = $from && $to && $to->betweenIncluded($from, $from->addDays(30));
        $format = $daily ? 'Y-m-d' : 'Y-m';
        $periods = $rows->filter(fn (InspeccionPreventivaPdr $row) => $row->fecha_inspeccion)
            ->groupBy(fn (InspeccionPreventivaPdr $row) => $row->fecha_inspeccion->format($format))
            ->sortKeys()
            ->map(fn (Collection $periodRows, string $date) => [
                'fecha' => $date,
                'inspecciones' => $periodRows->count(),
                'condiciones' => (int) $periodRows->sum('condiciones_count'),
                'medidas' => (int) $periodRows->sum('medidas_count'),
            ]);

        if (!$daily) {
            return ['por_dia' => false, 'puntos' => $periods->values()->all()];
        }

        $points = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $points[] = $periods->get($date, [
                'fecha' => $date,
                'inspecciones' => 0,
                'condiciones' => 0,
                'medidas' => 0,
            ]);
        }

        return ['por_dia' => true, 'puntos' => $points];
    }
}
