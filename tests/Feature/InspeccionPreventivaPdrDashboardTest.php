<?php

namespace Tests\Feature;

use App\Mail\InspeccionPreventivaPdrReporteMail;
use App\Models\ConsentimientoDatos;
use App\Models\InspeccionPreventivaPdr;
use App\Models\Rol;
use App\Models\User;
use App\Services\InspeccionPreventivaPdrAnalyticsService;
use App\Services\InspeccionPreventivaPdrSyncService;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\OneDriveService;
use App\Support\PrivacyPolicy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class InspeccionPreventivaPdrDashboardTest extends TestCase
{
    use DatabaseTransactions;

    private const CENTER_ID = 'a2fd456d-4bbd-4cd6-a76c-1f38b2d7fa39';

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_sync_flattens_conditions_evidence_and_corrective_measures(): void
    {
        InspeccionPreventivaPdr::query()->delete();
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getFormData')->once()->with('973787', false)->andReturn([
            ['id' => 'inspection-1', 'record_number' => '321', 'create_time' => '2026-07-21 08:00:00'],
        ]);
        $kizeo->shouldReceive('getRecord')->once()->with('973787', 'inspection-1')->andReturn($this->record());

        $summary = $this->syncService($kizeo)->sync();
        $inspection = InspeccionPreventivaPdr::where('kizeo_data_id', 'inspection-1')->firstOrFail();

        $this->assertSame(1, $summary['created']);
        $this->assertSame(0, $summary['failed']);
        $this->assertSame('CCU RENCA', $inspection->centro);
        $this->assertSame('Flavio Liguen', $inspection->inspector_nombre);
        $this->assertSame(2, $inspection->condiciones_count);
        $this->assertSame(3, $inspection->evidencias_count);
        $this->assertSame(2, $inspection->medidas_count);
        $this->assertSame('|Inmediata|Semanal|', $inspection->frecuencias_text);
        $this->assertSame('|Durante el día|Durante la semana|', $inspection->verificaciones_text);
    }

    public function test_repairs_catalog_labels_and_inspector_references_without_changing_metrics(): void
    {
        $this->createInspection(self::CENTER_ID, '', 'Inmediata', '2026-12-19', 7, 2);
        $inspection = InspeccionPreventivaPdr::where('centro', self::CENTER_ID)->firstOrFail();
        $analytics = new InspeccionPreventivaPdrAnalyticsService();

        $this->assertNull($inspection->centro);
        $this->assertNotContains(self::CENTER_ID, $analytics->getFilterOptions()['centros']);

        $record = $this->record();
        $record['fields'] = array_replace($record['fields'], [
            'centro_de_distribucion' => ['type' => 'select', 'value' => self::CENTER_ID],
            'cd' => ['type' => 'reference', 'value' => 'CCU SUR', 'hidden' => 'true'],
            'atributo' => ['value' => 'Inspectora nueva', 'hidden' => 'false'],
            'atributo1' => ['value' => 'Jefa de turno'],
            'inspeccion_efectuada_por_' => ['value' => 'Nombre anterior', 'hidden' => 'true'],
            'nombre' => ['value' => 'Segundo inspector'],
            'cargo' => ['value' => 'Supervisor'],
        ]);

        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getRecord')->once()->with('973787', $inspection->kizeo_data_id)->andReturn($record);
        $kizeo->shouldReceive('rawGet')->once()->with('forms/973787', 20)->andReturn(['form' => ['fields' => [
            'centro_de_distribucion' => ['type' => 'select', 'list_id' => '507253', 'list_is_advanced' => true],
        ]]]);
        $kizeo->shouldReceive('getListItems')->once()->with('507253', false)->andReturn([
            ['id' => self::CENTER_ID, 'label' => 'CCU SUR SUB'],
        ]);

        $result = $this->syncService($kizeo)->repairLabels(20);
        $inspection->refresh();

        $this->assertSame(1, $result['updated']);
        $this->assertSame('CCU SUR SUB', $inspection->centro);
        $this->assertSame('Inspectora nueva', $inspection->inspector_nombre);
        $this->assertSame('Jefa de turno', $inspection->inspector_cargo);
        $this->assertSame('Segundo inspector', $inspection->inspector_secundario_nombre);
        $this->assertSame('Supervisor', $inspection->inspector_secundario_cargo);
        $this->assertSame(7, $inspection->condiciones_count);
        $this->assertSame(2, $inspection->medidas_count);
        $this->assertSame(['CCU SUR SUB' => 1], $analytics->getFilteredAnalytics(['centro' => 'CCU SUR SUB'])['centros']);
    }

    private function syncService(KizeoService $kizeo): InspeccionPreventivaPdrSyncService
    {
        return new InspeccionPreventivaPdrSyncService($kizeo, new KizeoAutomationService($kizeo, Mockery::mock(OneDriveService::class)));
    }

    public function test_analytics_filters_by_inspector_and_measure_frequency(): void
    {
        InspeccionPreventivaPdr::query()->delete();
        $this->createInspection('CCU RENCA', 'Flavio Liguen', 'Inmediata', '2026-07-08', 2, 2);
        $this->createInspection('CCU RENCA', 'Otro Inspector', 'Semanal', '2026-07-09', 1, 1);
        $this->createInspection('CCU MODELO', 'Flavio Liguen', 'Inmediata', '2026-07-10', 3, 1);

        $analytics = (new InspeccionPreventivaPdrAnalyticsService())->getFilteredAnalytics([
            'centro' => 'CCU RENCA', 'inspector_nombre' => 'Flavio Liguen', 'frecuencia' => 'Inmediata',
        ]);

        $this->assertSame(1, $analytics['total']);
        $this->assertSame(2, $analytics['condiciones']);
        $this->assertSame(2, $analytics['medidas']);
        $this->assertSame(2, $analytics['inmediatas']);
        $this->assertSame(['CCU RENCA' => 1], $analytics['centros']);
        $this->assertSame(['Flavio Liguen · Prevencionista' => 1], $analytics['inspectores_cargo']);
        $this->assertSame(['Miércoles' => 1], $analytics['dias_inspeccion']);
        $this->assertContains('Inmediata', $analytics['filter_options']['frecuencias']);
    }

    public function test_refresh_keeps_the_saved_center_when_kizeo_only_returns_an_unresolved_uuid(): void
    {
        $inspection = InspeccionPreventivaPdr::create(['kizeo_data_id' => 'inspection-1', 'centro' => 'CCU SUR SUB']);
        $record = $this->record();
        $record['fields']['centro_de_distribucion'] = ['type' => 'select', 'value' => self::CENTER_ID];

        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('getFormData')->once()->with('973787', true)->andReturn([['id' => 'inspection-1']]);
        $kizeo->shouldReceive('getRecord')->once()->with('973787', 'inspection-1')->andReturn($record);
        $labels = Mockery::mock(KizeoAutomationService::class);
        $labels->shouldReceive('fieldDisplayValue')->once()->andReturn(self::CENTER_ID);

        $result = (new InspeccionPreventivaPdrSyncService($kizeo, $labels))->sync(1, true);

        $this->assertSame(1, $result['updated']);
        $this->assertSame('CCU SUR SUB', $inspection->fresh()->centro);
        $this->assertSame(2, $inspection->fresh()->medidas_count);
    }

    public function test_historical_measure_detail_preserves_no_action_entries_and_filters_each_line(): void
    {
        $inspection = InspeccionPreventivaPdr::create([
            'kizeo_data_id' => 'old-record', 'fecha_inspeccion' => '2026-12-19',
            'centro' => 'CCU RENCA', 'hora_inspeccion' => '14:30', 'objetivo' => 'Insp. Planeada.',
            'condiciones_count' => 2, 'medidas_count' => 3,
        ]);
        $field = fn (string $value) => ['values' => [['value' => $value]]];
        $measure = fn ($description, $frequency, $verification, $name) => [
            'medidas_correctivas_preventiv' => $field($description),
            'frecuencia' => $field($frequency),
            'verificacion' => $field($verification),
            'responsable_de_ejecucion' => $field($name),
        ];
        $kizeo = Mockery::mock(KizeoService::class);
        $kizeo->shouldReceive('rawPost')->once()->withArgs(fn ($endpoint, $params) =>
            $endpoint === 'forms/973787/data/advanced?format=basic'
            && $params['filters'][0]['components'][0]['val'] === 'old-record'
        )->andReturn(['data' => [['id' => 'old-record', 'fields' => [
            'participo_otra_persona_en_la' => $field('Sí'),
            'inspeccion1' => ['values' => [
                ['descripcion_de_la_accion_o_co' => $field('Sin novedad.')],
                ['descripcion_de_la_accion_o_co' => $field('Material en vía de tránsito'), 'registro_fotografico_en_cas' => $field('foto.jpg')],
            ]],
            'medidas_correctivas_y_o_p1' => ['values' => [
                $measure('Despejar pasillo', 'Semanal', 'Durante la semana', 'Equipo A'),
                $measure('Revisar luz', 'Mensual', 'Durante el mes', 'Equipo B'),
                $measure('Ninguna', 'Semanal', 'Durante el mes', 'Equipo C'),
            ]],
        ]]]]);

        $analytics = new InspeccionPreventivaPdrAnalyticsService();
        $this->assertSame(1, $analytics->getFilteredAnalytics()['detalle_pendiente']);
        $this->assertSame(['updated' => 1, 'failed' => 0, 'remaining' => 0], $this->syncService($kizeo)->backfillDetail(5));
        $inspection->refresh();

        $this->assertSame(1, $inspection->condiciones_count);
        $this->assertStringContainsString('Sin novedad.', $inspection->condiciones_resumen);
        $this->assertSame(2, $inspection->medidas_count);
        $this->assertCount(3, $inspection->detalle_medidas);
        $this->assertFalse($inspection->detalle_medidas[2]['aplica']);
        $this->assertTrue($inspection->acompanada);

        $weekly = $analytics->getFilteredRecords(['frecuencia' => 'Semanal']);
        $this->assertSame(['Despejar pasillo'], array_column($weekly->sole()->detalle_medidas, 'descripcion'));
        $this->assertSame(1, $analytics->getFilteredAnalytics(['frecuencia' => 'Semanal'])['medidas']);
        $this->assertSame(0, $analytics->getFilteredAnalytics(['frecuencia' => 'Semanal', 'verificacion' => 'Durante el mes'])['total']);
        $unfiltered = $analytics->getFilteredAnalytics();
        $this->assertSame(['con' => 1, 'sin' => 0, 'porcentaje' => 100.0], $unfiltered['cobertura_fotografica']);
        $this->assertSame(1, $unfiltered['planificacion_centros']['CCU RENCA']['planeadas']);
        $this->assertSame(1, $unfiltered['franjas_horarias']['tramos']['12:00–17:59']);
        $this->assertSame(['Equipo A' => 1, 'Equipo B' => 1], $unfiltered['responsables_medida']);
    }

    public function test_trend_uses_days_for_a_month_and_months_for_a_longer_range(): void
    {
        $this->createInspection('CCU RENCA', 'Inspectora', 'Inmediata', '2026-12-02', 2, 1);
        $this->createInspection('CCU RENCA', 'Inspectora', 'Semanal', '2026-12-02', 1, 2);
        $this->createInspection('CCU MODELO', 'Inspectora', 'Semanal', '2026-12-04', 4, 1);
        $this->createInspection('CCU RENCA', 'Inspectora', 'Semanal', '2026-11-30', 1, 1);

        $analytics = new InspeccionPreventivaPdrAnalyticsService();
        $daily = $analytics->getFilteredAnalytics([
            'fecha_desde' => '2026-12-01', 'fecha_hasta' => '2026-12-31', 'centro' => 'CCU RENCA',
        ])['evolucion'];

        $this->assertTrue($daily['por_dia']);
        $this->assertCount(31, $daily['puntos']);
        $this->assertSame([
            ['fecha' => '2026-12-01', 'inspecciones' => 0, 'condiciones' => 0, 'medidas' => 0],
            ['fecha' => '2026-12-02', 'inspecciones' => 2, 'condiciones' => 3, 'medidas' => 3],
            ['fecha' => '2026-12-03', 'inspecciones' => 0, 'condiciones' => 0, 'medidas' => 0],
        ], array_slice($daily['puntos'], 0, 3));
        $this->assertSame(2, array_sum(array_column($daily['puntos'], 'inspecciones')));

        $monthly = $analytics->getFilteredAnalytics([
            'fecha_desde' => '2026-11-30', 'fecha_hasta' => '2026-12-31', 'centro' => 'CCU RENCA',
        ])['evolucion'];
        $this->assertSame(['por_dia' => false, 'puntos' => [
            ['fecha' => '2026-11', 'inspecciones' => 1, 'condiciones' => 1, 'medidas' => 1],
            ['fecha' => '2026-12', 'inspecciones' => 2, 'condiciones' => 3, 'medidas' => 3],
        ]], $monthly);
    }

    public function test_report_is_branded_and_current_user_receives_only_own_report(): void
    {
        InspeccionPreventivaPdr::query()->delete();
        $this->createInspection('CCU RENCA', 'Flavio Liguen', 'Inmediata', '2026-07-08', 2, 2);
        $analytics = new InspeccionPreventivaPdrAnalyticsService();
        $filters = ['fecha_desde' => '2026-07-01', 'fecha_hasta' => '2026-07-31'];
        $mail = new InspeccionPreventivaPdrReporteMail(
            $analytics->getFilteredAnalytics($filters), $analytics->getFilteredRecords($filters), $filters,
            'https://saep.bmachero.com/inspecciones-preventivas', 'Usuario de prueba', false,
        );
        $this->assertStringContainsString('Logo_Saep_email.png', $mail->render());
        $this->assertStringContainsString('Inspecciones Preventivas', $mail->render());

        $user = $this->createSuperAdminUser();
        Mail::fake();
        $this->actingAs($user)->post(route('pdr-inspecciones-dashboard.email-self'), $filters)
            ->assertRedirect()->assertSessionHas('success');
        Mail::assertSent(InspeccionPreventivaPdrReporteMail::class, fn ($sent) => $sent->hasTo($user->email) && $sent->analytics['total'] === 1);
    }

    private function record(): array
    {
        return [
            'id' => 'inspection-1', 'record_number' => '321', 'create_time' => '2026-07-21 08:00:00',
            'fields' => [
                'centro_de_distribucion' => ['value' => 'CCU RENCA'], 'fecha_' => ['value' => '2026-07-21'], 'hora_' => ['value' => '19:34'],
                'responsable_area_' => ['value' => 'Francisco Cabezas'], 'inspeccion_efectuada_por_' => ['value' => 'Flavio Liguen'],
                'cargo_' => ['value' => 'Prevencionista'], 'areas_inspeccionadas_' => ['value' => 'Retorno fletero'], 'objetivo_1' => ['value' => 'Insp. Planeada.'],
                'inspeccion1' => ['value' => [
                    ['descripcion_de_la_accion_o_co' => ['value' => 'Desorden en zona de retorno'], 'registro_fotografico_en_cas' => ['value' => 'photo-a,photo-b']],
                    ['descripcion_de_la_accion_o_co' => ['value' => 'Señalética deteriorada'], 'registro_fotografico_en_cas' => ['value' => 'photo-c']],
                ]],
                'medidas_correctivas_y_o_p1' => ['value' => [
                    ['medidas_correctivas_preventiv' => ['value' => 'Ordenar la zona'], 'frecuencia' => ['value' => 'Inmediata'], 'responsable_de_ejecucion' => ['value' => 'Francisco Cabezas'], 'verificacion' => ['value' => 'Durante el día']],
                    ['medidas_correctivas_preventiv' => ['value' => 'Revisar señalética'], 'frecuencia' => ['value' => 'Semanal'], 'responsable_de_ejecucion' => ['value' => 'Mantención'], 'verificacion' => ['value' => 'Durante la semana']],
                ]],
            ],
        ];
    }

    private function createInspection(string $center, string $inspector, string $frequency, string $date, int $conditions, int $measures): void
    {
        InspeccionPreventivaPdr::create([
            'kizeo_data_id' => uniqid('inspection-'), 'fecha_inspeccion' => $date, 'centro' => $center,
            'inspector_nombre' => $inspector, 'inspector_cargo' => 'Prevencionista', 'area_inspeccionada' => 'Bodega picking', 'objetivo' => 'Insp. Planeada.',
            'condiciones_count' => $conditions, 'evidencias_count' => 1, 'synced_at' => now(),
            ...InspeccionPreventivaPdr::resumenDeMedidas(array_fill(0, $measures, [
                'descripcion' => 'Ordenar el sector', 'aplica' => true, 'frecuencia' => $frequency,
                'verificacion' => 'Durante el día', 'responsable' => 'Operaciones',
            ])),
        ]);
    }

    private function createSuperAdminUser(): User
    {
        $role = Rol::firstOrCreate(['codigo' => 'SUPER_ADMIN'], ['nombre' => 'Super Administrador', 'puede_crear_forms' => true, 'puede_aprobar' => true, 'puede_ver_dashboard' => true, 'puede_admin_usuarios' => true]);
        $user = User::create(['name' => 'Super Admin Inspecciones Test', 'email' => 'inspection-superadmin-' . uniqid() . '@saep.local', 'rol_id' => $role->id, 'password' => Hash::make('Saep2026!'), 'activo' => true, 'acepta_politica_datos' => true, 'fecha_aceptacion_politica' => now(), 'must_change_password' => false]);
        ConsentimientoDatos::create(['user_id' => $user->id, 'version_politica' => PrivacyPolicy::VERSION, 'texto_aceptado' => PrivacyPolicy::internalConsentText(), 'ip_address' => '127.0.0.1', 'user_agent' => 'Feature test', 'fecha_aceptacion' => now(), 'vigente' => true]);
        return $user;
    }
}
