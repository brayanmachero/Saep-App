<?php

namespace Tests\Feature;

use App\Mail\EventosCcuWeeklyMail;
use App\Services\EventosCcuReport;
use App\Services\EventosCcuReportFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class EventosCcuWeeklyReportTest extends TestCase
{
    public function test_scheduled_send_is_disabled_by_default(): void
    {
        Schema::create('configuraciones',function(Blueprint $t){$t->string('clave');$t->string('valor');});
        Mail::fake();
        $this->artisan('eventos-ccu:weekly-report',['--send'=>true])->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_cannot_send_a_preview_period(): void
    {
        Mail::fake();
        $this->artisan('eventos-ccu:weekly-report',['--send'=>true,'--at'=>'2026-12-04'])->assertFailed();
        Mail::assertNothingSent();
    }

    public function test_retry_does_not_send_duplicate_report_to_successful_recipient(): void
    {
        Schema::create('configuraciones',function(Blueprint $t){$t->string('clave');$t->string('valor');});
        DB::table('configuraciones')->insert([
            ['clave'=>'eventos_ccu_weekly_enabled','valor'=>'1'],
            ['clave'=>'eventos_ccu_weekly_recipients','valor'=>'recipient@example.test'],
        ]);
        Mail::fake();
        $key='test-'.uniqid();$dir=storage_path('app/private/eventos-ccu/'.$key.'/envio');
        $builder=Mockery::mock(EventosCcuReport::class);
        $builder->shouldReceive('cutoff')->andReturn(CarbonImmutable::parse('2026-12-04 16:05','America/Santiago'));
        $builder->shouldReceive('build')->andReturn(['key'=>$key,'total'=>0]);
        $export=Mockery::mock(EventosCcuReportFiles::class);
        $export->shouldReceive('generate')->andReturnUsing(function() use($dir){if(!is_dir($dir))mkdir($dir,0700,true);return [];});
        $this->app->instance(EventosCcuReport::class,$builder);$this->app->instance(EventosCcuReportFiles::class,$export);
        try {
            $this->artisan('eventos-ccu:weekly-report',['--send'=>true])->assertSuccessful();
            $this->artisan('eventos-ccu:weekly-report',['--send'=>true])->assertSuccessful();
            Mail::assertSent(EventosCcuWeeklyMail::class,1);
        } finally {
            foreach(glob($dir.'/*')?:[] as $file)unlink($file);
            if(is_dir($dir)){rmdir($dir);rmdir(dirname($dir));}
        }
    }
}
