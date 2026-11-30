<?php

namespace Tests\Feature;

use App\Models\PreliminarPdr;
use App\Models\Rol;
use App\Models\User;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\PreliminaresPdrService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Tests\TestCase;

class PreliminaresPdrDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_26_190000_create_pdr_preliminares.php'))->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('pdr_preliminares');
        Mockery::close();
        parent::tearDown();
    }

    private function service($api = null): PreliminaresPdrService
    {
        $labels = Mockery::mock(KizeoAutomationService::class);
        $labels->shouldReceive('fieldDisplayValue')->andReturnUsing(fn ($form, $fields, $key) => $fields[$key]['label'] ?? $fields[$key]['value'] ?? '');

        return new PreliminaresPdrService($api ?? Mockery::mock(KizeoService::class), $labels);
    }

    public function test_demographic_ranges_require_valid_values_and_explicit_tenure_units(): void
    {
        foreach (['Sin dato' => 'Sin dato', '45' => '45–54', '24 años' => '18–24', '121' => 'Sin rango calculable', 'aprox 30' => 'Sin rango calculable'] as $raw => $expected) {
            $this->assertSame($expected, PreliminaresPdrService::ageBand((string) $raw));
        }
        foreach (['1 mes' => '1 a menos de 3 meses', '8 años y 5 meses' => '5 años o más', '30 días' => 'Menos de 1 mes', '31 días' => '1 a menos de 3 meses', '3 meses' => '3 a menos de 6 meses', '6 meses' => '6 a menos de 12 meses', '1 año' => '1 a menos de 3 años', '2' => 'Sin rango calculable', 'Sin dato' => 'Sin dato'] as $raw => $expected) {
            $this->assertSame($expected, PreliminaresPdrService::tenureBand((string) $raw));
        }
    }

    public function test_manual_and_historical_fields_keep_the_correct_source(): void
    {
        $s = $this->service();
        $row = $s->normalize(['fields' => ['trabajador_en_talana' => ['value' => 'No'], 'edad' => ['value' => '99'], 'edad1' => ['value' => '36'], 'antiguedad_en_el_cargo1' => ['value' => '1 mes'], 'centro_de_trabajo' => ['value' => 'incorrecto'], 'cd' => ['value' => 'uuid', 'label' => 'CD Prueba'], 'fecha_del_accidente' => ['value' => '2026-02-31'], 'responsable_de_informe' => ['value' => 'Reportante histórico', 'hidden' => true], 'maquina_si_aplica_' => ['value' => 'Máquina histórica', 'hidden' => true], 'parte_especifica_del_cuerpo_a' => ['value' => 'Brazo', 'hidden' => true]]]);
        $this->assertSame('36', $row['edad']);
        $this->assertSame('35–44', $row['edad_tramo']);
        $this->assertSame('CD Prueba', $row['centro']);
        $this->assertSame('Reportante histórico', $row['reportante']);
        $this->assertSame('Máquina histórica', $row['maquina']);
        $this->assertSame('Brazo', $row['cuerpo']);
        $this->assertNull($row['fecha']);
        $old = $s->normalize(['fields' => ['cd' => ['value' => 'CD antiguo'], 'fecha_del_accidente' => ['value' => '2024-01-15']]]);
        $this->assertSame('Sin dato', $old['edad']);
        $this->assertSame('Sin dato', $old['antiguedad']);
        $this->assertSame('2024-01-15', $old['fecha']);
    }

    public function test_sync_excludes_recovered_even_with_answer_time(): void
    {
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getFormData')->with('973785', true)->once()->andReturn([['id' => '1', 'direction' => 'Terminado'], ['id' => '2', 'direction' => 'Recuperado', 'answer_time' => '2026-11-01']]);
        $api->shouldReceive('rawGet')->with('forms/973785/data/1')->once()->andReturn(['data' => ['fields' => []]]);
        $result = $this->service($api)->sync();
        $this->assertSame(1, $result['total']);
        $this->assertSame(1, $result['excluded']);
        $this->assertSame('1', PreliminarPdr::sole()->record_id);
    }

    public function test_api_failure_preserves_snapshot_and_releases_lock(): void
    {
        PreliminarPdr::create(['record_id' => 'old', ...$this->service()->normalize(['fields' => []])]);
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getFormData')->andReturn([['id' => 'new', 'direction' => 'Terminado']]);
        $api->shouldReceive('rawGet')->andThrow(new \RuntimeException('API unavailable'));
        try {
            $this->service($api)->sync();
            $this->fail('Expected API failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('API unavailable', $e->getMessage());
        }
        $this->assertSame('old', PreliminarPdr::sole()->record_id);
        $lock = Cache::lock('preliminares-pdr-import', 1);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_charts_include_all_pages_and_filters_use_event_date(): void
    {
        $s = $this->service();
        for ($i = 0; $i < 35; $i++) {
            PreliminarPdr::create(['record_id' => (string) $i, ...$s->normalize(['fields' => ['fecha_del_accidente' => ['value' => $i < 31 ? '2024-01-15' : '2026-11-25'], 'cd' => ['value' => 'CD Prueba'], 'responsable_de_informe' => ['value' => 'Reportante'], 'tipo_de_incidente' => ['value' => 'Trabajo']]])]);
        }
        $a = $s->analytics([]);
        $this->assertSame(35, $a['total']);
        $this->assertCount(12, $a['charts']);
        foreach ($a['charts'] as $chart) {
            $this->assertSame(35, $chart['counts']->sum());
        }$this->assertSame(31, $a['charts']['mes']['counts']['2024-01']);
        $this->assertSame(4, $s->analytics(['desde' => '2026-11-01', 'hasta' => '2026-11-30', 'centro' => 'CD Prueba', 'reportante' => 'Reportante', 'tipo' => 'Trabajo'])['total']);
        $this->assertSame(0, $s->analytics(['centro' => 'Otro'])['total']);
    }

    public function test_page_renders_empty_populated_and_read_only_states(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->name = 'Prueba Dashboard';
        $user->setRelation('rol', new Rol(['nombre' => 'Prevencion']));
        $user->shouldReceive('tieneAcceso')->andReturnUsing(fn ($module, $action = 'puede_ver') => $module === 'kizeo_analytics' && $action === 'puede_ver');
        $this->actingAs($user)->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
        $this->get('/preliminares-pdr')->assertOk()->assertSee('Datos pendientes de sincronización')->assertDontSee('Sincronizar datos');
        $s = $this->service();
        for ($i = 0; $i < 12; $i++) {
            PreliminarPdr::create(['record_id' => (string) $i, ...$s->normalize(['fields' => ['fecha_del_accidente' => ['value' => sprintf('2025-%02d-15', $i + 1)], 'cd' => ['value' => 'CD Prueba'], 'responsable_de_informe' => ['value' => 'Reportante de prueba'], 'tipo_de_incidente' => ['value' => 'Trabajo']]])]);
        }
        $response = $this->get('/preliminares-pdr');
        $response->assertOk()->assertSee('CD Prueba')->assertSee('2025-12')->assertSee('Sin dato');
        if (is_dir(base_path('.codex'))) {
            file_put_contents(base_path('.codex/preview-preliminares.html'), $response->getContent());
        }
        $this->assertContains('modulo:kizeo_analytics,puede_editar',app('router')->getRoutes()->getByName('preliminares-pdr.sync')->gatherMiddleware());
    }
}
