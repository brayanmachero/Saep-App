<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\VerificarConsentimientoDatos;
use App\Jobs\RefreshPersonnelReview;
use App\Models\TalanaContrato;
use App\Models\TalanaKizeoPersonalItem;
use App\Models\User;
use App\Services\KizeoService;
use App\Services\PersonnelReviewService;
use App\Services\TalanaKizeoPersonalSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class PersonnelReviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-07 12:00:00', 'America/Santiago'));
        foreach ([
            '2026_05_26_000001_create_talana_sync_tables.php',
            '2026_06_02_000001_add_empresa_to_talana_contratos.php',
            '2026_08_31_160000_add_profile_dates_to_talana_sync_tables.php',
            '2026_08_31_161000_add_embedded_birthdate_to_talana_contracts.php',
            '2026_08_21_200000_create_talana_kizeo_personal_items_table.php',
            '2026_08_24_120000_add_retry_window_to_talana_kizeo_personal_items_table.php',
            '2026_12_07_160000_create_personnel_review_tables.php',
            '2026_12_07_163000_create_personnel_continuities.php',
            '2026_12_07_170000_add_talana_activity_status_to_contracts.php',
            '2026_12_07_180000_create_personnel_selection_batches.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        config(['services.kizeo.personal_cdd_list_id' => '501626']);
        $this->withoutMiddleware([VerificarConsentimientoDatos::class, ForcePasswordChange::class]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function worker(string $rut, array $extra = []): TalanaContrato
    {
        return TalanaContrato::create($extra + ['talana_id' => TalanaContrato::count() + 1, 'persona_rut' => $rut, 'persona_nombre' => 'Persona '.$rut, 'desde' => '2026-11-01', 'hasta' => null, 'finiquitado' => false, 'empresa_nombre' => 'SAEP EST', 'centro_costo_nombre' => 'CD Norte', 'cargo_nombre' => 'Operario']);
    }

    private function definition(): array
    {
        return ['properties_definition' => array_map(fn ($n) => ['id' => $n, 'display_name' => $n], ['CD', 'Nombres', 'Apellido', 'Cargo', 'Jefe'])];
    }

    private function snapshot(array $items): void
    {
        DB::table('kizeo_personnel_snapshots')->updateOrInsert(['list_id' => '501626'], ['items' => json_encode($items), 'definition' => json_encode($this->definition()), 'fetched_at' => now()]);
    }

    public function test_comparison_uses_actual_list_and_same_eligibility_as_sync(): void
    {
        $this->worker('20059709-5', ['hasta' => '2026-12-05']);
        $this->worker('11111111-1');
        $this->worker('22222222-2');
        $this->worker('33333333-3');
        $this->worker('44444444-4', ['finiquitado' => true]);
        $this->worker('55555555-5', ['desde' => '2026-12-08']);
        $this->worker('66666666-6', ['hasta' => '2026-12-07']);
        $this->worker('77777777-7');
        $this->worker('88888888-8');
        $sync = app(TalanaKizeoPersonalSyncService::class);
        $projection = $sync->reviewProjection($this->definition());
        $this->snapshot([
            ['id' => 'ok'] + $projection['111111111']['payload'],
            ['id' => 'changed', 'label' => '22222222-2', 'properties' => []],
            ['id' => 'dupe1', 'label' => '33333333-3', 'properties' => []], ['id' => 'dupe2', 'label' => '33333333-3', 'properties' => []],
            ['id' => 'inactive', 'label' => '44444444-4', 'properties' => []],
        ]);
        TalanaKizeoPersonalItem::create(['rut' => '888888888', 'kizeo_list_id' => '501626', 'ultimo_error' => 'Error de prueba']);
        $rows = app(PersonnelReviewService::class)->rows()->keyBy('key');
        $this->assertSame('missing', $rows['200597095']['status']);
        $this->assertStringContainsString('05/12/2026', $rows['200597095']['reason']);
        $this->assertSame('ok', $rows['111111111']['status']);
        $this->assertSame('changed', $rows['222222222']['status']);
        $this->assertSame('duplicate', $rows['333333333']['status']);
        $this->assertSame('excluded_present', $rows['444444444']['status']);
        $this->assertFalse($rows['555555555']['vigente']);
        $this->assertTrue($rows['666666666']['vigente']);
        $this->assertSame('missing', $rows['777777777']['status']);
        $this->assertSame('error', $rows['888888888']['status']);
        $this->assertCount($projection->count(), $rows->where('vigente', true));
    }

    public function test_missing_snapshot_is_unknown_and_failed_refresh_preserves_previous_reading(): void
    {
        $this->worker('20059709-5');
        $this->assertSame('unknown', app(PersonnelReviewService::class)->rows()->first()['status']);
        $this->snapshot([['id' => 'old', 'label' => '20059709-5', 'properties' => []]]);
        $k = Mockery::mock(KizeoService::class);
        $k->shouldReceive('getListDefinition')->once()->andThrow(new \RuntimeException('Kizeo no disponible'));
        $review = new PersonnelReviewService($k, app(TalanaKizeoPersonalSyncService::class));
        try {
            $review->refreshSnapshot();
            $this->fail('Debía fallar');
        } catch (\RuntimeException$e) {
            $this->assertSame('Kizeo no disponible', $e->getMessage());
        }
        $this->assertSame('old', json_decode($review->snapshot()->items, true)[0]['id']);
        $this->assertSame('Kizeo no disponible', $review->snapshot()->last_error);
    }

    public function test_other_accounts_cannot_open_export_or_refresh_even_as_admin(): void
    {
        $user = new User(['email' => 'otra@saep.cl', 'activo' => true]);
        $user->id = 99;
        $this->actingAs($user)->get('/mi-revision-personal')->assertForbidden();
        $this->get('/mi-revision-personal?export=csv')->assertForbidden();
        $this->post('/mi-revision-personal/consultar-kizeo')->assertForbidden();
        $this->post('/mi-revision-personal/sincronizar-seleccionados',['ruts'=>['200597095']])->assertForbidden();
        $owner = new User(['email' => 'bmachero@saep.cl', 'activo' => false]);
        $this->assertFalse($owner->puedeRevisarPersonalKizeo());
    }

    public function test_owner_exports_only_filtered_records_and_refresh_only_reads(): void
    {
        $this->worker('20059709-5', ['persona_nombre' => 'Fabiola Muñoz Constanzo', 'hasta' => '2026-12-05']);
        $this->worker('11111111-1', ['persona_nombre' => 'Otra Persona']);
        $owner = new User(['email' => 'bmachero@saep.cl', 'activo' => true]);
        $owner->id = 4;
        $this->actingAs($owner)->get('/mi-revision-personal?q=20059709-5')->assertOk()
            ->assertSee('Fabiola Muñoz Constanzo')->assertDontSee('Otra Persona')->assertSee('Renovación pendiente');
        $response = $this->actingAs($owner)->get('/mi-revision-personal?q=20.059.709-5&export=csv')->assertOk();
        $this->assertStringContainsString('Fabiola Muñoz Constanzo', $response->streamedContent());
        $this->assertStringNotContainsString('Otra Persona', $response->streamedContent());
        Bus::fake();
        $this->post('/mi-revision-personal/consultar-kizeo')->assertRedirect();
        Bus::assertDispatched(RefreshPersonnelReview::class);
    }

    public function test_scheduled_sync_records_failure_without_claiming_success(): void
    {
        $sync = Mockery::mock(TalanaKizeoPersonalSyncService::class);
        $sync->shouldReceive('synchronize')->once()->andThrow(new \RuntimeException('Falla de origen'));
        $this->app->instance(TalanaKizeoPersonalSyncService::class, $sync);
        try {
            $this->artisan('kizeo:sync-personal-talana');
            $this->fail('Debía fallar');
        } catch (\RuntimeException$e) {
            $this->assertSame('Falla de origen', $e->getMessage());
        }
        $this->assertDatabaseHas('talana_kizeo_sync_runs', ['status' => 'failed', 'error' => 'Falla de origen']);
    }

    public function test_refresh_persists_observed_presence_without_modifying_kizeo(): void
    {
        $k = Mockery::mock(KizeoService::class);
        $k->shouldReceive('getListDefinition')->once()->with('501626')->andReturn($this->definition());
        $k->shouldReceive('getListItems')->once()->with('501626', true)->andReturn([['id' => 'observed', 'label' => '20059709-5', 'properties' => []]]);
        $review = new PersonnelReviewService($k, app(TalanaKizeoPersonalSyncService::class));
        $review->refreshSnapshot();
        $snapshot = $review->snapshot();
        $this->assertSame('observed', json_decode($snapshot->items, true)[0]['id']);
        $this->assertNotNull($snapshot->fetched_at);
        $this->assertNull($snapshot->last_error);
    }

    public function test_cached_comparison_is_invalidated_by_a_new_kizeo_reading(): void
    {
        $this->worker('20059709-5');
        $this->snapshot([]);
        $review = app(PersonnelReviewService::class);
        $this->assertSame('missing', $review->rows()->first()['status']);
        $this->assertSame('missing', $review->rows()->first()['status']);
        $this->travel(1)->seconds();
        $projection = app(TalanaKizeoPersonalSyncService::class)->reviewProjection($this->definition());
        $this->snapshot([['id' => 'now-present'] + $projection['200597095']['payload']]);
        $this->assertSame('ok', $review->rows()->first()['status']);
    }

    public function test_expired_date_needs_no_manual_confirmation_and_later_finiquito_excludes_worker(): void
    {
        $this->worker('20059709-5',['hasta'=>'2026-12-05']);
        $review=app(PersonnelReviewService::class);
        $this->assertTrue($review->rows()->first()['vigente']);
        $row=$review->rows()->first();
        $this->assertTrue($row['vigente']);$this->assertTrue($row['renewal_pending']);
        $this->assertStringContainsString('no finiquitado',$row['reason']);
        $this->travel(1)->seconds();
        $this->worker('20059709-5',['desde'=>'2026-12-01','hasta'=>'2026-12-05','finiquitado'=>true]);
        $this->assertFalse($review->rows()->first()['vigente']);
    }

    public function test_renewal_filter_keeps_only_non_terminated_expired_workers(): void
    {
        $this->worker('20059709-5',['persona_nombre'=>'Renovación semanal EST','hasta'=>'2026-12-05']);
        $this->worker('11111111-1',['persona_nombre'=>'Contrato abierto']);
        $this->worker('22222222-2',['persona_nombre'=>'Contrato finiquitado','hasta'=>'2026-12-05','finiquitado'=>true]);
        $owner=new User(['email'=>'bmachero@saep.cl','activo'=>true]);$owner->id=4;
        $response=$this->actingAs($owner)->get('/mi-revision-personal?vigencia=renovacion&export=csv')->assertOk();
        $this->assertStringContainsString('Renovación semanal EST',$response->streamedContent());
        $this->assertStringNotContainsString('Contrato abierto',$response->streamedContent());
        $this->assertStringNotContainsString('Contrato finiquitado',$response->streamedContent());
    }

    public function test_talana_active_is_separate_from_non_terminated_eligibility_and_unknown_is_not_false(): void
    {
        $this->worker('20059709-5',['hasta'=>'2026-12-05','activo_talana'=>false,'estado_talana_leido_en'=>now()]);
        $this->worker('11111111-1',['activo_talana'=>null]);
        $this->worker('22222222-2',['activo_talana'=>true,'finiquitado'=>true]);
        $rows=app(PersonnelReviewService::class)->rows()->keyBy('key');
        $this->assertTrue($rows['200597095']['vigente']);
        $this->assertFalse($rows['200597095']['talana_active']);
        $this->assertFalse($rows['200597095']['talana_terminated']);
        $this->assertNull($rows['111111111']['talana_active']);
        $this->assertTrue($rows['222222222']['talana_active']);
        $this->assertTrue($rows['222222222']['talana_terminated']);
        $this->assertFalse($rows['222222222']['vigente']);
        $owner=new User(['email'=>'bmachero@saep.cl','activo'=>true]);$owner->id=4;
        $csv=$this->actingAs($owner)->get('/mi-revision-personal?talana=inactive&export=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('20059709-5',$csv);
        $this->assertStringNotContainsString('11111111-1',$csv);
    }

    public function test_selected_sync_is_validated_owner_only_and_deduplicates_pending_requests(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->worker('20059709-5',['hasta'=>'2026-12-05']);
        $this->worker('11111111-1',['finiquitado'=>true]);
        $owner=new User(['email'=>'bmachero@saep.cl','activo'=>true]);$owner->id=4;$this->actingAs($owner);
        Bus::fake();
        $this->post('/mi-revision-personal/sincronizar-seleccionados',['ruts'=>[]])->assertSessionHasErrors('ruts');
        $this->post('/mi-revision-personal/sincronizar-seleccionados',['ruts'=>['111111111']])->assertSessionHasErrors('ruts');
        $this->post('/mi-revision-personal/sincronizar-seleccionados',['ruts'=>['200597095']])->assertRedirect()->assertSessionHas('selection_queued',true);
        $this->assertDatabaseCount('personnel_selection_batches',1);
        $batch=DB::table('personnel_selection_batches')->first();
        $this->assertSame(['200597095'],json_decode($batch->requested_ruts,true));
        $this->post('/mi-revision-personal/sincronizar-seleccionados',['ruts'=>['200597095']])->assertRedirect()->assertSessionHas('warning');
        $this->assertDatabaseCount('personnel_selection_batches',1);
        Bus::assertDispatchedTimes(\App\Jobs\SyncSelectedPersonnel::class,1);
    }

    public function test_batch_result_is_confirmed_against_remote_data_and_is_not_executed_twice(): void
    {
        $id=(string)\Illuminate\Support\Str::uuid();
        DB::table('personnel_selection_batches')->insert(['id'=>$id,'requested_by'=>4,'list_id'=>'501626','status'=>'queued','requested_ruts'=>json_encode(['200597095']),'created_at'=>now(),'updated_at'=>now()]);
        $payload=['label'=>'20059709-5','properties'=>['name'=>'Fabiola']];
        $projection=collect(['200597095'=>['persona'=>['nombre_completo'=>'Fabiola'],'payload'=>$payload]]);
        $sync=Mockery::mock(TalanaKizeoPersonalSyncService::class);
        $sync->shouldReceive('reviewProjection')->once()->with(null)->andReturn($projection);
        $sync->shouldReceive('synchronize')->once()->with(false,1,false,['200597095'])->andReturn(['outcomes'=>['200597095'=>'created']]);
        $sync->shouldReceive('reviewProjection')->once()->with(['definition'=>true])->andReturn($projection);
        $item=['id'=>'confirmed']+$payload;
        $sync->shouldReceive('reviewPayloadMatches')->once()->with($item,$payload)->andReturn(true);
        $kizeo=Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getListDefinition')->once()->with('501626')->andReturn(['definition'=>true]);
        $kizeo->shouldReceive('getListItems')->once()->with('501626',true)->andReturn([$item]);
        $review=Mockery::mock(PersonnelReviewService::class);
        $review->shouldReceive('storeObservation')->once()->with('501626',['definition'=>true],[$item]);
        $job=new \App\Jobs\SyncSelectedPersonnel($id);$job->handle($sync,$kizeo,$review);$job->handle($sync,$kizeo,$review);
        $batch=DB::table('personnel_selection_batches')->where('id',$id)->first();
        $this->assertSame('completed',$batch->status);
        $results=json_decode($batch->results,true);
        $this->assertSame('success',$results[0]['status']);$this->assertSame('confirmed',$results[0]['item_id']);
    }

    public function test_presence_filter_uses_real_presence_not_local_eligibility(): void
    {
        $this->worker('20059709-5');$this->worker('11111111-1');
        $this->snapshot([['id'=>'one','label'=>'20059709-5','properties'=>[]]]);
        $owner=new User(['email'=>'bmachero@saep.cl','activo'=>true]);$owner->id=4;$this->actingAs($owner);
        $csv=$this->get('/mi-revision-personal?presencia=absent&export=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('11111111-1',$csv);$this->assertStringNotContainsString('20059709-5',$csv);
    }

    public function test_batch_does_not_report_success_when_remote_verification_fails(): void
    {
        $id=(string)\Illuminate\Support\Str::uuid();
        DB::table('personnel_selection_batches')->insert(['id'=>$id,'requested_by'=>4,'list_id'=>'501626','status'=>'queued','requested_ruts'=>json_encode(['200597095']),'created_at'=>now(),'updated_at'=>now()]);
        $projection=collect(['200597095'=>['persona'=>['nombre_completo'=>'Fabiola'],'payload'=>['label'=>'20059709-5']]]);
        $sync=Mockery::mock(TalanaKizeoPersonalSyncService::class);
        $sync->shouldReceive('reviewProjection')->with(null)->once()->andReturn($projection);
        $sync->shouldReceive('synchronize')->once()->andReturn(['outcomes'=>['200597095'=>'created']]);
        $sync->shouldReceive('reviewProjection')->with([])->once()->andReturn($projection);
        $sync->shouldNotReceive('reviewPayloadMatches');
        $kizeo=Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getListDefinition')->once()->andReturn([]);
        $kizeo->shouldReceive('getListItems')->once()->andReturn([]);
        $review=Mockery::mock(PersonnelReviewService::class);
        $review->shouldReceive('storeObservation')->once();
        (new \App\Jobs\SyncSelectedPersonnel($id))->handle($sync,$kizeo,$review);
        $batch=DB::table('personnel_selection_batches')->where('id',$id)->first();
        $this->assertSame('partial',$batch->status);
        $result=json_decode($batch->results,true)[0];
        $this->assertSame('error',$result['status']);$this->assertNull($result['item_id']);
    }

    public function test_sync_cycle_success_records_time_and_requests_observation(): void
    {
        Bus::fake();
        $sync = Mockery::mock(TalanaKizeoPersonalSyncService::class);
        $sync->shouldReceive('synchronize')->once()->andReturn([
            'dryRun' => false, 'listId' => '501626', 'total' => 1, 'created' => 1, 'updated' => 0, 'removed' => 0,
            'unchanged' => 0, 'duplicates' => 0, 'stale' => 0, 'removalSafety' => null, 'deferred' => 0, 'orphans' => [], 'errors' => [],
        ]);
        $this->app->instance(TalanaKizeoPersonalSyncService::class, $sync);
        $this->artisan('kizeo:sync-personal-talana')->assertSuccessful();
        $this->assertDatabaseHas('talana_kizeo_sync_runs', ['status' => 'completed']);
        $this->assertNotNull(DB::table('talana_kizeo_sync_runs')->first()->finished_at);
        Bus::assertDispatched(RefreshPersonnelReview::class);
    }
}
