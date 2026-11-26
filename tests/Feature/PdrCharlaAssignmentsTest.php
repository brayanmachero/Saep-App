<?php

namespace Tests\Feature;

use App\Models\KizeoCharlaTracking;
use App\Support\CharlaAssignmentAnalytics;
use Tests\TestCase;

class PdrCharlaAssignmentsTest extends TestCase
{
    public function test_assignment_goal_uses_each_load_once_and_historical_recipient_for_completed(): void
    {
        $rows = collect([
            new KizeoCharlaTracking(['asignado_por' => 'Creador', 'asignado_a' => 'Responsable', 'lugar' => 'CD', 'estado' => 'transferido', 'metadata' => ['destinatario_historico' => 'Anterior']]),
            new KizeoCharlaTracking(['asignado_por' => 'Creador', 'asignado_a' => null, 'lugar' => 'CD', 'estado' => 'completado', 'metadata' => ['destinatario_historico' => 'Responsable']]),
            new KizeoCharlaTracking(['asignado_por' => 'Directo', 'asignado_a' => null, 'lugar' => 'CD', 'estado' => 'completado', 'metadata' => []]),
        ]);
        $groups = CharlaAssignmentAnalytics::summarize($rows);
        $r = $groups->firstWhere('responsable', 'Responsable');
        $this->assertSame(2, $r['meta']);
        $this->assertSame(1, $r['completadas']);
        $this->assertSame(1, $r['pendientes']);
        $this->assertEquals(50, $r['tasa']);
        $this->assertSame(3, $groups->sum('meta'));
        $this->assertSame(1, $groups->firstWhere('responsable', 'Directo')['meta']);
    }
}
