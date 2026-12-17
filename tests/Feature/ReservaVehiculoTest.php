<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\VerificarConsentimientoDatos;
use App\Jobs\PrepararActaReservaVehiculoKizeo;
use App\Mail\ReservaVehiculoMail;
use App\Models\CentroCosto;
use App\Models\Rol;
use App\Models\ReservaVehiculoMotivo;
use App\Models\SolicitanteReservaVehiculo;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\OneDriveService;
use App\Services\ReservaVehiculoKizeoService;
use App\Services\ReservaVehiculoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ReservaVehiculoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-08-01 08:00:00'));
        $this->withoutMiddleware([
            VerificarConsentimientoDatos::class,
            ForcePasswordChange::class,
        ]);

    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    public function test_previous_unreturned_booking_allows_next_day_but_not_week_overlap(): void
    {
        $vehicle = Vehiculo::create(['patente'=>'NEXT-DAY','estado'=>'DISPONIBLE','reservas_habilitadas'=>true]);
        $previous = \App\Models\ReservaVehiculo::create(['codigo'=>'RV-PREVIOUS','vehiculo_id'=>$vehicle->id,
            'solicitante_nombre'=>'Anterior','solicitante_email'=>'anterior@saep.cl',
            'inicio'=>'2026-07-31 09:00:00','termino'=>'2026-07-31 18:00:00',
            'estado'=>'VENCIDA','entregada_at'=>'2026-07-31 09:00:00','motivo'=>'Anterior']);
        $service = app(ReservaVehiculoService::class);
        $start = Carbon::parse('2026-08-02 09:00:00'); $end = $start->copy()->addHours(3);
        $this->assertTrue($service->vehiculosDisponibles($start,$end)->contains('id',$vehicle->id));
        $next = $service->crearReserva(['vehiculo_id'=>$vehicle->id,'inicio'=>$start,'termino'=>$end,'motivo'=>'Nuevo día'],
            ['oid'=>'next-day-test','email'=>'nuevo@saep.cl','name'=>'Nuevo']);
        $this->assertSame('CONFIRMADA',$next->estado);
        $this->assertNull($previous->fresh()->devuelta_at);
        $previous->update(['termino'=>'2026-08-07 18:00:00','estado'=>'EN_USO']);
        $this->assertFalse($service->vehiculosDisponibles($end->copy()->addDay(),$end->copy()->addDay()->addHour())->contains('id',$vehicle->id));
        $this->expectException(ValidationException::class);
        $service->crearReserva(['vehiculo_id'=>$vehicle->id,'inicio'=>'2026-08-03 09:00:00','termino'=>'2026-08-03 12:00:00','motivo'=>'Cruce semanal'],
            ['oid'=>'next-day-test','email'=>'nuevo@saep.cl','name'=>'Nuevo']);
    }

    public function test_vehicle_requires_a_one_hour_operational_margin_between_reservations(): void
    {
        $vehiculo = Vehiculo::create([
            'patente' => 'TEST-01',
            'marca' => 'Toyota',
            'modelo' => 'Yaris',
            'estado' => 'DISPONIBLE',
            'reservas_habilitadas' => true,
        ]);
        $service = app(ReservaVehiculoService::class);
        $identity = ['oid' => 'test-oid', 'email' => 'solicitante@saep.cl', 'name' => 'Solicitante QA'];

        $first = $service->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-02 09:00:00',
            'termino' => '2026-08-02 10:00:00',
            'motivo' => 'Traslado a centro de trabajo',
        ], $identity);

        $this->assertSame('RV-2026-'.str_pad((string) $first->id, 6, '0', STR_PAD_LEFT), $first->codigo);

        try {
            $service->crearReserva([
                'vehiculo_id' => $vehiculo->id,
                'inicio' => '2026-08-02 10:00:00',
                'termino' => '2026-08-02 11:00:00',
                'motivo' => 'Intento sin margen operativo',
            ], $identity);
            $this->fail('La reserva sin margen operativo debio ser rechazada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('vehiculo_id', $exception->errors());
            $this->assertStringContainsString('margen operativo de 60 minutos', $exception->errors()['vehiculo_id'][0]);
        }

        $conMargen = $service->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-02 11:00:00',
            'termino' => '2026-08-02 12:00:00',
            'motivo' => 'Segundo traslado con margen operativo',
        ], $identity);

        $this->assertSame('CONFIRMADA', $conMargen->estado);
        $this->assertDatabaseCount('reserva_vehiculo_eventos', 2);
        $this->assertDatabaseCount('reservas_vehiculos', 2);
    }

    public function test_public_portal_loads_the_next_valid_range_and_only_offers_free_vehicles(): void
    {
        config(['services.reservas_vehiculos.public_calendar_url' => 'https://outlook.office365.com/owa/calendar/public/calendar.html']);

        $ocupado = Vehiculo::create([
            'patente' => 'OCPD-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $libre = Vehiculo::create([
            'patente' => 'LIBR-01', 'marca' => 'Chevrolet', 'modelo' => 'N400', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $ocupado->id,
            'inicio' => '2026-08-01 09:00:00',
            'termino' => '2026-08-01 12:00:00',
            'motivo' => 'Reserva existente de prueba',
        ], ['oid' => 'existing', 'email' => 'existente@saep.cl', 'name' => 'Usuario Existente']);

        $this->withSession(['reserva_vehiculo_microsoft_identity' => [
            'oid' => 'viewer', 'email' => 'visor@saep.cl', 'name' => 'Visor QA',
        ]])->get(route('reservas-vehiculos.inicio'))
            ->assertOk()
            ->assertSee('Franja inicial sugerida')
            ->assertSee('2026-08-01T09:00', false)
            ->assertSee('2026-08-01T10:00', false)
            ->assertSee('LIBR-01')
            ->assertSee('<option value="'.$libre->id.'"', false)
            ->assertDontSee('<option value="'.$ocupado->id.'"', false);

        $response = $this->withSession(['reserva_vehiculo_microsoft_identity' => [
            'oid' => 'viewer', 'email' => 'visor@saep.cl', 'name' => 'Visor QA',
        ]])->get(route('reservas-vehiculos.inicio', [
            'inicio' => '2026-08-03T09:00',
            'termino' => '2026-08-03T10:00',
        ]));

        $response->assertOk()
            ->assertSee('Bloqueos del rango consultado')
            ->assertSee('Agenda de la flota')
            ->assertSee('Ver calendario de Outlook')
            ->assertSee('https://outlook.office365.com/owa/calendar/public/calendar.html', false)
            ->assertSee('Calendario público de reservas de vehículos SAEP')
            ->assertSee('LIBR-01')
            ->assertSee('OCPD-01')
            ->assertDontSee('Usuario Existente')
            ->assertDontSee('Reserva existente de prueba')
            ->assertSee('<option value="'.$libre->id.'"', false)
            // The earlier booking was on August 1; both cars are free on August 3.
            ->assertSee('<option value="'.$ocupado->id.'"', false);

        $this->assertTrue($libre->exists);
    }

    public function test_weekly_fleet_agenda_includes_returned_reservations_but_excludes_cancelled_ones(): void
    {
        $devuelto = Vehiculo::create([
            'patente' => 'HIST-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $cancelado = Vehiculo::create([
            'patente' => 'CANC-01', 'marca' => 'Chevrolet', 'modelo' => 'N400', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $service = app(ReservaVehiculoService::class);

        $reservaDevuelta = $service->crearReserva([
            'vehiculo_id' => $devuelto->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Reserva devuelta para historial de agenda',
        ], ['oid' => 'historial', 'email' => 'historial@saep.cl', 'name' => 'Historial QA']);
        $reservaDevuelta->update(['estado' => 'DEVUELTA']);

        $reservaCancelada = $service->crearReserva([
            'vehiculo_id' => $cancelado->id,
            'inicio' => '2026-08-04 09:00:00',
            'termino' => '2026-08-04 11:00:00',
            'motivo' => 'Reserva cancelada que no ocupa la flota',
        ], ['oid' => 'cancelada', 'email' => 'cancelada@saep.cl', 'name' => 'Cancelada QA']);
        $reservaCancelada->update(['estado' => 'CANCELADA']);

        $agenda = $service->agendaSemanal(Carbon::parse('2026-08-03 00:00:00'), Carbon::parse('2026-08-10 00:00:00'));

        $this->assertTrue($agenda->contains('id', $reservaDevuelta->id));
        $this->assertFalse($agenda->contains('id', $reservaCancelada->id));

        $this->withSession(['reserva_vehiculo_microsoft_identity' => [
            'oid' => 'viewer', 'email' => 'visor@saep.cl', 'name' => 'Visor QA',
        ]])->get(route('reservas-vehiculos.inicio', ['semana' => '2026-08-03']))
            ->assertOk()
            ->assertSee('HIST-01')
            ->assertSee('Devuelta');
    }

    public function test_service_rejects_reservations_that_start_in_the_past(): void
    {
        $vehiculo = Vehiculo::create([
            'patente' => 'PASADO-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);

        try {
            app(ReservaVehiculoService::class)->crearReserva([
                'vehiculo_id' => $vehiculo->id,
                'inicio' => '2026-08-01 07:59:00',
                'termino' => '2026-08-01 09:00:00',
                'motivo' => 'Intento de reservar un horario anterior',
            ], ['oid' => 'past', 'email' => 'pasado@saep.cl', 'name' => 'Usuario Pasado']);
            $this->fail('Una reserva que comienza en el pasado debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('inicio', $exception->errors());
        }
    }

    public function test_confirmation_offers_a_direct_link_to_the_safe_reservation_agenda(): void
    {
        $this->withSession([
            'reserva_vehiculo_microsoft_identity' => [
                'oid' => 'confirmed-viewer', 'email' => 'confirmado@saep.cl', 'name' => 'Confirmado QA',
            ],
            'success' => 'Reserva RV-2026-000001 confirmada.',
        ])->get(route('reservas-vehiculos.inicio', [
            'inicio' => '2026-08-03T09:00',
            'termino' => '2026-08-03T10:00',
        ]))
            ->assertOk()
            ->assertSee('Ver agenda de reservas')
            ->assertSee('href="#agenda"', false);
    }

    public function test_new_reservation_sends_a_team_card_with_duration_and_release_time_when_configured(): void
    {
        Http::fake([
            'https://teams.example.test/webhook/*' => Http::response(null, 202),
        ]);
        config([
            'services.reservas_vehiculos.teams_webhook_url' => 'https://teams.example.test/webhook/reservas',
            'services.reservas_vehiculos.buffer_minutes' => 60,
        ]);

        $vehiculo = Vehiculo::create([
            'patente' => 'TEAM-01', 'marca' => 'Chevrolet', 'modelo' => 'N400', 'estado' => 'DISPONIBLE',
            'reservas_habilitadas' => true,
        ]);

        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-02 09:00:00',
            'termino' => '2026-08-02 12:00:00',
            'destino' => 'CD Renca',
            'motivo' => 'Traslado operativo para entrega de equipos',
            'pasajeros' => 2,
        ], ['oid' => 'teams-test', 'email' => 'teams@saep.cl', 'name' => 'Solicitante Teams']);

        Http::assertSent(function ($request): bool {
            if ($request->url() !== 'https://teams.example.test/webhook/reservas') {
                return false;
            }

            $data = $request->data();
            $facts = collect($data['attachments'][0]['content']['body'][2]['facts'] ?? [])
                ->mapWithKeys(fn (array $fact) => [$fact['title'] => $fact['value']]);

            return $request->method() === 'POST'
                && $facts->get('Hasta') === '02/08/2026 12:00'
                && $facts->get('Duracion solicitada') === '3 horas'
                && $facts->get('Liberacion para otra reserva') === '02/08/2026 13:00 (incluye margen de 60 min)'
                && $facts->get('Solicitante') === 'Solicitante Teams';
        });

        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'accion' => 'TEAMS_NOTIFICADO',
        ]);
    }

    public function test_internal_operator_change_is_logged_with_the_user(): void
    {
        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Operador',
            'email' => 'operador.vehiculos@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'LOGS-01', 'marca' => 'Chevrolet', 'modelo' => 'Sail', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-04 09:00:00',
            'termino' => '2026-08-04 12:00:00',
            'motivo' => 'Reserva para validacion de bitacora',
        ], ['oid' => 'booking', 'email' => 'booking@saep.cl', 'name' => 'Booking QA']);

        $this->actingAs($operator)
            ->patch(route('gestion-vehiculos.reservas.update', $reserva), ['estado' => 'EN_USO'])
            ->assertRedirect();

        $this->assertDatabaseHas('reservas_vehiculos', ['id' => $reserva->id, 'estado' => 'EN_USO']);
        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'user_id' => $operator->id,
            'accion' => 'ESTADO_ACTUALIZADO',
        ]);
    }

    public function test_bodega_operator_can_permanently_delete_a_test_reservation_and_its_calendar_event(): void
    {
        Mail::fake();
        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'calendar-token'], 200),
            'https://graph.microsoft.com/v1.0/users/*/calendar/events' => Http::response(['id' => 'graph-event-delete'], 201),
            'https://graph.microsoft.com/v1.0/users/*/calendar/events/graph-event-delete' => Http::response(null, 204),
        ]);
        config([
            'services.reservas_vehiculos_calendar.tenant_id' => 'tenant-id',
            'services.reservas_vehiculos_calendar.client_id' => 'client-id',
            'services.reservas_vehiculos_calendar.client_secret' => 'client-secret',
            'services.reservas_vehiculos_calendar.enabled' => true,
            'services.reservas_vehiculos_calendar.mailbox' => 'reservas.vehiculos@saep.cl',
        ]);

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Coordinador Bodega', 'email' => 'coordinador.delete@saep.cl', 'rol_id' => $role->id,
            'password' => bcrypt('secret'), 'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'DELT-01', 'marca' => 'Chevrolet', 'modelo' => 'Sail', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-04 09:00:00',
            'termino' => '2026-08-04 11:00:00',
            'motivo' => 'Reserva de prueba para eliminacion',
        ], ['oid' => 'delete-test', 'email' => 'prueba.delete@saep.cl', 'name' => 'Prueba Delete']);

        $this->actingAs($operator)
            ->get(route('gestion-vehiculos.index'))
            ->assertOk()
            ->assertSee('Confirmar eliminación')
            ->assertSee('Codigo operativo')
            ->assertDontSee("@include('gestion_vehiculos._form'");

        $this->actingAs($operator)
            ->delete(route('gestion-vehiculos.reservas.destroy', $reserva))
            ->assertRedirect();

        $this->assertDatabaseMissing('reservas_vehiculos', ['id' => $reserva->id]);
        $this->assertDatabaseMissing('reserva_vehiculo_eventos', ['reserva_vehiculo_id' => $reserva->id]);
        $correoEliminacion = null;
        Mail::assertSent(ReservaVehiculoMail::class, function (ReservaVehiculoMail $mail) use ($operator, &$correoEliminacion): bool {
            $correoEliminacion = $mail;

            return $mail->tipo === 'eliminacion'
                && $mail->actor?->is($operator)
                && $mail->hasTo('prueba.delete@saep.cl');
        });
        $this->assertStringContainsString('Reserva eliminada', $correoEliminacion->render());
        $this->assertStringContainsString($operator->email, $correoEliminacion->render());
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && $request->url() === 'https://graph.microsoft.com/v1.0/users/reservas.vehiculos%40saep.cl/calendar/events/graph-event-delete');
    }

    public function test_bodega_operator_cannot_delete_a_reservation_that_already_has_a_kizeo_form(): void
    {
        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Coordinador Bodega', 'email' => 'coordinador.kizeo-delete@saep.cl', 'rol_id' => $role->id,
            'password' => bcrypt('secret'), 'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'KDEL-01', 'marca' => 'Chevrolet', 'modelo' => 'Sail', 'estado' => 'DISPONIBLE',
            'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-04 09:00:00',
            'termino' => '2026-08-04 11:00:00',
            'motivo' => 'Prueba con ficha Kizeo preparada',
        ], ['oid' => 'kizeo-delete-test', 'email' => 'prueba.kizeo-delete@saep.cl', 'name' => 'Prueba Kizeo']);
        $reserva->update([
            'kizeo_form_id' => '1165545',
            'kizeo_data_id' => 'kizeo-preparada-123',
            'kizeo_pushed_at' => now(),
        ]);

        $this->actingAs($operator)
            ->delete(route('gestion-vehiculos.reservas.destroy', $reserva))
            ->assertRedirect()
            ->assertSessionHas('error', 'No se elimino '.$reserva->codigo.' porque ya tiene una ficha creada en Kizeo. Elimina primero esa ficha de prueba desde Kizeo y luego vuelve a eliminar la reserva en SAEP; asi no queda un acta huerfana.');

        $this->assertDatabaseHas('reservas_vehiculos', ['id' => $reserva->id]);
    }

    public function test_reservation_is_preserved_when_its_outlook_event_cannot_be_deleted(): void
    {
        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'calendar-token'], 200),
            'https://graph.microsoft.com/v1.0/users/*/calendar/events' => Http::response(['id' => 'graph-event-failure'], 201),
            'https://graph.microsoft.com/v1.0/users/*/calendar/events/graph-event-failure' => Http::response(['error' => ['message' => 'Temporary Graph error']], 503),
        ]);
        config([
            'services.reservas_vehiculos_calendar.tenant_id' => 'tenant-id',
            'services.reservas_vehiculos_calendar.client_id' => 'client-id',
            'services.reservas_vehiculos_calendar.client_secret' => 'client-secret',
            'services.reservas_vehiculos_calendar.enabled' => true,
            'services.reservas_vehiculos_calendar.mailbox' => 'reservas.vehiculos@saep.cl',
        ]);

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Coordinador Bodega', 'email' => 'coordinador.failure@saep.cl', 'rol_id' => $role->id,
            'password' => bcrypt('secret'), 'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'FALL-01', 'marca' => 'Chevrolet', 'modelo' => 'Sail', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-04 12:00:00',
            'termino' => '2026-08-04 14:00:00',
            'motivo' => 'Reserva que no debe quedar huerfana',
        ], ['oid' => 'failure-test', 'email' => 'prueba.failure@saep.cl', 'name' => 'Prueba Failure']);

        $this->actingAs($operator)
            ->delete(route('gestion-vehiculos.reservas.destroy', $reserva))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('reservas_vehiculos', ['id' => $reserva->id]);
        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'calendar_last_error' => 'Microsoft Graph respondio HTTP 503 al eliminar el evento.',
        ]);
    }

    public function test_corporate_portal_redirects_booking_without_a_microsoft_session(): void
    {
        $this->post(route('reservas-vehiculos.store'), [
            'vehiculo_id' => 1,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 10:00:00',
            'motivo' => 'No debe llegar al guardado',
        ])->assertRedirect(route('reservas-vehiculos.inicio'));

        $this->assertDatabaseCount('reservas_vehiculos', 0);
    }

    public function test_microsoft_authorization_redirect_is_bound_to_the_corporate_tenant(): void
    {
        config([
            'services.reservas_vehiculos_microsoft.tenant_id' => 'tenant-saep-id',
            'services.reservas_vehiculos_microsoft.client_id' => 'client-saep-id',
            'services.reservas_vehiculos_microsoft.client_secret' => 'secret-for-test',
            'services.reservas_vehiculos_microsoft.allowed_domain' => 'saep.cl',
        ]);

        $response = $this->get(route('reservas-vehiculos.microsoft.redirect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://login.microsoftonline.com/tenant-saep-id/oauth2/v2.0/authorize?', $location);
        $this->assertStringContainsString('client_id=client-saep-id', $location);
        $this->assertStringContainsString('scope=openid%20profile%20email%20User.Read', $location);
    }

    public function test_epp_login_uses_corporate_callback_without_granting_vehicle_identity(): void
    {
        config(['services.reservas_vehiculos_microsoft.tenant_id'=>'tenant-saep-id','services.reservas_vehiculos_microsoft.client_id'=>'id','services.reservas_vehiculos_microsoft.client_secret'=>'secret-for-test','services.reservas_vehiculos_microsoft.require_approved_requester'=>true]);
        Http::fake(['https://login.microsoftonline.com/*'=>Http::response(['access_token'=>'fake']), 'https://graph.microsoft.com/*'=>Http::response(['id'=>'oid','displayName'=>'Persona SAEP','mail'=>'persona@saep.cl'])]);
        $this->get(route('epp.login'))->assertRedirect()->assertSessionHas('corporate.oauth.epp', true);
        $this->get(route('reservas-vehiculos.microsoft.callback',['state'=>session('reserva_vehiculo_microsoft_state'),'code'=>'authorization-code']))
            ->assertRedirect(route('epp.portal'))->assertSessionHas('epp.microsoft_identity.email','persona@saep.cl')->assertSessionMissing('reserva_vehiculo_microsoft_identity');
    }

    public function test_microsoft_callback_rejects_an_external_account_with_a_clear_saep_domain_message(): void
    {
        config([
            'services.reservas_vehiculos_microsoft.tenant_id' => 'tenant-saep-id',
            'services.reservas_vehiculos_microsoft.client_id' => 'client-saep-id',
            'services.reservas_vehiculos_microsoft.client_secret' => 'secret-for-test',
            'services.reservas_vehiculos_microsoft.allowed_domain' => 'saep.cl',
        ]);
        Http::fake([
            'https://login.microsoftonline.com/tenant-saep-id/oauth2/v2.0/token' => Http::response(['access_token' => 'token-test'], 200),
            'https://graph.microsoft.com/v1.0/me*' => Http::response([
                'id' => 'external-user',
                'displayName' => 'Cuenta Externa',
                'mail' => 'persona@gmail.com',
            ], 200),
        ]);

        $this->withSession(['reserva_vehiculo_microsoft_state' => 'callback-state'])
            ->get(route('reservas-vehiculos.microsoft.callback', [
                'state' => 'callback-state',
                'code' => 'authorization-code',
            ]))
            ->assertRedirect(route('reservas-vehiculos.inicio'))
            ->assertSessionHas('error', 'Este portal de reservas esta disponible solo para cuentas corporativas SAEP con correo @saep.cl.');
    }

    public function test_reservation_processor_sends_reminder_and_marks_expired_reservation(): void
    {
        Mail::fake();
        $vehiculo = Vehiculo::create([
            'patente' => 'MAIL-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $service = app(ReservaVehiculoService::class);
        $identity = ['oid' => 'mail-user', 'email' => 'mail.user@saep.cl', 'name' => 'Correo QA'];

        $recordatorio = $service->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-01 08:30:00',
            'termino' => '2026-08-01 09:00:00',
            'motivo' => 'Reserva para validar recordatorio',
        ], $identity);

        $resultadoRecordatorio = $service->procesarNotificaciones();
        $this->assertSame(1, $resultadoRecordatorio['recordatorios']);
        $this->assertNotNull($recordatorio->fresh()->recordatorio_enviado_at);
        Mail::assertSent(ReservaVehiculoMail::class, fn (ReservaVehiculoMail $mail) => $mail->tipo === 'recordatorio');

        Carbon::setTestNow(Carbon::parse('2026-08-01 10:00:00'));
        $resultadoVencimiento = $service->procesarNotificaciones();

        $this->assertSame(1, $resultadoVencimiento['vencidas']);
        $this->assertSame('VENCIDA', $recordatorio->fresh()->estado);
        Mail::assertSent(ReservaVehiculoMail::class, fn (ReservaVehiculoMail $mail) => $mail->tipo === 'vencimiento');
    }

    public function test_reservation_email_renders_vehicle_and_schedule_details(): void
    {
        $vehiculo = Vehiculo::where('patente', 'CGVC-41')->firstOrFail();
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Traslado de equipo a centro operativo',
            'destino' => 'CD Quilicura',
        ], ['oid' => 'email', 'email' => 'correo@saep.cl', 'name' => 'Correo QA']);

        $html = (new ReservaVehiculoMail($reserva, 'confirmacion'))->render();

        $this->assertStringContainsString('Reserva confirmada', $html);
        $this->assertStringContainsString('CGVC-41', $html);
        $this->assertStringContainsString('CD Quilicura', $html);
        $this->assertStringContainsString($reserva->codigo, $html);
    }

    public function test_reservation_updates_notify_only_the_requester(): void
    {
        Mail::fake();

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Coordinador Bodega',
            'email' => 'coordinador.bodega@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'AVIS-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Traslado para validar comunicacion',
        ], ['oid' => 'mail-notification', 'email' => 'solicitante.aviso@saep.cl', 'name' => 'Solicitante Aviso']);

        app(ReservaVehiculoService::class)->enviarActualizacion($reserva, 'actualizacion');

        Mail::assertSent(ReservaVehiculoMail::class, function (ReservaVehiculoMail $mail) use ($operator, $reserva) {
            return $mail->tipo === 'actualizacion'
                && $mail->hasTo($reserva->solicitante_email)
                && ! $mail->hasCc($operator->email)
                && ! $mail->hasTo($operator->email);
        });
    }

    public function test_requester_can_cancel_a_future_reservation_and_release_its_vehicle_slot(): void
    {
        Mail::fake();
        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'calendar-token'], 200),
            'https://graph.microsoft.com/v1.0/users/*/calendar/events' => Http::response(['id' => 'graph-event-cancel'], 201),
            'https://graph.microsoft.com/v1.0/users/*/calendar/events/graph-event-cancel' => Http::response([], 200),
        ]);
        config([
            'services.reservas_vehiculos_calendar.enabled' => true,
            'services.reservas_vehiculos_calendar.tenant_id' => 'tenant-cancel',
            'services.reservas_vehiculos_calendar.client_id' => 'client-cancel',
            'services.reservas_vehiculos_calendar.client_secret' => 'secret-cancel',
            'services.reservas_vehiculos_calendar.mailbox' => 'reservas.vehiculos@saep.cl',
            'services.reservas_vehiculos_calendar.calendar_id' => null,
        ]);

        $bodegaRole = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $gestor = User::create([
            'name' => 'Gestor Cancelacion', 'email' => 'gestor.cancelacion@saep.cl', 'rol_id' => $bodegaRole->id,
            'password' => bcrypt('secret'), 'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'CANC-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $identidad = ['oid' => 'cancelar-portal', 'email' => 'cancelar.portal@saep.cl', 'name' => 'Cancelar Portal'];
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Reserva que se cancelará desde el portal',
        ], $identidad);

        $this->withSession(['reserva_vehiculo_microsoft_identity' => $identidad])
            ->post(route('reservas-vehiculos.cancelar', $reserva), ['motivo_cancelacion' => 'Cambio de agenda'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'estado' => 'CANCELADA',
            'motivo_cancelacion' => 'Cambio de agenda',
        ]);
        Mail::assertSent(ReservaVehiculoMail::class, fn (ReservaVehiculoMail $mail) => $mail->tipo === 'cancelacion'
            && $mail->hasTo($identidad['email'])
            && ! $mail->hasCc($gestor->email));

        $nuevaReserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Reserva que ocupa el cupo liberado',
        ], ['oid' => 'cupo-liberado', 'email' => 'cupo.liberado@saep.cl', 'name' => 'Cupo Liberado']);

        $this->assertSame($vehiculo->id, $nuevaReserva->vehiculo_id);
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && $request->url() === 'https://graph.microsoft.com/v1.0/users/reservas.vehiculos%40saep.cl/calendar/events/graph-event-cancel'
            && $request['showAs'] === 'free');
    }

    public function test_requester_cannot_cancel_a_reservation_after_its_start_time_even_via_a_direct_request(): void
    {
        $vehiculo = Vehiculo::create([
            'patente' => 'CNOW-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $identidad = ['oid' => 'cancelar-tarde', 'email' => 'cancelar.tarde@saep.cl', 'name' => 'Cancelar Tarde'];
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-02 09:00:00',
            'termino' => '2026-08-02 11:00:00',
            'motivo' => 'Reserva para validar el límite de cancelación',
        ], $identidad);
        $reserva->update([
            'inicio' => now()->subMinute(),
            'termino' => now()->addHour(),
        ]);

        $this->withSession(['reserva_vehiculo_microsoft_identity' => $identidad])
            ->post(route('reservas-vehiculos.cancelar', $reserva))
            ->assertRedirect()
            ->assertSessionHasErrors('reserva');

        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'estado' => 'CONFIRMADA',
        ]);
    }

    public function test_reservation_notifications_copy_only_bodega_managers_not_super_admins(): void
    {
        Mail::fake();

        $bodegaRole = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $superAdminRole = Rol::firstOrCreate(
            ['codigo' => 'SUPER_ADMIN'],
            ['nombre' => 'Super administrador'],
        );
        $gestor = User::create([
            'name' => 'Gestor Bodega',
            'email' => 'gestor.bodega@saep.cl',
            'rol_id' => $bodegaRole->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $prueba = User::create([
            'name' => 'Brayan Prueba',
            'email' => 'bmachero@saep.cl',
            'rol_id' => $superAdminRole->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'COPI-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Validar copia a Bodega',
        ], ['oid' => 'copy-test', 'email' => 'solicitante.copia@saep.cl', 'name' => 'Solicitante Copia']);

        app(ReservaVehiculoService::class)->enviarConfirmacion($reserva);

        Mail::assertSent(ReservaVehiculoMail::class, function (ReservaVehiculoMail $mail) use ($gestor, $prueba, $reserva): bool {
            return $mail->tipo === 'confirmacion'
                && $mail->hasTo($reserva->solicitante_email)
                && $mail->hasCc($gestor->email)
                && ! $mail->hasTo($prueba->email)
                && ! $mail->hasCc($prueba->email);
        });
        Mail::assertSent(ReservaVehiculoMail::class, 1);
    }

    public function test_reservation_creates_an_event_in_the_shared_microsoft_calendar_when_enabled(): void
    {
        Http::fake([
            'https://login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'calendar-token'], 200),
            'https://graph.microsoft.com/v1.0/users/*/calendar/events' => Http::response(['id' => 'graph-event-123'], 201),
        ]);
        config([
            'services.microsoft_graph.tenant_id' => 'legacy-sharepoint-tenant',
            'services.reservas_vehiculos_calendar.tenant_id' => 'tenant-id',
            'services.reservas_vehiculos_calendar.client_id' => 'client-id',
            'services.reservas_vehiculos_calendar.client_secret' => 'client-secret',
            'services.reservas_vehiculos_calendar.enabled' => true,
            'services.reservas_vehiculos_calendar.mailbox' => 'reservas.vehiculos@saep.cl',
            'services.reservas_vehiculos_calendar.calendar_id' => null,
        ]);

        $vehiculo = Vehiculo::create([
            'patente' => 'CALS-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);

        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Traslado al centro de trabajo',
            'destino' => 'CD Quilicura',
        ], ['oid' => 'calendar-user', 'email' => 'calendar.user@saep.cl', 'name' => 'Calendario QA']);

        $this->assertSame('graph-event-123', $reserva->calendar_event_id);
        $this->assertNotNull($reserva->calendar_synced_at);
        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'accion' => 'CALENDARIO_SINCRONIZADO',
        ]);
        Http::assertSent(function ($request) use ($reserva) {
            return $request->method() === 'POST'
                && $request->url() === 'https://graph.microsoft.com/v1.0/users/reservas.vehiculos%40saep.cl/calendar/events'
                && $request['subject'] === $reserva->codigo.' · CALS-01';
        });
        Http::assertSent(fn ($request) => $request->url() === 'https://login.microsoftonline.com/tenant-id/oauth2/v2.0/token');
    }

    public function test_bodega_prepares_a_prefilled_kizeo_delivery_sheet_without_changing_the_reservation_status(): void
    {
        Http::fake([
            'https://www.kizeoforms.com/rest/v3/forms/1165545/push' => Http::response([
                'status' => 'ok',
                'data' => ['id' => 'kizeo-push-123'],
            ], 200),
        ]);
        config([
            'services.kizeo.vehicle_form_id' => '1165545',
            'services.kizeo.vehicle_recipient_user_id' => '657579',
            'services.kizeo.vehicle_reservation_code_field' => 'codigo_de_reserva_saep',
        ]);

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Bodega Kizeo',
            'email' => 'bodega.kizeo@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'KIZE-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Traslado para validar ficha Kizeo',
        ], ['oid' => 'kizeo-test', 'email' => 'kizeo.test@saep.cl', 'name' => 'Kizeo QA']);

        $preparada = app(ReservaVehiculoKizeoService::class)->prepararActa($reserva, $operator);

        $this->assertSame('CONFIRMADA', $preparada->estado);
        $this->assertSame('1165545', $preparada->kizeo_form_id);
        $this->assertSame('kizeo-push-123', $preparada->kizeo_data_id);
        $this->assertNotNull($preparada->kizeo_pushed_at);
        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'accion' => 'KIZEO_ACTA_PREPARADA',
        ]);
        Http::assertSent(function ($request) use ($reserva) {
            return $request->method() === 'POST'
                && $request->url() === 'https://www.kizeoforms.com/rest/v3/forms/1165545/push'
                && $request['recipient_user_id'] === 657579
                && $request['fields']['codigo_de_reserva_saep']['value'] === $reserva->codigo
                && $request['fields']['gestion']['value'] === 'Entrega a Conductor'
                && $request['fields']['marca_modelo']['value'] === 'Fiat - Fiorino';
        });
    }

    public function test_bodega_can_reprogram_a_reservation_while_its_kizeo_sheet_is_only_pending(): void
    {
        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Bodega Reprogramacion',
            'email' => 'bodega.reprogramacion@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'KPEN-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Traslado pendiente de completar en Kizeo',
        ], ['oid' => 'kizeo-pending', 'email' => 'pendiente@saep.cl', 'name' => 'Ficha Pendiente'], $operator);
        $reserva->update([
            'kizeo_form_id' => '1165545',
            'kizeo_data_id' => 'kizeo-push-pending',
            'kizeo_pushed_at' => now(),
        ]);

        $actualizada = app(ReservaVehiculoService::class)->reprogramarReserva(
            $reserva,
            [
                'vehiculo_id' => $vehiculo->id,
                'inicio' => '2026-08-03 10:00:00',
                'termino' => '2026-08-03 12:00:00',
                'motivo' => 'Traslado reprogramado',
            ],
            ['oid' => 'kizeo-pending', 'email' => 'pendiente@saep.cl', 'name' => 'Ficha Pendiente'],
            $operator,
        );

        $this->assertSame('2026-08-03 10:00:00', $actualizada->inicio->toDateTimeString());
        $this->assertSame('kizeo-push-pending', $actualizada->kizeo_data_id);
        $this->assertTrue($actualizada->tieneFichaKizeoPendiente());
        $this->assertFalse($actualizada->tieneActaKizeoCompletada());
    }

    public function test_bodega_cannot_reprogram_after_a_signed_kizeo_delivery(): void
    {
        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Bodega Acta Firmada',
            'email' => 'bodega.acta.firmada@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'KSIG-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Traslado con acta de entrega',
        ], ['oid' => 'kizeo-signed', 'email' => 'firmada@saep.cl', 'name' => 'Acta Firmada'], $operator);
        $reserva->update([
            'kizeo_data_id' => 'kizeo-entrega-firmada',
            'entregada_at' => now(),
        ]);

        try {
            app(ReservaVehiculoService::class)->reprogramarReserva(
                $reserva,
                [
                    'vehiculo_id' => $vehiculo->id,
                    'inicio' => '2026-08-03 10:00:00',
                    'termino' => '2026-08-03 12:00:00',
                    'motivo' => 'Intento de cambiar una entrega firmada',
                ],
                ['oid' => 'kizeo-signed', 'email' => 'firmada@saep.cl', 'name' => 'Acta Firmada'],
                $operator,
            );
            $this->fail('La reserva con entrega firmada debió mantenerse bloqueada.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('acta Kizeo de entrega o devolución registrada', $exception->errors()['reserva'][0]);
        }
    }

    public function test_kizeo_prefill_resolves_the_driver_rut_from_the_requester_and_verifies_it_in_kizeo(): void
    {
        Http::fake([
            'https://www.kizeoforms.com/rest/v3/lists/427266' => Http::response([
                'status' => 'ok',
                'list' => [
                    'items' => [
                        '26955483-5:26955483-5|Brayan Eduardo Machero Ortiz:Brayan Eduardo Machero Ortiz|ADMINISTRATIVO:ADMINISTRATIVO',
                    ],
                ],
            ], 200),
            'https://www.kizeoforms.com/rest/v3/forms/1165545/push' => Http::response([
                'status' => 'ok',
                'data' => ['id' => 'kizeo-driver-123'],
            ], 200),
        ]);
        config([
            'services.kizeo.vehicle_form_id' => '1165545',
            'services.kizeo.vehicle_recipient_user_id' => '754332',
            'services.kizeo.vehicle_reservation_code_field' => 'codigo_de_reserva_saep',
            'services.kizeo.personal_vigente_list_id' => '427266',
        ]);

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $solicitante = User::create([
            'name' => 'Brayan Eduardo',
            'email' => 'bmachero@saep.cl',
            'rut' => '26.955.483-5',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'RUTS-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Reserva para validar conductor prellenado',
        ], ['oid' => 'rut-driver', 'email' => $solicitante->email, 'name' => $solicitante->name], $solicitante);

        app(ReservaVehiculoKizeoService::class)->prepararActa($reserva, $solicitante);

        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://www.kizeoforms.com/rest/v3/forms/1165545/push'
                && $request['recipient_user_id'] === 754332
                && $request['fields']['conductor']['value'] === '26955483-5';
        });
        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'accion' => 'KIZEO_ACTA_PREPARADA',
        ]);
    }

    public function test_kizeo_prefill_resolves_the_plate_against_the_advanced_vehicle_list(): void
    {
        Http::fake([
            'https://www.kizeoforms.com/rest/public/v4/lists/486495/items*' => Http::response([
                [
                    'id' => 'plate-fi-001',
                    'label' => 'CGVC -41',
                    'properties' => ['marca_modelo' => 'Fiat - Fiorino'],
                ],
            ], 200),
            'https://www.kizeoforms.com/rest/v3/forms/1165545/push' => Http::response([
                'status' => 'ok',
                'data' => ['id' => 'kizeo-plate-123'],
            ], 200),
        ]);
        config([
            'services.kizeo.vehicle_form_id' => '1165545',
            'services.kizeo.vehicle_recipient_user_id' => '754332',
            'services.kizeo.vehicle_reservation_code_field' => 'codigo_de_reserva_saep',
            'services.kizeo.vehicle_plate_list_id' => '486495',
            'services.kizeo.vehicle_plate_field' => 'lista',
        ]);

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operador = User::create([
            'name' => 'Bodega Patente',
            'email' => 'bodega.patente@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::query()
            ->where('patente', 'CGVC-41')
            ->firstOrFail();
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Reserva para validar patente prellenada',
        ], ['oid' => 'plate-driver', 'email' => $operador->email, 'name' => $operador->name], $operador);

        app(ReservaVehiculoKizeoService::class)->prepararActa($reserva, $operador);

        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://www.kizeoforms.com/rest/v3/forms/1165545/push'
                && $request['fields']['lista']['value'] === 'CGVC -41';
        });
    }

    public function test_automatic_kizeo_job_prepares_a_confirmed_reservation_without_an_internal_operator(): void
    {
        Http::fake([
            'https://www.kizeoforms.com/rest/public/v4/lists/486495/items*' => Http::response([
                [[
                    'id' => 'plate-fi-001',
                    'label' => 'CGVC -41',
                    'properties' => ['marca_modelo' => 'Fiat - Fiorino'],
                ]],
            ], 200),
            'https://www.kizeoforms.com/rest/v3/forms/1165545/push' => Http::response([
                'status' => 'ok',
                'data' => ['id' => 'kizeo-automatic-123'],
            ], 200),
        ]);
        config([
            'services.kizeo.vehicle_form_id' => '1165545',
            'services.kizeo.vehicle_recipient_user_id' => '657579',
            'services.kizeo.vehicle_reservation_code_field' => 'codigo_de_reserva_saep',
        ]);

        $vehiculo = Vehiculo::query()->where('patente', 'CGVC-41')->firstOrFail();
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-05 09:00:00',
            'termino' => '2026-08-05 11:00:00',
            'motivo' => 'Reserva para validar envio automatico a Bodega',
        ], ['oid' => 'automatic-kizeo', 'email' => 'automatico@saep.cl', 'name' => 'Reserva Automatica']);

        (new PrepararActaReservaVehiculoKizeo($reserva->id))
            ->handle(app(ReservaVehiculoKizeoService::class));

        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'kizeo_data_id' => 'kizeo-automatic-123',
        ]);
        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'accion' => 'KIZEO_ACTA_PREPARADA',
            'actor_email' => 'sistema@saep.cl',
        ]);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://www.kizeoforms.com/rest/v3/forms/1165545/push'
            && $request['recipient_user_id'] === 657579);
    }

    public function test_kizeo_delivery_and_return_update_the_matching_reservation_idempotently(): void
    {
        $vehiculo = Vehiculo::create([
            'patente' => 'BACK-01', 'marca' => 'Chevrolet', 'modelo' => 'Sail', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Traslado para validar retorno de Kizeo',
        ], ['oid' => 'kizeo-return', 'email' => 'return.test@saep.cl', 'name' => 'Retorno QA']);

        $service = app(ReservaVehiculoKizeoService::class);
        $entrega = $service->registrarActaRecibida(
            '1165545',
            'kizeo-record-321',
            $reserva->codigo,
            'Entrega',
            '2026-08-03 09:15',
            'Actas Vehiculos/CGVC-41/Entrega.pdf',
        );

        $this->assertSame('estado_actualizado', $entrega['estado']);
        $this->assertSame('EN_USO', $entrega['reserva']->estado);
        $this->assertSame('kizeo-record-321', $entrega['reserva']->kizeo_data_id);
        $this->assertNotNull($entrega['reserva']->entregada_at);

        $reintento = $service->registrarActaRecibida(
            '1165545',
            'kizeo-record-321',
            $reserva->codigo,
            'Entrega',
            '2026-08-03 09:15',
            'Actas Vehiculos/CGVC-41/Entrega.pdf',
        );

        $this->assertSame('registrada', $reintento['estado']);
        $this->assertDatabaseCount('reserva_vehiculo_eventos', 2);

        $devolucion = $service->registrarActaRecibida(
            '1165545',
            'kizeo-record-321',
            $reserva->codigo,
            'Devolucion',
            '2026-08-03 10:50',
            'Actas Vehiculos/CGVC-41/Devolucion.pdf',
        );

        $this->assertSame('estado_actualizado', $devolucion['estado']);
        $this->assertSame('DEVUELTA', $devolucion['reserva']->estado);
        $this->assertNotNull($devolucion['reserva']->devuelta_at);
        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'kizeo_devolucion_sharepoint_path' => 'Actas Vehiculos/CGVC-41/Devolucion.pdf',
        ]);
        $this->assertDatabaseCount('reserva_vehiculo_eventos', 3);
    }

    public function test_vehicle_management_renders_the_kizeo_preparation_action_for_a_confirmed_reservation(): void
    {
        config([
            'services.kizeo.vehicle_form_id' => '1165545',
            'services.kizeo.vehicle_recipient_user_id' => '657579',
            'services.kizeo.vehicle_reservation_code_field' => 'codigo_de_reserva_saep',
        ]);

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Bodega Visual',
            'email' => 'bodega.visual@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'VIEW-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Reserva para revisar la gestion visual',
        ], ['oid' => 'kizeo-view', 'email' => 'view.test@saep.cl', 'name' => 'Vista QA']);

        $this->actingAs($operator)
            ->get(route('gestion-vehiculos.index'))
            ->assertOk()
            ->assertSee($reserva->codigo)
            ->assertSee('Pendiente de preparar')
            ->assertSee('Preparar ficha Kizeo');
    }

    public function test_bodega_can_review_managed_reservations_and_open_each_archived_act(): void
    {
        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Bodega Actas',
            'email' => 'bodega.actas@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'ACTA-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Revisión de actas firmadas',
        ], ['oid' => 'acta-test', 'email' => 'acta.test@saep.cl', 'name' => 'Actas QA']);
        $reserva->update([
            'estado' => 'DEVUELTA',
            'kizeo_data_id' => 'kizeo-acta-123',
            'kizeo_entrega_sharepoint_path' => 'ACTA-01/Entrega.pdf',
            'kizeo_devolucion_sharepoint_path' => 'ACTA-01/Devolucion.pdf',
        ]);

        $this->actingAs($operator)
            ->get(route('gestion-vehiculos.index'))
            ->assertOk()
            ->assertSee('Reservas gestionadas y actas')
            ->assertSee($reserva->codigo)
            ->assertSee('Entrega')
            ->assertSee('Devolución');

        $oneDrive = Mockery::mock(OneDriveService::class);
        $oneDrive->shouldReceive('downloadFile')
            ->once()
            ->with('ACTA-01/Entrega.pdf')
            ->andReturn('%PDF-1.4 acta entrega');
        $this->app->instance(OneDriveService::class, $oneDrive);

        $this->actingAs($operator)
            ->get(route('gestion-vehiculos.reservas.acta', [$reserva, 'entrega']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('%PDF-1.4 acta entrega');
    }

    public function test_prepared_kizeo_form_is_marked_pending_and_allows_editing_in_bodega(): void
    {
        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Bodega Kizeo Web',
            'email' => 'bodega.kizeo.web@saep.cl',
            'rol_id' => $role->id,
            'password' => bcrypt('secret'),
            'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'KWEB-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE',
            'reservas_habilitadas' => true,
        ]);
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 11:00:00',
            'motivo' => 'Ficha Kizeo preparada para acceso web',
        ], ['oid' => 'kizeo-web', 'email' => 'kizeo.web@saep.cl', 'name' => 'Kizeo Web QA']);
        $reserva->update([
            'estado' => 'CONFIRMADA',
            'kizeo_form_id' => '1165545',
            'kizeo_data_id' => 'kizeo-preparada-web',
            'kizeo_pushed_at' => now(),
        ]);

        $this->actingAs($operator)
            ->get(route('gestion-vehiculos.index'))
            ->assertOk()
            ->assertSee('Ficha pendiente')
            ->assertSee('Sin acta firmada · aún editable')
            ->assertSee('Editar programacion')
            ->assertSee('Kizeo: ficha pendiente de completar');
    }

    public function test_requester_can_report_an_eventuality_and_extend_an_active_reservation_from_the_mobile_portal(): void
    {
        Mail::fake();
        $vehiculo = Vehiculo::create([
            'patente' => 'MOVL-01', 'marca' => 'Chevrolet', 'modelo' => 'N400', 'estado' => 'DISPONIBLE',
            'reservas_habilitadas' => true,
        ]);
        $identidad = ['oid' => 'mobile-user', 'email' => 'movil@saep.cl', 'name' => 'Usuario Movil'];
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-01 08:00:00',
            'termino' => '2026-08-01 10:00:00',
            'destino' => 'Centro de distribucion',
            'motivo' => 'Traslado operativo para visita en terreno',
        ], $identidad);
        $reserva->update(['estado' => 'EN_USO']);

        $this->withSession(['reserva_vehiculo_microsoft_identity' => $identidad])
            ->get(route('reservas-vehiculos.inicio'))
            ->assertOk()
            ->assertSee('Reserva en curso')
            ->assertSee('Reportar eventualidad')
            ->assertSee('Ampliar horario')
            ->assertSee($reserva->codigo);

        $this->withSession(['reserva_vehiculo_microsoft_identity' => $identidad])
            ->post(route('reservas-vehiculos.eventualidades.store', $reserva), [
                'tipo' => 'RETRASO_DEVOLUCION',
                'descripcion' => 'La actividad se extendio por una demora en la carga.',
                'fecha_estimada_devolucion' => '2026-08-01 11:30:00',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Aviso registrado para revisión de Bodega.');

        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'accion' => 'EVENTUALIDAD_REPORTADA',
            'actor_email' => 'movil@saep.cl',
        ]);
        Mail::assertSent(ReservaVehiculoMail::class, fn (ReservaVehiculoMail $mail): bool => $mail->tipo === 'eventualidad');

        $this->withSession(['reserva_vehiculo_microsoft_identity' => $identidad])
            ->post(route('reservas-vehiculos.ampliar', $reserva), [
                'termino' => '2026-08-01 12:00:00',
                'motivo' => 'La carga aun no finaliza y se requiere completar el traslado.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Horario ampliado hasta el 01/08/2026 12:00. Cambio registrado para Bodega.');

        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'estado' => 'EN_USO',
            'termino' => '2026-08-01 12:00:00',
        ]);
        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'accion' => 'RESERVA_AMPLIADA',
        ]);
        Mail::assertSent(ReservaVehiculoMail::class, fn (ReservaVehiculoMail $mail): bool => $mail->tipo === 'ampliacion');
    }

    public function test_active_reservation_cannot_be_extended_into_another_booking_or_its_operational_margin(): void
    {
        $vehiculo = Vehiculo::create([
            'patente' => 'MARG-01', 'marca' => 'Chevrolet', 'modelo' => 'Sail', 'estado' => 'DISPONIBLE',
            'reservas_habilitadas' => true,
        ]);
        $service = app(ReservaVehiculoService::class);
        $identidad = ['oid' => 'margin-user', 'email' => 'margen@saep.cl', 'name' => 'Usuario Margen'];
        $enCurso = $service->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-01 08:00:00',
            'termino' => '2026-08-01 10:00:00',
            'motivo' => 'Traslado temprano de prueba',
        ], $identidad);
        $enCurso->update(['estado' => 'EN_USO']);
        $service->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-01 12:00:00',
            'termino' => '2026-08-01 14:00:00',
            'motivo' => 'Reserva posterior que debe mantenerse protegida',
        ], ['oid' => 'later-user', 'email' => 'posterior@saep.cl', 'name' => 'Usuario Posterior']);

        try {
            $service->ampliarReserva($enCurso, [
                'termino' => '2026-08-01 11:30:00',
                'motivo' => 'Necesito mas tiempo por una demora de carga.',
            ], $identidad);
            $this->fail('La ampliacion que invade el margen operativo debio rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('termino', $exception->errors());
            $this->assertStringContainsString('margen operativo de 60 minutos', $exception->errors()['termino'][0]);
        }

        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $enCurso->id,
            'termino' => '2026-08-01 10:00:00',
        ]);
    }

    public function test_public_portal_blocks_same_day_bookings_after_the_operational_cutoff(): void
    {
        Queue::fake();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-08-01 16:15:00'));

        $vehiculo = Vehiculo::create([
            'patente' => 'CUT-01', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE',
            'reservas_habilitadas' => true,
        ]);
        $centro = CentroCosto::create(['codigo' => 'CD_QA', 'nombre' => 'Centro QA', 'razon_social' => 'NORMAL', 'activo' => true]);
        $motivo = ReservaVehiculoMotivo::query()->where('activo', true)->firstOrFail();
        $identidad = ['oid' => 'cutoff-user', 'email' => 'corte@saep.cl', 'name' => 'Usuario Corte'];

        $this->withSession(['reserva_vehiculo_microsoft_identity' => $identidad])
            ->post(route('reservas-vehiculos.store'), [
                'vehiculo_id' => $vehiculo->id,
                'inicio' => '2026-08-01 17:00:00',
                'termino' => '2026-08-01 18:00:00',
                'destinos' => [$centro->id],
                'motivo_id' => $motivo->id,
            ])
            ->assertSessionHasErrors('inicio');

        $this->assertDatabaseCount('reservas_vehiculos', 0);

        $this->withSession(['reserva_vehiculo_microsoft_identity' => $identidad])
            ->post(route('reservas-vehiculos.store'), [
                'vehiculo_id' => $vehiculo->id,
                'inicio' => '2026-08-02 08:00:00',
                'termino' => '2026-08-02 09:00:00',
                'destinos' => [$centro->id],
                'motivo_id' => $motivo->id,
                'motivo_detalle' => 'Entrega de materiales',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('reservas_vehiculos', [
            'vehiculo_id' => $vehiculo->id,
            'destino' => 'Centro QA',
            'motivo' => $motivo->nombre.' — Entrega de materiales',
        ]);
        Queue::assertPushed(PrepararActaReservaVehiculoKizeo::class);
    }

    public function test_bodega_can_create_and_reprogram_a_reservation_for_another_person_with_calendar_visibility(): void
    {
        Queue::fake();
        Mail::fake();

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Coordinador Reservas', 'email' => 'coordinador.reservas@saep.cl', 'rol_id' => $role->id,
            'password' => bcrypt('secret'), 'activo' => true,
        ]);
        $vehiculoOriginal = Vehiculo::create([
            'patente' => 'EDIT-01', 'marca' => 'Chevrolet', 'modelo' => 'Sail', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $vehiculoNuevo = Vehiculo::create([
            'patente' => 'EDIT-02', 'marca' => 'Chevrolet', 'modelo' => 'N400', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $vehiculoTercero = Vehiculo::create([
            'patente' => 'EDIT-03', 'marca' => 'Fiat', 'modelo' => 'Fiorino', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $centro = CentroCosto::create(['codigo' => 'BOD_QA', 'nombre' => 'Bodega QA', 'razon_social' => 'NORMAL', 'activo' => true]);
        $motivo = ReservaVehiculoMotivo::query()->where('activo', true)->firstOrFail();
        $solicitante = SolicitanteReservaVehiculo::create([
            'nombre' => 'Persona Programada', 'email' => 'persona.programada@saep.cl', 'activo' => true,
        ]);

        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculoOriginal->id,
            'inicio' => '2026-08-02 09:00:00',
            'termino' => '2026-08-02 10:00:00',
            'motivo' => 'Reserva original que sera reprogramada',
        ], ['oid' => 'original-requester', 'email' => 'original@saep.cl', 'name' => 'Persona Original']);

        $this->actingAs($operator)
            ->post(route('gestion-vehiculos.reservas.store'), [
                'vehiculo_id' => $vehiculoTercero->id,
                'inicio' => '2026-08-03 09:00:00',
                'termino' => '2026-08-03 10:00:00',
                'solicitante_id' => $solicitante->id,
                'solicitante_nombre' => $solicitante->nombre,
                'solicitante_email' => $solicitante->email,
                'destinos' => [$centro->id],
                'motivo_id' => $motivo->id,
            ])
            ->assertRedirect(route('gestion-vehiculos.index'));

        $this->assertDatabaseHas('reservas_vehiculos', [
            'vehiculo_id' => $vehiculoTercero->id,
            'solicitante_nombre' => 'Persona Programada',
            'user_id' => $operator->id,
        ]);

        $this->actingAs($operator)
            ->put(route('gestion-vehiculos.reservas.programacion.update', $reserva), [
                'vehiculo_id' => $vehiculoNuevo->id,
                'inicio' => '2026-08-03 11:00:00',
                'termino' => '2026-08-03 12:00:00',
                'solicitante_nombre' => 'Persona Reprogramada',
                'solicitante_email' => 'persona.reprogramada@saep.cl',
                'destinos' => [$centro->id],
                'motivo_id' => $motivo->id,
                'motivo_detalle' => 'Cambio coordinado por Bodega',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'vehiculo_id' => $vehiculoNuevo->id,
            'solicitante_nombre' => 'Persona Reprogramada',
            'inicio' => '2026-08-03 11:00:00',
        ]);
        $this->assertDatabaseHas('reserva_vehiculo_eventos', [
            'reserva_vehiculo_id' => $reserva->id,
            'accion' => 'RESERVA_REPROGRAMADA_BODEGA',
            'user_id' => $operator->id,
        ]);
        Mail::assertSent(ReservaVehiculoMail::class, fn (ReservaVehiculoMail $mail): bool => $mail->tipo === 'reprogramacion');

        $this->actingAs($operator)
            ->get(route('gestion-vehiculos.index', ['semana' => '2026-08-03']))
            ->assertOk()
            ->assertSee('Calendario de reservas')
            ->assertSee('Persona Reprogramada')
            ->assertSee('EDIT-02');
    }

    public function test_reprogramming_conflict_returns_an_error_toast_and_reopens_the_reservation_drawer(): void
    {
        Mail::fake();

        $role = Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail();
        $operator = User::create([
            'name' => 'Coordinador de Prueba', 'email' => 'coordinador.prueba@saep.cl', 'rol_id' => $role->id,
            'password' => bcrypt('secret'), 'activo' => true,
        ]);
        $vehiculo = Vehiculo::create([
            'patente' => 'CRUCE-01', 'marca' => 'Chevrolet', 'modelo' => 'N400', 'estado' => 'DISPONIBLE', 'reservas_habilitadas' => true,
        ]);
        $centro = CentroCosto::create(['codigo' => 'CRUCE_QA', 'nombre' => 'Centro de prueba', 'razon_social' => 'NORMAL', 'activo' => true]);
        $motivo = ReservaVehiculoMotivo::query()->where('activo', true)->firstOrFail();
        $reserva = app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 10:00:00',
            'motivo' => 'Reserva que se intentara reprogramar',
        ], ['oid' => 'reserva-conflicto', 'email' => 'reserva.conflicto@saep.cl', 'name' => 'Reserva Conflicto']);
        app(ReservaVehiculoService::class)->crearReserva([
            'vehiculo_id' => $vehiculo->id,
            'inicio' => '2026-08-03 12:00:00',
            'termino' => '2026-08-03 13:00:00',
            'motivo' => 'Reserva que bloquea el rango solicitado',
        ], ['oid' => 'bloqueo-conflicto', 'email' => 'bloqueo.conflicto@saep.cl', 'name' => 'Bloqueo Conflicto']);

        $this->actingAs($operator)
            ->put(route('gestion-vehiculos.reservas.programacion.update', $reserva), [
                'vehiculo_id' => $vehiculo->id,
                'inicio' => '2026-08-03 11:00:00',
                'termino' => '2026-08-03 12:00:00',
                'solicitante_nombre' => $reserva->solicitante_nombre,
                'solicitante_email' => $reserva->solicitante_email,
                'destinos' => [$centro->id],
                'motivo_id' => $motivo->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('fleet_drawer', 'reserva-'.$reserva->id)
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'no fue modificada'))
            ->assertSessionHasErrors('vehiculo_id');

        $this->assertDatabaseHas('reservas_vehiculos', [
            'id' => $reserva->id,
            'inicio' => '2026-08-03 09:00:00',
            'termino' => '2026-08-03 10:00:00',
        ]);
        Mail::assertNothingSent();
    }

    public function test_portal_limits_the_day_and_rejects_invalid_ranges_even_on_direct_post(): void
    {
        Queue::fake();
        Mail::fake();
        $car = Vehiculo::create(['patente'=>'RVQA-10','marca'=>'Test','modelo'=>'Demo','estado'=>'DISPONIBLE','reservas_habilitadas'=>true]);
        $this->withSession(['reserva_vehiculo_microsoft_identity'=>['name'=>'QA','email'=>'qa@saep.cl','oid'=>'qa']]);
        $url = route('reservas-vehiculos.inicio');
        Carbon::setTestNow('2026-08-03 06:02:00');
        $this->get($url)->assertOk()->assertSee('2026-08-03T08:00', false);
        Carbon::setTestNow('2026-08-03 16:01:00');
        $this->get($url)->assertOk()->assertSee('2026-08-04T08:00', false)->assertDontSee('2026-08-04T00:00', false);
        foreach ([
            ['04T00:00','04T01:00','dia'],['04T16:45','04T17:45','dia'],['04T10:01','04T11:00','dia'],
            ['04T08:00','05T17:00','dia'],['04T08:00','08T17:00','semana'],['10T08:00','21T17:00','semana'],
            ['10T08:00','14T16:00','semana'],['04T08:00','04T08:00','dia'],
        ] as [$a,$b,$tipo]) {
            $data = ['inicio'=>'2026-08-'.$a,'termino'=>'2026-08-'.$b,'modalidad'=>$tipo];
            $this->getJson($url.'?'.http_build_query($data))->assertStatus(422);
            $this->postJson($url, $data+['vehiculo_id'=>$car->id,'motivo_id'=>ReservaVehiculoMotivo::firstOrFail()->id])->assertStatus(422);
        }
        $this->assertDatabaseCount('reservas_vehiculos',0);
        $this->getJson($url.'?inicio=2026-08-04T16:45&termino=2026-08-04T17:00')->assertOk();
        Mail::assertNothingSent();
    }

    public function test_weekly_booking_is_atomic_and_each_day_has_an_independent_return(): void
    {
        Queue::fake();
        Mail::fake();
        Http::preventStrayRequests();
        $car = Vehiculo::create(['patente'=>'RVQA-11','marca'=>'Test','modelo'=>'Demo','estado'=>'DISPONIBLE','reservas_habilitadas'=>true]);
        $this->withSession(['reserva_vehiculo_microsoft_identity'=>['name'=>'QA','email'=>'qa@saep.cl','oid'=>'qa']]);
        $service = app(ReservaVehiculoService::class);
        $blocked = $service->crearReserva([
            'vehiculo_id'=>$car->id,'inicio'=>'2026-08-05 12:00','termino'=>'2026-08-05 13:00','motivo'=>'Privado',
        ], ['name'=>'No mostrar','email'=>'privado@saep.cl']);
        $url = route('reservas-vehiculos.inicio');
        $data = ['inicio'=>'2026-08-03T08:00','termino'=>'2026-08-07T17:00','modalidad'=>'semana'];
        $result = $this->getJson($url.'?'.http_build_query($data))->assertOk()
            ->assertDontSee('No mostrar')->assertDontSee('privado@saep.cl');
        $this->assertStringContainsString('Primer cruce el 05/08',$result->json('flota'));
        $data += ['vehiculo_id'=>$car->id,'motivo_id'=>ReservaVehiculoMotivo::firstOrFail()->id];
        $this->postJson($url, $data)->assertJsonValidationErrors('vehiculo_id');
        $this->assertDatabaseCount('reservas_vehiculos',1);
        $this->assertDatabaseCount('reserva_vehiculo_eventos',1);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
        $blocked->update(['estado'=>'CANCELADA']);
        $this->post($url,$data)->assertRedirect()->assertSessionHasNoErrors();
        $week = \App\Models\ReservaVehiculo::whereNotNull('serie_uuid')->orderBy('inicio')->get();
        $this->assertCount(5, $week);
        Queue::assertPushed(\App\Jobs\PublicarJornadaReservaVehiculo::class, 5);
        $this->assertCount(1, $week->pluck('serie_uuid')->unique());
        foreach ($week as $i=>$r) {
            $this->assertSame($i+1, $r->inicio->dayOfWeek);
            $this->assertSame('08:00', $r->inicio->format('H:i'));
            $this->assertSame('17:00', $r->termino->format('H:i'));
            $this->assertTrue($r->inicio->isSameDay($r->termino));
        }
        Mail::assertSent(ReservaVehiculoMail::class, fn ($m)=>count($m->contexto['jornadas'])===5);
        Mail::assertSentCount(1);
        $this->postJson($url,$data)->assertJsonValidationErrors('vehiculo_id');
        $this->assertDatabaseCount('reservas_vehiculos',6);
        $week->first()->update(['estado'=>'DEVUELTA','devuelta_at'=>'2026-08-03 16:55']);
        $this->assertSame(4,\App\Models\ReservaVehiculo::where('estado','CONFIRMADA')->count());
        $publisher = Mockery::mock(ReservaVehiculoService::class);
        $publisher->shouldReceive('publicarReserva')->once()->withArgs(fn ($r) => $r->is($week->last()));
        (new \App\Jobs\PublicarJornadaReservaVehiculo($week->first()->id))->handle($publisher);
        (new \App\Jobs\PublicarJornadaReservaVehiculo($week->last()->id))->handle($publisher);
    }

    public function test_portal_explains_margin_and_displays_each_day_of_legacy_reservations(): void
    {
        $car = Vehiculo::create(['patente'=>'RVQA-12','marca'=>'Test','modelo'=>'Demo','estado'=>'DISPONIBLE','reservas_habilitadas'=>true]);
        $this->withSession(['reserva_vehiculo_microsoft_identity'=>['name'=>'QA','email'=>'qa@saep.cl']]);
        $service = app(ReservaVehiculoService::class);
        $r = $service->crearReserva(['vehiculo_id'=>$car->id,'inicio'=>'2026-08-03 09:00','termino'=>'2026-08-05 10:00','motivo'=>'Reservado'],
            ['name'=>'Otro usuario','email'=>'otro@saep.cl']);
        $result = $this->getJson(route('reservas-vehiculos.inicio',['inicio'=>'2026-08-05T10:30','termino'=>'2026-08-05T11:30']))->assertOk();
        $this->assertSame(3,substr_count($result->json('agenda'),'RVQA-12'));
        $this->assertStringContainsString('Margen operativo',$result->json('flota'));
        $this->assertStringContainsString('11:00,12:00',$result->json('flota'));
        $this->assertNotContains($car->id, array_column($result->json('autos'),'id'));
    }

    public function test_return_notices_are_sent_once_and_overdue_status_does_not_confirm_return(): void
    {
        Mail::fake();
        $manager = User::create(['name'=>'Gestora','email'=>'gestor.qa@saep.cl','password'=>bcrypt('test'),'activo'=>true,
            'rol_id'=>Rol::where('codigo','BODEGA_JEFATURA')->firstOrFail()->id]);
        $car = Vehiculo::create(['patente'=>'RVQA-13','marca'=>'Test','modelo'=>'Demo','estado'=>'DISPONIBLE','reservas_habilitadas'=>true]);
        $user = ['name'=>'QA','email'=>'qa@saep.cl','oid'=>'demo'];
        $this->withSession(['reserva_vehiculo_microsoft_identity'=>$user]);
        $service = app(ReservaVehiculoService::class);
        $r = $service->crearReserva(['vehiculo_id'=>$car->id,'inicio'=>'2026-08-03 09:00','termino'=>'2026-08-03 17:00','motivo'=>'Visita'], $user);
        $r->update(['estado'=>'EN_USO','entregada_at'=>$r->inicio]);
        Carbon::setTestNow('2026-08-03 16:30:00');
        $service->procesarNotificaciones();
        $service->procesarNotificaciones();
        Mail::assertSentCount(1);
        Mail::assertSent(ReservaVehiculoMail::class, fn ($mail)=>$mail->tipo==='retorno');
        $this->postJson(route('reservas-vehiculos.ampliar',$r), ['termino'=>'2026-08-03T17:15','motivo'=>'Regreso atrasado'])
            ->assertJsonValidationErrors('termino');
        $this->post(route('reservas-vehiculos.eventualidades.store',$r), ['tipo'=>'RETRASO_DEVOLUCION',
            'descripcion'=>'Regreso con demora','fecha_estimada_devolucion'=>'2026-08-03T17:30'])->assertSessionHasNoErrors();
        Mail::assertSent(ReservaVehiculoMail::class, fn ($mail)=>$mail->tipo==='eventualidad' && $mail->hasCc($manager->email));
        Carbon::setTestNow('2026-08-03 17:00:00');
        $service->procesarNotificaciones();
        $service->procesarNotificaciones();
        Mail::assertSentCount(3);
        Mail::assertSent(ReservaVehiculoMail::class, fn ($mail)=>$mail->tipo==='vencimiento' && $mail->hasCc($manager->email));
        $this->assertSame('VENCIDA',$r->fresh()->estado);
        $this->assertNull($r->fresh()->devuelta_at);
        $this->actingAs($manager)->get(route('gestion-vehiculos.index'))->assertOk()->assertSee('Retorno vencido')->assertSee('17:30');
    }

    public function test_notice_can_retry_after_mail_failure_without_repeating_the_report(): void
    {
        Http::preventStrayRequests();
        $service = app(ReservaVehiculoService::class);
        $car = Vehiculo::create(['patente'=>'RVQA-14','marca'=>'Test','modelo'=>'Demo','estado'=>'DISPONIBLE','reservas_habilitadas'=>true]);
        $user = ['name'=>'QA','email'=>'qa@saep.cl'];
        $r = $service->crearReserva(['vehiculo_id'=>$car->id,'inicio'=>'2026-08-03 09:00','termino'=>'2026-08-03 17:00','motivo'=>'Visita'], $user);
        $r->update(['estado'=>'EN_USO','entregada_at'=>$r->inicio]);
        $service->reportarEventualidad($r, [
            'tipo'=>'RETRASO_DEVOLUCION','descripcion'=>'Demora de tránsito','fecha_estimada_devolucion'=>'2026-08-03 17:15',
        ], $user);
        $mailer = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Fallo simulado de correo'));
        $service->procesarAvisos();
        $this->assertSame('PENDIENTE', $r->eventos()->where('accion','EVENTUALIDAD_REPORTADA')->sole()->aviso_estado);
        Mail::swap($mailer);
        Mail::fake();
        $service->procesarAvisos();
        $service->procesarAvisos();
        Mail::assertSentCount(1);
        $this->assertContains($r->eventos()->where('accion','EVENTUALIDAD_REPORTADA')->sole()->aviso_estado, ['ENVIADO','SIN_GESTORES']);
    }

    public function test_week_on_internal_calendar_includes_management_beyond_the_initial_thirty(): void
    {
        $manager = User::create(['name'=>'Gestora','email'=>'agenda.qa@saep.cl','password'=>bcrypt('test'),'activo'=>true,
            'rol_id'=>Rol::where('codigo','BODEGA_JEFATURA')->firstOrFail()->id]);
        $vehicle = Vehiculo::firstOrFail();
        for ($day = 0; $day < 31; $day++) {
            $date = Carbon::parse('2026-08-03 08:00')->addDays($day);
            $booking = \App\Models\ReservaVehiculo::create([
                'codigo'=>'RV-AGENDA-'.$day, 'vehiculo_id'=>$vehicle->id, 'inicio'=>$date,
                'termino'=>$date->copy()->setTime(17,0), 'motivo'=>'Trabajo', 'estado'=>'CONFIRMADA',
                'solicitante_nombre'=>'Demo', 'solicitante_email'=>'demo@example.test',
            ]);
        }

        $this->actingAs($manager)->get(route('gestion-vehiculos.index', ['semana'=>'2026-08-31']))
            ->assertOk()
            ->assertSee('data-code="RV-AGENDA-30"', false)
            ->assertSee('id="fleet-drawer-reserva-'.$booking->id.'"', false)
            ->assertSee('Retornos vencidos')
            ->assertViewHas('proximasReservas', fn ($items) => $items->count() === 31 && $items->contains($booking));
    }
}
