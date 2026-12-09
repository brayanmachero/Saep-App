<?php

namespace App\Support;

class KizeoAutomationDisplay
{
    public const CATEGORIES = ['pdr' => 'PDR', 'sop' => 'SOP', 'cphs' => 'CPHS', 'epp' => 'Entrega EPP', 'vehiculos' => 'Vehículos', 'otros' => 'Otros'];

    public const STATUSES = ['success' => 'Guardado correcto', 'recovered' => 'Recuperado', 'error' => 'Con error', 'outside_scope' => 'Anterior al alcance', 'processing' => 'En proceso', 'stalled' => 'Sin cierre registrado', 'queued' => 'En cola', 'retry' => 'Reintento programado', 'failed' => 'Reintentos agotados', 'verified' => 'PDF confirmado', 'missing' => 'Falta PDF', 'unverified' => 'Sin comprobar'];

    public static function beforeRecoveryScope($run): bool
    {
        $date = $run->context['source_created_at'] ?? null;

        return PdrArchiveCatalog::supports($run->form_id) && $date && substr($date, 0, 10) < '2026-11-01';
    }

    public static function category(string $form, string $name = ''): string
    {
        $root = PdrArchiveCatalog::forms()[$form][0] ?? $name;
        foreach (['SOP' => 'sop', 'PDR' => 'pdr', 'CPHS' => 'cphs', 'Entrega EPP' => 'epp'] as $prefix => $category) {
            if (str_starts_with($root, $prefix)) {
                return $category;
            }
        }

        return preg_match('/veh[ií]culo|acta/i', $root) ? 'vehiculos' : 'otros';
    }

    public static function ruleType($rule): string
    {
        foreach ($rule->conditions ?? [] as $c) {
            if (($c['field'] ?? '') === 'pdr_archive_version') {
                return ($c['operator'] ?? '') === 'equals' && ($c['value'] ?? '') === PdrArchiveCatalog::VERSION ? 'current' : 'historical';
            }
        }

        return 'other';
    }

    public static function center(?string $path): string
    {
        $parts = explode('/', trim($path ?? '', '/'));

        return count($parts) >= 5 ? $parts[count($parts) - 2] : '';
    }
}
