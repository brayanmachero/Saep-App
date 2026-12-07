<?php

namespace Tests\Unit;

use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\OneDriveService;
use Illuminate\Support\Facades\Cache;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class KizeoAutomationServiceTest extends TestCase
{
    public function test_historical_ccu_observer_is_preserved_without_overriding_visible_observer(): void
    {
        $kizeo=Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')->once()->with('forms/1156826',20)->andReturn(['form'=>['fields'=>[]]]);
        $record=['create_time'=>'2026-11-06','fields'=>[
            'fecha'=>['value'=>'2026-11-06'],
            'nombre_del_observador'=>['value'=>'Observador original','hidden'=>'true'],
        ]];
        $this->assertSame('Observador original',$this->buildContext($kizeo,$record)['pdr_parte_1']);
        $record['fields']['nombre_observador']=['value'=>'Observador visible','hidden'=>'false'];
        $this->assertSame('Observador visible',$this->buildContext($kizeo,$record)['pdr_parte_1']);
        $record['fields']['nombre_observador']['hidden']='true';
        $this->assertSame('Sin especificar',$this->buildContext($kizeo,$record)['pdr_parte_1']);
    }

    public function test_historical_hidden_center_is_used_only_when_unique_and_without_visible_alternative(): void
    {
        $kizeo=Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')->once()->with('forms/1179881',20)->andReturn(['form'=>['fields'=>[]]]);
        $record=['create_time'=>'2026-11-06','fields'=>[
            'fecha'=>['value'=>'2026-11-06'],
            'centro_de_distribucion'=>['value'=>'Centro original','hidden'=>'true'],
        ]];
        $this->assertSame('Centro original',$this->buildContextForForm($kizeo,'1179881',$record)['pdr_cd']);
        $record['fields']['centro_de_distribucion1']=['value'=>'Centro visible','hidden'=>'false'];
        $this->assertSame('Centro visible',$this->buildContextForForm($kizeo,'1179881',$record)['pdr_cd']);
        $record['fields']['centro_de_distribucion1']['hidden']='true';
        $this->assertSame('Sin especificar',$this->buildContextForForm($kizeo,'1179881',$record)['pdr_cd']);
        unset($record['fields']['centro_de_distribucion1']);
        $record['create_time']='2026-12-01';
        $this->assertSame('Sin especificar',$this->buildContextForForm($kizeo,'1179881',$record)['pdr_cd']);
    }

    public function test_ccu_historical_center_uses_its_original_list_after_form_catalog_change(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')->once()->with('forms/1156826',20)->andReturn(['form'=>['fields'=>[
            'centro_de_distribucion'=>['type'=>'select','list_id'=>'507253','list_is_advanced'=>true],
        ]]]);
        $uuid='a1386ffb-fbf1-479e-a463-e03ef92e693b';
        $kizeo->shouldReceive('getListItems')->once()->with('483239',false)->andReturn([['id'=>$uuid,'label'=>'CCU MODELO']]);
        $context=$this->buildContext($kizeo,['create_time'=>'2026-11-04','fields'=>[
            'centro_de_distribucion'=>['type'=>'select','value'=>$uuid,'valuesAsArray'=>[$uuid]],
            'fecha'=>['value'=>'2026-11-04'],
        ]]);
        $this->assertSame('CCU MODELO',$context['pdr_cd']);
        $this->assertSame('CCU MODELO',$context['centro_de_distribucion']);
    }

    public function test_preliminary_accident_always_uses_generic_pdf_even_with_old_export_setting(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('downloadPdf')->once()->with('973785', 'record')->andReturn('%PDF-generic');
        $kizeo->shouldNotReceive('getExports');
        $kizeo->shouldNotReceive('downloadExportPdf');
        $service = new KizeoAutomationService($kizeo, Mockery::mock(OneDriveService::class));
        $method = new ReflectionMethod($service, 'downloadPreferredPdf');
        $this->assertSame('%PDF-generic', $method->invoke($service, '973785', 'record', '1438366'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_build_context_resolves_advanced_list_ids_to_visible_labels(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')
            ->once()
            ->with('forms/1156826', 20)
            ->andReturn([
                'form' => [
                    'fields' => [
                        'field_123' => [
                            'caption' => 'Centro de Distribucion',
                            'type' => 'select',
                            'list_id' => '483239',
                            'list_is_advanced' => true,
                        ],
                        'nombre_trabajador_observado' => [
                            'caption' => 'Nombre Trabajador Observado',
                            'type' => 'text',
                        ],
                    ],
                ],
            ]);

        $kizeo->shouldReceive('getListItems')
            ->once()
            ->with('483239', false)
            ->andReturn([
                ['id' => 'a1386ffb-fbe3-4158-afbe-987019a2e830', 'label' => 'CCU CENTRAL'],
            ]);

        $context = $this->buildContext($kizeo, [
            'fields' => [
                'field_123' => [
                    'type' => 'select',
                    'value' => 'a1386ffb-fbe3-4158-afbe-987019a2e830',
                    'valuesAsArray' => ['a1386ffb-fbe3-4158-afbe-987019a2e830'],
                ],
                'nombre_trabajador_observado' => [
                    'value' => null,
                    'text' => 'Maria Isabel Barraza Rodriguez',
                    'forced' => false,
                ],
            ],
            'create_time' => '2026-07-10 10:30:00',
            'form_name' => 'Obs. Conducta CCU',
            'record_number' => 'REQ-001',
        ]);

        $this->assertSame('CCU CENTRAL', $context['field_123']);
        $this->assertSame('CCU CENTRAL', $context['centro_de_distribucion']);
        $this->assertSame('a1386ffb-fbe3-4158-afbe-987019a2e830', $context['field_123_id']);
        $this->assertSame('a1386ffb-fbe3-4158-afbe-987019a2e830', $context['centro_de_distribucion_id']);
        $this->assertSame('Maria Isabel Barraza Rodriguez', $context['nombre_trabajador_observado']);
    }

    public function test_build_context_refreshes_advanced_list_cache_when_uuid_is_not_resolved(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')
            ->once()
            ->with('forms/1156826', 20)
            ->andReturn([
                'form' => [
                    'fields' => [
                        'centro_de_distribucion' => [
                            'caption' => 'Centro de Distribucion',
                            'type' => 'select',
                            'list_id' => '483239',
                            'list_is_advanced' => true,
                        ],
                    ],
                ],
            ]);

        $kizeo->shouldReceive('getListItems')
            ->once()
            ->with('483239', false)
            ->andReturn([]);

        $kizeo->shouldReceive('getListItems')
            ->once()
            ->with('483239', true)
            ->andReturn([
                ['id' => 'a1386ffb-fbe3-4158-afbe-987019a2e830', 'label' => 'CCU CENTRAL'],
            ]);

        $context = $this->buildContext($kizeo, [
            'fields' => [
                'centro_de_distribucion' => [
                    'type' => 'select',
                    'value' => 'a1386ffb-fbe3-4158-afbe-987019a2e830',
                    'valuesAsArray' => ['a1386ffb-fbe3-4158-afbe-987019a2e830'],
                ],
            ],
            'create_time' => '2026-07-10 10:30:00',
        ]);

        $this->assertSame('CCU CENTRAL', $context['centro_de_distribucion']);
    }

    public function test_build_context_resolves_advanced_list_id_from_result_when_value_is_empty(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')
            ->once()
            ->with('forms/1156826', 20)
            ->andReturn([
                'form' => [
                    'fields' => [
                        'centro_de_distribucion' => [
                            'caption' => 'Centro de Distribucion',
                            'type' => 'select',
                            'list_id' => '483239',
                            'list_is_advanced' => true,
                        ],
                    ],
                ],
            ]);

        $kizeo->shouldReceive('getListItems')
            ->once()
            ->with('483239', false)
            ->andReturn([
                ['id' => 'a1386ffb-fbf9-4d43-a662-d7264fb80280', 'label' => 'CCU RANCAGUA'],
            ]);

        $context = $this->buildContext($kizeo, [
            'fields' => [
                'centro_de_distribucion' => [
                    'type' => 'select',
                    'value' => null,
                    'result' => 'a1386ffb-fbf9-4d43-a662-d7264fb80280',
                ],
            ],
            'create_time' => '2026-07-15 09:34:00',
        ]);

        $this->assertSame('CCU RANCAGUA', $context['centro_de_distribucion']);
        $this->assertSame('a1386ffb-fbf9-4d43-a662-d7264fb80280', $context['centro_de_distribucion_id']);
    }

    public function test_build_context_handles_nested_advanced_list_values_without_failing_the_webhook(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')
            ->once()
            ->with('forms/1156826', 20)
            ->andReturn([
                'form' => [
                    'fields' => [
                        'centro_de_distribucion' => [
                            'caption' => 'Centro de Distribucion',
                            'type' => 'select',
                            'list_id' => '483239',
                            'list_is_advanced' => true,
                        ],
                    ],
                ],
            ]);

        $kizeo->shouldReceive('getListItems')
            ->once()
            ->with('483239', false)
            ->andReturn([
                ['id' => 'a1386ffb-fbfd-47e4-94b7-a99dfe5be53a', 'label' => 'CCU SANTIAGO SUR'],
            ]);

        $context = $this->buildContext($kizeo, [
            'fields' => [
                'centro_de_distribucion' => [
                    'type' => 'select',
                    'value' => 'a1386ffb-fbfd-47e4-94b7-a99dfe5be53a',
                    'valuesAsArray' => [
                        ['value' => ['id' => 'a1386ffb-fbfd-47e4-94b7-a99dfe5be53a']],
                    ],
                ],
            ],
            'create_time' => '2026-07-27 14:45:00',
        ]);

        $this->assertSame('CCU SANTIAGO SUR', $context['centro_de_distribucion']);
    }

    public function test_event_date_drives_investigation_folder_and_filename_context(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')
            ->once()
            ->with('forms/1200400', 20)
            ->andReturn([
                'form' => [
                    'fields' => [
                        'nombre_del_lesionado' => ['caption' => 'Nombre del lesionado', 'type' => 'text'],
                        'tipo_de_incidente' => ['caption' => 'Tipo de Incidente', 'type' => 'choice'],
                        'fecha_del_accidente' => ['caption' => 'Fecha del Evento', 'type' => 'datetime'],
                        'cd' => ['caption' => 'CD', 'type' => 'text'],
                    ],
                ],
            ]);

        $context = $this->buildContextForForm($kizeo, '1200400', [
            'fields' => [
                'nombre_del_lesionado' => ['value' => 'Ana Pérez'],
                'tipo_de_incidente' => ['value' => 'Trabajo'],
                'fecha_del_accidente' => ['value' => ['date' => '2026-08-29', 'hour' => '10:15']],
                'cd' => ['value' => 'CD Quilicura'],
            ],
            // Debe ignorarse para construir la ruta; es posterior al evento.
            'create_time' => '2026-09-07 09:30:00',
            'record_number' => 'INV-123',
        ]);

        $this->assertSame('2026-08-29', $context['fecha']);
        $this->assertSame('2026', $context['anio']);
        $this->assertSame('08', $context['mes']);
        $this->assertSame('Agosto', $context['mes_nombre']);
        $this->assertSame('Ana Pérez', $context['nombre_del_lesionado']);
        $this->assertSame('Trabajo', $context['tipo_de_incidente']);
        $this->assertSame('CD Quilicura', $context['cd']);
    }

    public function test_automatic_pdf_prefers_custom_pdf_default_and_ignores_deleted_exports(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getExports')->once()->with('1213824')->andReturn([
            ['id' => 'deleted', 'deleted' => true, 'json' => ['is_pdf_default' => true]],
            ['id' => 'other', 'is_default' => true],
            ['id' => '1828877', 'json' => ['is_pdf_default' => true]],
        ]);
        $kizeo->shouldReceive('downloadExportPdf')->once()->with('1213824', 'test', '1828877')->andReturn('custom');
        $this->assertSame('custom', $this->downloadPdfForTest($kizeo));
    }

    public function test_automatic_pdf_uses_standard_only_when_no_custom_export_exists(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getExports')->once()->andReturn([['id' => 'old', 'deleted' => true]]);
        $kizeo->shouldReceive('downloadPdf')->once()->with('1213824', 'test')->andReturn('standard');
        $this->assertSame('standard', $this->downloadPdfForTest($kizeo));
    }

    public function test_explicit_export_remains_authoritative(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('downloadExportPdf')->once()->with('1213824', 'test', 'chosen')->andReturn('chosen pdf');
        $this->assertSame('chosen pdf', $this->downloadPdfForTest($kizeo, 'chosen'));
    }

    public function test_export_lookup_failure_does_not_silently_use_standard_pdf(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getExports')->once()->andThrow(new \RuntimeException('Kizeo unavailable'));
        $this->expectException(\RuntimeException::class);
        $this->downloadPdfForTest($kizeo);
    }

    public function test_training_uses_activity_date_instead_of_creation_date(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')->once()->with('forms/1213824', 20)->andReturn(['form' => ['fields' => []]]);
        $context = $this->buildContextForForm($kizeo, '1213824', [
            'fields' => ['fecha_de_actividad_' => ['value' => ['date' => '2026-10-28', 'hour' => '10:00']]],
            'create_time' => '2026-10-30 12:00:00',
        ]);
        $this->assertSame('2026-10-28', $context['fecha']);
    }

    public function test_historical_training_preserves_raw_center_date_and_presenter_over_caption_aliases(): void
    {
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawGet')->once()->andReturn(['form'=>['fields'=>[
            'nombre_relator_'=>['visible_formula_json'=>'false'],
        ]]]);
        $context=$this->buildContextForForm($kizeo,'1213824',[
            'create_time'=>'2026-11-16 10:00:00',
            'fields'=>[
                'fecha_de_actividad_'=>['value'=>'2026-11-18'],
                'lugar_de_la_capacitacion'=>['value'=>'Centro correcto'],
                'nombre_relator_'=>['value'=>'Relatora correcta','hidden'=>'false'],
                'old_date'=>['value'=>'2026-11-16','caption'=>'fecha_de_actividad_'],
                'old_center'=>['value'=>'','caption'=>'lugar_de_la_capacitacion'],
                'old_presenter'=>['value'=>'','caption'=>'nombre_relator'],
            ],
        ]);
        $this->assertSame('2026-12',$context['pdr_archive_version']);
        $this->assertSame('2026-11-18',$context['fecha_de_actividad_']);
        $this->assertSame('Centro correcto',$context['lugar_de_la_capacitacion']);
        $this->assertSame('Relatora correcta',$context['relator_actividad']);
    }

    private function downloadPdfForTest(KizeoService $kizeo, ?string $exportId = null): ?string
    {
        $service = new KizeoAutomationService($kizeo, Mockery::mock(OneDriveService::class));
        return (new ReflectionMethod($service, 'downloadPreferredPdf'))->invoke($service, '1213824', 'test', $exportId);
    }

    private function buildContext(KizeoService $kizeo, array $record): array
    {
        // Estos casos prueban listas; el archivo vigente también exige fecha
        // de actividad en registros anteriores al cambio de carpetas.
        $record['fields']['fecha'] ??= ['value'=>'2026-07-10'];
        return $this->buildContextForForm($kizeo, '1156826', $record);
    }

    private function buildContextForForm(KizeoService $kizeo, string $formId, array $record): array
    {
        $service = new KizeoAutomationService($kizeo, Mockery::mock(OneDriveService::class));
        $method = new ReflectionMethod($service, 'buildContext');
        $method->setAccessible(true);

        return $method->invoke($service, $formId, '275857458', [], $record);
    }
}
