<?php

namespace App\Support;

class PdrDashboardNavigation
{
    public static function available($user): array
    {
        $views = [
            ['route' => 'pdr-activities.index', 'params' => ['view' => 'integrales'], 'permission' => 'kizeo_analytics', 'label' => 'Charlas integrales PDR', 'icon' => 'bi-mic', 'description' => 'Charlas realizadas por mes, CD y relator.'],
            ['route' => 'pdr-activities.index', 'params' => ['view' => 'compromisos'], 'permission' => 'kizeo_analytics', 'label' => 'Compromisos / Retroalimentación', 'icon' => 'bi-file-earmark-text', 'description' => 'Cartas y retroalimentaciones por centro y trabajador.'],
            ['route' => 'pdr-activities.index', 'params' => ['view' => 'cphs'], 'permission' => 'kizeo_analytics', 'label' => 'Reuniones CPHS', 'icon' => 'bi-calendar-check', 'description' => 'Meta mensual por CD asignado y control de cargas tardías.'],

            ['route' => 'charla-tracking.index', 'permission' => 'kizeo_analytics', 'label' => 'Charlas SOP', 'icon' => 'bi-clipboard-data', 'description' => 'Asignaciones, completadas y pendientes de charlas.'],
            ['route' => 'reglas-oro.index', 'permission' => 'kizeo_analytics', 'label' => 'Reglas de Oro SOP / PDR', 'icon' => 'bi-shield-check', 'description' => 'Cuatro criterios actuales y resultados desde enero de 2027.'],
            ['route' => 'pdr-ccu-dashboard.index', 'permission' => 'pdr_ccu_dashboard', 'label' => 'Observaciones CCU', 'icon' => 'bi-clipboard2-pulse', 'description' => 'Observaciones de conducta y análisis por centro y trabajador.'],
            ['route' => 'preliminares-pdr.index', 'permission' => 'kizeo_analytics', 'label' => 'Reportes preliminares PDR', 'icon' => 'bi-clipboard2-pulse', 'description' => 'Incidentes por centro, fecha, contacto, lesión y otros factores.'],
        ];

        return array_values(array_filter($views, fn ($v) => $user && $user->tieneAcceso($v['permission'])));
    }

    public static function isCurrent(): bool
    {
        return request()->routeIs('indicadores-pdr.index', 'pdr-activities.index', 'charla-tracking.index', 'reglas-oro.index', 'pdr-ccu-dashboard.index', 'preliminares-pdr.index');
    }
}
