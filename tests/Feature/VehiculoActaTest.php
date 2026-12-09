<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\VerificarConsentimientoDatos;
use App\Jobs\NotificarVehiculoActa;
use App\Mail\VehiculoActaMail;
use App\Models\ReservaVehiculo;
use App\Models\Rol;
use App\Models\User;
use App\Models\Vehiculo;
use App\Models\VehiculoActa;
use App\Services\VehiculoActaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehiculoActaTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;
    private ReservaVehiculo $reserva;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([ForcePasswordChange::class, VerificarConsentimientoDatos::class]);
        config(['vehiculos_actas.enabled' => true, 'vehiculos_actas.mail_enabled' => false, 'vehiculos_actas.calendar_enabled' => false]);
        Http::preventStrayRequests(); Mail::fake(); Storage::fake('local');
        $this->operator = User::create(['name' => 'Bodega prueba', 'email' => 'bodega@example.test', 'password' => bcrypt('test'), 'activo' => true, 'rol_id' => Rol::where('codigo', 'BODEGA_VEHICULOS')->firstOrFail()->id]);
        $vehicle = Vehiculo::firstOrFail();
        $this->reserva = ReservaVehiculo::create(['codigo' => 'RV-TEST', 'vehiculo_id' => $vehicle->id, 'solicitante_nombre' => 'Conductor Prueba', 'solicitante_email' => 'conductor@example.test', 'inicio' => now()->subMinutes(5), 'termino' => now()->addHours(2), 'motivo' => 'Prueba', 'estado' => 'CONFIRMADA']);
        $this->actingAs($this->operator);
    }

    public function test_expired_reservation_can_resume_existing_draft_without_fabricating_signature(): void
    {
        $acta = $this->prepare();
        app(VehiculoActaService::class)->reabrir($acta, $this->operator);
        $this->reserva->update(['estado'=>'VENCIDA','termino'=>now()->subMinute()]);
        $this->get(route('vehiculos-actas.editar',[$this->reserva,'entrega']))->assertOk()->assertSee('Entrega pendiente de firma');
        $this->assertNull($acta->fresh()->firmada_at);
        $this->post(route('vehiculos-actas.guardar',[$this->reserva,'entrega']),$this->data(['revision'=>$acta->fresh()->revision]))->assertSessionHasNoErrors();
        $this->sign($acta->fresh())->assertSessionHasNoErrors();
        $this->assertSame('FIRMADA',$acta->fresh()->estado);
        $this->assertSame('VENCIDA',$this->reserva->fresh()->estado);
        $this->assertNotNull($this->reserva->fresh()->entregada_at);
        $this->assertNull($this->reserva->fresh()->devuelta_at);
        $this->get(route('vehiculos-actas.editar',[$this->reserva,'devolucion']))->assertOk();
    }

    public function test_expiry_allows_new_acta_but_not_cancelled_or_returned_reservations(): void
    {
        $this->reserva->update(['estado'=>'VENCIDA']);
        $this->get(route('vehiculos-actas.editar',[$this->reserva,'entrega']))->assertOk();
        $this->get(route('gestion-vehiculos.index'))->assertOk()->assertSee('Inspección y firma de entrega')->assertDontSee('Entrega anterior · devolución por flujo existente');
        $this->assertNull($this->reserva->fresh()->entregada_at);
        $acta=$this->prepare();
        app(VehiculoActaService::class)->reabrir($acta,$this->operator);
        foreach(['CANCELADA','DEVUELTA'] as $state) {
            $this->reserva->update(['estado'=>$state]);
            $this->get(route('vehiculos-actas.editar',[$this->reserva,'entrega']))->assertSessionHasErrors('acta');
        }
    }

    public function test_new_photos_are_bounded_jpeg_and_served_with_correct_mime(): void
    {
        $acta=$this->prepare();
        $path=$acta->evidencias[0]['path'];
        $bytes=Storage::disk('local')->get($path);
        $this->assertSame('image/jpeg',getimagesizefromstring($bytes)['mime']);
        $this->get(route('vehiculos-actas.media',[$acta,0]))->assertHeader('Content-Type','image/jpeg');
        $im=imagecreatetruecolor(3200,2400);
        imagefill($im,0,0,imagecolorallocate($im,100,150,200));
        ob_start();imagepng($im);$original=ob_get_clean();imagedestroy($im);
        $optimized=app(VehiculoActaService::class)->fotografia($original);
        $size=getimagesizefromstring($optimized);
        $this->assertSame([2400,1800],[$size[0],$size[1]]);
        $this->assertSame('image/jpeg',$size['mime']);
    }

    public function test_preview_does_not_modify_original_evidence_or_its_hash(): void
    {
        $acta=$this->prepare();
        $path=$acta->evidencias[0]['path'];
        $original=Storage::disk('local')->get($path);
        $hash=$acta->evidencias[0]['sha256'];
        $response=$this->get(route('vehiculos-actas.media',[$acta,0,'mini'=>1]))->assertOk()->assertHeader('Content-Type',function_exists('imagewebp') ? 'image/webp' : 'image/jpeg');
        $size=getimagesizefromstring($response->getContent());
        $this->assertLessThanOrEqual(1000,max($size[0],$size[1]));
        $this->assertSame($original,Storage::disk('local')->get($path));
        $this->assertSame($hash,$acta->fresh()->evidencias[0]['sha256']);
    }

    public function test_json_save_validation_and_signature_retry_are_safe(): void
    {
        $this->postJson(route('vehiculos-actas.guardar',[$this->reserva,'entrega']),[])->assertUnprocessable()->assertJsonValidationErrors('fecha');
        $this->post(route('vehiculos-actas.guardar',[$this->reserva,'entrega']),$this->data(),['Accept'=>'application/json'])
            ->assertOk()->assertJsonStructure(['redirect']);
        $acta=VehiculoActa::firstOrFail();
        $payload=['contenido_hash'=>$acta->contenido_hash,'aceptacion'=>'1','presencial'=>'1','nombre_firmante'=>'Conductor Prueba','firma_conductor'=>$this->signature()];
        $url=route('vehiculos-actas.firmar',$acta);
        $this->postJson($url,$payload)->assertOk()->assertJsonStructure(['redirect']);
        $hash=$acta->fresh()->documento_hash;
        $this->postJson($url,$payload)->assertOk()->assertJsonStructure(['redirect']);
        $this->assertSame($hash,$acta->fresh()->documento_hash);
        $this->assertSame(1,$this->reserva->eventos()->where('accion','ACTA_SAEP_FIRMADA')->count());
    }

    public function test_only_chief_can_close_without_inspection_and_audit_is_idempotent(): void
    {
        $url = route('gestion-vehiculos.reservas.cierre-sin-inspeccion', $this->reserva);
        $data = ['fecha_devolucion'=>now()->subMinute()->format('Y-m-d H:i'), 'motivo'=>'Vehículo recibido sin inspección por contingencia.', 'confirmacion'=>'1'];
        $this->post($url, $data)->assertForbidden();
        $this->operator->update(['rol_id'=>Rol::where('codigo','BODEGA_JEFATURA')->firstOrFail()->id]);
        $this->actingAs($this->operator->fresh());
        $this->post($url, $data)->assertSessionHasNoErrors();
        $closed = $this->reserva->fresh();
        $this->assertSame('DEVUELTA', $closed->estado);
        $this->assertSame($data['fecha_devolucion'], $closed->devuelta_at->format('Y-m-d H:i'));
        $this->assertSame($this->operator->id, $closed->cierre_sin_inspeccion['usuario_id']);
        $this->assertSame($data['motivo'], $closed->cierre_sin_inspeccion['motivo']);
        $this->assertSame(0, $closed->actasSaep()->count());
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertSame(1, $closed->eventos()->where('accion','DEVOLUCION_SIN_INSPECCION')->count());
        $this->get(route('gestion-vehiculos.index'))->assertOk()->assertSee('Sin inspección de respaldo');
    }

    public function test_exception_requires_reason_confirmation_and_valid_return_time(): void
    {
        $this->operator->update(['rol_id'=>Rol::where('codigo','BODEGA_JEFATURA')->firstOrFail()->id]);
        $this->actingAs($this->operator->fresh());
        $url = route('gestion-vehiculos.reservas.cierre-sin-inspeccion', $this->reserva);
        $this->post($url, [])->assertSessionHasErrors(['fecha_devolucion','motivo','confirmacion']);
        $data = ['motivo'=>'No se realizó inspección por contingencia.', 'confirmacion'=>'1'];
        foreach ([now()->subDay(), now()->addDay()] as $time) {
            $this->post($url, $data + ['fecha_devolucion'=>$time->format('Y-m-d H:i')])->assertSessionHasErrors('fecha_devolucion');
        }
        foreach (['CANCELADA','DEVUELTA'] as $state) {
            $this->reserva->update(['estado'=>$state]);
            $this->post($url, $data + ['fecha_devolucion'=>now()->subMinute()->format('Y-m-d H:i')])->assertSessionHasErrors('cierre');
        }
        $this->assertNull($this->reserva->fresh()->cierre_sin_inspeccion);
    }

    public function test_closure_preserves_pending_acta_and_blocks_later_signature(): void
    {
        $acta = $this->prepare();
        $this->operator->update(['rol_id'=>Rol::where('codigo','BODEGA_JEFATURA')->firstOrFail()->id]);
        $this->actingAs($this->operator->fresh());
        $this->post(route('gestion-vehiculos.reservas.cierre-sin-inspeccion', $this->reserva), [
            'fecha_devolucion'=>now()->format('Y-m-d H:i'), 'motivo'=>'Retorno sin inspección de respaldo por contingencia.', 'confirmacion'=>'1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('PENDIENTE_FIRMA', $acta->fresh()->estado);
        $this->assertNull($acta->fresh()->firmada_at);
        $this->sign($acta)->assertSessionHasErrors('acta');
        $this->post(route('vehiculos-actas.reabrir', $acta))->assertSessionHasErrors('acta');
        $this->assertSame('DEVUELTA', $this->reserva->fresh()->estado);
    }

    private function signature(): string
    {
        $im = imagecreatetruecolor(500, 150); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagesetthickness($im, 4); $ink = imagecolorallocate($im, 20, 30, 50);
        imageline($im, 30, 100, 220, 30, $ink); imageline($im, 220, 30, 350, 120, $ink);
        ob_start(); imagepng($im); $bytes = ob_get_clean(); imagedestroy($im);
        return 'data:image/png;base64,'.base64_encode($bytes);
    }

    private function data(array $overrides = []): array
    {
        return array_replace([
            'ubicacion_motivo' => 'GPS no disponible durante prueba', 'accion' => 'preparar', 'revision' => 0, 'conductor_nombre' => 'Conductor Prueba', 'conductor_email' => 'conductor@example.test',
            'fecha' => now()->subMinute()->format('Y-m-d H:i'), 'kilometraje' => 1000, 'combustible' => 'Lleno',
            'condiciones' => array_fill_keys(array_keys(VehiculoActaService::PARTES), 'Bueno'),
            'kit' => array_fill_keys(array_keys(VehiculoActaService::KIT), 'Presente'), 'observaciones' => 'Inspección de prueba',
            'firma_encargado' => $this->signature(), 'fotos' => array_map(fn ($i) => UploadedFile::fake()->image('vehiculo-'.$i.'.jpg', 400, 300), range(1, 5)),
        ], $overrides);
    }

    public function test_reservation_identity_cannot_be_replaced_from_delivery_phone(): void
    {
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data([
            'conductor_nombre' => 'Persona diferente', 'conductor_email' => 'otro@example.test',
        ]))->assertSessionHasNoErrors();
        $acta = VehiculoActa::firstOrFail();
        $this->assertSame($this->reserva->solicitante_nombre, $acta->datos['conductor_nombre']);
        $this->assertSame($this->reserva->solicitante_email, $acta->datos['conductor_email']);
        $this->sign($acta)->assertSessionHasNoErrors();
        config(['vehiculos_actas.mail_enabled' => true]);
        (new NotificarVehiculoActa($acta->id))->handle();
        Mail::assertSent(VehiculoActaMail::class, fn ($mail) => $mail->hasTo($this->reserva->solicitante_email) && !$mail->hasTo('otro@example.test'));
    }

    public function test_legacy_return_cannot_bypass_explicit_closure_flow(): void
    {
        $this->reserva->update(['estado' => 'EN_USO', 'entregada_at' => now()->subHour()]);
        config(['services.vehicle_reservations.calendar.enabled' => false]);
        $this->patch(route('gestion-vehiculos.reservas.update', $this->reserva), ['estado' => 'DEVUELTA'])->assertSessionHasErrors('estado');
        $this->assertSame('EN_USO', $this->reserva->fresh()->estado);
        $this->assertSame(0, VehiculoActa::count());
    }

    public function test_pdf_photo_is_bounded_jpeg_without_changing_original_evidence(): void
    {
        $im = imagecreatetruecolor(3200, 2400);
        imagefill($im, 0, 0, imagecolorallocate($im, 130, 170, 200));
        ob_start(); imagepng($im); $original = ob_get_clean(); imagedestroy($im);
        Storage::disk('local')->put('evidence.png', $original);
        $url = app(\App\Services\VehiculoActaDocumentService::class)->fotoPdf('evidence.png');
        $bytes = base64_decode(explode(',', $url, 2)[1]);
        $size = getimagesizefromstring($bytes);
        $this->assertSame(IMAGETYPE_JPEG, $size[2]);
        $this->assertSame([1600, 1200], [$size[0], $size[1]]);
        $this->assertLessThan(500000, strlen($bytes));
        $this->assertSame(hash('sha256', $original), hash('sha256', Storage::disk('local')->get('evidence.png')));
    }

    public function test_location_and_sketch_are_preserved_in_signed_snapshot_and_private_media(): void
    {
        $geo = ['latitud' => -33.45, 'longitud' => -70.66, 'precision' => 12, 'capturada_at' => now()->subMinute()->toIso8601String()];
        // Same dimensions as the five-view guide exported by the mobile editor.
        $guide = imagecreatetruecolor(1500, 600);
        imagefill($guide, 0, 0, imagecolorallocate($guide, 255, 255, 255));
        imagesetthickness($guide, 5);
        imageellipse($guide, 250, 160, 100, 100, imagecolorallocate($guide, 217, 45, 32));
        ob_start(); imagepng($guide); $guideBytes = ob_get_clean(); imagedestroy($guide);
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data(['ubicacion' => $geo, 'croquis' => 'data:image/png;base64,'.base64_encode($guideBytes)]))->assertSessionHasNoErrors();
        $acta = VehiculoActa::firstOrFail();
        $this->assertEquals($geo, $acta->datos['ubicacion']);
        $this->assertNull($acta->datos['ubicacion_motivo']);
        $savedGuide = getimagesizefromstring(Storage::disk('local')->get($acta->datos['croquis']['path']));
        $this->assertSame([1500, 600], [$savedGuide[0], $savedGuide[1]]);
        $this->get(route('vehiculos-actas.media', [$acta, 'croquis']))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->sign($acta)->assertSessionHasNoErrors();
        $this->get(route('vehiculos-actas.pdf', $acta))->assertOk();
        $this->get(route('vehiculos-actas.show', $acta))->assertSee('Croquis de daños')->assertSee('-33.45');
        $this->get(route('portal-actas.media', [$acta, 'croquis']))->assertForbidden();
    }

    public function test_preparation_uses_five_photos_without_location(): void
    {
        $route = route('vehiculos-actas.guardar', [$this->reserva, 'entrega']);
        $this->post($route, $this->data(['fotos' => [UploadedFile::fake()->image('uno.jpg')]]))->assertSessionHasErrors('fotos');
        $this->post($route, $this->data(['ubicacion_motivo' => '']))->assertSessionHasNoErrors();
        $this->assertCount(5, VehiculoActa::firstOrFail()->evidencias);
        $this->get(route('vehiculos-actas.show', VehiculoActa::first()))->assertDontSee('Ubicación de la inspección');
    }

    public function test_damage_requires_a_comment_and_photo_and_is_in_the_pdf(): void
    {
        $route = route('vehiculos-actas.guardar', [$this->reserva, 'entrega']);
        $parts = array_fill_keys(array_keys(VehiculoActaService::PARTES), 'Bueno');
        $parts['carroceria'] = 'Con observaciones';
        $this->post($route, $this->data(['condiciones'=>$parts,'observaciones'=>'']))->assertSessionHasErrors('observaciones');
        $this->post($route, $this->data(['condiciones'=>$parts]))->assertSessionHasErrors('foto_dano');
        $this->post($route, $this->data(['condiciones'=>$parts,'foto_dano'=>UploadedFile::fake()->image('dano.jpg')]))->assertSessionHasNoErrors();
        $acta = VehiculoActa::firstOrFail();
        $this->get(route('vehiculos-actas.media',[$acta,'dano']))->assertOk();
        $this->get(route('portal-actas.media',[$acta,'dano']))->assertForbidden();
        $this->sign($acta)->assertSessionHasNoErrors();
        $this->get(route('vehiculos-actas.pdf',$acta))->assertOk();
        $this->get(route('vehiculos-actas.show',$acta))->assertSee('Fotografía de daños');
    }

    public function test_kit_incidents_require_a_comment(): void
    {
        $kit = array_fill_keys(array_keys(VehiculoActaService::KIT),'Presente');
        $kit['gata'] = 'Con desperfecto';
        $this->post(route('vehiculos-actas.guardar',[$this->reserva,'entrega']),$this->data(['kit'=>$kit,'observaciones'=>'']))->assertSessionHasErrors('observaciones');
    }

    public function test_sketch_survives_draft_edits_and_can_only_be_removed_explicitly_before_signing(): void
    {
        $route = route('vehiculos-actas.guardar', [$this->reserva, 'entrega']);
        $this->post($route, $this->data(['accion' => 'borrador', 'croquis' => $this->signature()]))->assertSessionHasNoErrors();
        $acta = VehiculoActa::firstOrFail();
        $sketch = $acta->datos['croquis'];

        $this->post($route, $this->data(['accion' => 'borrador', 'revision' => $acta->revision, 'croquis' => '', 'fotos' => []]))->assertSessionHasNoErrors();
        $this->assertSame($sketch, $acta->fresh()->datos['croquis']);

        $this->post($route, $this->data(['accion' => 'borrador', 'revision' => 0, 'quitar_croquis' => true]))->assertSessionHasErrors('acta');
        $this->assertSame($sketch, $acta->fresh()->datos['croquis']);

        $this->post($route, $this->data(['accion' => 'borrador', 'revision' => $acta->fresh()->revision, 'quitar_croquis' => true]))->assertSessionHasNoErrors();
        $this->assertNull($acta->fresh()->datos['croquis']);

        $this->post($route, $this->data(['revision' => $acta->fresh()->revision, 'croquis' => $this->signature()]))->assertSessionHasNoErrors();
        $acta->refresh();
        $this->sign($acta)->assertSessionHasNoErrors();
        $signedSketch = $acta->fresh()->datos['croquis'];
        $this->post($route, $this->data(['accion' => 'borrador', 'revision' => $acta->revision, 'quitar_croquis' => true]))->assertSessionHasErrors('acta');
        $this->assertSame($signedSketch, $acta->fresh()->datos['croquis']);
    }

    private function prepare(): VehiculoActa
    {
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data())->assertSessionHasNoErrors()->assertRedirect();
        return VehiculoActa::firstOrFail();
    }

    private function sign(VehiculoActa $acta, array $overrides = [])
    {
        return $this->post(route('vehiculos-actas.firmar', $acta), array_replace(['contenido_hash' => $acta->contenido_hash, 'aceptacion' => '1', 'presencial' => '1', 'nombre_firmante' => 'Conductor Prueba', 'firma_conductor' => $this->signature()], $overrides));
    }

    public function test_full_local_cycle_generates_private_evidence_and_pdf_without_external_calls(): void
    {
        $this->get(route('vehiculos-actas.editar', [$this->reserva, 'entrega']))->assertOk()->assertSee('Entregar vehículo');
        $acta = $this->prepare();
        $this->assertSame('CONFIRMADA', $this->reserva->fresh()->estado);
        $this->get(route('vehiculos-actas.show', $acta))->assertOk()->assertSee('Revisar y firmar consentimiento');
        $this->sign($acta)->assertSessionHasNoErrors();
        $this->assertSame('EN_USO', $this->reserva->fresh()->estado);
        $acta->refresh(); $this->assertSame('FIRMADA', $acta->estado);
        $this->get(route('vehiculos-actas.pdf', $acta))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('vehiculos-actas.correo', $acta))->assertOk()->assertSee('Entrega de vehículo confirmada');
        $this->get(route('vehiculos-actas.paquete', $acta))->assertOk();
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'devolucion']), $this->data(['kilometraje' => 1020, 'danos_nuevos' => 'NO']))->assertSessionHasNoErrors();
        $retorno = VehiculoActa::where('tipo', 'devolucion')->firstOrFail();
        $this->sign($retorno)->assertSessionHasNoErrors();
        $this->assertSame('DEVUELTA', $this->reserva->fresh()->estado);
        $this->get(route('vehiculos-actas.show', $retorno))->assertOk()->assertSee('Devolución confirmada');
        Mail::assertNothingSent(); Http::assertNothingSent();
    }

    public function test_missing_evidence_or_blank_signature_cannot_prepare_an_act(): void
    {
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data(['fotos' => []]))->assertSessionHasErrors('fotos');
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data(['firma_encargado' => '']))->assertSessionHasErrors('firma_encargado');
        $this->assertDatabaseCount('vehiculo_actas', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_draft_can_be_resumed_but_stale_revision_is_rejected(): void
    {
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data(['accion' => 'borrador', 'fotos' => [], 'firma_encargado' => '']))->assertSessionHasNoErrors();
        $this->assertSame('BORRADOR', VehiculoActa::first()->estado);
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data())->assertSessionHasErrors('acta');
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'entrega']), $this->data(['revision' => 1]))->assertSessionHasNoErrors();
    }

    public function test_acceptance_is_required_and_final_act_cannot_be_signed_twice_or_reopened(): void
    {
        $acta = $this->prepare();
        $this->sign($acta, ['aceptacion' => '0'])->assertSessionHasErrors('aceptacion');
        $this->sign($acta, ['contenido_hash' => str_repeat('0', 64)])->assertSessionHasErrors('acta');
        $this->sign($acta)->assertSessionHasNoErrors();
        $hash = $acta->fresh()->documento_hash;
        $this->sign($acta)->assertSessionHasErrors('acta');
        $this->post(route('vehiculos-actas.reabrir', $acta))->assertSessionHasErrors('acta');
        $this->assertSame($hash, $acta->fresh()->documento_hash);
    }

    public function test_reopening_invalidates_previous_signature_page(): void
    {
        $acta = $this->prepare();
        $this->post(route('vehiculos-actas.reabrir', $acta))->assertSessionHasNoErrors();
        $this->sign($acta)->assertSessionHasErrors('acta');
        $this->assertNull($acta->fresh()->firma_encargado_path);
    }

    public function test_return_rejects_lower_mileage_and_requires_a_signed_delivery(): void
    {
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'devolucion']), $this->data(['danos_nuevos' => 'NO']))->assertSessionHasErrors('acta');
        $acta = $this->prepare(); $this->sign($acta);
        $this->post(route('vehiculos-actas.guardar', [$this->reserva, 'devolucion']), $this->data(['kilometraje' => 999, 'danos_nuevos' => 'NO']))->assertSessionHasErrors('kilometraje');
    }

    public function test_portal_only_allows_the_named_driver_to_read_media_and_sign(): void
    {
        $acta = $this->prepare();
        auth()->logout();
        $this->withSession(['reserva_vehiculo_microsoft_identity' => ['email' => 'other@example.test']])->get(route('portal-actas.show', $acta))->assertForbidden();
        $this->get(route('portal-actas.media', [$acta, '0']))->assertForbidden();
        $this->withSession(['reserva_vehiculo_microsoft_identity' => ['email' => 'conductor@example.test']])->get(route('portal-actas.show', $acta))->assertOk();
        $this->post(route('portal-actas.firmar', $acta), ['contenido_hash' => $acta->contenido_hash, 'aceptacion' => '1', 'nombre_firmante' => 'Conductor Prueba', 'firma_conductor' => $this->signature()])->assertSessionHasNoErrors();
        $this->assertSame('MICROSOFT_CORPORATIVO', $acta->fresh()->auditoria_firma['modalidad']);
    }

    public function test_existing_act_prevents_deletion_reprogramming_and_manual_status_override(): void
    {
        $acta = $this->prepare();
        $this->delete(route('gestion-vehiculos.reservas.destroy', $this->reserva))->assertSessionHas('error');
        $this->patch(route('gestion-vehiculos.reservas.update', $this->reserva), ['estado' => 'DEVUELTA'])->assertSessionHasErrors('estado');
        $this->assertDatabaseHas('vehiculo_actas', ['id' => $acta->id, 'estado' => 'PENDIENTE_FIRMA']);
    }

    public function test_second_delivery_is_blocked_while_vehicle_is_in_custody(): void
    {
        $acta = $this->prepare();
        ReservaVehiculo::create(['codigo' => 'RV-OTHER', 'vehiculo_id' => $this->reserva->vehiculo_id, 'solicitante_nombre' => 'Otro', 'solicitante_email' => 'otro@example.test', 'inicio' => now()->subHours(3), 'termino' => now()->subHour(), 'motivo' => 'Anterior', 'estado' => 'VENCIDA', 'entregada_at' => now()->subHours(3)]);
        $this->sign($acta)->assertSessionHasErrors('acta');
        $this->assertSame('CONFIRMADA', $this->reserva->fresh()->estado);
    }

    public function test_previous_day_pending_return_does_not_block_delivery_and_keeps_history(): void
    {
        $acta = $this->prepare();
        $previous = ReservaVehiculo::create(['codigo'=>'RV-YESTERDAY','vehiculo_id'=>$this->reserva->vehiculo_id,
            'solicitante_nombre'=>'Otro','solicitante_email'=>'otro@example.test','inicio'=>now()->subDay()->startOfDay()->addHours(9),
            'termino'=>now()->subDay()->endOfDay(),'motivo'=>'Anterior','estado'=>'VENCIDA','entregada_at'=>now()->subDay()->startOfDay()->addHours(9)]);
        $this->sign($acta)->assertSessionHasNoErrors();
        $this->assertSame('EN_USO',$this->reserva->fresh()->estado);
        $this->assertSame('VENCIDA',$previous->fresh()->estado);
        $this->assertNull($previous->fresh()->devuelta_at);
    }

    public function test_week_long_custody_still_blocks_delivery(): void
    {
        $acta = $this->prepare();
        ReservaVehiculo::create(['codigo'=>'RV-WEEK','vehiculo_id'=>$this->reserva->vehiculo_id,
            'solicitante_nombre'=>'Otro','solicitante_email'=>'otro@example.test','inicio'=>now()->subDays(2),
            'termino'=>now()->addDays(3),'motivo'=>'Semana','estado'=>'EN_USO','entregada_at'=>now()->subDays(2)]);
        $this->sign($acta)->assertSessionHasErrors('acta');
        $this->assertSame('CONFIRMADA',$this->reserva->fresh()->estado);
    }

    public function test_email_is_idempotent_and_copies_bodega_when_explicitly_enabled(): void
    {
        $acta = $this->prepare(); $this->sign($acta); $acta->refresh();
        config(['vehiculos_actas.mail_enabled' => true]);
        (new NotificarVehiculoActa($acta->id))->handle();
        (new NotificarVehiculoActa($acta->id))->handle();
        Mail::assertSent(VehiculoActaMail::class, fn ($m) => $m->hasTo('conductor@example.test') && $m->hasCc('bodega@example.test'));
        Mail::assertSentCount(1);
    }

    public function test_disabled_feature_and_non_bodega_users_cannot_access_actas(): void
    {
        $acta = $this->prepare();
        $role = Rol::create(['codigo' => 'SIN_BODEGA', 'nombre' => 'Sin Bodega']);
        $other = User::create(['name' => 'Sin acceso', 'email' => 'no@example.test', 'password' => bcrypt('test'), 'activo' => true, 'rol_id' => $role->id]);
        $this->actingAs($other)->get(route('vehiculos-actas.show', $acta))->assertForbidden();
        $this->get(route('vehiculos-actas.media', [$acta, '0']))->assertForbidden();
        config(['vehiculos_actas.enabled' => false]);
        $this->actingAs($this->operator)->get(route('vehiculos-actas.show', $acta))->assertNotFound();
    }
}
