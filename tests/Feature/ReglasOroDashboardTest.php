<?php

namespace Tests\Feature;

use App\Models\ReglaOroObservacion;
use App\Models\Rol;
use App\Models\User;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\ReglasOroService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Tests\TestCase;

class ReglasOroDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_26_180000_create_reglas_oro_observaciones.php'))->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('reglas_oro_observaciones');
        Mockery::close();
        parent::tearDown();
    }

    public function test_answers_keep_missing_and_not_applicable_separate(): void
    {
        $this->assertSame('SI', ReglasOroService::answer('Sí'));
        $this->assertSame('NA', ReglasOroService::answer('No Aplica'));
        $this->assertSame('SIN_DATO', ReglasOroService::answer(''));
        $this->assertSame('SIN_DATO', ReglasOroService::answer('valor desconocido'));
    }

    public function test_normalization_uses_display_labels_and_does_not_map_old_dimension_to_new(): void
    {
        $labels = Mockery::mock(KizeoAutomationService::class);
        $labels->shouldReceive('fieldDisplayValue')->andReturnUsing(fn ($form, $fields, $key) => $fields[$key]['label'] ?? $fields[$key]['value'] ?? '');
        $service = new ReglasOroService(Mockery::mock(KizeoService::class), $labels);
        $row = $service->normalize('1183405', ['fields' => [
            'centro_de_distribucion' => ['value' => 'uuid', 'label' => 'CCU RENCA'],
            'nombre_observador' => ['value' => 'Observador actual'],
            'nombre_del_observador' => ['value' => 'Nombre anterior'],
            'fecha' => ['value' => '2027-11-15'],
            'p_practica_los_procedimientos' => ['value' => 'Si', 'hidden' => 'false'],
            's_siempre_utiliza_tus_epp_uti' => ['value' => 'Si', 'hidden' => 'true'],
        ]]);
        $this->assertSame('CCU RENCA', $row['centro']);
        $this->assertSame('Observador actual', $row['observador']);
        $this->assertArrayNotHasKey('p_practica_los_procedimientos', $row['respuestas']);
        $this->assertSame('SIN_DATO', $row['respuestas']['p_para_y_verifica_antes_de_ac']);
        $this->assertSame('SIN_DATO', $row['respuestas']['s_siempre_utiliza_tus_epp_uti']);
    }

    public function test_aggregates_full_dataset_and_filters_source_center_observer_and_date(): void
    {
        $key = array_key_first(ReglasOroService::DIMENSIONS);
        foreach (['SI', 'NO', 'NA', 'SIN_DATO'] as $i => $answer) {
            ReglaOroObservacion::create(['form_id' => $i < 2 ? '1183405' : '1218848', 'record_id' => (string) $i, 'fecha' => '2027-11-15', 'centro' => 'CCU RENCA', 'observador' => 'Ana', 'trabajador' => 'Persona', 'respuestas' => [$key => $answer]]);
        }
        $service = new ReglasOroService(Mockery::mock(KizeoService::class), Mockery::mock(KizeoAutomationService::class));
        $all = $service->analytics([]);
        $this->assertSame(4, $all['total']);
        $this->assertEquals(50, $all['matrix'][$key]['percentage']);
        $this->assertSame(2, $service->analytics(['form_id' => '1218848', 'centro' => 'CCU RENCA', 'observador' => 'Ana', 'desde' => '2027-11-01', 'hasta' => '2027-11-30'])['total']);
        $this->assertSame(0, $service->analytics(['hasta' => '2027-10-31'])['total']);
        $this->assertNull($service->analytics(['form_id' => '1218848'])['matrix'][$key]['percentage']);
    }

    public function test_metrics_always_exclude_pre_2027_and_legacy_answers(): void
    {
        foreach (['2026-12-31', '2027-01-01', null] as $i => $date) {
            ReglaOroObservacion::create(['form_id' => '1183405', 'record_id' => (string) $i, 'fecha' => $date, 'centro' => 'CD', 'observador' => 'A', 'trabajador' => 'B', 'respuestas' => ['p_practica_los_procedimientos' => 'SI']]);
        }
        $service = new ReglasOroService(Mockery::mock(KizeoService::class), Mockery::mock(KizeoAutomationService::class));
        $this->assertSame(1, $service->analytics([])['total']);
        $this->assertSame(1, $service->analytics(['desde' => '2020-01-01'])['total']);
        $this->assertSame(0, $service->analytics(['hasta' => '2026-12-31'])['total']);
        $this->assertCount(4, $service->analytics([])['matrix']);
        $this->assertArrayNotHasKey('p_practica_los_procedimientos', $service->analytics([])['matrix']);
        $this->assertSame('1', $service->query([])->sole()->record_id);
    }

    public function test_api_failure_preserves_existing_snapshot(): void
    {
        ReglaOroObservacion::create(['form_id' => '1183405', 'record_id' => 'old', 'centro' => 'CD', 'observador' => 'A', 'trabajador' => 'B', 'respuestas' => []]);
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getFormData')->with('1183405', true)->andReturn([]);
        $api->shouldReceive('getFormData')->with('1218848', true)->andThrow(new \RuntimeException('API unavailable'));
        try {
            (new ReglasOroService($api, Mockery::mock(KizeoAutomationService::class)))->sync();
            $this->fail('Expected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('API unavailable', $e->getMessage());
        }
        $this->assertSame('old', ReglaOroObservacion::sole()->record_id);
        $lock = Cache::lock('reglas-oro-import', 1);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_same_record_number_in_two_forms_is_not_collapsed_and_pending_is_excluded(): void
    {
        $api = Mockery::mock(KizeoService::class);
        foreach (['1183405', '1218848'] as $form) {
            $api->shouldReceive('getFormData')->with($form, true)->andReturn([
                ['id' => 'same', 'answer_time' => '2027-11-15'], ['id' => 'pending', 'answer_time' => null],
            ]);
            $api->shouldReceive('rawGet')->with("forms/{$form}/data/same")->andReturn(['data' => ['fields' => []]]);
        }
        $labels = Mockery::mock(KizeoAutomationService::class);
        $labels->shouldReceive('fieldDisplayValue')->andReturn('');
        $counts = (new ReglasOroService($api, $labels))->sync();
        $this->assertSame(['SOP' => 1, 'PDR' => 1], $counts);
        $this->assertSame(2, ReglaOroObservacion::count());
    }

    public function test_page_renders_empty_and_populated_states_with_read_permissions(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->name = 'Prueba Dashboard';
        $user->setRelation('rol', new Rol(['nombre' => 'Prevencion']));
        $user->shouldReceive('tieneAcceso')->andReturnUsing(fn ($module, $action = 'puede_ver') => $module === 'kizeo_analytics' && $action === 'puede_ver');
        $this->actingAs($user)->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
        $this->get('/reglas-oro')->assertOk()->assertSee('Las cuatro dimensiones')->assertDontSee('Sincronizar datos');
        ReglaOroObservacion::create(['form_id' => '1183405', 'record_id' => '1', 'fecha' => '2027-11-15', 'centro' => 'CD Prueba', 'observador' => 'Observador prueba', 'trabajador' => 'Trabajador prueba', 'respuestas' => []]);
        $response = $this->get('/reglas-oro?hasta=2027-11-30');
        $response->assertOk()->assertSee('CD Prueba')->assertSee('Sin dato')->assertDontSee('Practica los procedimientos')->assertSee('01/01/2027');
        if (is_dir(base_path('.codex'))) {
            file_put_contents(base_path('.codex/preview.html'), $response->getContent());
        }
        $middleware = app('router')->getRoutes()->getByName('reglas-oro.sync')->gatherMiddleware();
        $this->assertContains('modulo:kizeo_analytics,puede_editar', $middleware);
    }
}
