<?php

namespace App\Services;

use App\Models\InspeccionPreventivaPdr;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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

    public function getFilteredAnalytics(array $filters = []): array
    {
        $rows = $this->getFilteredRecords($filters);
        $total = $rows->count();
        $conditions = (int) $rows->sum('condiciones_count');
        $measures = (int) $rows->sum('medidas_count');
        $frequencies = $this->tokenCounts($rows, 'frecuencias_text');
        $verifications = $this->tokenCounts($rows, 'verificaciones_text');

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
            'centros' => $this->groupCount($rows, 'centro', 10),
            'objetivos' => $this->groupCount($rows, 'objetivo', 10),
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
        return $this->filteredQuery($filters)->get();
    }

    public function paginateRecords(array $filters): LengthAwarePaginator
    {
        return $this->filteredQuery($filters)->paginate(15)->appends($filters ?: ['todo' => '1']);
    }

    private function filteredQuery(array $filters): Builder
    {
        $query = InspeccionPreventivaPdr::query();
        $this->applyFilters($query, $filters);

        return $query->orderByDesc('fecha_inspeccion')->orderByDesc('id');
    }

    public function getFilterOptions(): array
    {
        return [
            'centros' => $this->distinctValues('centro'),
            'objetivos' => $this->distinctValues('objetivo'),
            'inspectores' => $this->distinctValues('inspector_nombre'),
            'responsables' => $this->distinctValues('responsable_area'),
            'frecuencias' => array_keys($this->tokenCounts(InspeccionPreventivaPdr::query()->get(), 'frecuencias_text')),
            'verificaciones' => array_keys($this->tokenCounts(InspeccionPreventivaPdr::query()->get(), 'verificaciones_text')),
        ];
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        foreach (['centro', 'objetivo', 'inspector_nombre', 'responsable_area'] as $field) {
            if (!empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        foreach (['frecuencia' => 'frecuencias_text', 'verificacion' => 'verificaciones_text'] as $filter => $field) {
            if (!empty($filters[$filter])) {
                $query->where($field, 'like', '%|' . str_replace(['%', '_'], ['\\%', '\\_'], $filters[$filter]) . '|%');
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
