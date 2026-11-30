<?php

namespace App\Support;

use Illuminate\Support\Collection;

class CharlaAssignmentAnalytics
{
    public static function summarize(Collection $records): Collection
    {
        $records = $records->filter(fn ($r) => $r->asignado_a || $r->asignado_a_id || $r->fecha_asignacion || ! empty($r->metadata['destinatario_historico']) || str_contains($r->metadata['history'] ?? '', 'Transferido por'));
        $owner = fn ($r) => $r->asignado_a ?: ($r->metadata['destinatario_historico'] ?? null) ?: 'Sin responsable identificado';

        return $records->groupBy(fn ($r) => json_encode([$owner($r), $r->lugar ?: 'Sin CD']))->map(function ($rows) use ($owner) {
            $r = $rows->first();
            $complete = $rows->where('estado', 'completado')->count();

            return ['responsable' => $owner($r), 'centro' => $r->lugar ?: 'Sin CD', 'meta' => $rows->count(), 'completadas' => $complete, 'pendientes' => $rows->count() - $complete, 'tasa' => round(100 * $complete / $rows->count(), 1)];
        })->sortByDesc('pendientes')->values();
    }
}
