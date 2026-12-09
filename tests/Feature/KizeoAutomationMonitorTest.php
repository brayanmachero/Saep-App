<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckModulo;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\VerificarConsentimientoDatos;
use App\Jobs\ArchivePdrKizeoRecord;
use App\Jobs\VerifyKizeoArchives;
use App\Models\KizeoAutomationRule as Rule;
use App\Models\KizeoAutomationRun as Run;
use App\Models\User;
use App\Services\KizeoArchiveVerificationService;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\OneDriveService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class KizeoAutomationMonitorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00', 'America/Santiago'));
        foreach (['0001_01_01_000002_create_jobs_table.php', '2026_03_31_160000_create_webhook_logs_table.php', '2026_06_17_000001_create_kizeo_automation_rules_tables.php', '2026_12_09_140000_create_kizeo_archive_checks.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->withoutMiddleware([ForcePasswordChange::class, VerificarConsentimientoDatos::class]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        Mockery::close();
        parent::tearDown();
    }

    private function owner(): void
    {
        $user = new User(['email' => 'bmachero@saep.cl', 'activo' => true]);
        $user->id = 4;
        $this->actingAs($user);
        $this->withoutMiddleware(CheckModulo::class);
    }

    private function rule(array $extra = []): Rule
    {
        return Rule::create($extra + ['name' => 'SOP Charlas SST', 'form_id' => '973784', 'form_name' => 'SOP Charlas SST', 'enabled' => true, 'sharepoint_folder' => 'SOP Charlas SST', 'folder_template' => '{pdr_anio}/{pdr_mes}/{pdr_cd}', 'filename_template' => '{pdr_fecha}.pdf', 'conditions' => [['field' => 'pdr_archive_version', 'operator' => 'equals', 'value' => '2026-12']]]);
    }

    private function makeRun(Rule $rule, string $data, string $status, string $at, array $extra = []): Run
    {
        $run = Run::create($extra + ['kizeo_automation_rule_id' => $rule->id, 'form_id' => $rule->form_id, 'data_id' => $data, 'status' => $status, 'processed_at' => $at, 'filename' => $status === 'success' ? '2026-12-05 - Relator - Tema.pdf' : null, 'sharepoint_path' => $status === 'success' ? 'SOP Charlas SST/2026/12/CD Norte/2026-12-05 - Relator - Tema.pdf' : null]);
        $run->forceFill(['created_at' => $at])->save();

        return $run;
    }

    public function test_latest_state_is_grouped_by_record_and_recovered_errors_do_not_count_as_current_errors(): void
    {
        $this->owner();
        $r = $this->rule();
        $this->makeRun($r, '1001', 'error', '2026-12-05 07:00:00', ['error_message' => 'Timeout Kizeo']);
        $this->makeRun($r, '1001', 'success', '2026-12-07 09:00:00');
        $this->makeRun($r, '1002', 'error', '2026-12-08 09:00:00');
        $response = $this->get('/kizeo-automations?view=records')->assertOk();
        $response->assertViewHas('stats', fn ($s) => $s['records'] === 2 && $s['saved'] === 1 && $s['errors'] === 1 && $s['recovered'] === 1);
        $this->get('/kizeo-automations?view=records&status=recovered&q=CD%20Norte')->assertOk()->assertViewHas('records', fn ($p) => $p->total() === 1 && $p->first()->data_id === '1001')->assertSee('Timeout Kizeo');
        $this->get('/kizeo-automations?view=records&category=pdr')->assertOk()->assertViewHas('records', fn ($p) => $p->total() === 0);
        $this->get('/kizeo-automations?view=records&from=2026-12-08&to=2026-12-09')->assertOk()->assertViewHas('records', fn ($p) => $p->total() === 1);
    }

    public function test_rules_are_categorized_and_historical_conditions_are_not_presented_as_current_rules(): void
    {
        $this->owner();
        $this->rule();
        $this->rule(['name' => 'Regla histórica', 'conditions' => [['field' => 'pdr_archive_version', 'operator' => 'not_equals', 'value' => '2026-12']]]);
        $this->get('/kizeo-automations?view=rules&type=current')->assertOk()->assertViewHas('rules', fn ($rules) => $rules->count() === 1 && $rules->first()->display_category === 'sop')->assertDontSee('Regla histórica');
        $this->get('/kizeo-automations?view=rules&type=historical')->assertOk()->assertSee('Regla histórica')->assertSee('Activa con condición');
        $this->get('/kizeo-automations')->assertOk()->assertSee('Existencia real en SharePoint')->assertSee('Comprobar últimos 7 días');
    }

    public function test_queue_is_read_without_unserializing_and_failed_records_can_be_resolved_later(): void
    {
        $this->owner();
        $r = $this->rule();
        $payload = json_encode(['data' => ['command' => serialize(new ArchivePdrKizeoRecord('973784', '1001'))]]);
        DB::table('jobs')->insert(['queue' => 'dashboard-sync', 'payload' => $payload, 'attempts' => 1, 'reserved_at' => null, 'available_at' => now()->addMinute()->timestamp, 'created_at' => now()->timestamp]);
        DB::table('failed_jobs')->insert(['uuid' => 'one', 'connection' => 'dashboard_sync', 'queue' => 'dashboard-sync', 'payload' => $payload, 'exception' => 'PDF no disponible', 'failed_at' => '2026-12-07 09:00:00']);
        $this->makeRun($r, '1001', 'success', '2026-12-08 09:00:00');
        $this->get('/kizeo-automations?view=queue')->assertOk()->assertViewHas('queue', fn ($q) => $q->count() === 2 && $q->where('status', 'retry')->count() === 1 && $q->where('status', 'recovered')->count() === 1)->assertViewHas('stats', fn ($s) => $s['failed'] === 0 && $s['queued'] === 1);
    }

    public function test_check_views_filter_real_observations_and_show_their_date_and_scope(): void
    {
        $this->owner();
        $id = $this->check();
        foreach (['verified', 'missing'] as $i => $status) {
            DB::table('kizeo_archive_check_items')->insert(['check_id' => $id, 'form_id' => '973788', 'data_id' => (string) (100 + $i), 'category' => 'pdr', 'form_name' => 'PDR Visitas Terreno', 'center' => 'DHL GLOBAL SUB', 'status' => $status, 'source_created_at' => '2026-12-07 12:00:00', 'checked_at' => now()]);
        }
        $this->get('/kizeo-automations?view=checks&status=missing&q=DHL')->assertOk()->assertViewHas('checkItems', fn ($p) => $p->total() === 1 && $p->first()->status === 'missing')->assertSee('Recuperar PDF')->assertSee('07/12/2026 12:00');
    }

    public function test_checks_and_retries_are_queued_and_duplicate_checks_are_rejected(): void
    {
        $this->owner();
        Bus::fake();
        $this->post('/kizeo-automations/checks')->assertRedirect()->assertSessionHas('success');
        $this->post('/kizeo-automations/checks')->assertRedirect()->assertSessionHas('warning');
        $this->assertDatabaseCount('kizeo_archive_checks', 1);
        Bus::assertDispatchedTimes(VerifyKizeoArchives::class, 1);
        $this->post('/kizeo-automations/records/retry', ['form_id' => '973788', 'data_id' => '292077020'])->assertRedirect();
        Bus::assertDispatched(ArchivePdrKizeoRecord::class, fn ($j) => $j->dataId === '292077020');
        $this->post('/kizeo-automations/records/retry', ['form_id' => '12345', 'data_id' => '123'])->assertStatus(422);
    }

    public function test_permissions_protect_the_dashboard_and_new_actions(): void
    {
        $u = new User(['email' => 'other@saep.cl', 'activo' => true]);
        $u->id = 50;
        $this->actingAs($u);
        Bus::fake();
        $this->get('/kizeo-automations')->assertForbidden();
        $this->post('/kizeo-automations/checks')->assertForbidden();
        $this->post('/kizeo-automations/records/retry')->assertForbidden();
        Bus::assertNothingDispatched();
    }

    public function test_pre_november_errors_remain_visible_as_history_and_cannot_be_retried(): void
    {
        $this->owner();
        Bus::fake();
        $rule = $this->rule(['form_id' => '1121217']);
        $run = $this->makeRun($rule, '1001', 'error', '2026-12-07 10:00:00', ['context' => ['source_created_at' => '2026-07-09 23:50:56']]);
        $this->get('/kizeo-automations?view=records&status=outside_scope')->assertOk()->assertViewHas('stats', fn ($s) => $s['errors'] === 0 && $s['outside_scope'] === 1)->assertSee('Anterior al alcance')->assertDontSee('> Reintentar', false);
        $this->get('/kizeo-automations?view=records&status=error')->assertOk()->assertViewHas('records', fn ($p) => $p->total() === 0);
        $this->post('/kizeo-automations/runs/'.$run->id.'/retry')->assertRedirect()->assertSessionHas('warning');
        Bus::assertNothingDispatched();
    }

    public function test_manual_recovery_checks_source_creation_before_any_upload(): void
    {
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getRecord')->once()->with('973788', '1001')->andReturn(['create_time' => '2026-10-31 23:59:59']);
        $api->shouldReceive('getRecord')->once()->with('973788', '1002')->andReturn(['create_time' => '2026-11-01 00:00:00']);
        $this->app->instance(KizeoService::class, $api);
        $automation = Mockery::mock(KizeoAutomationService::class);
        $automation->shouldReceive('process')->once()->with('973788', '1002', ['queued_archive' => true, 'manual_archive' => true], null)->andReturn(['succeeded' => 1, 'failed' => 0]);
        (new ArchivePdrKizeoRecord('973788', '1001', null, true))->handle($automation);
        (new ArchivePdrKizeoRecord('973788', '1002', null, true))->handle($automation);
        $this->assertDatabaseHas('webhook_logs', ['data_id' => '1001', 'tipo' => 'pdr_archive_out_of_scope', 'estado' => 'ignored']);
    }

    private function check(): int
    {
        return DB::table('kizeo_archive_checks')->insertGetId(['from_date' => '2026-12-03', 'to_date' => '2026-12-09', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(), 'finished_at' => now()]);
    }

    public function test_live_verification_includes_late_completions_and_never_calls_an_api_failure_a_missing_pdf(): void
    {
        $previous = $this->check();
        DB::table('kizeo_archive_check_items')->insert(['check_id' => $previous, 'form_id' => '973788', 'data_id' => '1001', 'category' => 'pdr', 'form_name' => 'Visita', 'status' => 'verified', 'metadata' => json_encode(['incident_note' => 'Incidencia comprobada y recuperada'])]);
        $id = $this->check();
        DB::table('kizeo_archive_checks')->where('id', $id)->update(['status' => 'queued']);
        $r = $this->rule(['form_id' => '973788']);
        $run = $this->makeRun($r, '1001', 'success', '2026-12-08 12:00:00', ['sharepoint_path' => 'PDR Visitas Terreno/2026/12/DHL/2026-12-02 - Nombre.pdf']);
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getFormData')->andReturnUsing(fn ($form) => $form === '973788' ? [
            ['id' => '1001', 'direction' => 'Terminado', 'create_time' => '2026-12-01 10:00:00', 'answer_time' => '2026-12-07 12:00:00'],
            ['id' => '1002', 'direction' => 'Terminado', 'create_time' => '2026-12-08 10:00:00', 'answer_time' => '2026-12-08 10:00:00'],
            ['id' => '1003', 'direction' => 'Terminado', 'create_time' => '2026-10-01 10:00:00', 'answer_time' => '2026-12-08 10:00:00'],
            ['id' => '1004', 'direction' => 'Transféré', 'create_time' => '2026-12-08 10:00:00'],
        ] : []);
        $drive = Mockery::mock(OneDriveService::class);
        $drive->shouldReceive('getFileMetadataForSite')->once()->andThrow(new \RuntimeException('Graph no disponible'));
        (new KizeoArchiveVerificationService($api, $drive))->run($id);
        $check = DB::table('kizeo_archive_checks')->find($id);
        $this->assertSame(2, $check->total);
        $this->assertSame(1, $check->missing);
        $this->assertSame(1, $check->unverified);
        $this->assertSame('partial', $check->status);
        $this->assertDatabaseHas('kizeo_archive_check_items', ['data_id' => '1001', 'status' => 'unverified']);
        $this->assertDatabaseMissing('kizeo_archive_check_items', ['data_id' => '1003']);
        $metadata = DB::table('kizeo_archive_check_items')->where('check_id', $id)->where('data_id', '1001')->value('metadata');
        $this->assertSame('Incidencia comprobada y recuperada', json_decode($metadata, true)['incident_note']);
    }

    public function test_documented_recoveries_without_a_failed_run_still_show_as_recovered(): void
    {
        $this->owner();
        $rule = $this->rule(['form_id' => '973788']);
        $this->makeRun($rule, '1001', 'success', '2026-12-09 08:00:00', ['context' => ['trigger_source' => 'recovery']]);
        $this->makeRun($rule, '1001', 'success', '2026-12-09 09:00:00');
        $this->get('/kizeo-automations?view=records&status=recovered')->assertOk()->assertViewHas('stats',fn ($s) => $s['recovered'] === 1)->assertSee('Recuperado');
    }
}
