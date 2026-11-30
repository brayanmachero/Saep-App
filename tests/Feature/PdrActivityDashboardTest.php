<?php

namespace Tests\Feature;

use App\Models\PdrActivityRecord;
use App\Models\PdrCphsRequirement;
use App\Models\Rol;
use App\Models\User;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\PdrActivityService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Tests\TestCase;

class PdrActivityDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_26_200000_create_pdr_activity_dashboards.php'))->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('pdr_cphs_requirements');
        Schema::dropIfExists('pdr_activity_records');
        Mockery::close();
        parent::tearDown();
    }

    private function service($api = null): PdrActivityService
    {
        $labels = Mockery::mock(KizeoAutomationService::class);
        $labels->shouldReceive('fieldDisplayValue')->andReturnUsing(fn ($form, $fields, $key) => $fields[$key]['label'] ?? $fields[$key]['value'] ?? '');

        return new PdrActivityService($api ?? Mockery::mock(KizeoService::class), $labels);
    }

    private function record(string $id, string $form, string $date, array $extra = []): PdrActivityRecord
    {
        return PdrActivityRecord::create(array_merge(['record_id' => $id, 'form_id' => $form, 'fecha' => $date, 'periodo' => substr($date, 0, 7).'-01', 'centro' => 'CD Prueba', 'persona' => 'Persona prueba', 'tema' => 'Tema prueba'], $extra));
    }

    private function loginEditor(): void
    {
        $u = Mockery::mock(User::class)->makePartial();
        $u->id = 1;
        $u->name = 'Prueba PDR';
        $u->setRelation('rol', new Rol(['nombre' => 'Prevencion']));
        $u->shouldReceive('tieneAcceso')->andReturnUsing(fn ($m, $a = 'puede_ver') => $m === 'kizeo_analytics');
        $this->actingAs($u)->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
    }

    public function test_declared_month_and_date_fallback_do_not_use_upload_month(): void
    {
        $this->assertSame('2026-10-01', PdrActivityService::meetingPeriod('Octubre', '2026-11-20'));
        $this->assertSame('2025-10-01', PdrActivityService::meetingPeriod('Octubre de 2025', '2026-11-20'));
        $this->assertSame('2026-10-01', PdrActivityService::meetingPeriod('', '2026-10-20'));
        $this->assertNull(PdrActivityService::meetingPeriod('mes desconocido', '2026-11-20'));
        $this->assertNull(PdrActivityService::dateValue('2026-02-31'));
        $this->assertSame('2026-06-01', PdrActivityService::meetingPeriod('Junio.', '2026-06-24'));
        $this->assertSame('2026-09-01', PdrActivityService::meetingPeriod('Reunión mes de septiembre (se retrasó en una semana por ausencia de PDR CD).', '2026-10-08'));
        $this->assertNull(PdrActivityService::meetingPeriod('Octubre y noviembre', '2026-11-20'));
        $this->assertNull(PdrActivityService::meetingPeriod('Octubre 2025 o 2026', '2026-11-20'));
    }

    public function test_late_meeting_fulfills_original_month_and_duplicates_do_not_increase_goal(): void
    {
        PdrCphsRequirement::create(['centro' => 'CD Prueba', 'desde' => '2026-10-01', 'hasta' => '2026-11-01']);
        $this->record('1', '1121217', '2026-10-15', ['submitted_at' => '2026-11-10 12:00:00']);
        $this->record('2', '1121217', '2026-10-20', ['submitted_at' => '2026-11-11 12:00:00']);
        $m = $this->service()->cphsMatrix(['desde' => '2026-10-01', 'hasta' => '2026-12-31']);
        $this->assertCount(2, $m);
        $this->assertSame('2026-10', $m[0]['mes']);
        $this->assertSame(2, $m[0]['total']);
        $this->assertSame('Cumple · carga tardía', $m[0]['estado']);
        $this->assertSame(0, $m[1]['total']);
        $this->record('3', '1121217', '2026-10-21', ['submitted_at' => '2026-10-21 12:00:00']);
        $m = $this->service()->cphsMatrix(['desde' => '2026-10-01', 'hasta' => '2026-10-31']);
        $this->assertSame('Cumple', $m[0]['estado']);
        $this->assertSame(2, $m[0]['tardias']);
    }

    public function test_integral_uses_real_relator_and_center_label(): void
    {
        $r = $this->service()->normalize('1213824', ['fields' => ['fecha_de_actividad_' => ['value' => '2026-11-01 10:00'], 'lugar_de_la_capacitacion' => ['value' => 'uuid', 'label' => 'CD Prueba'], 'nombre_relator' => ['value' => 'Relator real'], 'titulo_actividad' => ['value' => 'Tema']]]);
        $this->assertSame('Relator real', $r['persona']);
        $this->assertSame('CD Prueba', $r['centro']);
        $this->assertSame('2026-11-01', $r['fecha']);
    }

    public function test_sync_excludes_unfinished_and_preserves_other_forms(): void
    {
        $this->record('1', '1179881', '2026-11-01');
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getFormData')->with('1179842', true)->andReturn([['id' => '1', 'direction' => 'Terminado'], ['id' => '2', 'direction' => 'Recuperado'], ['id' => '3', 'direction' => 'Enviado']]);
        $api->shouldReceive('rawGet')->with('forms/1179842/data/1')->andReturn(['data' => ['fields' => []]]);
        $r = $this->service($api)->sync('1179842');
        $this->assertSame(1, $r['total']);
        $this->assertSame(2, $r['excluded']);
        $this->assertSame(2, PdrActivityRecord::count());
        $this->assertSame(2, $this->service()->analytics('compromisos', [])['total']);
    }

    public function test_failed_sync_keeps_existing_complete_snapshot(): void
    {
        $this->record('old', '1179842', '2026-11-01');
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getFormData')->andThrow(new \RuntimeException('API unavailable'));
        try {
            $this->service($api)->sync('1179842');
            $this->fail('Expected exception');
        } catch (\RuntimeException $e) {
            $this->assertSame('API unavailable', $e->getMessage());
        }$this->assertSame('old', PdrActivityRecord::sole()->record_id);
    }

    public function test_new_views_render_and_requirement_changes_reject_overlap(): void
    {
        $this->loginEditor();
        foreach (['1213824', '1179842', '1179881', '1121217'] as $id) {
            $this->record('1', $id, '2026-11-15', ['submitted_at' => '2026-11-16 12:00:00']);
        }
        foreach (['integrales', 'compromisos', 'cphs'] as $view) {
            $r = $this->get('/indicadores-pdr/actividad/'.$view);
            $r->assertOk()->assertSee('Detalle de registros');
            if (is_dir(base_path('.codex'))) {
                file_put_contents(base_path('.codex/preview-'.$view.'.html'), $r->getContent());
            }
        }
        $this->from('/indicadores-pdr/actividad/cphs')->post('/indicadores-pdr/cphs/obligaciones', ['centro' => 'CD Prueba', 'desde' => '2026-10'])->assertRedirect();
        $this->assertSame(1, PdrCphsRequirement::count());
        $this->post('/indicadores-pdr/cphs/obligaciones', ['centro' => 'CD Prueba', 'desde' => '2026-11'])->assertSessionHasErrors('centro');
        $this->assertSame(1,PdrCphsRequirement::count());
        $middleware = app('router')->getRoutes()->getByName('pdr-cphs.requirements')->gatherMiddleware();
        $this->assertContains('modulo:kizeo_analytics,puede_editar',$middleware);
    }
}
