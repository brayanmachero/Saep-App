<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\VerificarConsentimientoDatos;
use App\Models\ArchivoAdjunto;
use App\Models\CentroCosto;
use App\Models\ConsentimientoDatos;
use App\Models\DescargaContenedor;
use App\Models\DescargaContenedorCarga;
use App\Services\Contenedores\ConciliacionProforma;
use App\Models\DescargaContenedorTarifa;
use App\Models\Modulo;
use App\Models\Rol;
use App\Models\TalanaTrabajador;
use App\Models\User;
use App\Support\PrivacyPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DescargaContenedorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerificarConsentimientoDatos::class,
            ForcePasswordChange::class,
        ]);

        Modulo::updateOrCreate(
            ['slug' => 'descarga_contenedores'],
            [
                'nombre' => 'Contenedores',
                'descripcion' => 'Registro operativo, carga rápida y participantes por descarga.',
                'icono' => 'bi-box-seam-fill',
                'grupo' => 'Operaciones',
                'orden' => 18,
                'activo' => true,
            ]
        );
    }

    public function test_manual_store_uses_login_supervisor_talana_workers_and_percentage_payment(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Contenedores QA');
        $tarifa = $this->createTarifa('CNTQA01', 75000, 36000);
        $workerA = $this->createTalanaWorker('Trabajador Talana A', $centro);
        $workerB = $this->createTalanaWorker('Trabajador Talana B', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Contenedores QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-QA-001',
                'tarifa_id' => $tarifa->id,
                'fact_codigo' => 'CNT000',
                'participantes_json' => json_encode([
                    ['id' => $workerA->id, 'porcentaje' => 60],
                    ['id' => $workerB->id, 'porcentaje' => 40],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-QA-001')->firstOrFail();

        $this->assertSame($user->id, $descarga->supervisor_id);
        $this->assertSame('borrador', $descarga->estado);
        $this->assertNull($descarga->validado_at);
        $this->assertSame($tarifa->id, $descarga->tarifa_id);
        $this->assertSame($tarifa->codigo, $descarga->fact_codigo);
        $this->assertSame('WM', $descarga->tarifa_cliente_snapshot);
        $this->assertSame('CONTENEDOR QA', $descarga->tarifa_proceso_snapshot);
        $this->assertEquals(75000.0, (float) $descarga->costo_unitario_snapshot);
        $this->assertEquals(36000.0, (float) $descarga->pago_colaborador_snapshot);

        $participantes = $descarga->participantes()->orderBy('id')->get();

        $this->assertCount(2, $participantes);
        $this->assertTrue($participantes->every(fn ($p) => $p->user_id === null));
        $this->assertEqualsCanonicalizing(
            [$workerA->id, $workerB->id],
            $participantes->pluck('talana_trabajador_id')->all()
        );

        $byWorker = $participantes->keyBy('talana_trabajador_id');
        $this->assertEquals(60.0, (float) $byWorker[$workerA->id]->porcentaje_participacion);
        $this->assertEquals(40.0, (float) $byWorker[$workerB->id]->porcentaje_participacion);
        $this->assertEquals(21600.0, (float) $byWorker[$workerA->id]->monto_calculado);
        $this->assertEquals(14400.0, (float) $byWorker[$workerB->id]->monto_calculado);

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descarga))
            ->assertRedirect()
            ->assertSessionHas('success');

        $descarga->refresh();

        $this->assertSame('validado', $descarga->estado);
        $this->assertSame($user->id, $descarga->validado_por);
        $this->assertNotNull($descarga->validado_at);

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.volver-borrador', $descarga))
            ->assertRedirect()
            ->assertSessionHas('success');

        $descarga->refresh();

        $this->assertSame('borrador', $descarga->estado);
        $this->assertNull($descarga->validado_por);
        $this->assertNull($descarga->validado_at);
    }

    public function test_capture_user_can_attach_private_photo_evidence_on_store(): void
    {
        Storage::fake('local');

        $capturador = $this->createContainerModuleUser(false);
        $centro = $this->createCentroCosto('CD Evidencia QA');
        $tarifa = $this->createTarifa('CNTEVID', 75000, 36000, 'EVIDENCIA QA');
        $worker = $this->createTalanaWorker('Trabajador Evidencia QA', $centro);
        $foto = UploadedFile::fake()->image('evidencia-descarga.jpg', 900, 700)->size(640);

        $this->actingAs($capturador)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Evidencia QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-EVID-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
                'evidencias' => [$foto],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-EVID-001')->firstOrFail();
        $evidencia = ArchivoAdjunto::where('entidad_tipo', 'descarga_contenedor')
            ->where('entidad_id', $descarga->id)
            ->firstOrFail();

        $this->assertSame('evidencia-descarga.jpg', $evidencia->nombre_original);
        $this->assertSame($capturador->id, $evidencia->subido_por);
        Storage::disk('local')->assertExists($evidencia->ruta);

        $this->actingAs($capturador)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('descarga.evidencias.0.nombre', 'evidencia-descarga.jpg');

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.evidencias.ver', $evidencia))
            ->assertOk();

        $sinModuloRole = Rol::firstOrCreate(
            ['codigo' => 'SIN_CONTENEDORES'],
            ['nombre' => 'Sin Contenedores']
        );
        $sinModulo = User::create([
            'name' => 'Usuario Sin Contenedores',
            'email' => 'sin-contenedores-' . uniqid() . '@saep.local',
            'rol_id' => $sinModuloRole->id,
            'password' => Hash::make('Saep2026!'),
            'activo' => true,
            'acepta_politica_datos' => true,
            'fecha_aceptacion_politica' => now(),
        ]);

        $this->actingAs($sinModulo)
            ->get(route('archivos.descargar', $evidencia))
            ->assertForbidden();

        $this->actingAs($capturador)
            ->delete(route('descarga-contenedores.evidencias.destroy', [$descarga, $evidencia]))
            ->assertRedirect();

        Storage::disk('local')->assertMissing($evidencia->ruta);
        $this->assertDatabaseMissing('archivos_adjuntos', ['id' => $evidencia->id]);
    }

    public function test_capture_user_can_edit_only_own_draft_without_status_actions(): void
    {
        $admin = $this->createSuperAdminUser();
        $capturador = $this->createContainerModuleUser(false);
        $otroCapturador = $this->createContainerModuleUser(false, 'CONTENEDORES_CAPTURADOR_ALT', 'Capturador Contenedores Alt');
        $centro = $this->createCentroCosto('LTS Capturador Edicion QA');
        $tarifa = $this->createTarifa('CNTCAPEDIT', 75000, 36000, 'CAPTURADOR EDICION QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Capturador Edicion QA', $centro);

        $this->actingAs($capturador)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'LTS Capturador Edicion QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-CAP-EDIT-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descargaPropia = DescargaContenedor::where('contenedor', 'CONT-CAP-EDIT-001')->firstOrFail();

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('Completar mi borrador', false)
            ->assertDontSee('Validar registro');

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.show', $descargaPropia))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descargaPropia->id,
                'modo' => 'detail',
            ]));

        $this->actingAs($capturador)
            ->getJson(route('descarga-contenedores.panel', $descargaPropia))
            ->assertOk()
            ->assertJsonPath('can_edit', true);

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.edit', $descargaPropia))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descargaPropia->id,
                'modo' => 'edit',
            ]));

        $this->actingAs($capturador)
            ->put(route('descarga-contenedores.update', $descargaPropia), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'LTS Capturador Edicion QA',
                'fecha' => '2026-07-03',
                'contenedor' => 'CONT-CAP-EDIT-002',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descargaPropia->refresh();
        $this->assertSame('CONT-CAP-EDIT-002', $descargaPropia->contenedor);
        $this->assertSame('borrador', $descargaPropia->estado);

        $this->actingAs($otroCapturador)
            ->get(route('descarga-contenedores.edit', $descargaPropia))
            ->assertForbidden();

        $descargaPropia->update([
            'estado' => 'validado',
            'validado_por' => $admin->id,
            'validado_at' => now(),
        ]);

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.edit', $descargaPropia))
            ->assertForbidden();
    }

    public function test_edit_form_keeps_existing_center_tariff_and_workers_outside_current_selector_scope(): void
    {
        $capturador = $this->createContainerModuleUser(false);
        $centro = $this->createCentroCosto('Centro Externo Selector QA');
        $tarifa = $this->createTarifa('CNTEXTERNO', 75000, 36000, 'EXTERNO SELECTOR QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Externo Selector', $centro, [
            'cargo_nombre' => 'Cargo Fuera Filtro QA',
            'centro_costo_nombre' => 'Centro Externo Selector QA',
        ]);

        $descarga = DescargaContenedor::create([
            'estado' => 'borrador',
            'origen' => 'manual',
            'operacion' => 'Walmart',
            'centro_costo_id' => $centro->id,
            'bodega' => $centro->nombre,
            'fecha' => '2026-07-02',
            'contenedor' => 'CONT-EXTERNO-SELECTOR-001',
            'tarifa_id' => $tarifa->id,
            'fact_codigo' => $tarifa->codigo,
            'tarifa_cliente_snapshot' => $tarifa->cliente,
            'tarifa_proceso_snapshot' => $tarifa->proceso,
            'costo_unitario_snapshot' => $tarifa->costo_unitario,
            'pago_colaborador_snapshot' => $tarifa->pago_colaborador,
            'creado_por' => $capturador->id,
            'supervisor_id' => $capturador->id,
        ]);

        $descarga->participantes()->create([
            'talana_trabajador_id' => $worker->id,
            'nombre_snapshot' => $worker->nombre_completo ?: $worker->nombre,
            'rut_snapshot' => $worker->rut,
            'cargo_snapshot' => $worker->cargo_nombre,
            'centro_costo_id_snapshot' => $centro->id,
            'centro_costo_snapshot' => $centro->nombre,
            'rol_en_descarga' => 'descargador',
            'porcentaje_participacion' => 100,
            'monto_calculado' => 36000,
        ]);

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.edit', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'edit',
            ]));

        $this->actingAs($capturador)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('descarga.fact_codigo', 'CNTEXTERNO')
            ->assertJsonPath('descarga.participantes.0.nombre', 'Trabajador Externo Selector QA');

        $this->actingAs($capturador)
            ->put(route('descarga-contenedores.update', $descarga), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => $centro->nombre,
                'fecha' => '2026-07-03',
                'contenedor' => 'CONT-EXTERNO-SELECTOR-002',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([
                    ['id' => $worker->id, 'porcentaje' => 100],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga->refresh();
        $this->assertSame('CONT-EXTERNO-SELECTOR-002', $descarga->contenedor);
        $this->assertSame(1, $descarga->participantes()->count());
        $this->assertSame($worker->id, $descarga->participantes()->first()->talana_trabajador_id);
    }

    public function test_tariff_changes_do_not_rewrite_existing_descarga_snapshots(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Snapshot QA');
        $tarifa = $this->createTarifa('CNTSNAP', 50000, 25000, 'PROCESO ORIGINAL');
        $worker = $this->createTalanaWorker('Trabajador Snapshot', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'borrador',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Snapshot QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-SNAPSHOT-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-SNAPSHOT-001')->firstOrFail();

        $this->actingAs($user)
            ->put(route('descarga-contenedores.tarifas.update', $tarifa), [
                'cliente' => 'WM',
                'codigo' => 'CNTSNAP',
                'proceso' => 'PROCESO MODIFICADO',
                'costo_unitario' => 99000,
                'pago_colaborador' => 49000,
                'requiere_revision' => 0,
                'activo' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga->refresh();

        $this->assertSame('PROCESO ORIGINAL', $descarga->tarifa_proceso_snapshot);
        $this->assertEquals(50000.0, (float) $descarga->costo_unitario_snapshot);
        $this->assertEquals(25000.0, (float) $descarga->pago_colaborador_snapshot);
    }

    public function test_bulk_store_distributes_equal_percentages_for_talana_team(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Bulk QA');
        $tarifa = $this->createTarifa('CNTBULK', 60000, 30000, 'BULK QA');
        $workers = collect([
            $this->createTalanaWorker('Trabajador Bulk A', $centro),
            $this->createTalanaWorker('Trabajador Bulk B', $centro),
            $this->createTalanaWorker('Trabajador Bulk C', $centro),
        ]);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga bulk QA',
                'registros_json' => json_encode([[
                    'estado' => 'validado',
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Bulk QA',
                    'fecha' => '02/07/2026',
                    'contenedor' => 'CONT-BULK-001',
                    'fact_codigo' => $tarifa->codigo,
                    'participantes' => $workers->pluck('id')->all(),
                ]]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-BULK-001')->firstOrFail();
        $participantes = $descarga->participantes()->orderBy('id')->get();

        $this->assertSame($tarifa->id, $descarga->tarifa_id);
        $this->assertSame($tarifa->codigo, $descarga->fact_codigo);
        $this->assertCount(3, $participantes);
        $this->assertSame([33.33, 33.33, 33.33], $participantes->map(fn ($p) => (float) $p->porcentaje_participacion)->all());
        $this->assertSame([10000.0, 10000.0, 10000.0], $participantes->map(fn ($p) => (float) $p->monto_calculado)->all());
        $this->assertEquals(99.99, round((float) $participantes->sum('porcentaje_participacion'), 2));
        $this->assertEquals(30000.0, round((float) $participantes->sum('monto_calculado'), 2));
        $this->assertTrue($descarga->listoParaValidar());
        $this->patch(route('descarga-contenedores.validar', $descarga))->assertSessionHas('success');
        $this->patch(route('descarga-contenedores.liquidar', $descarga))->assertSessionHas('success');
        $this->assertEquals(30000, $descarga->refresh()->participantes->sum('monto_calculado'));
    }

    public function test_equal_split_leaves_only_indivisible_pesos_after_validation_and_settlement(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('CD Pesos QA');
        $tarifa = $this->createTarifa('CNTPESOS', 60000, 10000);
        $team = collect(range(1, 3))->map(fn ($i) => [
            'id' => $this->createTalanaWorker("Equipo Pesos $i", $centro)->id,
            'porcentaje' => 33.33,
        ]);

        $this->post(route('descarga-contenedores.store'), [
            'operacion' => 'Walmart', 'centro_costo_id' => $centro->id, 'bodega' => $centro->nombre,
            'fecha' => '2026-12-15', 'contenedor' => 'CONT-PESOS-001',
            'tarifa_id' => $tarifa->id, 'participantes_json' => $team->toJson(),
        ])->assertSessionHasNoErrors();

        $record = DescargaContenedor::where('contenedor', 'CONT-PESOS-001')->sole();
        $this->assertEquals([3333, 3333, 3333], $record->participantes->pluck('monto_calculado')->all());
        $this->patch(route('descarga-contenedores.validar', $record))->assertSessionHas('success');
        $this->patch(route('descarga-contenedores.liquidar', $record))->assertSessionHas('success');
        $this->assertEquals(1, $record->refresh()->pago_colaborador_snapshot - $record->participantes->sum('monto_calculado'));
    }

    public function test_ia_interpretation_is_hidden_and_rejected_without_api_key(): void
    {
        config(['services.openai.key' => null, 'services.gemini.key' => null]);
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)->get(route('descarga-contenedores.carga-rapida'))
            ->assertOk()
            ->assertDontSee('id="ia-btn"', false);

        $this->actingAs($user)
            ->postJson(route('descarga-contenedores.interpretar-ia'), ['texto' => 'MSBU5332438 02/11/2026'])
            ->assertStatus(503);
    }

    public function test_ia_interpretation_returns_only_known_fields_and_marks_origin(): void
    {
        config(['services.openai.key' => 'test-key', 'descarga_contenedores.ia.provider' => 'openai']);
        \Illuminate\Support\Facades\Http::fake([
            'api.openai.com/*' => \Illuminate\Support\Facades\Http::response([
                'choices' => [['message' => ['content' => json_encode(['filas' => [
                    ['contenedor' => 'MSBU5332438', 'fecha' => '02/11/2026', 'hora_inicio_descarga' => '08:40', 'cajas' => 3875, 'campo_inventado' => 'x', 'producto' => ['no' => 'escalar']],
                    ['contenedor' => '', 'fecha' => ''],
                ]])]]],
            ]),
        ]);
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)->get(route('descarga-contenedores.carga-rapida'))->assertSee('id="ia-btn"', false);

        $filas = $this->actingAs($user)
            ->postJson(route('descarga-contenedores.interpretar-ia'), ['texto' => "Llegan hoy\nMSBU5332438 02/11 8:40 3875 cajas"])
            ->assertOk()
            ->json('filas');

        $this->assertCount(1, $filas, 'las filas vacías se descartan');
        $this->assertSame('MSBU5332438', $filas[0]['contenedor']);
        $this->assertSame('3875', $filas[0]['cajas']);
        $this->assertSame('', $filas[0]['producto']);
        $this->assertArrayNotHasKey('campo_inventado', $filas[0]);

        $this->actingAs($user)->post(route('descarga-contenedores.store-bulk'), [
            'interpretado_ia' => '1',
            'registros_json' => json_encode([$filas[0]]),
        ])->assertRedirect();
        $this->assertSame('pegado_ia', DescargaContenedorCarga::latest('id')->value('origen'));
    }

    public function test_ia_service_failure_returns_friendly_error(): void
    {
        config(['services.openai.key' => 'test-key', 'descarga_contenedores.ia.provider' => 'openai']);
        \Illuminate\Support\Facades\Http::fake(['api.openai.com/*' => \Illuminate\Support\Facades\Http::response([], 500)]);

        $this->actingAs($this->createSuperAdminUser())
            ->postJson(route('descarga-contenedores.interpretar-ia'), ['texto' => 'MSBU5332438'])
            ->assertStatus(502)
            ->assertJsonPath('message', 'No pude interpretar la programación con IA. Intenta de nuevo o ajusta la tabla.');
    }

    public function test_bulk_store_does_not_turn_a_bare_time_into_todays_date(): void
    {
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'registros_json' => json_encode([
                    ['fecha' => '8:30:00', 'contenedor' => 'HORA-COMO-FECHA'],
                    ['fecha' => '3875', 'contenedor' => 'NUMERO-COMO-FECHA'],
                    ['fecha' => '02/11/2026', 'contenedor' => 'MSBU5332438'],
                ]),
            ])
            ->assertRedirect();

        $this->assertNull(DescargaContenedor::where('contenedor', 'HORA-COMO-FECHA')->value('fecha'));
        $this->assertNull(DescargaContenedor::where('contenedor', 'NUMERO-COMO-FECHA')->value('fecha'));
        $this->assertStringStartsWith('2026-11-02', (string) DescargaContenedor::where('contenedor', 'MSBU5332438')->value('fecha'));
    }

    public function test_bulk_store_does_not_guess_duplicated_fact_code_without_tarifa_id(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Fact Duplicado QA');
        $worker = $this->createTalanaWorker('Trabajador Fact Duplicado QA', $centro);

        $this->createTarifa('CNTDUPQA', 75000, 36000, 'DUPLICADO A');
        $tarifaB = $this->createTarifa('CNTDUPQA', 95000, 46000, 'DUPLICADO B');

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga FACT duplicado QA',
                'registros_json' => json_encode([[
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Fact Duplicado QA',
                    'fecha' => '02/07/2026',
                    'contenedor' => 'CONT-DUP-001',
                    'fact_codigo' => 'CNTDUPQA',
                    'participantes' => [$worker->id],
                ]]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-DUP-001')->firstOrFail();
        $carga = DescargaContenedorCarga::where('nombre', 'Carga FACT duplicado QA')->firstOrFail();

        $this->assertNull($descarga->tarifa_id);
        $this->assertSame('CNTDUPQA', $descarga->fact_codigo);
        $this->assertNull($descarga->costo_unitario_snapshot);
        $this->assertNull($descarga->pago_colaborador_snapshot);
        $this->assertSame(1, (int) $carga->filas_con_alertas);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga FACT seleccionado QA',
                'registros_json' => json_encode([[
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Fact Duplicado QA',
                    'fecha' => '02/07/2026',
                    'contenedor' => 'CONT-DUP-002',
                    'tarifa_id' => $tarifaB->id,
                    'fact_codigo' => 'CNTDUPQA',
                    'participantes' => [$worker->id],
                ]]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descargaSeleccionada = DescargaContenedor::where('contenedor', 'CONT-DUP-002')->firstOrFail();
        $this->assertSame($tarifaB->id, $descargaSeleccionada->tarifa_id);
        $this->assertSame('DUPLICADO B', $descargaSeleccionada->tarifa_proceso_snapshot);
    }

    public function test_walmart_operation_resolves_wm_tariff_when_smu_shares_the_fact_code(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Cliente FACT QA');
        $worker = $this->createTalanaWorker('Trabajador Cliente FACT QA', $centro);
        $wm = $this->createTarifa('CNTCLIENTE', 75000, 36000, 'CONTENEDOR ESTANDAR WM');
        DescargaContenedorTarifa::create([
            'cliente' => 'SMU',
            'codigo' => 'CNTCLIENTE',
            'proceso' => 'CONTENEDOR ESTANDAR SMU',
            'costo_unitario' => 50000,
            'pago_colaborador' => 25500,
            'requiere_revision' => false,
            'activo' => true,
        ]);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga FACT por cliente QA',
                'registros_json' => json_encode([[
                    'operacion' => 'WALMART',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Cliente FACT QA',
                    'fecha' => '02/07/2026',
                    'contenedor' => 'CONT-CLIENTE-001',
                    'fact_codigo' => 'CNTCLIENTE',
                    'participantes' => [$worker->id],
                ]]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-CLIENTE-001')->firstOrFail();
        $this->assertSame($wm->id, $descarga->tarifa_id);
        $this->assertSame('WM', $descarga->tarifa_cliente_snapshot);
        $this->assertEquals(36000.0, (float) $descarga->pago_colaborador_snapshot);
    }

    public function test_bulk_store_skips_existing_container_date_duplicates_when_requested(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Duplicado Carga QA');
        $tarifa = $this->createTarifa('CNTSKIPDUP', 75000, 36000, 'SKIP DUP QA');
        $worker = $this->createTalanaWorker('Trabajador Skip Dup QA', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga original QA',
                'registros_json' => json_encode([[
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Duplicado Carga QA',
                    'fecha' => '21/07/2026',
                    'contenedor' => 'GLDU7323259',
                    'fact_codigo' => $tarifa->codigo,
                    'participantes' => [$worker->id],
                ]]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga repetida QA',
                'omitir_duplicados' => '1',
                'registros_json' => json_encode([[
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Duplicado Carga QA',
                    'fecha' => '21/07/2026',
                    'contenedor' => 'GLDU7323259',
                    'fact_codigo' => $tarifa->codigo,
                    'participantes' => [$worker->id],
                ]]),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, DescargaContenedor::where('contenedor', 'GLDU7323259')->count());
    }

    public function test_fact_code_is_resolved_by_selected_center_before_other_tariffs(): void
    {
        $user = $this->createSuperAdminUser();
        $centroA = $this->createCentroCosto('LTS PEÑON FACT QA');
        $centroB = $this->createCentroCosto('LTS QUILICURA FACT QA');
        $tarifaA = $this->createTarifa('CNTCENTRO', 75000, 36000, 'TARIFA PEÑON', false, $centroA);
        $tarifaB = $this->createTarifa('CNTCENTRO', 90000, 42000, 'TARIFA QUILICURA', false, $centroB);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centroB->id,
                'bodega' => 'LTS QUILICURA',
                'fecha' => '2026-07-04',
                'contenedor' => 'CONT-CENTRO-QA',
                'fact_codigo' => 'CNTCENTRO',
                'participantes_json' => json_encode([]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-CENTRO-QA')->firstOrFail();

        $this->assertSame($tarifaB->id, $descarga->tarifa_id);
        $this->assertSame('TARIFA QUILICURA', $descarga->tarifa_proceso_snapshot);
        $this->assertNotSame($tarifaA->id, $descarga->tarifa_id);
    }

    public function test_dotacion_search_accepts_rut_without_dots_and_operational_center_override(): void
    {
        $user = $this->createSuperAdminUser();
        $centroTalana = $this->createCentroCosto('LTS CAMPOS DE CHILE DOT QA');
        $centroOperativo = $this->createCentroCosto('LTS QUILICURA DOT QA');
        $trabajador = $this->createTalanaWorker('Rut Operativo QA', $centroTalana, [
            'rut' => '18.202.202-K',
        ]);

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.dotacion.trabajadores.update', $trabajador), [
                'centro_operativo_id' => $centroOperativo->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $trabajador->refresh();
        $this->assertSame($centroOperativo->id, $trabajador->centro_operativo_id);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.dotacion', [
                'buscar' => '18202202-K',
                'centro_costo_id' => $centroOperativo->id,
            ]))
            ->assertOk()
            ->assertSee('Rut Operativo QA')
            ->assertSee('18202202-K')
            ->assertSee('LTS QUILICURA DOT QA');
    }

    public function test_dotacion_can_bulk_update_operational_center_without_changing_talana_center(): void
    {
        $user = $this->createSuperAdminUser();
        $centroTalana = $this->createCentroCosto('LTS CAMPOS DE CHILE BULK QA');
        $centroOperativo = $this->createCentroCosto('LTS QUILICURA BULK QA');
        $workerA = $this->createTalanaWorker('Bulk Centro Real A', $centroTalana);
        $workerB = $this->createTalanaWorker('Bulk Centro Real B', $centroTalana);

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.dotacion.trabajadores.bulk-update'), [
                'trabajadores' => [$workerA->id, $workerB->id],
                'centro_operativo_id' => $centroOperativo->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $workerA->refresh();
        $workerB->refresh();

        $this->assertSame($centroTalana->id, $workerA->centro_costo_id);
        $this->assertSame($centroTalana->id, $workerB->centro_costo_id);
        $this->assertSame($centroOperativo->id, $workerA->centro_operativo_id);
        $this->assertSame($centroOperativo->id, $workerB->centro_operativo_id);
        $this->assertSame($centroOperativo->nombre, $workerA->centro_operativo_nombre);
        $this->assertSame($centroOperativo->nombre, $workerB->centro_operativo_nombre);
    }

    public function test_manual_store_uses_operational_center_in_participant_snapshot(): void
    {
        $user = $this->createSuperAdminUser();
        $centroTalana = $this->createCentroCosto('LTS CAMPOS DE CHILE SNAP QA');
        $centroOperativo = $this->createCentroCosto('LTS QUILICURA SNAP QA');
        $tarifa = $this->createTarifa('CNTSNAPCENTRO', 75000, 36000);
        $trabajador = $this->createTalanaWorker('Centro Operativo QA', $centroTalana, [
            'centro_operativo_id' => $centroOperativo->id,
            'centro_operativo_nombre' => $centroOperativo->nombre,
        ]);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centroOperativo->id,
                'bodega' => 'LTS QUILICURA',
                'fecha' => '2026-07-05',
                'contenedor' => 'CONT-SNAP-CENTRO-QA',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([
                    ['id' => $trabajador->id, 'porcentaje' => 100],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-SNAP-CENTRO-QA')->firstOrFail();
        $participante = $descarga->participantes()->firstOrFail();

        $this->assertSame($centroOperativo->id, $participante->centro_costo_id_snapshot);
        $this->assertSame($centroOperativo->nombre, $participante->centro_costo_snapshot);
    }

    public function test_create_form_lists_talana_workers_not_plain_users(): void
    {
        $user = $this->createSuperAdminUser();
        $role = Rol::where('codigo', 'SUPER_ADMIN')->firstOrFail();
        $centro = $this->createCentroCosto('CD Selector QA');

        User::create([
            'name' => 'Usuario Solo Sistema QA',
            'email' => 'solo-sistema-' . uniqid() . '@saep.local',
            'rol_id' => $role->id,
            'password' => Hash::make('Saep2026!'),
            'activo' => true,
            'acepta_politica_datos' => true,
            'fecha_aceptacion_politica' => now(),
            'must_change_password' => false,
        ]);

        $this->createTalanaWorker('Trabajador Talana Visible', $centro);
        $this->createTarifa('CNTSELECT', 75000, 36000, 'SELECTOR QA');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.create'))
            ->assertOk()
            ->assertSee('Tarifa FACT')
            ->assertSee('Buscar código FACT')
            ->assertSee('CNTSELECT')
            ->assertSee('Todos los centros')
            ->assertSee('Todos los cargos')
            ->assertSee('CD Selector QA')
            ->assertSee('Descargador')
            ->assertSee('Trabajador Talana Visible')
            ->assertDontSee('Usuario Solo Sistema QA');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.carga-rapida'))
            ->assertOk()
            ->assertSee('Todos los centros')
            ->assertSee('Todos los cargos')
            ->assertSee('CD Selector QA')
            ->assertSee('Descargador')
            ->assertSee('Trabajador Talana Visible')
            ->assertDontSee('Usuario Solo Sistema QA');
    }

    public function test_container_worker_selectors_are_scoped_to_excel_managed_centers(): void
    {
        $user = $this->createSuperAdminUser();
        $centroGestionado = $this->createCentroCosto('LTS PENON QA');
        $centroFuera = $this->createCentroCosto('CD Administrativo Fuera QA');

        $workerGestionado = $this->createTalanaWorker('Trabajador Centro Excel QA', $centroGestionado);
        $workerFuera = $this->createTalanaWorker('Trabajador Centro Fuera QA', $centroFuera, [
            'centro_costo_nombre' => $centroFuera->nombre,
        ]);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.create'))
            ->assertOk()
            ->assertSee('LTS PENON QA')
            ->assertSee('Trabajador Centro Excel QA')
            ->assertDontSee('CD Administrativo Fuera QA')
            ->assertDontSee('Trabajador Centro Fuera QA');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.carga-rapida'))
            ->assertOk()
            ->assertSee('LTS PENON QA')
            ->assertSee('Trabajador Centro Excel QA')
            ->assertDontSee('CD Administrativo Fuera QA')
            ->assertDontSee('Trabajador Centro Fuera QA');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.dotacion'))
            ->assertOk()
            ->assertSee('LTS PENON QA')
            ->assertSee('Trabajador Centro Excel QA')
            ->assertDontSee('CD Administrativo Fuera QA')
            ->assertDontSee('Trabajador Centro Fuera QA');

        $tarifa = $this->createTarifa('CNTSCOPEQA', 75000, 36000, 'SCOPE QA');
        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centroGestionado->id,
                'bodega' => 'LTS PENON QA',
                'fecha' => '2026-07-03',
                'contenedor' => 'CONT-SCOPE-QA',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([
                    ['id' => $workerGestionado->id, 'porcentaje' => 50],
                    ['id' => $workerFuera->id, 'porcentaje' => 50],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-SCOPE-QA')->firstOrFail();
        $this->assertSame(1, $descarga->participantes()->count());
        $this->assertDatabaseHas('descarga_contenedor_participantes', [
            'descarga_contenedor_id' => $descarga->id,
            'talana_trabajador_id' => $workerGestionado->id,
        ]);
        $this->assertDatabaseMissing('descarga_contenedor_participantes', [
            'descarga_contenedor_id' => $descarga->id,
            'talana_trabajador_id' => $workerFuera->id,
        ]);
    }

    public function test_index_filters_operational_pending_records(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Filtros QA');
        $worker = $this->createTalanaWorker('Trabajador Filtro QA', $centro);
        $tarifaOk = $this->createTarifa('CNTOKQA', 75000, 36000, 'FILTRO OK');
        $tarifaRevision = $this->createTarifa('CNTREVQA', 0, 0, 'FILTRO REVISION', true);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Filtros QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-FILTRO-OK',
                'tarifa_id' => $tarifaOk->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'borrador',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Filtros QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-FILTRO-REVISION',
                'tarifa_id' => $tarifaRevision->id,
                'participantes_json' => json_encode([]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index', [
                'tarifa_estado' => 'revision',
                'equipo_estado' => 'sin_equipo',
            ]))
            ->assertOk()
            ->assertSee('CONT-FILTRO-REVISION')
            ->assertDontSee('CONT-FILTRO-OK');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index', [
                'validacion_estado' => 'listos',
            ]))
            ->assertOk()
            ->assertSee('CONT-FILTRO-OK')
            ->assertSee('Listo')
            ->assertDontSee('CONT-FILTRO-REVISION');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index', [
                'validacion_estado' => 'pendientes',
            ]))
            ->assertOk()
            ->assertSee('CONT-FILTRO-REVISION')
            ->assertSee('Falta equipo de trabajadores')
            ->assertDontSee('CONT-FILTRO-OK');
    }

    public function test_index_exposes_container_operational_submodules(): void
    {
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('Programación')
            ->assertSee('Cargas')
            ->assertSee('Dotación')
            ->assertSee('Liquidación')
            ->assertSee('Reportes')
            ->assertSee('Tarifas FACT');
    }

    public function test_cargas_page_lists_bulk_batches(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Cargas QA');
        $tarifa = $this->createTarifa('CNTHIST', 600, 300, 'HISTORIAL QA');
        $worker = $this->createTalanaWorker('Trabajador Historial QA', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga historial QA',
                'registros_json' => json_encode([[
                    'estado' => 'validado',
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Cargas QA',
                    'fecha' => '02/07/2026',
                    'contenedor' => 'CONT-HIST-001',
                    'fact_codigo' => $tarifa->codigo,
                    'participantes' => [$worker->id],
                ]]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.cargas'))
            ->assertOk()
            ->assertSee('Carga historial QA')
            ->assertSee('Ver 1');

        $this->assertTrue(DescargaContenedorCarga::where('nombre', 'Carga historial QA')->exists());
    }

    public function test_liquidacion_aggregates_worker_payment(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Liquidacion QA');
        $tarifa = $this->createTarifa('CNTLIQ', 75000, 36000, 'LIQUIDACION QA');
        $workerA = $this->createTalanaWorker('Trabajador Liquidacion A', $centro);
        $workerB = $this->createTalanaWorker('Trabajador Liquidacion B', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Liquidacion QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-LIQ-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$workerA->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descargaA = DescargaContenedor::where('contenedor', 'CONT-LIQ-001')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descargaA))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Liquidacion QA',
                'fecha' => '2026-07-03',
                'contenedor' => 'CONT-LIQ-002',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([
                    ['id' => $workerA->id, 'porcentaje' => 50],
                    ['id' => $workerB->id, 'porcentaje' => 50],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descargaB = DescargaContenedor::where('contenedor', 'CONT-LIQ-002')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descargaB))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.liquidacion'))
            ->assertOk()
            ->assertSee('Trabajador Liquidacion A')
            ->assertSee('$54.000')
            ->assertSee('Trabajador Liquidacion B')
            ->assertSee('$18.000');
    }

    public function test_liquidacion_defaults_to_validated_records_and_exports_csv(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Liquidacion Estado QA');
        $tarifa = $this->createTarifa('CNTLIQEST', 75000, 36000, 'LIQUIDACION ESTADO QA');
        $validadoWorker = $this->createTalanaWorker('Trabajador Liquidacion Validado', $centro);
        $borradorWorker = $this->createTalanaWorker('Trabajador Liquidacion Borrador', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Liquidacion Estado QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-LIQ-VALIDADO',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$validadoWorker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descargaValidada = DescargaContenedor::where('contenedor', 'CONT-LIQ-VALIDADO')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descargaValidada))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Liquidacion Estado QA',
                'fecha' => '2026-07-03',
                'contenedor' => 'CONT-LIQ-BORRADOR',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$borradorWorker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.liquidacion'))
            ->assertOk()
            ->assertSee('Trabajador Liquidacion Validado')
            ->assertDontSee('Trabajador Liquidacion Borrador');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.liquidacion', ['estado' => 'todos']))
            ->assertOk()
            ->assertSee('Trabajador Liquidacion Validado')
            ->assertSee('Trabajador Liquidacion Borrador');

        $response = $this->actingAs($user)
            ->get(route('descarga-contenedores.liquidacion.exportar'));

        $response->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Trabajador Liquidacion Validado', $csv);
        $this->assertStringNotContainsString('Trabajador Liquidacion Borrador', $csv);
    }

    public function test_coordinator_can_liquidate_and_reopen_validated_record(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Liquidar QA');
        $tarifa = $this->createTarifa('CNTLIQACC', 75000, 36000, 'LIQUIDAR ACCION QA');
        $worker = $this->createTalanaWorker('Trabajador Liquidar Accion', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Liquidar QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-LIQ-ACCION',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-LIQ-ACCION')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descarga))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.liquidar', $descarga))
            ->assertRedirect()
            ->assertSessionHas('success');

        $descarga->refresh();

        $this->assertSame('liquidado', $descarga->estado);
        $this->assertSame($user->id, $descarga->liquidado_por);
        $this->assertNotNull($descarga->liquidado_at);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.show', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'detail',
            ]));

        $this->actingAs($user)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('descarga.estado', 'liquidado')
            ->assertJsonPath('can_edit', false);

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.volver-validado', $descarga))
            ->assertRedirect()
            ->assertSessionHas('success');

        $descarga->refresh();

        $this->assertSame('validado', $descarga->estado);
        $this->assertNull($descarga->liquidado_por);
        $this->assertNull($descarga->liquidado_at);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.show', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'detail',
            ]));

        $this->actingAs($user)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('descarga.estado', 'validado')
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('descarga.liquidado_por', '');
    }

    public function test_liquidated_records_are_locked_until_reopened(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Liquidado Bloqueado QA');
        $tarifa = $this->createTarifa('CNTLIQLOCK', 75000, 36000, 'LIQUIDADO BLOQUEADO QA');
        $worker = $this->createTalanaWorker('Trabajador Liquidado Bloqueado', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Liquidado Bloqueado QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-LIQ-LOCK',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-LIQ-LOCK')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descarga))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.liquidar', $descarga))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.edit', $descarga))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('descarga-contenedores.destroy', $descarga))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNotSoftDeleted('descarga_contenedores', ['id' => $descarga->id]);
    }

    public function test_dotacion_page_uses_talana_workers(): void
    {
        $user = $this->createSuperAdminUser();
        $role = Rol::where('codigo', 'SUPER_ADMIN')->firstOrFail();
        $centro = $this->createCentroCosto('CD Dotacion QA');

        User::create([
            'name' => 'Usuario No Dotacion QA',
            'email' => 'no-dotacion-' . uniqid() . '@saep.local',
            'rol_id' => $role->id,
            'password' => Hash::make('Saep2026!'),
            'activo' => true,
            'acepta_politica_datos' => true,
            'fecha_aceptacion_politica' => now(),
            'must_change_password' => false,
        ]);

        $this->createTalanaWorker('Trabajador Dotacion Visible', $centro);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.dotacion'))
            ->assertOk()
            ->assertSee('Trabajador Dotacion Visible')
            ->assertDontSee('Usuario No Dotacion QA');
    }

    public function test_dotacion_can_filter_workers_by_cargo(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Cargo QA');
        $descargador = $this->createTalanaWorker('Trabajador Cargo Descargador', $centro);
        $apoyo = $this->createTalanaWorker('Trabajador Cargo Apoyo', $centro);
        $apoyo->update(['cargo_nombre' => 'Operario Apoyo']);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.dotacion', ['cargo' => 'Operario Apoyo']))
            ->assertOk()
            ->assertSee('Cargos clasificados')
            ->assertSee('Trabajador Cargo Apoyo')
            ->assertDontSee('Trabajador Cargo Descargador');
    }

    public function test_dotacion_cargo_options_are_scoped_to_selected_center(): void
    {
        $user = $this->createSuperAdminUser();
        $centroA = $this->createCentroCosto('CD Cargo Centro A QA');
        $centroB = $this->createCentroCosto('CD Cargo Centro B QA');
        $workerA = $this->createTalanaWorker('Trabajador Centro A QA', $centroA);
        $workerB = $this->createTalanaWorker('Trabajador Centro B QA', $centroB);
        $workerA->update(['cargo_nombre' => 'Operario Centro A QA']);
        $workerB->update(['cargo_nombre' => 'Operario Centro B QA']);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.dotacion', ['centro_costo_id' => $centroA->id]))
            ->assertOk()
            ->assertSee('Operario Centro A QA')
            ->assertDontSee('Operario Centro B QA');
    }

    public function test_only_an_exact_equal_split_can_leave_a_remainder_in_the_validation_queue(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $center = $this->createCentroCosto('CD Reparto QA');
        $rate = $this->createTarifa('CNTREPARTO', 60000, 30000);
        $ids = collect(range(1, 7))->map(fn ($i) => $this->createTalanaWorker("Equipo $i", $center)->id);
        $cases = [
            'SEIS' => [array_fill(0, 6, 16.66), true],
            'SIETE' => [array_fill(0, 7, 14.28), true],
            'MANUAL' => [[60.0, 40.0], true],
            'FALTA' => [[60.0, 39.99], false],
            'SOBRA' => [[50.0, 50.01], false],
            'INCOMPLETO' => [[33.0, 33.0, 33.0], false],
        ];
        $expected = ['listos' => [], 'pendientes' => []];
        foreach ($cases as $code => [$percentages, $valid]) {
            $team = $code === 'SIETE' ? $ids->all() : collect($percentages)
                ->map(fn ($value, $i) => ['id' => $ids[$i], 'porcentaje' => $value])->all();
            $this->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart', 'centro_costo_id' => $center->id,
                'bodega' => 'Reparto QA', 'fecha' => '2026-12-15', 'contenedor' => $code,
                'tarifa_id' => $rate->id, 'participantes_json' => json_encode($team),
            ])->assertSessionHasNoErrors();
            $record = DescargaContenedor::where('contenedor', $code)->sole();
            $this->assertSame($percentages, $record->participantes()->orderBy('id')->get()
                ->map(fn ($p) => (float) $p->porcentaje_participacion)->all());
            $this->assertSame($valid, $record->listoParaValidar(), $code);
            $this->assertSame($valid, collect($record->validationChecklist())->firstWhere('key', 'porcentajes')['done']);
            $expected[$valid ? 'listos' : 'pendientes'][] = $record->id;
        }
        foreach ($expected as $filter => $recordIds) {
            $response = $this->get(route('descarga-contenedores.index', ['validacion_estado' => $filter]))->assertOk();
            $this->assertEqualsCanonicalizing($recordIds, $response->viewData('descargas')->pluck('id')->all());
        }
    }

    public function test_validation_rejects_distribution_that_does_not_sum_100_percent(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Porcentaje QA');
        $tarifa = $this->createTarifa('CNTPCTQA', 75000, 36000, 'PORCENTAJE QA');
        $workerA = $this->createTalanaWorker('Trabajador Porcentaje A', $centro);
        $workerB = $this->createTalanaWorker('Trabajador Porcentaje B', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Porcentaje QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-PCT-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([
                    ['id' => $workerA->id, 'porcentaje' => 50],
                    ['id' => $workerB->id, 'porcentaje' => 50],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-PCT-001')->firstOrFail();
        $descarga->participantes()->where('talana_trabajador_id', $workerB->id)->update([
            'porcentaje_participacion' => 20,
            'monto_calculado' => 7200,
        ]);

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descarga))
            ->assertRedirect()
            ->assertSessionHas('error');

        $descarga->refresh();

        $this->assertSame('borrador', $descarga->estado);
        $this->assertTrue($descarga->validationBlockers()->contains('porcentajes no suman 100%'));
    }

    public function test_manual_store_preserves_explicit_percentages_instead_of_normalizing_them(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Porcentaje Manual QA');
        $tarifa = $this->createTarifa('CNTPCTMANUAL', 75000, 36000, 'PORCENTAJE MANUAL QA');
        $workerA = $this->createTalanaWorker('Trabajador Manual Porcentaje A', $centro);
        $workerB = $this->createTalanaWorker('Trabajador Manual Porcentaje B', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Porcentaje Manual QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-PCT-MANUAL-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([
                    ['id' => $workerA->id, 'porcentaje' => 50],
                    ['id' => $workerB->id, 'porcentaje' => 20],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-PCT-MANUAL-001')->firstOrFail();
        $participantes = $descarga->participantes()->orderBy('id')->get();

        $this->assertSame([50.0, 20.0], $participantes->map(fn ($p) => (float) $p->porcentaje_participacion)->all());
        $this->assertSame([18000.0, 7200.0], $participantes->map(fn ($p) => (float) $p->monto_calculado)->all());
        $this->assertSame('borrador', $descarga->estado);
        $this->assertTrue($descarga->validationBlockers()->contains('porcentajes no suman 100%'));
    }

    public function test_pending_records_open_in_the_list_panel_instead_of_a_full_page(): void
    {
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'contenedor' => 'CONT-PENDIENTE-001',
            ])
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => DescargaContenedor::where('contenedor', 'CONT-PENDIENTE-001')->value('id'),
                'modo' => 'edit',
            ]))
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-PENDIENTE-001')->firstOrFail();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.show', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'detail',
            ]));

        $this->actingAs($user)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('can_edit', true);
        $this->assertNotEmpty($descarga->validationBlockers());
    }

    public function test_reportes_page_groups_by_operation_and_fact(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Reporte QA');
        $tarifa = $this->createTarifa('CNTREP', 75000, 36000, 'REPORTE QA');
        $worker = $this->createTalanaWorker('Trabajador Reporte QA', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Operacion Reporte QA',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Reporte QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-REP-001',
                'tarifa_id' => $tarifa->id,
                'cajas' => 1200,
                'pallets' => 24,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.reportes'))
            ->assertOk()
            ->assertSee('Operacion Reporte QA')
            ->assertSee('CNTREP')
            ->assertSee('1.200');
    }

    public function test_capture_only_user_cannot_access_cost_management_sections(): void
    {
        $user = $this->createContainerModuleUser(false);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('Programación')
            ->assertSee('Cargas')
            ->assertDontSee('Dotación')
            ->assertDontSee('Liquidación')
            ->assertDontSee('Reportes')
            ->assertDontSee('Tarifas FACT')
            ->assertDontSee('Tarifa por revisar')
            ->assertDontSee('Pago total ref.');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.create'))
            ->assertOk()
            ->assertSee('Tarifa FACT')
            ->assertSee('Pago estimado')
            ->assertDontSee('"costo_unitario"', false)
            ->assertDontSee('$75.000');

        $restrictedRoutes = [
            'descarga-contenedores.dotacion',
            'descarga-contenedores.liquidacion',
            'descarga-contenedores.reportes',
            'descarga-contenedores.tarifas',
        ];

        foreach ($restrictedRoutes as $routeName) {
            $this->actingAs($user)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    public function test_capture_only_user_detail_shows_collaborator_pay_but_hides_company_cost(): void
    {
        $admin = $this->createSuperAdminUser();
        $capturador = $this->createContainerModuleUser(false);
        $centro = $this->createCentroCosto('CD Captura QA');
        $tarifa = $this->createTarifa('CNTCAP', 75000, 36000, 'CAPTURA QA');
        $worker = $this->createTalanaWorker('Trabajador Captura QA', $centro);

        $this->actingAs($admin)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Captura QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-CAPTURA-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-CAPTURA-001')->firstOrFail();

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.show', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'detail',
            ]));

        $this->actingAs($capturador)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('can_view_costs', false)
            ->assertJsonPath('descarga.contenedor', 'CONT-CAPTURA-001')
            ->assertJsonPath('descarga.costo_unitario', null);
        $this->assertEquals(36000.0, (float) $this->actingAs($capturador)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->json('descarga.pago'));
    }

    public function test_capture_only_user_forms_do_not_receive_price_data(): void
    {
        $capturador = $this->createContainerModuleUser(false);
        $centro = $this->createCentroCosto('CD Captura Precio QA');
        $this->createTarifa('CNTPRECIOCAP', 876543.21, 36000, 'PRECIO OCULTO QA', false, $centro);

        foreach ([
            route('descarga-contenedores.create'),
            route('descarga-contenedores.carga-rapida'),
        ] as $url) {
            $this->actingAs($capturador)
                ->get($url)
                ->assertOk()
                ->assertSee('CNTPRECIOCAP')
                ->assertDontSee('Costo unitario')
                ->assertDontSee('876543.21')
                ->assertDontSee('$876.543')
                ->assertDontSee('"costo_unitario"', false);
        }
    }

    public function test_operational_editor_without_coordinator_role_cannot_see_costs(): void
    {
        $admin = $this->createSuperAdminUser();
        $operativo = $this->createContainerModuleUser(
            true,
            'CONTENEDORES_OPERATIVO_EDIT',
            'Supervisor Operativo Contenedores'
        );
        $centro = $this->createCentroCosto('CD Operativo QA');
        $tarifa = $this->createTarifa('CNTOPSEC', 75000, 36000, 'OPERATIVO QA');
        $worker = $this->createTalanaWorker('Trabajador Operativo QA', $centro);

        $this->actingAs($admin)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Operativo QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-OPERATIVO-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-OPERATIVO-001')->firstOrFail();

        $this->actingAs($operativo)
            ->get(route('descarga-contenedores.show', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'detail',
            ]));

        $this->actingAs($operativo)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('can_view_costs', false)
            ->assertJsonPath('descarga.costo_unitario', null);
        $this->assertEquals(36000.0, (float) $this->actingAs($operativo)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->json('descarga.pago'));

        $this->actingAs($operativo)
            ->get(route('descarga-contenedores.edit', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'edit',
            ]));

        foreach ([
            'descarga-contenedores.dotacion',
            'descarga-contenedores.liquidacion',
            'descarga-contenedores.reportes',
            'descarga-contenedores.tarifas',
        ] as $routeName) {
            $this->actingAs($operativo)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    public function test_coordinator_can_see_container_cost_detail(): void
    {
        $admin = $this->createSuperAdminUser();
        $coordinador = $this->createContainerModuleUser(true, 'CONTENEDORES_COORDINADOR', 'Coordinador Contenedores');
        $centro = $this->createCentroCosto('CD Coordinador QA');
        $tarifa = $this->createTarifa('CNTCOORD', 75000, 36000, 'COORDINADOR QA');
        $worker = $this->createTalanaWorker('Trabajador Coordinador QA', $centro);

        $this->actingAs($admin)
            ->post(route('descarga-contenedores.store'), [
                'estado' => 'validado',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Coordinador QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-COORD-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-COORD-001')->firstOrFail();

        $this->actingAs($coordinador)
            ->get(route('descarga-contenedores.show', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'detail',
            ]));

        $panel = $this->actingAs($coordinador)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('can_view_costs', true);
        $this->assertEquals(75000.0, (float) $panel->json('descarga.costo_unitario'));
        $this->assertEquals(36000.0, (float) $panel->json('descarga.pago'));
    }

    public function test_generic_coordinator_role_does_not_see_container_cost_detail(): void
    {
        $admin = $this->createSuperAdminUser();
        $coordinadorGenerico = $this->createContainerModuleUser(true, 'COORDINADOR', 'Coordinador');
        $centro = $this->createCentroCosto('CD Coordinador Generico QA');
        $tarifa = $this->createTarifa('CNTCOORDGEN', 75000, 36000, 'COORDINADOR GENERICO QA');
        $worker = $this->createTalanaWorker('Trabajador Coordinador Generico QA', $centro);

        $this->actingAs($admin)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Coordinador Generico QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-COORD-GENERICO-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-COORD-GENERICO-001')->firstOrFail();

        $this->actingAs($coordinadorGenerico)
            ->get(route('descarga-contenedores.show', $descarga))
            ->assertRedirect(route('descarga-contenedores.index', [
                'abrir' => $descarga->id,
                'modo' => 'detail',
            ]));

        $this->actingAs($coordinadorGenerico)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('can_view_costs', false)
            ->assertJsonPath('descarga.costo_unitario', null);
        $this->assertEquals(36000.0, (float) $this->actingAs($coordinadorGenerico)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->json('descarga.pago'));

        foreach ([
            'descarga-contenedores.dotacion',
            'descarga-contenedores.liquidacion',
            'descarga-contenedores.reportes',
            'descarga-contenedores.tarifas',
        ] as $routeName) {
            $this->actingAs($coordinadorGenerico)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    public function test_coordinator_review_queue_shows_ready_and_pending_drafts(): void
    {
        $admin = $this->createSuperAdminUser();
        $coordinador = $this->createContainerModuleUser(true, 'CONTENEDORES_COORDINADOR', 'Coordinador Contenedores');
        $capturador = $this->createContainerModuleUser(false);
        $centro = $this->createCentroCosto('LTS QUILICURA Revision QA');
        $tarifa = $this->createTarifa('CNTQUEUE', 75000, 36000, 'QUEUE QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Queue QA', $centro);

        $this->actingAs($admin)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'LTS QUILICURA Revision QA',
                'fecha' => '2026-07-02',
                'contenedor' => 'CONT-QUEUE-LISTO',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'LTS QUILICURA Revision QA',
                'fecha' => '2026-07-03',
                'contenedor' => 'CONT-QUEUE-PENDIENTE',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($coordinador)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('Bandeja de revisión')
            ->assertSee('CONT-QUEUE-LISTO')
            ->assertSee('CONT-QUEUE-PENDIENTE')
            ->assertSee('Listos para validar')
            ->assertSee('Pendientes por completar');

        $this->actingAs($capturador)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertDontSee('Bandeja de revisión')
            ->assertDontSee('Validar registro');
    }

    public function test_review_queue_associates_unique_fact_code_and_keeps_percentage_blockers(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('EL PEÑON FACT QA');
        $tarifa = $this->createTarifa('CNTAUTOQA', 75000, 36000, 'CONTENEDOR ESTANDAR');
        $workerA = $this->createTalanaWorker('Diego Fact Pendiente QA', $centro);
        $workerB = $this->createTalanaWorker('Brayan Fact Pendiente QA', $centro);

        $descarga = DescargaContenedor::create([
            'estado' => 'borrador',
            'origen' => 'pegado',
            'operacion' => 'Walmart',
            'centro_costo_id' => $centro->id,
            'bodega' => 'EL PEÑÓN',
            'fecha' => '2026-08-01',
            'contenedor' => 'CGMU5809562QA',
            'fact_codigo' => 'CNTAUTOQA',
            'creado_por' => $user->id,
            'supervisor_id' => $user->id,
        ]);

        foreach ([$workerA, $workerB] as $worker) {
            $descarga->participantes()->create([
                'talana_trabajador_id' => $worker->id,
                'nombre_snapshot' => $worker->nombre,
                'rut_snapshot' => $worker->rut,
                'cargo_snapshot' => $worker->cargo_nombre,
                'centro_costo_id_snapshot' => $centro->id,
                'centro_costo_snapshot' => $centro->nombre,
                'rol_en_descarga' => 'descargador',
                'porcentaje_participacion' => 10,
                'monto_calculado' => 3600,
            ]);
        }

        $this->assertNull($descarga->tarifa_id);
        $this->assertSame('Completar tarifa FACT', $descarga->validationNextAction()['label']);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('CGMU5809562QA')
            ->assertSee('Completar equipo')
            ->assertSee('Porcentajes no suman 100%')
            ->assertDontSee('Completar tarifa FACT');

        $descarga->refresh();
        $this->assertSame($tarifa->id, $descarga->tarifa_id);
        $this->assertEquals(36000.0, (float) $descarga->pago_colaborador_snapshot);
        $this->assertTrue($descarga->validationBlockers()->contains('porcentajes no suman 100%'));
        $this->assertSame('Completar equipo', $descarga->validationNextAction()['label']);
    }

    public function test_index_exposes_inline_drawer_and_bulk_worker_assignment(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Panel QA');
        $tarifa = $this->createTarifa('CNTPANEL', 75000, 36000, 'PANEL QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Panel QA', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Panel QA',
                'fecha' => '2026-08-01',
                'contenedor' => 'CONT-PANEL-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('Asignar trabajadores')
            ->assertSee('data-contenedores-drawer', false)
            ->assertSee('data-select-all', false)
            ->assertSee('data-bulk-delete', false)
            ->assertSee('Editar en panel', false)
            ->assertSee('Edición completa')
            ->assertDontSee('Abrir página');
    }

    public function test_index_can_show_more_records_per_page(): void
    {
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('20 por página')
            ->assertSee('50 por página')
            ->assertSee('100 por página')
            ->assertSee('200 por página');

        $response = $this->actingAs($user)
            ->get(route('descarga-contenedores.index', ['per_page' => 100]));

        $response->assertOk();
        $this->assertSame(100, $response->viewData('descargas')->perPage());

        $fallback = $this->actingAs($user)
            ->get(route('descarga-contenedores.index', ['per_page' => 999]));
        $this->assertSame(20, $fallback->viewData('descargas')->perPage());
    }

    public function test_quick_panel_and_save_update_tariff_and_workers_without_leaving_the_list(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Rapido QA');
        $tarifa = $this->createTarifa('CNTRAPIDO', 75000, 36000, 'RAPIDO QA', false, $centro);
        $workerA = $this->createTalanaWorker('Trabajador Rapido A', $centro);
        $workerB = $this->createTalanaWorker('Trabajador Rapido B', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Rapido QA',
                'fecha' => '2026-08-01',
                'contenedor' => 'CONT-RAPIDO-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-RAPIDO-001')->firstOrFail();

        $this->actingAs($user)
            ->getJson(route('descarga-contenedores.panel', $descarga))
            ->assertOk()
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('descarga.contenedor', 'CONT-RAPIDO-001');

        $this->actingAs($user)
            ->patchJson(route('descarga-contenedores.rapido', $descarga), [
                'tarifa_id' => $tarifa->id,
                'fact_codigo' => 'CNTRAPIDO',
                'producto' => 'FREIDORA 7.2',
                'cajas' => 1044,
                'participantes_json' => json_encode([
                    ['id' => $workerA->id, 'porcentaje' => 60],
                    ['id' => $workerB->id, 'porcentaje' => 40],
                ]),
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('row.participantes_count', 2)
            ->assertJsonPath('row.fact_codigo', 'CNTRAPIDO')
            ->assertJsonPath('row.producto', 'FREIDORA 7.2')
            ->assertJsonPath('row.cajas', 1044);

        $descarga->refresh();
        $this->assertSame($tarifa->id, $descarga->tarifa_id);
        $this->assertSame('FREIDORA 7.2', $descarga->producto);
        $this->assertSame(1044, (int) $descarga->cajas);
        $this->assertSame('Walmart', $descarga->operacion);
        $this->assertSame(2, $descarga->participantes()->count());
        $this->assertEquals(60.0, (float) $descarga->participantes()->where('talana_trabajador_id', $workerA->id)->value('porcentaje_participacion'));
    }

    public function test_bulk_worker_assignment_applies_the_same_crew_to_selected_containers(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Masivo QA');
        $tarifa = $this->createTarifa('CNTMASIVO', 75000, 36000, 'MASIVO QA', false, $centro);
        $workerA = $this->createTalanaWorker('Trabajador Masivo A', $centro);
        $workerB = $this->createTalanaWorker('Trabajador Masivo B', $centro);

        $ids = [];
        foreach (['CONT-MASIVO-001', 'CONT-MASIVO-002', 'CONT-MASIVO-003'] as $contenedor) {
            $this->actingAs($user)
                ->post(route('descarga-contenedores.store'), [
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Masivo QA',
                    'fecha' => '2026-08-01',
                    'contenedor' => $contenedor,
                    'tarifa_id' => $tarifa->id,
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $ids[] = DescargaContenedor::where('contenedor', $contenedor)->value('id');
        }

        $this->actingAs($user)
            ->postJson(route('descarga-contenedores.equipo-masivo'), [
                'descargas' => $ids,
                'participantes_json' => json_encode([$workerA->id, $workerB->id]),
            ])
            ->assertOk()
            ->assertJsonPath('updated', 3);

        foreach ($ids as $id) {
            $descarga = DescargaContenedor::findOrFail($id);
            $this->assertSame(2, $descarga->participantes()->count());
            $this->assertEquals(50.0, (float) $descarga->participantes()->where('talana_trabajador_id', $workerA->id)->value('porcentaje_participacion'));
            $this->assertEquals(50.0, (float) $descarga->participantes()->where('talana_trabajador_id', $workerB->id)->value('porcentaje_participacion'));
        }
    }

    public function test_capture_user_cannot_bulk_assign_workers_to_someone_elses_draft(): void
    {
        $admin = $this->createSuperAdminUser();
        $capturador = $this->createContainerModuleUser(false);
        $centro = $this->createCentroCosto('CD Masivo Permiso QA');
        $tarifa = $this->createTarifa('CNTMASPERM', 75000, 36000, 'MASIVO PERMISO QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Masivo Permiso QA', $centro);

        $this->actingAs($admin)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'bodega' => 'CD Masivo Permiso QA',
                'fecha' => '2026-08-01',
                'contenedor' => 'CONT-MASPERM-001',
                'tarifa_id' => $tarifa->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-MASPERM-001')->firstOrFail();

        $this->actingAs($capturador)
            ->postJson(route('descarga-contenedores.equipo-masivo'), [
                'descargas' => [$descarga->id],
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertStatus(422);

        $this->assertSame(0, $descarga->fresh()->participantes()->count());
    }

    public function test_admins_and_bosses_can_bulk_delete_containers_but_not_liquidated_ones(): void
    {
        $admin = $this->createSuperAdminUser();
        $jefe = $this->createContainerModuleUser(true, 'JEFE_OPERACIONES', 'Jefe de Operaciones', true);
        $capturador = $this->createContainerModuleUser(false);
        $centro = $this->createCentroCosto('CD Eliminar Masivo QA');
        $tarifa = $this->createTarifa('CNTELIMAS', 75000, 36000, 'ELIMINAR MASIVO QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Eliminar Masivo QA', $centro);

        $ids = [];
        foreach (['CONT-ELIM-001', 'CONT-ELIM-002', 'CONT-ELIM-LIQ'] as $contenedor) {
            $this->actingAs($admin)
                ->post(route('descarga-contenedores.store'), [
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'bodega' => 'CD Eliminar Masivo QA',
                    'fecha' => '2026-08-01',
                    'contenedor' => $contenedor,
                    'tarifa_id' => $tarifa->id,
                    'participantes_json' => json_encode([$worker->id]),
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $ids[$contenedor] = DescargaContenedor::where('contenedor', $contenedor)->value('id');
        }

        $liquidado = DescargaContenedor::findOrFail($ids['CONT-ELIM-LIQ']);
        $this->actingAs($admin)
            ->patch(route('descarga-contenedores.validar', $liquidado))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->actingAs($admin)
            ->patch(route('descarga-contenedores.liquidar', $liquidado))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($capturador)
            ->postJson(route('descarga-contenedores.eliminar-masivo'), [
                'descargas' => [$ids['CONT-ELIM-001']],
            ])
            ->assertForbidden();

        $this->actingAs($jefe)
            ->get(route('descarga-contenedores.index'))
            ->assertOk()
            ->assertSee('data-bulk-delete', false);

        $response = $this->actingAs($jefe)
            ->postJson(route('descarga-contenedores.eliminar-masivo'), [
                'descargas' => [$ids['CONT-ELIM-001'], $ids['CONT-ELIM-LIQ']],
            ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('skipped', 1);
        $this->assertEqualsCanonicalizing(
            [(int) $ids['CONT-ELIM-001']],
            array_map('intval', $response->json('deleted'))
        );

        $this->assertSoftDeleted('descarga_contenedores', ['id' => $ids['CONT-ELIM-001']]);
        $this->assertNotSoftDeleted('descarga_contenedores', ['id' => $ids['CONT-ELIM-LIQ']]);
        $this->assertNotSoftDeleted('descarga_contenedores', ['id' => $ids['CONT-ELIM-002']]);
    }

    public function test_bulk_actions_accept_up_to_200_records_and_explain_the_limit(): void
    {
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)
            ->postJson(route('descarga-contenedores.eliminar-masivo'), [
                'descargas' => range(1, 201),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('descargas')
            ->assertJsonFragment(['Puedes seleccionar hasta 200 contenedores por tanda.']);

        $this->actingAs($user)
            ->postJson(route('descarga-contenedores.equipo-masivo'), [
                'descargas' => range(1, 201),
                'participantes_json' => json_encode([1]),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('descargas')
            ->assertJsonFragment(['Puedes seleccionar hasta 200 contenedores por tanda.']);
    }

    public function test_new_container_centers_exist_and_feed_center_and_worker_selectors(): void
    {
        $user = $this->createSuperAdminUser();

        foreach (config('descarga_contenedores.centros_requeridos') as $centro) {
            $this->assertDatabaseHas('centros_costo', ['nombre' => $centro['nombre'], 'activo' => true]);
        }
        $this->assertDatabaseHas('centros_costo', ['codigo' => '150-EST', 'razon_social' => 'TRANSITORIO']);
        $this->assertDatabaseHas('centros_costo', ['codigo' => '28-SUB', 'razon_social' => 'NORMAL']);

        $nuevos = [
            'MAERSK BUENAVENTURA SUB' => 'Trabajador Buenaventura QA',
            'DHL GLOBAL SUB' => 'Trabajador DHL Global QA',
            'LTS LO AGUIRRE SUB' => 'Trabajador Lo Aguirre QA',
            'CLUB DE PERROS Y GATOS EST' => 'Trabajador Perros Gatos QA',
        ];
        foreach ($nuevos as $centroNombre => $trabajador) {
            $centro = CentroCosto::where('nombre', $centroNombre)->firstOrFail();
            $this->createTalanaWorker($trabajador, $centro, ['centro_costo_nombre' => $centroNombre]);
        }

        foreach (['descarga-contenedores.create', 'descarga-contenedores.carga-rapida', 'descarga-contenedores.dotacion'] as $ruta) {
            $response = $this->actingAs($user)->get(route($ruta))->assertOk();
            foreach ($nuevos as $centroNombre => $trabajador) {
                $response->assertSee($centroNombre)->assertSee($trabajador);
            }
        }
    }

    public function test_container_centers_are_selected_by_talana_code_even_with_unrelated_name(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('SUCURSAL RENOMBRADA SIN PALABRA CLAVE');
        $centro->update(['codigo_talana' => '37-SUB', 'modalidad_talana' => 'SUB']);
        $this->createTalanaWorker('Trabajador Por Codigo QA', $centro, ['centro_costo_nombre' => $centro->nombre]);
        $fuera = $this->createCentroCosto('OTRO CENTRO SIN CODIGO');
        $fuera->update(['codigo_talana' => '999-SUB']);

        $this->actingAs($user)
            ->get(route('descarga-contenedores.create'))
            ->assertOk()
            ->assertSee('SUCURSAL RENOMBRADA SIN PALABRA CLAVE')
            ->assertSee('Trabajador Por Codigo QA')
            ->assertDontSee('OTRO CENTRO SIN CODIGO');
    }

    public function test_container_centers_migration_does_not_duplicate_existing_centers(): void
    {
        CentroCosto::where('nombre', 'DHL GLOBAL SUB')->delete();
        CentroCosto::create([
            'codigo' => 'DHL-PREVIO',
            'nombre' => 'Dhl Global',
            'razon_social' => 'NORMAL',
            'activo' => true,
        ]);
        $antes = CentroCosto::count();

        (require database_path('migrations/2026_11_10_000001_ensure_descarga_contenedores_centros.php'))->up();

        $this->assertSame($antes, CentroCosto::count());
        $this->assertSame(1, CentroCosto::whereRaw('UPPER(nombre) LIKE ?', ['%DHL GLOBAL%'])->count());
    }

    public function test_drawer_quick_save_works_as_multipart_post_with_method_spoofing(): void
    {
        Storage::fake('local');

        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Multipart QA');
        $tarifa = $this->createTarifa('CNTMULTI', 75000, 36000, 'MULTIPART QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Multipart QA', $centro);

        $descarga = DescargaContenedor::create([
            'estado' => 'borrador',
            'origen' => 'manual',
            'operacion' => 'Walmart',
            'centro_costo_id' => $centro->id,
            'fecha' => '2026-11-10',
            'contenedor' => 'CONT-MULTI-001',
            'hora_cita' => '08:00:00',
            'creado_por' => $user->id,
        ]);

        // Igual que el panel lateral: POST multipart con _method=PATCH, todos los campos y una foto.
        $this->actingAs($user)
            ->post(route('descarga-contenedores.rapido', $descarga), [
                '_method' => 'PATCH',
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'fecha' => '2026-11-10',
                'contenedor' => 'CONT-MULTI-001',
                'hora_cita' => '09:15',
                'hora_inicio_descarga' => '09:30',
                'hora_termino_descarga' => '11:00',
                'cajas' => 500,
                'tarifa_id' => $tarifa->id,
                'fact_codigo' => 'CNTMULTI',
                'participantes_json' => json_encode([$worker->id]),
                'evidencias' => [UploadedFile::fake()->image('cinta.jpg', 600, 400)],
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $descarga->refresh();
        $this->assertSame('09:15', substr((string) $descarga->hora_cita, 0, 5));
        $this->assertSame('11:00', substr((string) $descarga->hora_termino_descarga, 0, 5));
        $this->assertSame(500, (int) $descarga->cajas);
        $this->assertSame($tarifa->id, $descarga->tarifa_id);
        $this->assertSame(1, $descarga->participantes()->count());
        $this->assertSame(1, $descarga->evidencias()->count());
    }

    public function test_quick_save_without_crew_payload_keeps_workers_and_recalculates_amounts(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Sin Equipo Payload QA');
        $tarifa = $this->createTarifa('CNTKEEP', 75000, 40000, 'KEEP QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Keep QA', $centro);

        $descarga = DescargaContenedor::create([
            'estado' => 'borrador',
            'origen' => 'manual',
            'operacion' => 'Walmart',
            'centro_costo_id' => $centro->id,
            'fecha' => '2026-11-10',
            'contenedor' => 'CONT-KEEP-001',
            'creado_por' => $user->id,
        ]);
        $descarga->participantes()->create([
            'talana_trabajador_id' => $worker->id,
            'nombre_snapshot' => $worker->nombre,
            'rol_en_descarga' => 'descargador',
            'porcentaje_participacion' => 100,
            'monto_calculado' => null,
        ]);

        $this->actingAs($user)
            ->put(route('descarga-contenedores.update', $descarga), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'fecha' => '2026-11-10',
                'contenedor' => 'CONT-KEEP-001',
                'tarifa_id' => $tarifa->id,
            ])
            ->assertRedirect();

        $participante = $descarga->participantes()->sole();
        $this->assertEquals(40000.0, (float) $participante->monto_calculado);
    }

    public function test_late_tariff_association_fills_participant_amounts_for_liquidation(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Tarifa Tardia QA');
        $workerA = $this->createTalanaWorker('Trabajador Tardio A', $centro);
        $workerB = $this->createTalanaWorker('Trabajador Tardio B', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga tarifa tardia QA',
                'registros_json' => json_encode([[
                    'operacion' => 'Walmart',
                    'centro_costo_id' => $centro->id,
                    'fecha' => '05/11/2026',
                    'contenedor' => 'CONT-TARDIO-001',
                    'fact_codigo' => 'CNTTARDIO',
                    'participantes' => [$workerA->id, $workerB->id],
                ]]),
            ])
            ->assertRedirect();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-TARDIO-001')->firstOrFail();
        $this->assertNull($descarga->tarifa_id);
        $this->assertSame([null, null], $descarga->participantes()->orderBy('id')->pluck('monto_calculado')->all());

        // La tarifa se crea después de la carga; al abrir el listado se asocia sola.
        $this->createTarifa('CNTTARDIO', 75000, 36000, 'TARDIA QA');

        $this->actingAs($user)
            ->get(route('descarga-contenedores.index'))
            ->assertOk();

        $descarga->refresh();
        $this->assertNotNull($descarga->tarifa_id);
        $this->assertSame(
            [18000.0, 18000.0],
            $descarga->participantes()->orderBy('id')->pluck('monto_calculado')->map(fn ($m) => (float) $m)->all()
        );

        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descarga))
            ->assertSessionHas('success');

        $response = $this->actingAs($user)
            ->get(route('descarga-contenedores.liquidacion'))
            ->assertOk();
        $this->assertEquals(36000.0, (float) $response->viewData('stats')['monto']);
    }

    public function test_editing_validated_record_keeps_frozen_collaborator_payment(): void
    {
        $user = $this->createSuperAdminUser();
        $centro = $this->createCentroCosto('CD Congelado QA');
        $tarifa = $this->createTarifa('CNTFROZEN', 75000, 36000, 'CONGELADO QA', false, $centro);
        $worker = $this->createTalanaWorker('Trabajador Congelado QA', $centro);

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store'), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'fecha' => '2026-11-10',
                'contenedor' => 'CONT-FROZEN-001',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertRedirect();

        $descarga = DescargaContenedor::where('contenedor', 'CONT-FROZEN-001')->firstOrFail();
        $this->actingAs($user)
            ->patch(route('descarga-contenedores.validar', $descarga))
            ->assertSessionHas('success');

        $tarifa->update(['pago_colaborador' => 50000, 'costo_unitario' => 90000]);

        $this->actingAs($user)
            ->patchJson(route('descarga-contenedores.rapido', $descarga), [
                'operacion' => 'Walmart',
                'centro_costo_id' => $centro->id,
                'fecha' => '2026-11-10',
                'contenedor' => 'CONT-FROZEN-001',
                'producto' => 'CORRECCION POST VALIDACION',
                'tarifa_id' => $tarifa->id,
                'participantes_json' => json_encode([$worker->id]),
            ])
            ->assertOk();

        $descarga->refresh();
        $this->assertSame('validado', $descarga->estado);
        $this->assertSame('CORRECCION POST VALIDACION', $descarga->producto);
        $this->assertEquals(36000.0, (float) $descarga->pago_colaborador_snapshot);
        $this->assertEquals(75000.0, (float) $descarga->costo_unitario_snapshot);
        $this->assertEquals(36000.0, (float) $descarga->participantes()->sole()->monto_calculado);
    }

    public function test_bulk_store_tolerates_invalid_ids_long_text_and_impossible_dates(): void
    {
        $user = $this->createSuperAdminUser();

        $this->actingAs($user)
            ->post(route('descarga-contenedores.store-bulk'), [
                'nombre' => 'Carga datos sucios QA',
                'registros_json' => json_encode([
                    [
                        'operacion' => 'Walmart',
                        'centro_costo_id' => 999999,
                        'tarifa_id' => 999999,
                        'fecha' => '31/02/2026',
                        'contenedor' => 'CONT-SUCIO-' . str_repeat('X', 150),
                    ],
                    [
                        'operacion' => 'Walmart',
                        'fecha' => '10/11/2026',
                        'contenedor' => 'CONT-LIMPIO-001',
                    ],
                ]),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $sucio = DescargaContenedor::where('contenedor', 'like', 'CONT-SUCIO-%')->firstOrFail();
        $this->assertNull($sucio->centro_costo_id);
        $this->assertNull($sucio->tarifa_id);
        $this->assertNull($sucio->fecha);
        $this->assertSame(120, mb_strlen($sucio->contenedor));

        $limpio = DescargaContenedor::where('contenedor', 'CONT-LIMPIO-001')->firstOrFail();
        $this->assertSame('2026-11-10', $limpio->fecha->format('Y-m-d'));
    }

    public function test_evidence_download_escapes_original_file_name(): void
    {
        Storage::fake('local');

        $user = $this->createSuperAdminUser();
        $descarga = DescargaContenedor::create([
            'estado' => 'borrador',
            'origen' => 'manual',
            'contenedor' => 'CONT-HEADER-001',
            'creado_por' => $user->id,
        ]);
        Storage::disk('local')->put('descarga_contenedores/header/foto.jpg', 'img');
        $archivo = $descarga->evidencias()->create([
            'entidad_tipo' => 'descarga_contenedor',
            'nombre_original' => 'foto "cámara".jpg',
            'nombre_archivo' => 'foto.jpg',
            'ruta' => 'descarga_contenedores/header/foto.jpg',
            'mime_type' => 'image/jpeg',
            'tamanio' => 3,
            'campo_formulario' => 'evidencias',
            'subido_por' => $user->id,
        ]);

        $disposition = $this->actingAs($user)
            ->get(route('descarga-contenedores.evidencias.ver', $archivo))
            ->assertOk()
            ->headers->get('Content-Disposition');

        $this->assertStringStartsWith('inline;', $disposition);
        $this->assertStringContainsString("filename*=utf-8''", $disposition);
        $this->assertStringNotContainsString('"cámara"', $disposition);
    }

    public function test_gruas_de_penon_y_contratos_simultaneos_usan_la_persona_verificada(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $ayer = now('America/Santiago')->subDay();
        $data = ['desde' => $ayer, 'persona_rut' => '12345678K', 'cargo_nombre' => 'OPERADOR DE GRUA',
            'centro_costo_nombre' => 'LTS PEÑON SUB', 'finiquitado' => false];
        \App\Models\TalanaPersona::create(['talana_id' => 71, 'rut' => '12.345.678-k', 'nombre' => 'Operador QA']);
        \App\Models\TalanaContrato::create(['talana_id' => 271, 'persona_talana_id' => 71, 'activo_talana' => true] + $data);
        \App\Models\TalanaContrato::create(['talana_id' => 272, 'persona_talana_id' => 72, 'centro_costo_nombre' => 'LTS PEÑON EST'] + $data);
        \App\Models\TalanaContrato::create(['talana_id' => 273, 'persona_talana_id' => 73, 'persona_nombre' => 'Grúa externa',
            'centro_costo_nombre' => 'LTS QUILICURA SUB', 'persona_rut' => '12456789K'] + $data);
        $sync = app(\App\Services\ContenedoresDotacionSync::class);
        $this->assertSame(1, $sync->run()['nuevos']);
        $this->assertSame(0, $sync->run()['nuevos']);
        $this->assertDatabaseHas('talana_trabajadores', ['rut' => '12345678K', 'talana_id' => 71]);
        $this->assertDatabaseMissing('talana_trabajadores', ['rut' => '12456789K']);
        $this->get(route('descarga-contenedores.dotacion', ['buscar' => '12345678K']))
            ->assertOk()->assertViewHas('trabajadores', fn ($p) => $p->count() === 1);
    }

    public function test_revisar_repeticiones_y_asignar_equipo_sin_perder_fila_original(): void
    {
        $this->actingAs($u = $this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS CAMPOS DE CHILE QA');
        $worker = $this->createTalanaWorker('Integrante', $centro);
        $base = ['estado' => 'borrador', 'origen' => 'manual', 'equipo_descarga' => '6012 - CDCH',
            'creado_por' => $u->id, 'centro_costo_id' => $centro->id];
        $a = DescargaContenedor::create(['contenedor' => 'OBS001',
            'raw_row' => ['fila' => 31, 'alertas' => ['Fila repetida en origen']]] + $base);
        $b = DescargaContenedor::create(['contenedor' => 'OTRO002', 'estado' => 'validado'] + $base);
        $this->get(route('descarga-contenedores.index', ['revision_origen' => 'repetida', 'tarifa_estado' => 'revision']))
            ->assertOk()->assertViewHas('descargas', fn ($p) => $p->pluck('id')->all() === [$a->id])
            ->assertSee('Revisar repetición');
        $this->postJson(route('descarga-contenedores.equipo-masivo'), [
            'descargas' => [$a->id, $b->id], 'equipo_descarga' => 'Equipo 2',
            'participantes_json' => json_encode([['id' => $worker->id, 'porcentaje' => 100]]),
        ])->assertOk();
        $this->assertSame('Equipo 2', $a->fresh()->equipo_descarga);
        $this->assertSame(31, $a->fresh()->raw_row['fila']);
        $this->assertSame(1, $a->participantes()->count());
        $this->assertSame('6012 - CDCH', $b->fresh()->equipo_descarga);
        $this->assertSame(0, $b->participantes()->count());
        $this->postJson(route('descarga-contenedores.equipo-masivo'), [
            'descargas' => [$a->id], 'equipo_descarga' => 'Equipo 3',
            'participantes_json' => json_encode([999999]),
        ])->assertUnprocessable();
        $this->assertSame('Equipo 2', $a->fresh()->equipo_descarga);
        $this->assertSame(1, $a->participantes()->count());
    }

    public function test_renovacion_posterior_no_cambia_variable_y_contrato_ambiguo_queda_en_revision(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS PEÑON SUB');
        $persona = $this->createTalanaWorker('Prueba renovación', $centro, [
            'talana_id' => '271', 'fecha_ingreso' => '2026-12-01', 'rut' => '12345678K',
        ]);
        $tarifa = $this->createTarifa('QA101', 75000, 33000);
        $base = ['centro_costo_id' => $centro->id, 'equipo_descarga' => 'EQUIPO 1', 'turno' => 'TARDE',
            'tarifa_id' => $tarifa->id, 'participantes_json' => json_encode([$persona->id])];
        foreach (['2026-11-02','2026-11-30'] as $i => $fecha) {
            $this->post(route('descarga-contenedores.store'), ['fecha' => $fecha, 'contenedor' => 'QARE'.$i] + $base)
                ->assertSessionHasNoErrors();
        }
        $f = ['tipo'=>'produccion','corte'=>'2026-11-01','variable'=>10,'divisor'=>30] + $this->filtrosExcel($centro);
        $generar = fn () => $this->excelGenerado($f)->getSheetByName('RESUMEN_GENERAL');
        $contrato = ['persona_talana_id' => 271, 'persona_rut' => '12.345.678-k', 'desde' => '2026-10-22', 'hasta' => '2026-11-30'];
        \App\Models\TalanaContrato::create(['talana_id'=>401, 'hasta'=>'2026-11-12'] + $contrato);
        \App\Models\TalanaContrato::create(['talana_id'=>402, 'persona_rut'=>'123456789'] + $contrato);
        $this->assertSame('Revisar', $generar()->getCell('K15')->getCalculatedValue());
        \App\Models\TalanaContrato::create(['talana_id'=>403] + $contrato);
        $r = $generar();
        $this->assertSame('Contrato del período', $r->getCell('R15')->getValue());
        $this->assertEquals(6600, $r->getCell('O9')->getCalculatedValue());
        $this->assertEquals(72600, $r->getCell('O11')->getCalculatedValue());
        \App\Models\TalanaContrato::create(['talana_id'=>404, 'desde'=>'2026-11-02'] + $contrato);
        $this->assertSame('Revisar', $generar()->getCell('K15')->getCalculatedValue());
        $this->assertSame('2026-12-01', $persona->fresh()->fecha_ingreso->toDateString());
    }

    public function test_simulacion_por_descarga_conserva_los_saldos_y_muestra_diferencia_diaria(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS QUILICURA SUB');
        $tarifa = $this->createTarifa('QA001', 75000, 10000);
        $persona = collect(['Uno','Dos','Tres'])->map(fn ($p) => [
            'id' => $this->createTalanaWorker($p, $centro)->id, 'porcentaje' => 33.33,
        ]);
        foreach (range(1, 3) as $i) {
            $this->post(route('descarga-contenedores.store'), [
                'centro_costo_id' => $centro->id, 'equipo_descarga' => 'EQUIPO 1', 'fecha' => '2026-11-02',
                'facturacion_mes' => 'NOVIEMBRE', 'turno' => 'NOCHE', 'tarifa_id' => $tarifa->id,
                'participantes_json' => $persona->toJson(), 'contenedor' => 'QATEST'.$i,
            ])->assertSessionHasNoErrors();
        }
        $f = ['tipo' => 'produccion', 'variable' => 0, 'divisor' => 30] + $this->filtrosExcel($centro);
        $item = DescargaContenedor::where('contenedor', 'QATEST1')->firstOrFail();
        $item->update(['raw_row' => ['grupo' => 'Operación A']]);
        $this->get(route('descarga-contenedores.excel'))->assertOk()->assertSee('Operación A');
        $this->getJson(route('descarga-contenedores.excel.conteo', ['grupo' => 'Operación A'] + $f))->assertJson(['total' => 1]);
        foreach (['descarga' => 9999, 'diaria' => 10000] as $modo => $esperado) {
            $libro = $this->excelGenerado(['base_reparto' => $modo] + $f);
            $this->assertEquals($esperado, $libro->getSheetByName('CTRL')->getCell('I2')->getCalculatedValue());
            $r = $libro->getSheetByName('RESUMEN_GENERAL');
            $this->assertEquals($esperado * 3, $r->getCell('O11')->getCalculatedValue());
            $this->assertEquals($esperado * 3 - 29997, $r->getCell('Q8')->getCalculatedValue());
        }
        foreach (['Brazos' => 'OBS WALMART', 'E-commerce' => 'FACT.'] as $grupo => $ultima) {
            $item->update(['raw_row' => ['grupo' => $grupo]]);
            $tabla = $this->excelGenerado(['tipo' => 'general', 'grupo' => $grupo] + $f)->getActiveSheet();
            $this->assertSame($ultima, $tabla->getCell($tabla->getHighestColumn().'1')->getValue());
        }
        $item->participantes()->delete();
        $this->getJson(route('descarga-contenedores.excel.conteo', ['parcial' => 1] + $f))
            ->assertOk()->assertJson(['total' => 2, 'excluidos' => 1]);
        DescargaContenedor::where('contenedor', 'QATEST2')->firstOrFail()
            ->update(['raw_row'=>['alertas'=>['Fila repetida en origen']]]);
        $parcial = $this->excelGenerado(['parcial' => 1] + $f);
        $pendientes = $parcial->getSheetByName('PENDIENTES');
        $this->assertSame('QATEST1', $pendientes->getCell('C2')->getValue());
        $this->assertSame('No', $pendientes->getCell('H2')->getValue());
        $this->assertSame('Falta nómina', $pendientes->getCell('I2')->getValue());
        $this->assertSame('QATEST2', $pendientes->getCell('C3')->getValue());
        $this->assertSame('Sí', $pendientes->getCell('H3')->getValue());
        $resumen = $parcial->getSheetByName('RESUMEN_GENERAL');
        $this->assertStringContainsString('PARCIAL · 1 excluidos', $resumen->getCell('C8')->getValue());
        $this->assertEquals(19998, $resumen->getCell('O11')->getCalculatedValue());
        $this->getJson(route('descarga-contenedores.excel.conteo', ['tipo' => 'general', 'parcial' => 1] + $f))
            ->assertJson(['total' => 3]);
    }

    public function test_contract_refresh_updates_the_directory_and_all_crew_pickers_without_changing_overrides(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $center = $this->createCentroCosto('LTS QUILICURA REFRESH');
        $override = $this->createCentroCosto('LTS CAMPOS DE CHILE REFRESH');
        $sync = app(\App\Services\ContenedoresDotacionSync::class);
        \App\Models\TalanaPersona::create(['talana_id' => 42, 'rut' => '12.345.678-k', 'nombre' => 'Nelson', 'apellido_paterno' => 'Prueba']);
        $data = [
            'persona_talana_id' => 42, 'persona_rut' => '12345678K',
            'cargo_nombre' => 'OPERARIO DESCARGA Y ESTIBA DE CONTENEDORES',
            'centro_costo_nombre' => $center->nombre,
        ];
        $today = now('America/Santiago');
        \App\Models\TalanaContrato::create(['talana_id' => 101, 'desde' => $today->copy()->subDays(10), 'hasta' => $today->copy()->subDay()] + $data);
        \App\Models\TalanaContrato::create(['talana_id' => 103, 'desde' => $today->copy()->addDay(), 'finiquitado' => true] + $data);
        $this->assertSame(1, $sync->run(true)['nuevos']);
        $this->assertDatabaseMissing('talana_trabajadores', ['rut' => '12345678K']);
        $this->assertSame(1, $sync->run()['nuevos']);
        $w = TalanaTrabajador::where('rut', '12345678K')->sole();
        // El contrato vencido sin finiquito ni estado confirmado sigue disponible en ambos buscadores.
        foreach (['Nelson Prueba', '12.345.678-k', '12345678K', '1234567'] as $term) {
            $this->get(route('descarga-contenedores.dotacion', ['buscar' => $term, 'estado' => 'activos']))
                ->assertOk()
                ->assertViewHas('trabajadores', fn ($page) => $page->contains('id', $w->id))
                ->assertViewHas('listaRut', fn ($list) => $list->contains('id', $w->id));
        }
        $this->get(route('descarga-contenedores.dotacion', ['buscar' => 'Otra persona', 'estado' => 'activos']))
            ->assertViewHas('trabajadores', fn ($page) => $page->isEmpty())
            ->assertViewHas('listaRut', fn ($list) => $list->contains('id', $w->id));
        $this->get(route('descarga-contenedores.dotacion', ['estado' => 'inactivos']))
            ->assertViewHas('listaRut', fn ($list) => !$list->contains('id', $w->id));
        $w->update(['centro_operativo_id' => $override->id, 'centro_operativo_nombre' => $override->nombre]);
        $this->assertSame(0, array_sum($sync->run()));
        foreach (['index', 'dotacion', 'create', 'carga-rapida'] as $view) {
            $this->get(route('descarga-contenedores.'.$view))->assertOk()
                ->assertSee('contenedores-rut.js')->assertSee('Nelson Prueba');
        }
        $new = \App\Models\TalanaContrato::create(['talana_id' => 102, 'desde' => $today, 'cargo_nombre' => 'DESCARGADOR'] + $data);
        $this->assertSame(1, $sync->run()['actualizados']);
        $this->assertSame('DESCARGADOR', $w->refresh()->cargo_nombre);
        $this->assertSame($override->id, $w->centro_operativo_id);
        $this->assertSame(1, TalanaTrabajador::where('rut', '12345678K')->count());
        $new->update(['finiquitado' => true]);
        $this->assertSame(1, $sync->run()['desactivados']);
        $this->assertFalse($w->refresh()->activo);
        $this->get(route('descarga-contenedores.create'))->assertDontSee('Nelson Prueba');
    }

    public function test_rut_directory_includes_all_filtered_pages_and_protects_manual_entries(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $cc = $this->createCentroCosto('LTS QUILICURA LISTA QA');
        for ($i = 0; $i < 32; $i++) {
            $this->createTalanaWorker('Prueba '.$i, $cc, ['rut' => (11111000 + $i).'K', 'origen' => 'manual_contenedores']);
        }
        \App\Models\TalanaContrato::create([
            'talana_id' => 108, 'persona_talana_id' => 27, 'persona_nombre' => 'Otra ficha',
            'persona_rut' => '11.111.000-K', 'centro_costo_nombre' => $cc->nombre, 'cargo_nombre' => 'OPERARIO',
        ]);
        $this->assertSame(1, app(\App\Services\ContenedoresDotacionSync::class)->run()['conflictos']);
        $this->assertSame('Prueba 0', TalanaTrabajador::where('rut', '11111000K')->sole()->nombre);
        $this->get(route('descarga-contenedores.dotacion', ['centro_costo_id' => $cc->id]))
            ->assertOk()->assertViewHas('listaRut', fn ($rows) => $rows->count() === 32)
            ->assertViewHas('trabajadores', fn ($page) => $page->count() === 30);
    }

    public function test_talana_sync_refreshes_eligible_crew_only_after_real_contract_import(): void
    {
        config(['services.talana.empresas' => [7 => 'SAEP']]);
        $api = $this->mock(\App\Services\TalanaService::class);
        $person = ['id' => 801, 'name' => 'Nelson Antonio', 'paternalSurname' => 'Prueba', 'rut' => '11.222.333-4'];
        $api->shouldReceive('personas')->twice()->andReturn([$person]);
        $contract = [
            'empleadoDetails' => $person, 'cargo' => 'OPERARIO DESCARGA',
            'centroCosto' => ['nombre' => 'LTS QUILICURA'], 'desde' => '2025-01-01', 'activo' => true,
        ];
        $api->shouldReceive('contratos')->twice()->andReturn([
            ['id' => 602] + $contract,
            ['id' => 603, 'activo' => false, 'empleadoDetails' => ['id' => 802, 'name' => 'Inactivo', 'rut' => '11111111-1']] + $contract,
            ['id' => 604, 'cargo' => 'ADMINISTRATIVO', 'empleadoDetails' => ['id' => 803, 'name' => 'Oficina', 'rut' => '11001001-1']] + $contract,
        ]);
        $this->artisan('talana:sync-db', ['--solo-contratos' => true, '--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('talana_trabajadores', 0);
        $this->artisan('talana:sync-db', ['--solo-contratos' => true])->assertSuccessful();
        $this->assertDatabaseCount('talana_trabajadores', 1);
        $this->assertNotNull(cache('contenedores_dotacion_sync'));
        $this->actingAs($this->createSuperAdminUser())
            ->get(route('descarga-contenedores.dotacion', ['buscar' => 'Nelson Prueba']))
            ->assertOk()->assertSee('Nelson Antonio Prueba');
    }

    public function test_excel_quilicura_valoriza_por_caja_y_concilia_variable_por_equipo(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS QUILICURA SUB');
        $tarifa = $this->createTarifa('CAJ001', 97, 33, 'CAJA DE CARNE');
        $personas = collect(['Uno','Dos','Tres'])->map(fn ($nombre) => [
            'id' => $this->createTalanaWorker($nombre, $centro, ['fecha_ingreso' => '2026-08-01'])->id,
            'porcentaje' => 33.33,
        ]);
        $this->get(route('descarga-contenedores.excel'))->assertOk()->assertSee('Producción y variable');
        $base = [
            'centro_costo_id' => $centro->id, 'equipo_descarga' => 'EQUIPO 1', 'fecha' => '2026-11-02',
            'facturacion_mes' => 'NOVIEMBRE', 'turno' => 'NOCHE', 'tarifa_id' => $tarifa->id,
            'participantes_json' => $personas->toJson(), 'observacion_interna' => 'NO PUBLICAR',
            'observacion_cliente' => '=1+2',
        ];
        $this->post(route('descarga-contenedores.store'), $base + ['contenedor'=>'PRUEBA01','cajas'=>1033])
            ->assertSessionHasNoErrors();
        $d = DescargaContenedor::where('contenedor','PRUEBA01')->firstOrFail();
        $this->assertEquals(34089, $d->pago_colaborador_snapshot);
        $this->assertEquals(100201, $d->cobro_total_snapshot);
        $this->assertEquals([11363,11363,11363], $d->participantes->pluck('monto_calculado')->all());
        $this->assertSame('caja', $d->unidad_cobro_snapshot);
        $this->assertEquals(33, $d->pago_unitario_snapshot);
        $cnt = $this->createTarifa('CNT001', 75000, 33000);
        foreach (range(2,4) as $i) {
            $this->post(route('descarga-contenedores.store'), ['contenedor'=>"PRUEBA0$i",'tarifa_id'=>$cnt->id] + $base)
                ->assertSessionHasNoErrors();
        }
        $f = $this->filtrosExcel($centro);
        $this->post(route('descarga-contenedores.excel.descargar'), ['estado'=>'validado'] + $f)->assertSessionHasErrors('desde');
        $general = $this->excelGenerado($f);
        $this->assertSame('NOCHE', $general->getActiveSheet()->getCell('W2')->getValue());
        $this->assertSame('CAJ001', $general->getActiveSheet()->getCell('V2')->getValue());
        $this->assertSame(5, $general->getActiveSheet()->getHighestDataRow());
        $proforma = $this->excelGenerado(['tipo'=>'proforma'] + $f);
        $this->assertEquals(325201, $proforma->getSheetByName('GLOSA_CLIENTE')->getCell('F28')->getCalculatedValue());
        $hojaCliente = $proforma->getSheetByName('GLOSA_CLIENTE');
        $filaDescuento = collect($hojaCliente->toArray(null, false, false, true))
            ->search(fn ($fila) => $fila['B'] === 'DESCUENTO');
        $this->assertNotFalse($filaDescuento);
        $this->assertEquals(0, $hojaCliente->getCell("D$filaDescuento")->getValue());
        $hojaCliente->setCellValue("D$filaDescuento", 0.1);
        $proforma->getCalculationEngine()->clearCalculationCache();
        $this->assertEquals(292680.9, $hojaCliente->getCell('F28')->getCalculatedValue());
        $this->assertSame('s', $proforma->getSheetByName('LTS_QUILICURA')->getCell('O2')->getDataType());
        $this->assertStringNotContainsString('NO PUBLICAR', json_encode($proforma->getSheetByName('LTS_QUILICURA')->toArray()));
        $prod = $this->excelGenerado(['tipo'=>'produccion', 'variable'=>9.09090909,'divisor'=>31,'bono'=>87500,'corte'=>'2026-11-01'] + $f);
        $ctrl = $prod->getSheetByName('CTRL');
        $this->assertEquals(133089, $ctrl->getCell('G2')->getCalculatedValue());
        $this->assertEquals(44363, $ctrl->getCell('I2')->getCalculatedValue());
        $this->assertEquals(0, $ctrl->getCell('J2')->getCalculatedValue());
        $res = $prod->getSheetByName('RESUMEN_GENERAL');
        $this->assertEquals(133089, $res->getCell('O8')->getCalculatedValue());
        $this->assertEqualsWithDelta(133089 / 11, $res->getCell('O9')->getCalculatedValue(), 0.01);
        $this->assertEquals(0, $res->getCell('O10')->getCalculatedValue());
        $asist = $prod->getSheetByName('ASIST');
        $this->assertCount(3, $asist->getDataValidationCollection());
        $asist->setCellValue('F2', 'SÍ');
        $asist->setCellValue('F3', 'SÍ');
        $asist->setCellValue('D3', 1);
        $asist->setCellValue('F4', 'SÍ');
        $asist->setCellValue('E4', 1);
        $prod->getCalculationEngine()->clearCalculationCache();
        $this->assertEquals(2823, $res->getCell('O10')->getCalculatedValue());
        $this->assertEquals(2823, $prod->getSheetByName('FORMATO_CENTRO')->getCell('O10')->getCalculatedValue());
        $this->assertEquals(0, $asist->getCell('G3')->getCalculatedValue());
        $this->assertEquals(0, $asist->getCell('G4')->getCalculatedValue());
        $this->assertEquals(0, $res->getCell('Q8')->getCalculatedValue());
        $asist->setCellValue('I2', 31);
        $prod->getCalculationEngine()->clearCalculationCache();
        $this->assertEquals(87500, $res->getCell('O10')->getCalculatedValue());
        $asist->setCellValue('I2', 0);
        $prod->getCalculationEngine()->clearCalculationCache();
        $this->assertEquals(0, $res->getCell('O10')->getCalculatedValue());
        $this->assertSame('borrador', $d->fresh()->estado);
        $d->participantes()->first()->update(['porcentaje_participacion' => 60]);
        $this->post(route('descarga-contenedores.excel.descargar'), ['tipo'=>'produccion','variable'=>0,'divisor'=>30]+$f)
            ->assertSessionHasErrors('tipo');
        $this->assertSame('borrador', $d->fresh()->estado);
    }

    public function test_formato_mensual_cruza_el_ano_y_conserva_tarifas_y_todas_las_filas(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS CAMPOS DE CHILE SUB');
        $personas = collect(range(1, 18))->map(fn ($i) => $this->createTalanaWorker('Operario '.$i, $centro)->id);
        $tarifa = $this->createTarifa('CNT001', 75000, 33000);
        foreach (['2026-12-31', '2027-01-01', '2027-01-31', '2027-02-01'] as $i=>$fecha) {
            if ($i === 2) {
                $tarifa->update(['costo_unitario'=>80000]);
            }
            $this->post(route('descarga-contenedores.store'), [
                'centro_costo_id'=>$centro->id, 'fecha'=>$fecha, 'contenedor'=>'QA-MES-'.$i,
                'equipo_descarga'=>'Equipo 1', 'tarifa_id'=>$tarifa->id,
                'participantes_json'=>$personas->toJson(),
            ])->assertSessionHasNoErrors();
        }
        $f = ['desde'=>'2027-01-01','hasta'=>'2027-01-31','periodo'=>'2027-01'] + $this->filtrosExcel($centro);
        $this->get(route('descarga-contenedores.excel'))->assertOk()->assertSee('Usar mes completo');
        $libro = $this->excelGenerado(['tipo'=>'proforma']+$f);
        $glosa = $libro->getSheetByName('GLOSA_CLIENTE');
        $this->assertSame('PROFORMA ENERO 2027', $glosa->getCell('B3')->getValue());
        $this->assertSame('P012027', $glosa->getCell('F4')->getValue());
        $this->assertSame('CTN001', $glosa->getCell('B14')->getValue());
        $this->assertSame('CTN001', $glosa->getCell('B19')->getValue());
        $this->assertEquals(155000, $glosa->getCell('F22')->getCalculatedValue());
        $this->assertEquals(184450, $glosa->getCell('F24')->getCalculatedValue());
        $this->assertEquals(3, $libro->getSheetByName('CAMPOS DE CHILE')->getHighestDataRow());
        $prod = $this->excelGenerado(['tipo'=>'produccion','variable'=>10,'divisor'=>31]+$f);
        $vista = $prod->getSheetByName('FORMATO_CENTRO');
        $this->assertSame('2027-01', $vista->getCell('O2')->getValue());
        $this->assertEquals(32, $vista->getHighestDataRow());
        $this->assertEquals(1833*18*2, $vista->getCell('O8')->getCalculatedValue());
        $this->assertEqualsWithDelta(1833*18*2*1.10, $vista->getCell('O11')->getCalculatedValue(), .001);
        $this->assertEquals($prod->getSheetByName('RESUMEN_GENERAL')->getCell('O11')->getCalculatedValue(),
            $vista->getCell('O11')->getCalculatedValue());
        $this->assertEquals(0, $vista->getCell('O10')->getCalculatedValue());
        $this->assertSame(4, DescargaContenedor::where('centro_costo_id',$centro->id)->where('estado','borrador')->count());
    }

    public function test_excel_penon_deja_descuento_en_cero_hasta_editar_el_porcentaje_en_excel(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('EL PEÑÓN');
        $f = ['tipo'=>'proforma'] + $this->filtrosExcel($centro);
        $this->post(route('descarga-contenedores.excel.descargar'), $f+['ajuste'=>-1837000])->assertSessionHasErrors('ajuste');
        $tarifa = $this->createTarifa('AHL001', 500, 320.83, 'APOYO HAULER');
        $this->post(route('descarga-contenedores.store'), [
            'centro_costo_id'=>$centro->id, 'fecha'=>'2026-11-02', 'contenedor'=>'HAULER',
            'pallets'=>7348, 'tarifa_id'=>$tarifa->id,
        ])->assertSessionHasNoErrors();
        $excel = $this->excelGenerado($f);
        $this->assertNotNull($excel->getSheetByName('P11_LTS_EL_PEÑON_CONT'));
        $this->assertNotNull($excel->getSheetByName('P11_MMPP_ACEITES'));
        $this->assertSame('AHL001', $excel->getSheetByName('P11_ADICIONALES')->getCell('U2')->getValue());
        $glosa = $excel->getSheetByName('GLOSA_CLIENTE');
        $this->assertEquals(3674000, $glosa->getCell('F23')->getCalculatedValue());
        $this->assertEquals(0, $glosa->getCell('D32')->getValue());
        $this->assertEquals(0, $glosa->getCell('F32')->getCalculatedValue());
        $this->assertEquals(3674000, $glosa->getCell('F35')->getCalculatedValue());
        $glosa->setCellValue('D32', 0.5);
        $excel->getCalculationEngine()->clearCalculationCache();
        $this->assertEquals(1837000, $glosa->getCell('F35')->getCalculatedValue());
        $this->assertEquals(2186030, $glosa->getCell('F37')->getCalculatedValue());
        $this->assertEquals(3674000, DescargaContenedor::where('contenedor', 'HAULER')->value('cobro_total_snapshot'));
        $this->post(route('descarga-contenedores.excel.descargar'), ['tipo'=>'produccion','variable'=>0,'divisor'=>30]+$f)
            ->assertSessionHasErrors('tipo');
    }

    public function test_proforma_conciliada_aisla_el_cobro_del_pago_y_controla_cambios_de_lote(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('EL PEÑÓN');
        $lote = DescargaContenedorCarga::create([
            'nombre'=>'Lote QA', 'origen'=>'excel', 'filas_detectadas'=>2, 'filas_creadas'=>2,
            'filas_con_alertas'=>0, 'creado_por'=>auth()->id(),
        ]);
        foreach ([$this->createTarifa('PAS002',150000,66000), $this->createTarifa('AHL001',500,320.83)] as $tarifa) {
            $this->post(route('descarga-contenedores.store'), [
                'centro_costo_id'=>$centro->id, 'fecha'=>'2026-11-02', 'contenedor'=>$tarifa->codigo,
                'pallets'=>20, 'cajas'=>42, 'tarifa_id'=>$tarifa->id,
            ])->assertSessionHasNoErrors();
        }
        DescargaContenedor::where('centro_costo_id',$centro->id)->update(['carga_id'=>$lote->id]);
        $datos = $lote->descargas()->orderBy('id')->get();
        $d = $datos->first();
        $lote->update(['raw_payload'=>['proforma'=>[
            'grupo'=>'El Peñón', 'periodo'=>'2026-11', 'firma'=>ConciliacionProforma::firma($datos),
            'neto'=>85000, 'fila_neto'=>35, 'fila_descuento'=>32,
            'lineas'=>[
                'CNT001'=>['fila'=>17, 'detalle'=>'Estándar', 'item'=>'CNT001'],
                'AHL001'=>['fila'=>23, 'detalle'=>'Hauler', 'item'=>'AHL001'],
            ],
            'correcciones'=>[$d->id=>['origen'=>ConciliacionProforma::huella($d), 'fact'=>'CNT001',
                'proceso'=>'Estándar', 'precio'=>75000, 'cajas'=>null, 'pallets'=>12]],
        ]]]);
        $this->get(route('descarga-contenedores.excel',['tipo'=>'proforma']))->assertOk()
            ->assertSee('Proformas conciliadas')->assertSee('85.000')->assertDontSee('name="ajuste"', false)->assertSee('form="excel-lote"', false);
        $post = ['tipo'=>'proforma', 'carga_id'=>$lote->id];
        $url = route('descarga-contenedores.excel.descargar');
        $excel = $this->excelGenerado($post);
        $glosa = $excel->getSheetByName('GLOSA_CLIENTE');
        $this->assertEquals(75000, $glosa->getCell('F17')->getCalculatedValue());
        $this->assertEquals(0, $glosa->getCell('D32')->getValue());
        $this->assertEquals(10000, $glosa->getCell('E32')->getCalculatedValue());
        $this->assertEquals(0, $glosa->getCell('F32')->getCalculatedValue());
        $this->assertEquals(85000, $glosa->getCell('F35')->getCalculatedValue());
        $this->assertEquals(101150, $glosa->getCell('F37')->getCalculatedValue());
        $glosa->setCellValue('D32', 0.5);
        $excel->getCalculationEngine()->clearCalculationCache();
        $this->assertEquals(-5000, $glosa->getCell('F32')->getCalculatedValue());
        $this->assertEquals(95200, $glosa->getCell('F37')->getCalculatedValue());
        $hoja = $excel->getSheetByName('P11_LTS_EL_PEÑON_CONT');
        $this->assertNull($hoja->getCell('L2')->getValue());
        $this->assertEquals(12, $hoja->getCell('M2')->getValue());
        $this->assertSame('CNT001', $hoja->getCell('U2')->getValue());
        $this->assertSame($d->getAttributes(), $d->fresh()->getAttributes());
        $this->assertEquals(66000, $d->fresh()->pago_colaborador_snapshot);
        $general = $this->excelGenerado($this->filtrosExcel($centro))->getActiveSheet();
        $this->assertSame('PAS002', $general->getCell('U2')->getValue());
        $this->assertEquals(42, $general->getCell('L2')->getValue());
        $this->post($url, ['tipo'=>'general']+$post)->assertSessionHasErrors('tipo');
        $this->post($url, $post+['ajuste'=>-5000])->assertSessionHasErrors('ajuste');
        $f = ['tipo'=>'proforma']+$this->filtrosExcel($centro);
        $this->post($url, $f+['ajuste'=>-5000,'motivo'=>'Ajuste'])->assertSessionHasErrors('ajuste');
        $this->assertEquals(85000, $this->excelGenerado($f)->getSheetByName('_control')->getCell('B10')->getCalculatedValue());
        $d->update(['cajas'=>500]);
        $this->post($url, $post)->assertSessionHasErrors('tipo');
        $lote->update(['origen'=>'pegado']);
        $this->post($url, $post)->assertNotFound();
    }

    public function test_simulacion_por_jornada_no_inventa_participaciones_y_separa_pendientes(): void
    {
        Storage::fake('local');
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS CAMPOS DE CHILE SUB');
        $tarifa = $this->createTarifa('CNT001', 75000, 33001);
        foreach (['UNO', 'DOS', 'TRES', 'CUATRO'] as $codigo) {
            $this->post(route('descarga-contenedores.store'), [
                'centro_costo_id'=>$centro->id, 'fecha'=>'2026-11-02',
                'contenedor'=>$codigo, 'tarifa_id'=>$tarifa->id,
            ])->assertSessionHasNoErrors();
        }
        DescargaContenedor::where('centro_costo_id', $centro->id)->update([
            'raw_row'=>json_encode(['grupo'=>'Campos de Chile']),
        ]);
        $fuente = [
            'periodo'=>'2026-11', 'grupo'=>'Campos de Chile', 'centro_id'=>$centro->id,
            'tarifa'=>33001, 'variable'=>3000, 'origen'=>'QA.xlsx',
            'personas'=>[
                4=>['nombre'=>'Primera', 'rut'=>'11111111-1', 'fila'=>15, 'base_original'=>33000],
                5=>['nombre'=>'Segunda', 'rut'=>'22222222-2', 'fila'=>16, 'base_original'=>33000],
            ],
            'equipos'=>[
                ['fecha'=>'2026-11-02', 'equipo'=>1, 'cantidad'=>2, 'asist'=>[4,5], 'divisor'=>1],
                ['fecha'=>'2026-11-02', 'equipo'=>2, 'cantidad'=>1, 'asist'=>[4], 'divisor'=>1],
                ['fecha'=>'2026-11-02', 'equipo'=>3, 'cantidad'=>1, 'asist'=>[], 'divisor'=>2],
            ],
        ];
        $guardar = fn ($datos) => Storage::disk('local')->put('contenedores/jornadas/prueba.enc',
            \Illuminate\Support\Facades\Crypt::encryptString(json_encode($datos)));
        $guardar($fuente);
        $url = route('descarga-contenedores.excel.descargar');
        $post = ['tipo'=>'produccion','jornada'=>'prueba'];
        $this->get(route('descarga-contenedores.excel',['tipo'=>'produccion']))->assertOk()
            ->assertSee('3 descargas con nómina')->assertSee('form="excel-jornada"', false);
        $this->post($url, ['tipo'=>'proforma']+$post)->assertSessionHasErrors('tipo');
        $this->post($url, ['jornada'=>'../prueba']+$post)->assertSessionHasErrors('jornada');
        $this->post($url, ['jornada'=>'ausente']+$post)->assertNotFound();
        $libro = $this->excelGenerado($post);
        $res = $libro->getSheetByName('RESUMEN_GENERAL');
        foreach (['C8'=>3, 'C9'=>1, 'C10'=>4, 'F9'=>33001, 'F10'=>2, 'E15'=>1, 'L15'=>66001,
            'L16'=>33000, 'O8'=>99001, 'O10'=>0] as $celda=>$valor) {
            $this->assertEquals($valor, $res->getCell($celda)->getCalculatedValue(), $celda);
        }
        $this->assertEqualsWithDelta(99001*3000/33001, $res->getCell('O9')->getCalculatedValue(), 0.001);
        $this->assertSame('Revisar divisor', $libro->getSheetByName('CTRL')->getCell('K2')->getCalculatedValue());
        $this->assertNull($libro->getSheetByName('CTRL')->getCell('H4')->getValue());
        $this->assertEquals(3, $libro->getSheetByName('PENDIENTES')->getCell('B2')->getValue());
        $this->assertFalse(DescargaContenedor::where('centro_costo_id',$centro->id)->has('participantes')->exists());
        $mal = $fuente;
        $mal['equipos'][0]['asist'] = [4,4,5];
        $guardar($mal);
        $this->post($url, $post)->assertSessionHasErrors('jornada');
        $guardar($fuente);
        DescargaContenedor::where('contenedor','UNO')->update(['fecha'=>'2026-11-03']);
        $this->post($url, $post)->assertSessionHasErrors('jornada');
        $this->actingAs($this->createContainerModuleUser(true,'CONTENEDORES_LLENADOR','Llenador'));
        $this->post($url, $post)->assertForbidden();
    }

    public function test_excel_restringido_y_cantidades_faltantes_bloquean_valorizacion(): void
    {
        $this->actingAs($this->createContainerModuleUser(true,'CONTENEDORES_LLENADOR','Llenador'));
        $this->get(route('descarga-contenedores.excel'))->assertForbidden();
        $this->getJson(route('descarga-contenedores.excel.conteo'))->assertForbidden();
        $this->post(route('descarga-contenedores.excel.descargar'))->assertForbidden();
        $tarifa = $this->createTarifa('CAJ001', 97, 33);
        $this->assertTrue($tarifa->importes([])['requiere_revision_tarifa']);
        $this->assertNull($tarifa->importes(['cajas'=>0])['pago_colaborador_snapshot']);
        $tarifa->unidad_pago = 'descarga';
        $datos = $tarifa->importes(['cajas'=>1225]);
        $this->assertEquals(33, $datos['pago_colaborador_snapshot']);
        $this->assertEquals(118825, $datos['cobro_total_snapshot']);
    }

    public function test_tarifa_por_caja_en_carga_masiva_y_cambio_de_cantidad_en_borrador(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS QUILICURA SUB');
        $worker = $this->createTalanaWorker('Prueba cantidades', $centro);
        $tarifa = $this->createTarifa('QA-CAJ', 97, 33, 'Cajas', false, $centro);
        $tarifa->update(['unidad_pago' => 'caja', 'unidad_cobro' => 'caja']);
        $datos = [
            'centro_costo_id' => $centro->id,
            'operacion' => 'WM',
            'fecha' => '2026-11-15',
            'contenedor' => 'TESTBOX1',
            'fact_codigo' => 'QA-CAJ',
            'turno' => 'NOCHE',
            'observacion_interna' => 'Nota interna',
            'observacion_cliente' => 'Nota cliente',
            'feriado' => 'SI',
            'cajas' => 1225,
            'participantes' => [$worker->id],
        ];
        $this->post(route('descarga-contenedores.store-bulk'), [
            'nombre' => 'Prueba de carga',
            'registros_json' => json_encode([$datos]),
        ])->assertSessionHasNoErrors();
        $d = DescargaContenedor::where('contenedor', 'TESTBOX1')->firstOrFail();
        $this->assertEquals(40425, $d->pago_colaborador_snapshot);
        $this->assertSame('NOCHE', $d->turno);
        $this->assertTrue($d->feriado);
        $this->assertSame('Nota cliente', $d->observacion_cliente);
        $this->patchJson(route('descarga-contenedores.rapido', $d), ['cajas' => 1352])->assertOk();
        $this->assertEquals(44616, $d->fresh()->pago_colaborador_snapshot);
        $this->assertEquals(44616, $d->participantes()->firstOrFail()->monto_calculado);
        $this->patch(route('descarga-contenedores.validar', $d))->assertSessionHas('success');
        $this->patchJson(route('descarga-contenedores.rapido', $d), ['cajas' => 50])
            ->assertUnprocessable()->assertJsonValidationErrors('cajas');
        $this->assertEquals(1352, $d->fresh()->cajas);
    }

    public function test_excel_conteo_respeta_filtros_y_ofrece_borradores_del_mismo_centro(): void
    {
        $this->actingAs($this->createSuperAdminUser());
        $centro = $this->createCentroCosto('LTS QUILICURA SUB');
        $otro = $this->createCentroCosto('LTS EL PEÑÓN SUB');
        $f = $this->filtrosExcel($centro);
        $this->get(route('descarga-contenedores.excel'))->assertOk()
            ->assertSee('contenedores-excel.js')->assertSee('contenedores-excel.css');
        $crear = fn ($codigo, $cambios = []) => DescargaContenedor::create($cambios + [
            'centro_costo_id' => $centro->id, 'estado' => 'borrador', 'origen' => 'manual',
            'creado_por' => auth()->id(), 'fecha' => '2026-11-30', 'contenedor' => $codigo,
            'tarifa_cliente_snapshot' => 'WM', 'facturacion_mes' => 'NOVIEMBRE',
        ]);
        $crear('UNO');
        $crear('DOS', ['fecha' => '2026-11-01']);
        $crear('TRES', ['tarifa_cliente_snapshot' => 'OTRO']);
        $crear('CUATRO', ['facturacion_mes' => 'DICIEMBRE']);
        $crear('CINCO', ['fecha' => '2026-12-01']);
        $crear('SEIS', ['centro_costo_id' => $otro->id]);
        $crear('SIETE')->delete();

        $contar = fn ($datos) => $this->getJson(route('descarga-contenedores.excel.conteo', $datos + $f));
        $filtros = ['cliente' => 'WM', 'facturacion_mes' => 'NOVIEMBRE'];
        $contar(['estado' => 'confirmados'] + $filtros)->assertOk()
            ->assertExactJson(['total' => 0, 'clientes' => 0, 'borradores' => 2, 'limite' => 2000]);
        $contar([])->assertJson(['total' => 4, 'clientes' => 2, 'borradores' => 0]);
        $cantidad = $contar($filtros)->assertJson(['total' => 2, 'clientes' => 1])->json('total');
        $this->assertSame($cantidad + 1, $this->excelGenerado($filtros + $f)->getActiveSheet()->getHighestDataRow());
        $crear('OCHO', ['estado' => 'validado']);
        $crear('NUEVE', ['estado' => 'liquidado']);
        $contar(['estado' => 'confirmados'])->assertJson(['total' => 2, 'borradores' => 0]);
        $contar(['hasta' => '2026-10-31'])->assertUnprocessable()->assertJsonValidationErrors('hasta');
    }

    private function filtrosExcel(CentroCosto $centro): array
    {
        return ['tipo'=>'general','desde'=>'2026-11-01','hasta'=>'2026-11-30','estado'=>'borrador',
            'centro_costo_id'=>$centro->id,'formato'=>'auto','periodo'=>'2026-11'];
    }

    private function excelGenerado(array $datos): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $respuesta = $this->post(route('descarga-contenedores.excel.descargar'), $datos);
        $respuesta->assertSessionHasNoErrors()->assertOk()->assertDownload();
        $ruta = tempnam(sys_get_temp_dir(), 'saep');
        try {
            file_put_contents($ruta, $respuesta->streamedContent());

            return (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($ruta);
        } finally {
            unlink($ruta);
        }
    }

    private function createSuperAdminUser(): User
    {
        $role = Rol::firstOrCreate(
            ['codigo' => 'SUPER_ADMIN'],
            ['nombre' => 'Super Admin']
        );

        $user = User::create([
            'name' => 'Supervisor Descarga Test',
            'email' => 'descarga-superadmin-' . uniqid() . '@saep.local',
            'rol_id' => $role->id,
            'password' => Hash::make('Saep2026!'),
            'activo' => true,
            'acepta_politica_datos' => true,
            'fecha_aceptacion_politica' => now(),
            'must_change_password' => false,
        ]);

        ConsentimientoDatos::create([
            'user_id' => $user->id,
            'version_politica' => PrivacyPolicy::VERSION,
            'texto_aceptado' => PrivacyPolicy::internalConsentText(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Feature test',
            'fecha_aceptacion' => now(),
            'vigente' => true,
        ]);

        return $user;
    }

    private function createContainerModuleUser(bool $puedeEditar, ?string $roleCode = null, ?string $roleName = null, bool $puedeEliminar = false): User
    {
        $roleCode ??= 'CONTENEDORES_' . ($puedeEditar ? 'COORDINADOR' : 'CAPTURADOR');
        $roleName ??= $puedeEditar ? 'Coordinador Contenedores' : 'Capturador Contenedores';

        $role = Rol::firstOrCreate(
            ['codigo' => $roleCode],
            ['nombre' => $roleName]
        );

        $modulo = Modulo::where('slug', 'descarga_contenedores')->firstOrFail();
        $role->modulos()->syncWithoutDetaching([
            $modulo->id => [
                'puede_ver' => true,
                'puede_crear' => true,
                'puede_editar' => $puedeEditar,
                'puede_eliminar' => $puedeEliminar,
            ],
        ]);

        $user = User::create([
            'name' => 'Usuario Captura Contenedores',
            'email' => 'captura-contenedores-' . uniqid() . '@saep.local',
            'rol_id' => $role->id,
            'password' => Hash::make('Saep2026!'),
            'activo' => true,
            'acepta_politica_datos' => true,
            'fecha_aceptacion_politica' => now(),
            'must_change_password' => false,
        ]);

        ConsentimientoDatos::create([
            'user_id' => $user->id,
            'version_politica' => PrivacyPolicy::VERSION,
            'texto_aceptado' => PrivacyPolicy::internalConsentText(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Feature test',
            'fecha_aceptacion' => now(),
            'vigente' => true,
        ]);

        return $user;
    }

    private function createCentroCosto(string $nombre): CentroCosto
    {
        return CentroCosto::create([
            'codigo' => 'DC-' . strtoupper(substr(md5($nombre . uniqid()), 0, 10)),
            'nombre' => $nombre,
            'razon_social' => 'NORMAL',
            'activo' => true,
        ]);
    }

    private function createTarifa(
        string $codigo,
        float $costo,
        float $pago,
        string $proceso = 'CONTENEDOR QA',
        bool $requiereRevision = false,
        ?CentroCosto $centro = null
    ): DescargaContenedorTarifa {
        return DescargaContenedorTarifa::create([
            'cliente' => 'WM',
            'centro_costo_id' => $centro?->id,
            'codigo' => $codigo,
            'proceso' => $proceso,
            'costo_unitario' => $costo,
            'pago_colaborador' => $pago,
            'requiere_revision' => $requiereRevision,
            'activo' => true,
        ]);
    }

    private function createTalanaWorker(string $nombre, CentroCosto $centro, array $overrides = []): TalanaTrabajador
    {
        $suffix = strtoupper(substr(md5($nombre . uniqid()), 0, 6));
        $centroNombreTalana = $this->managedCenterNameForTest($centro->nombre);

        return TalanaTrabajador::create(array_merge([
            'talana_id' => 'TAL-' . $suffix,
            'rut' => random_int(10000000, 25000000) . 'K',
            'nombre' => $nombre,
            'apellido_paterno' => 'QA',
            'email' => strtolower(str_replace(' ', '.', $nombre)) . '.' . strtolower($suffix) . '@talana.test',
            'centro_costo_id' => $centro->id,
            'centro_costo_nombre' => $centroNombreTalana,
            'cargo_nombre' => 'Descargador',
            'activo' => true,
            'origen' => 'talana_csv',
            'raw_payload' => ['test' => true],
        ], $overrides));
    }

    private function managedCenterNameForTest(string $nombre): string
    {
        foreach (['LTS ', 'MAERSK ', 'DHL ', 'ECOMMERCE', 'TRANSPORTE', 'BRAZO'] as $keyword) {
            if (str_contains(mb_strtoupper($nombre), $keyword)) {
                return $nombre;
            }
        }

        return 'LTS QUILICURA ' . $nombre;
    }
}
