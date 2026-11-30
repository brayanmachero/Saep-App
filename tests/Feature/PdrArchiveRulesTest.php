<?php

namespace Tests\Feature;

use App\Models\KizeoAutomationRule;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\OneDriveService;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class PdrArchiveRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_06_17_000001_create_kizeo_automation_rules_tables.php'))->up();
        (require database_path('migrations/2026_03_31_160000_create_webhook_logs_table.php'))->up();
        Storage::fake('local');
    }

    public function test_configuration_is_idempotent_and_preserves_old_rule_and_disabled_rules(): void
    {
        $old=KizeoAutomationRule::create(['name'=>'Anterior','form_id'=>'1213824','enabled'=>true,'sharepoint_folder'=>'PDR Capacitación','filename_template'=>'anterior.pdf']);
        $disabled=KizeoAutomationRule::create(['name'=>'Desactivada','form_id'=>'1213824','enabled'=>false]);
        $this->artisan('kizeo:configure-pdr-archives')->assertSuccessful();
        $this->assertSame(2,KizeoAutomationRule::count());
        $this->artisan('kizeo:configure-pdr-archives',['--apply'=>true])->assertSuccessful();
        $this->artisan('kizeo:configure-pdr-archives',['--apply'=>true])->assertSuccessful();
        $this->assertSame(19,KizeoAutomationRule::count());
        $this->assertSame('PDR Capacitación',$old->fresh()->sharepoint_folder);
        $this->assertSame('not_equals',$old->fresh()->conditions[0]['operator']);
        $this->assertFalse($disabled->fresh()->enabled);
    }

    public function test_new_records_upload_once_per_rule_and_duplicate_names_do_not_overwrite(): void
    {
        $this->artisan('kizeo:configure-pdr-archives',['--apply'=>true])->assertSuccessful();
        $api=Mockery::mock(KizeoService::class);
        $api->shouldReceive('rawGet')->andReturn(['form'=>['fields'=>[]]]);
        $api->shouldReceive('getRecord')->andReturnUsing(fn($form,$id)=>['create_time'=>'2026-12-04','fields'=>['fecha'=>['value'=>'2026-12-04'],'cd'=>['value'=>'Centro Norte']]]);
        $api->shouldReceive('downloadExportPdf')->times(3)->with('1213825',Mockery::any(),'1828908')->andReturn('%PDF-'.str_repeat('x',200));
        $drive=Mockery::mock(OneDriveService::class);
        $path='PDR Alerta de Seguridad/2026/12/Centro Norte/2026-12-04 - Centro Norte.pdf';
        $drive->shouldReceive('uploadFileToSite')->once()->with('PDR',Mockery::any(),$path,'application/pdf')->andReturn(true);
        $drive->shouldReceive('uploadFileToSite')->twice()->with('PDR',Mockery::any(),str_replace('.pdf',' - Registro 202.pdf',$path),'application/pdf')->andReturn(true);
        $service=new KizeoAutomationService($api,$drive);
        $this->assertSame(1,$service->process('1213825','101',[])['succeeded']);
        $this->assertSame(1,$service->process('1213825','202',[])['succeeded']);
        $this->assertSame(1,$service->process('1213825','202',[])['succeeded']);
    }
}
