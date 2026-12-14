<?php

namespace Tests\Feature;

use App\Http\Controllers\CartaGanttController;
use App\Models\ProgramaSst;
use App\Models\Rol;
use App\Models\SstActividad;
use App\Models\User;
use App\Services\CartaGanttPdfReportData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CartaGanttMonthlyProgressTest extends TestCase
{
    private SstActividad $activity;
    private User $editor;
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config(['database.default' => 'gantt_monthly_test', 'database.connections.gantt_monthly_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
        Schema::create('centros_costo', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->boolean('activo')->default(true);
        });
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_03_23_193042_create_carta_gantt_tables.php',
            '2026_03_24_000001_add_columns_to_carta_gantt_tables.php',
            '2026_04_10_160039_add_cantidad_to_carta_gantt_tables.php',
            '2026_07_14_000001_create_programa_sst_asignados_table.php',
            '2026_07_15_000002_create_sst_actividad_logs_table.php',
            '2026_10_02_150000_add_gantt_view_and_occurrence_tracking.php',
            '2026_10_02_180000_create_sst_seguimiento_semanas.php',
            '2026_10_08_000001_add_permitir_exceder_meta_to_sst_actividades.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('users', fn (Blueprint $t) => $t->softDeletes());
        DB::table('roles')->insert(['id' => 1, 'codigo' => 'QA', 'nombre' => 'QA']);
        DB::table('users')->insert(['id' => 1, 'rol_id' => 1, 'name' => 'Editor', 'email' => 'qa@example.test', 'password' => 'unused']);
        $this->editor = Mockery::mock(User::class)->makePartial();
        $this->editor->id = 1;
        $this->editor->shouldReceive('tieneAcceso')->andReturn(true);
        Auth::setUser($this->editor);
        $program = ProgramaSst::create(['anio' => 2026, 'titulo' => 'Plan QA', 'responsable_id' => 1]);
        $category = $program->categorias()->create(['nombre' => 'Inspecciones']);
        $this->activity = $category->actividades()->create([
            'nombre' => 'Inspección mensual', 'periodicidad' => 'MENSUAL', 'cantidad_programada' => 1,
            'fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-31',
        ]);
        $this->activity->seguimiento()->create(['mes' => 10, 'programado' => true, 'cantidad_realizada' => 0]);
    }

    protected function tearDown(): void
    {
        DB::purge('gantt_monthly_test');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    private function record(int $direction = 1, string $week = '2026-10-05')
    {
        $request = Request::create('/', 'POST', ['mes' => 10, 'semana_inicio' => $week, 'direccion' => $direction]);
        $request->setUserResolver(fn () => $this->editor);
        return app(CartaGanttController::class)->updateSeguimientoSemana($request, $this->activity->fresh());
    }

    private function edit(int $target, bool $allow): void
    {
        $request = Request::create('/', 'PUT', [
            'nombre' => $this->activity->nombre, 'periodicidad' => 'MENSUAL',
            'cantidad_programada' => $target, 'permitir_exceder_meta' => $allow ? '1' : '0',
            'estado' => 'COMPLETADA', 'has_meses_prog' => 1, 'meses_prog' => [10],
        ]);
        $request->setUserResolver(fn () => $this->editor);
        app(CartaGanttController::class)->updateActividad($request, $this->activity->fresh());
    }

    public function test_dashboard_uses_weekly_occurrences_like_the_program_and_annual_report(): void
    {
        $this->editor->setRelation('rol', new Rol(['codigo' => 'COORDINACION', 'nombre' => 'Coordinación']));
        $program = $this->activity->categoria->programa;
        $program->update(['estado' => 'ACTIVO']);
        $this->activity->update(['periodicidad' => 'SEMANAL', 'cantidad_programada' => 9]);
        $this->activity->sincronizarOcurrencias();
        $this->activity->ocurrencias()->whereDate('fecha_programada', '2026-10-01')->update(['realizado' => true]);
        $this->activity->seguimiento()->update(['cantidad_realizada' => 3]);

        $request = Request::create('/carta-gantt/dashboard', 'GET', ['anio' => 2026]);
        $request->setUserResolver(fn () => $this->editor);
        $resumen = app(CartaGanttController::class)->dashboard($request)->getData()['dashboard']['resumen'];
        $report = (new CartaGanttPdfReportData)->build($program->fresh(), 'anual');

        $this->assertSame(5.0, $resumen['planificado']);
        $this->assertSame(1.0, $resumen['real']);
        $this->assertSame(20.0, $resumen['real_porcentaje']);
        $this->assertSame(20, $program->porcentaje_realizado);
        $this->assertSame(20, $report['pct']);
    }

    public function test_program_cards_follow_the_filtered_programs(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $program = $this->activity->categoria->programa;
        $program->update(['estado' => 'CERRADO']);
        ProgramaSst::create(['anio' => 2026, 'titulo' => 'Activo', 'responsable_id' => 1, 'estado' => 'ACTIVO']);

        $request = Request::create('/carta-gantt', 'GET', ['estado' => 'CERRADO']);
        $request->setUserResolver(fn () => $this->editor);
        $view = app(CartaGanttController::class)->index($request)->getData();

        $this->assertSame([$program->id], $view['programas']->modelKeys());
        $this->assertSame(['total' => 1, 'activos' => 0, 'vencidas' => 1], $view['stats']);
    }

    public function test_tasks_paginate_after_filtering_and_keep_counts_and_query(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 14)->startOfDay());
        $category = $this->activity->categoria;
        for ($i = 1; $i <= 42; $i++) {
            $category->actividades()->create([
                'nombre' => 'Revisión ' . $i, 'prioridad' => 'ALTA', 'fecha_fin' => '2026-10-13',
            ]);
        }

        $request = Request::create('/carta-gantt/mis-tareas', 'GET', ['prioridad' => 'ALTA', 'page' => 2]);
        $request->setUserResolver(fn () => $this->editor);
        $this->app->instance('request', $request);
        $view = app(CartaGanttController::class)->misTareas($request)->getData();
        $page = $view['actividades'];

        $this->assertSame(42, $view['stats']['total']);
        $this->assertSame(42, $view['stats']['vencidas']);
        $this->assertSame(42, $page->total());
        $this->assertSame(2, $page->currentPage());
        $this->assertSame(['Revisión 41', 'Revisión 42'], $page->getCollection()->pluck('nombre')->all());
        $this->assertStringContainsString('prioridad=ALTA', $page->previousPageUrl());
    }

    public function test_newest_visible_working_year_opens_and_an_older_year_can_still_be_selected(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $anterior = $this->activity->categoria->programa;
        $anterior->update(['estado' => 'ACTIVO']);
        ProgramaSst::create(['anio' => 2027, 'titulo' => 'Plan 2027', 'responsable_id' => 1, 'estado' => 'BORRADOR']);
        ProgramaSst::create(['anio' => 2028, 'titulo' => 'Plan fuera del equipo', 'estado' => 'ACTIVO']);

        $controller = app(CartaGanttController::class);
        $request = Request::create('/carta-gantt');
        $request->setUserResolver(fn () => $this->editor);
        $view = $controller->index($request)->getData();
        $this->assertSame(2027, $view['anioAbierto']);
        $this->assertSame([2027, 2026], $view['anios']->all());
        $this->assertSame(1, $view['stats']['total']);

        $request->query->set('anio', '2026');
        $historico = $controller->index($request)->getData();
        $this->assertSame(2026, $historico['anioAbierto']);
        $this->assertSame([$anterior->id], $historico['programas']->modelKeys());
        $this->assertSame('ACTIVO', $anterior->fresh()->estado);
    }

    public function test_dashboard_defaults_to_the_latest_active_year_and_respects_an_explicit_year(): void
    {
        $this->editor->setRelation('rol', new Rol(['codigo' => 'COORDINACION', 'nombre' => 'Coordinación']));
        $this->activity->categoria->programa->update(['estado' => 'ACTIVO']);
        ProgramaSst::create(['anio' => 2027, 'titulo' => 'Plan 2027', 'responsable_id' => 1, 'estado' => 'ACTIVO']);
        ProgramaSst::create(['anio' => 2028, 'titulo' => 'Plan 2028', 'estado' => 'BORRADOR']);

        $request = Request::create('/carta-gantt/dashboard');
        $request->setUserResolver(fn () => $this->editor);
        $controller = app(CartaGanttController::class);
        $this->assertSame(2027, $controller->dashboard($request)->getData()['anio']);
        $request->query->set('anio', '2026');
        $this->assertSame(2026, $controller->dashboard($request)->getData()['anio']);
    }

    public function test_december_creation_suggests_next_year_and_keeps_an_explicit_year(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->startOfDay());
        $controller = app(CartaGanttController::class);
        $request = Request::create('/carta-gantt/create');

        $this->assertSame(2027, $controller->create($request)->getData()['anioSugerido']);
        $request->query->set('anio', '2026');
        $this->assertSame(2026, $controller->create($request)->getData()['anioSugerido']);
    }

    public function test_new_program_can_open_the_csv_importer_immediately_or_use_the_standard_redirect(): void
    {
        $controller = app(CartaGanttController::class);

        foreach (['Plan con CSV' => ['siguiente' => 'importar'], 'Plan manual' => []] as $title => $action) {
            $request = Request::create('/carta-gantt', 'POST', $action + [
                'anio' => 2027,
                'nombre' => $title,
                'estado' => 'BORRADOR',
                'vista_inicial' => 'ANUAL',
            ]);
            $request->setUserResolver(fn () => $this->editor);

            $response = $controller->store($request);

            $program = ProgramaSst::where('titulo', $title)->firstOrFail();
            $destination = ['cartaGantt' => $program];
            if ($action !== []) {
                $destination['importar'] = 1;
            }

            $this->assertSame(route('carta-gantt.show', $destination), $response->getTargetUrl());
            $this->assertSame(0, $program->categorias()->count());
        }
    }

    public function test_import_reports_skipped_rows_and_unlinked_responsible_with_their_original_positions(): void
    {
        $this->editor->setRelation('rol', new Rol(['codigo' => 'COORDINACION', 'nombre' => 'Coordinación']));
        $program = $this->activity->categoria->programa;
        $content = implode("\n", [
            'categoria;nombre;responsable_email;meses_programados',
            'Terreno;Visita;OG;3,8',
            'Fila incompleta;sin columnas',
            '   ;   ;   ;   ',
            ';Reunión;;',
            'Terreno;Taller;qa@example.test;9',
        ]);
        $file = UploadedFile::fake()->createWithContent('plan.csv', $content);
        $request = Request::create('/carta-gantt/'.$program->id.'/importar', 'POST', [], [], ['archivo' => $file]);
        $request->setLaravelSession($this->app['session']->driver());

        app(CartaGanttController::class)->importarActividades($request, $program);

        $result = $request->session()->get('gantt_import_summary');
        $this->assertSame(2, $result['creadas']);
        $this->assertSame(2, $result['omitidas']);
        $this->assertSame(1, $result['sin_responsable']);
        $this->assertStringStartsWith('Fila 3:', $result['advertencias'][0]);
        $this->assertStringStartsWith('Fila 5:', $result['advertencias'][1]);
        $this->assertSame(1, SstActividad::where('nombre', 'Taller')->firstOrFail()->responsable_id);
        $this->assertSame([3, 8], SstActividad::where('nombre', 'Visita')->firstOrFail()->seguimiento()->pluck('mes')->all());
    }

    public function test_batch_assignment_links_the_user_and_preserves_progress(): void
    {
        $this->editor->setRelation('rol', new Rol(['codigo' => 'COORDINACION', 'nombre' => 'Coordinación']));
        $program = $this->activity->categoria->programa;
        $this->activity->update(['responsable' => 'OG']);
        $this->activity->seguimiento()->update(['cantidad_realizada' => 1, 'realizado' => true]);
        $other = $this->activity->categoria->actividades()->create(['nombre' => 'Otra actividad']);
        $request = Request::create('/carta-gantt/'.$program->id.'/responsables', 'POST', [
            'responsable_id' => 1, 'actividad_ids' => [$this->activity->id, $other->id],
        ]);
        $request->setLaravelSession($this->app['session']->driver());

        $response = app(CartaGanttController::class)->asignarResponsableActividades($request, $program);

        $this->assertStringEndsWith('#cronograma', $response->getTargetUrl());
        $this->assertSame(1, $this->activity->fresh()->responsable_id);
        $this->assertSame(1, $other->fresh()->responsable_id);
        $this->assertSame(1, $this->activity->fresh()->seguimiento_por_mes[10]['cantidad_realizada']);
        $this->assertTrue($this->activity->fresh()->seguimiento_por_mes[10]['programado']);
        $this->assertSame(1, $this->activity->logs()->where('accion', 'responsable_asignado')->count());
    }

    public function test_team_members_cannot_run_program_wide_batch_assignment(): void
    {
        $program = $this->activity->categoria->programa;
        $request = Request::create('/carta-gantt/'.$program->id.'/responsables', 'POST', [
            'responsable_id' => 1, 'actividad_ids' => [$this->activity->id],
        ]);

        try {
            app(CartaGanttController::class)->asignarResponsableActividades($request, $program);
            $this->fail('Se aceptó la asignación sin permisos para administrar el programa.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertNull($this->activity->fresh()->responsable_id);
    }

    public function test_batch_assignment_rejects_a_selection_from_another_program_without_partial_changes(): void
    {
        $this->editor->setRelation('rol', new Rol(['codigo' => 'COORDINACION', 'nombre' => 'Coordinación']));
        $program = $this->activity->categoria->programa;
        $externalProgram = ProgramaSst::create(['anio' => 2027, 'titulo' => 'Otro programa']);
        $external = $externalProgram->categorias()->create(['nombre' => 'Otra categoría'])
            ->actividades()->create(['nombre' => 'Actividad de otro programa']);
        $request = Request::create('/carta-gantt/'.$program->id.'/responsables', 'POST', [
            'responsable_id' => 1, 'actividad_ids' => [$this->activity->id, $external->id],
        ]);

        try {
            app(CartaGanttController::class)->asignarResponsableActividades($request, $program);
            $this->fail('La asignación aceptó una actividad de otro programa.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('actividad_ids', $exception->errors());
        }

        $this->assertNull($this->activity->fresh()->responsable_id);
        $this->assertNull($external->fresh()->responsable_id);
    }

    public function test_deadline_status_uses_calendar_days_and_the_next_seven_days_only(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(15, 30));
        $this->activity->estado = 'PENDIENTE';

        foreach ([
            ['2026-12-13', true, false],
            ['2026-12-14', false, true],
            ['2026-12-21', false, true],
            ['2026-12-22', false, false],
            ['2027-01-08', false, false],
        ] as [$fecha, $vencida, $porVencer]) {
            $this->activity->fecha_fin = $fecha;
            $this->assertSame($vencida, $this->activity->esta_vencida, $fecha);
            $this->assertSame($porVencer, $this->activity->esta_por_vencer, $fecha);
        }

        $this->activity->fecha_fin = '2026-12-14';
        $this->activity->estado = 'COMPLETADA';
        $this->assertFalse($this->activity->esta_por_vencer);
    }

    public function test_increasing_completed_target_preserves_one_execution_and_accepts_second(): void
    {
        $this->assertSame(200, $this->record()->status());
        $this->edit(2, false);
        $activity = $this->activity->fresh();
        $this->assertSame('EN_PROGRESO', $activity->estado);
        $this->assertSame(1, $activity->seguimiento_por_mes[10]['cantidad_realizada']);
        $this->assertFalse($activity->seguimiento_por_mes[10]['realizado']);
        $this->assertSame(200, $this->record(1, '2026-10-12')->status());
        $this->assertSame(2, $this->activity->fresh()->seguimiento_por_mes[10]['cantidad_realizada']);
        $this->assertSame('COMPLETADA', $this->activity->fresh()->estado);
        $this->assertSame(422, $this->record()->status());
    }

    public function test_stale_completed_flag_never_fabricates_an_extra_execution(): void
    {
        $this->activity->update(['cantidad_programada' => 2]);
        $this->activity->seguimiento()->update(['cantidad_realizada' => 1, 'realizado' => true]);
        $this->assertFalse($this->activity->fresh()->seguimiento_por_mes[10]['realizado']);
        $this->assertSame(200, $this->record()->status());
        $this->assertSame(2, $this->activity->fresh()->seguimiento_por_mes[10]['cantidad_realizada']);
    }

    public function test_overachievement_reports_150_and_200_percent_and_preserves_history_when_disabled(): void
    {
        $this->edit(2, true);
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(200, $this->record()->status());
        }
        $program = $this->activity->fresh()->categoria->programa;
        $this->assertSame(150, $program->porcentaje_realizado);
        $report = (new CartaGanttPdfReportData)->build($program, 'mensual', 10);
        $this->assertSame(3, $report['totalRealizado']);
        $this->assertSame(150, $report['pct']);
        $this->record(1, '2026-10-12');
        $this->assertSame(200, $program->porcentaje_realizado);
        $this->edit(2, false);
        $this->assertSame(422, $this->record()->status());
        $this->assertSame(4, $this->activity->fresh()->seguimiento_por_mes[10]['cantidad_realizada']);
        $this->assertSame(200, $this->record(-1)->status());
        $this->assertSame(3, $this->activity->fresh()->seguimiento_por_mes[10]['cantidad_realizada']);
    }

    public function test_single_target_can_exceed_and_remove_one_at_a_time_even_after_disabling(): void
    {
        $this->edit(1, true);
        $this->record();
        $this->record();
        $this->assertSame(2, $this->activity->fresh()->seguimiento_por_mes[10]['cantidad_realizada']);
        $this->edit(1, false);
        $this->assertSame(422, $this->record()->status());
        $this->record(-1);
        $this->assertSame(1, $this->activity->fresh()->seguimiento_por_mes[10]['cantidad_realizada']);
    }

    public function test_unplanned_month_and_unauthorized_user_cannot_record(): void
    {
        $this->assertSame(422, $this->record(1, '2026-11-01')->status());
        $this->activity->seguimiento()->update(['programado' => false]);
        $this->assertSame(422, $this->record()->status());
        Auth::forgetUser();
        $this->assertSame(403, $this->record()->status());
    }
}
