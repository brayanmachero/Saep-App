<?php

namespace Tests\Feature;

use App\Http\Controllers\CharlaTrackingController;
use App\Models\KizeoCharlaTracking;
use App\Support\CharlaAssignmentAnalytics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        $this->assertSame(2, $groups->sum('meta'));
        $this->assertNull($groups->firstWhere('responsable', 'Directo'));
    }

    public function test_goal_period_uses_assignment_date_even_when_created_earlier(): void
    {
        Schema::create('kizeo_charla_tracking', function ($t) {
            $t->id();
            $t->dateTime('fecha_creacion');
            $t->dateTime('fecha_asignacion')->nullable();
        });
        try {
            DB::table('kizeo_charla_tracking')->insert([
                ['id' => 1, 'fecha_creacion' => '2026-10-20 10:00:00', 'fecha_asignacion' => '2026-11-02 10:00:00'],
                ['id' => 2, 'fecha_creacion' => '2026-11-05 10:00:00', 'fecha_asignacion' => null],
                ['id' => 3, 'fecha_creacion' => '2026-10-01 10:00:00', 'fecha_asignacion' => '2026-10-02 10:00:00'],
            ]);
            $controller = new CharlaTrackingController;
            $method = new \ReflectionMethod($controller, 'trackingQuery');
            $method->setAccessible(true);
            $query = $method->invoke($controller, ['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'tipo_fecha' => 'asignacion', 'estado' => 'todos']);
            $this->assertSame([1, 2], $query->orderBy('id')->pluck('id')->all());
        } finally {
            Schema::dropIfExists('kizeo_charla_tracking');
        }
    }
}
