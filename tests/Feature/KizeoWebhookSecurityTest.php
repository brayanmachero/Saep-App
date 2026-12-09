<?php

namespace Tests\Feature;

use App\Jobs\ArchivePdrKizeoRecord;
use App\Models\WebhookLog;
use App\Models\EntregaBodega;
use App\Services\EntregaBodegaSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class KizeoWebhookSecurityTest extends TestCase
{
    private array $webhookLogIds = [];
    private bool $createdWebhookLogTable = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('webhook_logs')) {
            Schema::create('webhook_logs', function (Blueprint $table) {
                $table->id();
                $table->string('origen', 60)->nullable();
                $table->string('form_id', 80)->nullable();
                $table->string('data_id', 80)->nullable();
                $table->string('tipo', 120)->nullable();
                $table->string('estado', 30)->nullable();
                $table->text('resumen')->nullable();
                $table->string('archivo')->nullable();
                $table->text('sharepoint_path')->nullable();
                $table->boolean('email_enviado')->default(false);
                $table->json('destinatarios')->nullable();
                $table->json('metadata')->nullable();
                $table->text('error_message')->nullable();
                $table->string('ip', 64)->nullable();
                $table->timestamps();
            });
            $this->createdWebhookLogTable = true;
        }
    }

    protected function tearDown(): void
    {
        if ($this->webhookLogIds !== []) {
            WebhookLog::whereIn('id', $this->webhookLogIds)->delete();
        }

        Mockery::close();

        if ($this->createdWebhookLogTable) {
            Schema::drop('webhook_logs');
        }

        parent::tearDown();
    }

    public function test_kizeo_webhook_fails_closed_when_secret_is_required_but_not_configured(): void
    {
        Config::set('services.kizeo.webhook_require_secret', true);
        Config::set('services.kizeo.webhook_secret', null);

        $this->postJson(route('kizeo.webhook'), [
            'form_id' => 'form-test',
            'data_id' => 'data-test',
        ])->assertStatus(503)
            ->assertJson([
                'status' => 'error',
                'message' => 'Webhook secret not configured',
            ]);
    }

    public function test_regular_web_forms_still_require_request_forgery_protection(): void
    {
        $this->app->instance('env', 'production');
        \Illuminate\Support\Facades\Route::middleware('web')
            ->post('/csrf-regression-check', fn () => response()->json(['ok' => true]));

        $this->postJson('/csrf-regression-check')->assertStatus(419);
    }

    public function test_kizeo_webhook_rejects_missing_or_invalid_secret(): void
    {
        // Exercise request-forgery middleware instead of Laravel's unit-test bypass.
        $this->app->instance('env', 'production');
        Config::set('services.kizeo.webhook_require_secret', true);
        Config::set('services.kizeo.webhook_secret', 'expected-secret');

        $this->postJson(route('kizeo.webhook'), [
            'form_id' => 'form-test',
            'data_id' => 'data-test',
        ])->assertForbidden();

        $this->postJson(route('kizeo.webhook'), [
            'form_id' => 'form-test',
            'data_id' => 'data-test',
        ], [
            'X-Webhook-Secret' => 'wrong-secret',
        ])->assertForbidden();
    }

    public function test_kizeo_webhook_accepts_valid_secret_and_ignores_incomplete_payload(): void
    {
        $this->app->instance('env', 'production');
        Config::set('services.kizeo.webhook_require_secret', true);
        Config::set('services.kizeo.webhook_secret', 'expected-secret');

        $response = $this->postJson(route('kizeo.webhook'), [], [
            'X-Webhook-Secret' => 'expected-secret',
        ]);

        $response->assertOk()
            ->assertJson([
                'status' => 'ignored',
                'message' => 'Sin form_id o data_id',
            ]);

        $log = WebhookLog::where('origen', 'kizeo')
            ->where('tipo', 'sin_identificar')
            ->latest('id')
            ->firstOrFail();

        $this->webhookLogIds[] = $log->id;
    }

    public function test_inventory_forms_are_synchronized_immediately_from_the_webhook(): void
    {
        Config::set('services.kizeo.webhook_require_secret', true);
        Config::set('services.kizeo.webhook_secret', 'expected-secret');

        $sync = Mockery::mock(EntregaBodegaSyncService::class);
        $sync->shouldReceive('supportsForm')->once()->with('1196386')->andReturnTrue();
        $sync->shouldReceive('syncSourceRecord')->once()
            ->withArgs(function (string $formId, string $dataId, array $data): bool {
                return $formId === '1196386'
                    && $dataId === 'webhook-record'
                    && ($data['update_answer_time'] ?? null) === '2026-08-17T12:00:00-04:00';
            })
            ->andReturn((new EntregaBodega([
                'id' => 999,
                'estado_fuente' => 'ACTIVA',
                'flujo_inventario' => 'SALIDA',
            ]))->setRelation('inventarioAplicacion', null));
        $this->app->instance(EntregaBodegaSyncService::class, $sync);

        $this->postJson(route('kizeo.webhook'), [
            'eventType' => 'finished',
            'data' => [
                'form_id' => '1196386',
                'id' => 'webhook-record',
                'update_answer_time' => '2026-08-17T12:00:00-04:00',
            ],
        ], [
            'X-Webhook-Secret' => 'expected-secret',
        ])->assertOk()
            ->assertJson([
                'status' => 'success',
                'estado_fuente' => 'ACTIVA',
            ]);

        $log = WebhookLog::where('origen', 'kizeo')
            ->where('form_id', '1196386')
            ->where('data_id', 'webhook-record')
            ->where('tipo', 'inventario_bodega_finished')
            ->latest('id')
            ->firstOrFail();

        $this->webhookLogIds[] = $log->id;
    }

    public function test_pdr_notification_is_queued_once_without_processing_pdf_in_the_request(): void
    {
        Config::set('services.kizeo.webhook_secret', 'expected-secret');
        Queue::fake();
        Cache::flush();
        $automation=Mockery::mock(\App\Services\KizeoAutomationService::class);
        $automation->shouldNotReceive('process');
        $this->app->instance(\App\Services\KizeoAutomationService::class,$automation);
        $payload=['eventType'=>'finished','data'=>['form_id'=>'973788','id'=>'292077020']];
        foreach(range(1,2) as $attempt){
            $this->postJson(route('kizeo.webhook'),$payload,['X-Webhook-Secret'=>'expected-secret'])
                ->assertOk()->assertJson(['status'=>'queued']);
        }
        Queue::assertPushed(ArchivePdrKizeoRecord::class,1);
        Queue::assertPushed(ArchivePdrKizeoRecord::class,fn($job)=>$job->formId==='973788'&&$job->dataId==='292077020'&&$job->connection==='dashboard_sync'&&$job->queue==='dashboard-sync'&&$job->timeout<config('queue.connections.dashboard_sync.retry_after'));
        Cache::flush();
    }

    public function test_pdr_rejected_or_deleted_notifications_do_not_enqueue_an_archive(): void
    {
        Config::set('services.kizeo.webhook_secret','expected-secret');
        Queue::fake();
        $payload=['eventType'=>'finished','data'=>['form_id'=>'973788','id'=>'292077020']];
        $this->postJson(route('kizeo.webhook'),$payload,['X-Webhook-Secret'=>'wrong'])->assertForbidden();
        $payload['eventType']='deleted';
        $this->postJson(route('kizeo.webhook'),$payload,['X-Webhook-Secret'=>'expected-secret'])->assertOk()->assertJson(['status'=>'ignored']);
        Queue::assertNothingPushed();
    }

    public function test_pdr_job_preserves_failures_for_retry_including_preprocessing_errors(): void
    {
        $automation=Mockery::mock(\App\Services\KizeoAutomationService::class);
        $automation->shouldReceive('process')->once()->with('973788','retry-test',['queued_archive'=>true],null)
            ->andThrow(new \RuntimeException('Kizeo temporalmente no disponible'));
        $job=new ArchivePdrKizeoRecord('973788','retry-test');
        try{$job->handle($automation);$this->fail('Debe solicitar un reintento.');}
        catch(\RuntimeException $e){$this->assertSame('Kizeo temporalmente no disponible',$e->getMessage());}
        $log=WebhookLog::where('data_id','retry-test')->firstOrFail();$this->webhookLogIds[]=$log->id;
        $this->assertSame('pdr_archive_retry',$log->tipo);$this->assertSame('error',$log->estado);
        $job->failed(new \RuntimeException('Reintentos agotados'));
        $log=WebhookLog::where('data_id','retry-test')->latest('id')->firstOrFail();$this->webhookLogIds[]=$log->id;
        $this->assertSame('pdr_archive_failed',$log->tipo);
    }

    public function test_pdr_job_only_completes_when_automation_confirms_a_saved_file(): void
    {
        $automation=Mockery::mock(\App\Services\KizeoAutomationService::class);
        $automation->shouldReceive('process')->once()->andReturn(['failed'=>0,'succeeded'=>1,'errors'=>[]]);
        (new ArchivePdrKizeoRecord('973788','confirmed-test'))->handle($automation);
        $this->assertSame(0,WebhookLog::where('data_id','confirmed-test')->count());
        $automation=Mockery::mock(\App\Services\KizeoAutomationService::class);
        $automation->shouldReceive('process')->once()->andReturn(['failed'=>1,'succeeded'=>0,'errors'=>['SharePoint no confirmó']]);
        try{(new ArchivePdrKizeoRecord('973788','unconfirmed-test'))->handle($automation);$this->fail('No debe completar sin confirmación.');}
        catch(\RuntimeException $e){$this->assertSame('SharePoint no confirmó',$e->getMessage());}
        $log=WebhookLog::where('data_id','unconfirmed-test')->firstOrFail();$this->webhookLogIds[]=$log->id;
        $this->assertSame('error',$log->estado);
    }
}
