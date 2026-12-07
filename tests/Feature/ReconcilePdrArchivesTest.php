<?php

namespace Tests\Feature;

use App\Models\KizeoAutomationRule;
use App\Models\KizeoAutomationRun;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\OneDriveService;
use Mockery;
use Tests\TestCase;

class ReconcilePdrArchivesTest extends TestCase
{
    public function test_prepare_excludes_pending_and_resume_does_not_upload_twice(): void
    {
        (require database_path('migrations/2026_06_17_000001_create_kizeo_automation_rules_tables.php'))->up();
        $this->artisan('kizeo:configure-pdr-archives',['--apply'=>true])->assertSuccessful();
        $batch='test-'.uniqid();$dir=storage_path('app/private/pdr-reconcile/'.$batch);
        $api=Mockery::mock(KizeoService::class);
        $api->shouldReceive('getFormData')->andReturnUsing(fn($form)=>$form==='1213824'?[
            ['id'=>'excluded-october','create_time'=>'2026-10-31','direction'=>'Terminado'],
            ['id'=>'old-completed','create_time'=>'2026-11-01','direction'=>'Terminado'],
            ['id'=>'pending','create_time'=>'2026-12-01','direction'=>'Recuperado'],
        ]:[]);
        $this->app->instance(KizeoService::class,$api);
        $service=Mockery::mock(KizeoAutomationService::class);
        $service->shouldReceive('process')->once()->with('1213824','old-completed',['recovery_batch'=>$batch])->andReturnUsing(function(){
            $rule=KizeoAutomationRule::where('form_id','1213824')->where('sharepoint_folder','PDR Ch. Integral')->firstOrFail();
            KizeoAutomationRun::create(['kizeo_automation_rule_id'=>$rule->id,'form_id'=>'1213824','data_id'=>'old-completed','status'=>'success','sharepoint_path'=>'PDR Ch. Integral/2026/10/CD/file.pdf']);
            return ['succeeded'=>1,'failed'=>0,'errors'=>[]];
        });
        $this->app->instance(KizeoAutomationService::class,$service);
        $drive=Mockery::mock(OneDriveService::class);
        $drive->shouldReceive('getFileMetadataForSite')->once()->with('PDR','PDR Ch. Integral/2026/10/CD/file.pdf')->andReturn(['size'=>1000,'file'=>['mimeType'=>'application/pdf']]);
        $this->app->instance(OneDriveService::class,$drive);
        try {
            $this->artisan('kizeo:reconcile-pdr-archives',['--batch'=>$batch,'--prepare'=>true])->assertSuccessful();
            $manifest=json_decode(file_get_contents($dir.'/manifest.json'),true);
            $this->assertCount(1,$manifest);
            $this->assertSame('old-completed',$manifest[0]['data']);
            // Un manifiesto antiguo tampoco puede volver a cargar registros excluidos.
            $manifest[]=['form'=>'1213824','data'=>'excluded-october','created'=>'2026-10-31','folder'=>'PDR Ch. Integral','rule'=>0];
            file_put_contents($dir.'/manifest.json',json_encode($manifest));
            $this->artisan('kizeo:reconcile-pdr-archives',['--batch'=>$batch,'--apply'=>true])->assertSuccessful();
            $this->artisan('kizeo:reconcile-pdr-archives',['--batch'=>$batch,'--apply'=>true])->assertSuccessful();
            $this->artisan('kizeo:reconcile-pdr-archives',['--batch'=>$batch,'--report'=>true])->assertSuccessful();
            $summary=json_decode(file_get_contents($dir.'/summary.json'),true);
            $this->assertSame(1,$summary['1213824']['recovered']);
            $this->assertSame(0,$summary['1213824']['pending']);
        } finally {
            foreach(glob($dir.'/*')?:[] as $file)unlink($file);
            if(is_dir($dir))rmdir($dir);
        }
    }
}
