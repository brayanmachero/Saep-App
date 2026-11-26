<?php

namespace App\Support;

class PdrDashboardNavigation
{
    public static function available($user): array
    {
        $views = [
            ['route' => 'charla-tracking.index', 'permission' => 'kizeo_analytics', 'label' => 'Charlas SOP', 'icon' => 'bi-clipboard-data', 'description' => 'Asignaciones, completadas y pendientes de charlas.'],
            ['route' => 'reglas-oro.index', 'permission' => 'kizeo_analytics', 'label' => 'Reglas de Oro SOP / PDR', 'icon' => 'bi-shield-check', 'description' => 'Cuatro criterios actuales y resultados desde enero de 2027.'],
            ['route' => 'pdr-ccu-dashboard.index', 'permission' => 'pdr_ccu_dashboard', 'label' => 'Observaciones CCU', 'icon' => 'bi-clipboard2-pulse', 'description' => 'Observaciones de conducta y análisis por centro y trabajador.'],
            ['route' => 'preliminares-pdr.index', 'permission' => 'kizeo_analytics', 'label' => 'Reportes preliminares PDR', 'icon' => 'bi-clipboard2-pulse', 'description' => 'Incidentes por centro, fecha, contacto, lesión y otros factores.'],
        ];

        return array_values(array_filter($views, fn ($v) => $user && $user->tieneAcceso($v['permission'])));
    }

    public static function isCurrent(): bool
    {
        return request()->routeIs('indicadores-pdr.index', 'charla-tracking.index', 'reglas-oro.index', 'pdr-ccu-dashboard.index', 'preliminares-pdr.index');
    }
}
