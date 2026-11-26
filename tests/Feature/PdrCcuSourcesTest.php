<?php

namespace Tests\Feature;

use App\Models\ObservacionConductaCcu;
use App\Models\Rol;
use App\Models\User;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\ObservacionConductaCcuAnalyticsService;
use App\Services\ObservacionConductaCcuSyncService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Tests\TestCase;

class PdrCcuSourcesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_07_24_000001_create_observaciones_conducta_ccu_table.php', '2026_07_24_000003_add_turno_to_observaciones_conducta_ccu_table.php', '2026_11_26_201000_add_form_source_to_ccu_observations.php'] as $f) {
            (require database_path('migrations/'.$f))->up();
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('observaciones_conducta_ccu');
        Mockery::close();
        parent::tearDown();
    }

    public function test_two_forms_keep_same_record_id_separate_and_pending_excluded(): void
    {
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getListItems')->andReturn([['id' => 'cd', 'label' => 'CCU Prueba']]);
        $labels = Mockery::mock(KizeoAutomationService::class);
        $labels->shouldReceive('fieldDisplayValue')->andReturnUsing(fn ($form, $fields, $key) => !empty($fields[$key]['value']) ? 'CCU Prueba' : '');
        $this->app->instance(KizeoAutomationService::class, $labels);
        foreach (['1156826', '1219247'] as $form) {
            $api->shouldReceive('getFormData')->with($form, false)->once()->andReturn([['id' => 'same', 'direction' => 'Terminado'], ['id' => 'pending', 'direction' => 'Recuperado', 'answer_time' => '2026-11-01']]);
            $api->shouldReceive('getRecord')->with($form, 'same')->once()->andReturn(['fields' => ['centro_de_distribucion' => ['value' => $form === '1219247' ? '' : 'cd', 'hidden' => $form === '1219247' ? 'true' : 'false'], 'centro_de_distribucion1' => ['value' => $form === '1219247' ? 'cd' : '', 'hidden' => 'false'], 'fecha' => ['value' => '2026-11-15'], 'nombre_observador' => ['value' => 'Observador real'], 'nombre_trabajador_observado' => ['value' => 'Trabajador prueba'], 'negativa_1' => ['value' => 'No cumple PTS']]]);
        }
        $r = (new ObservacionConductaCcuSyncService($api))->sync();
        $this->assertSame(2, $r['created']);
        $this->assertSame(0, $r['failed']);
        $this->assertSame(2, ObservacionConductaCcu::count());
        $a = new ObservacionConductaCcuAnalyticsService;
        $this->assertSame(2, $a->getFilteredAnalytics([])['negativas']);
        $this->assertSame(1, $a->getFilteredAnalytics(['kizeo_form_id' => '1219247'])['total']);
        $this->assertSame('Observador real', ObservacionConductaCcu::first()->observador_nombre);
        $this->assertSame('CCU Prueba', ObservacionConductaCcu::where('kizeo_form_id', '1219247')->value('centro'));
    }

    public function test_ccu_page_renders_source_filter_full_pagination_and_shared_hero(): void
    {
        for ($i = 0; $i < 35; $i++) {
            ObservacionConductaCcu::create(['kizeo_form_id' => $i < 30 ? '1156826' : '1219247', 'kizeo_data_id' => (string) $i, 'fecha_observacion' => '2026-11-15', 'centro' => 'CCU Prueba', 'clasificacion' => 'Negativa', 'trabajador_nombre' => 'Trabajador prueba', 'synced_at' => now()]);
        }
        $u = Mockery::mock(User::class)->makePartial();
        $u->name = 'Prueba CCU';
        $u->setRelation('rol', new Rol(['nombre' => 'Prevencion']));
        $u->shouldReceive('tieneAcceso')->andReturnUsing(fn ($m, $a = 'puede_ver') => $m === 'pdr_ccu_dashboard');
        $this->actingAs($u)->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
        $r = $this->get('/observaciones-ccu?todo=1');
        $r->assertOk()->assertSee('35 registros')->assertSee('SOP 1156826')->assertSee('pdr-hero', false);
        $this->get('/observaciones-ccu?todo=1&kizeo_form_id=1219247')->assertOk()->assertSee('5 registros');
        if (is_dir(base_path('.codex'))) {
            file_put_contents(base_path('.codex/preview-ccu.html'), $r->getContent());
        }
    }
}
