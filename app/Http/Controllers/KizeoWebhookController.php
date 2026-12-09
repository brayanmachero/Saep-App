<?php

namespace App\Http\Controllers;

use App\Jobs\ArchivePdrKizeoRecord;
use App\Mail\VehiculoDevolucionMail;
use App\Mail\VehiculoEntregaMail;
use App\Models\Configuracion;
use App\Models\User;
use App\Models\WebhookLog;
use App\Notifications\AppNotification;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\EntregaBodegaSyncService;
use App\Services\OneDriveService;
use App\Services\ReservaVehiculoKizeoService;
use App\Support\PdrArchiveCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class KizeoWebhookController extends Controller
{
    // Diccionario de Patentes (UUID Kizeo → Etiqueta legible)
    private const PATENTES_MAP = [
        'a1667ca8-694c-47eb-b808-59e7134c93a5' => 'CGVC-41',
        'a1667ca8-6956-41d6-a3b0-8be607b45c50' => 'PSHD-40',
        'a1667ca8-695d-4cd4-81f9-108b7c67ae27' => 'PSHD-38',
        'a1667ca8-6965-4ba5-bc4a-84bc00847d7f' => 'PSHD-34',
        'a1667ca8-696b-4f0d-a3c1-66cfab3a6d11' => 'SFKF-54',
        'a1667ca8-6970-49c8-80bd-fd78533aebfe' => 'SFKF-56',
        'a1667ca8-6976-4ddf-9ec5-47565b02de12' => 'SFKF-58',
        'a1667ca8-697c-4400-8b79-3672f6de3827' => 'SFKF-69',
        'a1667ca8-6982-4e72-bd9e-f2f11966dae0' => 'SFKF-72',
        'a1667ca8-6989-4e5c-bb01-4bb546fe133b' => 'SFKF-80',
        'a1667ca8-698f-45f2-aefe-315c777dbb75' => 'SRDW-33',
        'a1667ca8-6996-4b26-a35b-767450e0e987' => 'SYGT-51',
        'a1667ca8-699d-4c05-9acf-7181f599d41c' => 'SYGT-67',
        'a1667ca8-69a3-4838-9840-ab6b1ef67244' => 'VBCK-18',
        'a1667ca8-69a9-4694-9712-1ca78ec2e727' => 'TWRD-11',
        'a1667ca8-67a0-4018-8839-4ba07b8fd0f0' => 'FYKJ-81',
    ];

    private KizeoService $kizeo;
    private KizeoAutomationService $automations;
    private EntregaBodegaSyncService $bodegaDeliveries;
    private ReservaVehiculoKizeoService $vehicleReservations;

    public function __construct(
        KizeoService $kizeo,
        KizeoAutomationService $automations,
        EntregaBodegaSyncService $bodegaDeliveries,
        ReservaVehiculoKizeoService $vehicleReservations,
    )
    {
        $this->kizeo = $kizeo;
        $this->automations = $automations;
        $this->bodegaDeliveries = $bodegaDeliveries;
        $this->vehicleReservations = $vehicleReservations;
    }

    /**
     * Recibir webhook de Kizeo Forms (Standard Webhook).
     * Despacha según el formId al handler correspondiente.
     */
    public function handle(Request $request)
    {
        // El webhook es publico por diseño, por eso debe fallar cerrado si falta el secreto.
        $secret = (string) config('services.kizeo.webhook_secret', '');
        $requireSecret = (bool) config('services.kizeo.webhook_require_secret', true);
        $providedSecret = (string) (
            $request->header('X-Webhook-Secret')
            ?: $request->route('secret')
            ?: $request->query('secret', '')
            ?: $request->input('secret', '')
        );

        if ($requireSecret && $secret === '') {
            Log::error('Kizeo Webhook rechazado: KIZEO_WEBHOOK_SECRET no configurado', ['ip' => $request->ip()]);
            return response()->json(['status' => 'error', 'message' => 'Webhook secret not configured'], 503);
        }

        if ($secret !== '' && !hash_equals($secret, $providedSecret)) {
            Log::warning('Kizeo Webhook rechazado: secreto inválido', ['ip' => $request->ip()]);
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 403);
        }

        try {
            $payload = $request->all();

            // Extraer form_id y data_id del webhook notification
            $formId = $payload['data']['form_id'] ?? $payload['form_id'] ?? null;
            $dataId = $payload['data']['id'] ?? $payload['id'] ?? $payload['data_id'] ?? null;
            $eventType = $payload['eventType'] ?? $payload['event'] ?? 'unknown';

            Log::info('Kizeo Webhook recibido', [
                'formId' => $formId,
                'dataId' => $dataId,
                'event' => $eventType,
                'payload_keys' => array_keys($payload),
                'ip' => $request->ip(),
            ]);

            if (!$formId || !$dataId) {
                Log::warning('Webhook sin formId o dataId', ['payload_keys' => array_keys($payload)]);
                WebhookLog::logIgnored(['origen' => 'kizeo', 'form_id' => $formId, 'data_id' => $dataId, 'tipo' => 'sin_identificar', 'resumen' => 'Payload sin form_id o data_id', 'ip' => $request->ip()]);
                return response()->json(['status' => 'ignored', 'message' => 'Sin form_id o data_id'], 200);
            }

            // Bodega tiene un flujo propio y prioritario: el webhook actualiza
            // la fuente de inmediato, pero nunca descuenta stock por sí solo.
            if ($this->bodegaDeliveries->supportsForm((string) $formId)) {
                return $this->handleEntregaBodegaWebhook(
                    (string) $formId,
                    (string) $dataId,
                    (string) $eventType,
                    $payload,
                    $request->ip(),
                );
            }

            if (PdrArchiveCatalog::supports((string) $formId)) {
                $event = strtolower((string) $eventType);
                if (str_contains($event, 'delete') || str_contains($event, 'remove') || str_contains($event, 'cancel')) {
                    return response()->json(['status' => 'ignored', 'message' => 'La eliminación no genera un PDF de archivo.'], 200);
                }
                ArchivePdrKizeoRecord::dispatch((string) $formId, (string) $dataId, $request->ip());

                return response()->json([
                    'status' => 'queued',
                    'message' => 'Guardado PDR recibido en cola persistente; se comprobará al procesar.',
                ], 200);
            }

            $automationResult = $this->automations->process((string) $formId, (string) $dataId, $payload, $request->ip());
            if ($automationResult['matched'] > 0) {
                if ($automationResult['failed'] > 0) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Una o más automatizaciones Kizeo fallaron',
                        'automation' => $automationResult,
                    ], 500);
                }

                if (!$automationResult['continue_legacy']) {
                    return response()->json([
                        'status' => 'success',
                        'message' => 'Automatización configurable procesada correctamente',
                        'automation' => $automationResult,
                    ], 200);
                }
            }

            // Despachar según el formulario
            $vehicleFormId     = config('services.kizeo.vehicle_form_id');
            $charlaFormId      = config('services.kizeo.charla_form_id');
            $observacionFormId = config('services.kizeo.observacion_form_id');
            $inspeccionFormId  = config('services.kizeo.inspeccion_form_id');
            $visitaFormId      = config('services.kizeo.visita_form_id');
            $accidenteFormId   = config('services.kizeo.accidente_form_id');
            $declaracionFormId = config('services.kizeo.declaracion_form_id');

            if ($vehicleFormId && $formId == $vehicleFormId) {
                return $this->handleVehiculo($formId, $dataId, $payload, $request->ip());
            }

            if ($charlaFormId && $formId == $charlaFormId) {
                return $this->handleCharlaSst($formId, $dataId, $payload, $request->ip());
            }

            if ($observacionFormId && $formId == $observacionFormId) {
                return $this->handleObservacionConducta($formId, $dataId, $payload, $request->ip());
            }

            if ($inspeccionFormId && $formId == $inspeccionFormId) {
                return $this->handleInspeccionSst($formId, $dataId, $payload, $request->ip());
            }

            if ($visitaFormId && $formId == $visitaFormId) {
                return $this->handleVisitaTerreno($formId, $dataId, $payload, $request->ip());
            }

            if ($accidenteFormId && $formId == $accidenteFormId) {
                return $this->handleAccidenteSst($formId, $dataId, $payload, $request->ip());
            }

            if ($declaracionFormId && $formId == $declaracionFormId) {
                return $this->handleDeclaracionIncidente($formId, $dataId, $payload, $request->ip());
            }

            $cphsFormId = config('services.kizeo.cphs_form_id');
            if ($cphsFormId && $formId == $cphsFormId) {
                return $this->handleReunionCphs($formId, $dataId, $payload, $request->ip());
            }

            Log::info("Webhook recibido para formulario no registrado", ['formId' => $formId]);
            WebhookLog::logIgnored(['origen' => 'kizeo', 'form_id' => $formId, 'data_id' => $dataId, 'tipo' => 'no_registrado', 'resumen' => "FormId {$formId} sin handler configurado", 'ip' => $request->ip()]);
            return response()->json(['status' => 'ignored', 'message' => "FormId {$formId} no tiene handler configurado"], 200);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Atiende en segundos los formularios operativos de Bodega. El comprobante
     * se consulta de nuevo en Kizeo antes de persistirlo, evitando confiar en
     * un payload parcial o desactualizado.
     */
    private function handleEntregaBodegaWebhook(string $formId, string $dataId, string $eventType, array $payload, ?string $ip)
    {
        try {
            $event = strtolower(trim($eventType));
            $isDeleted = str_contains($event, 'delete')
                || str_contains($event, 'remove')
                || str_contains($event, 'cancel');

            if ($isDeleted) {
                $delivery = $this->bodegaDeliveries->markSourceRecordMissing(
                    $formId,
                    $dataId,
                    'Kizeo notificó que el registro fue eliminado o cancelado. No puede aplicarse como una nueva salida de stock.',
                );
                $summary = $delivery
                    ? 'Eliminación de Kizeo conciliada; la salida queda bloqueada o requiere revisión.'
                    : 'Eliminación recibida sin una salida local que conciliar.';
            } else {
                $delivery = $this->bodegaDeliveries->syncSourceRecord(
                    $formId,
                    $dataId,
                    is_array($payload['data'] ?? null) ? $payload['data'] : $payload,
                );
                $delivery?->loadMissing('inventarioAplicacion');
                $summary = $delivery?->inventarioAplicacion?->estado === 'APLICADA'
                    ? 'Comprobante sincronizado y descontado automáticamente del stock de Sede Central.'
                    : 'Comprobante de Bodega sincronizado desde webhook de Kizeo.';
            }

            WebhookLog::logSuccess([
                'origen' => 'kizeo',
                'form_id' => $formId,
                'data_id' => $dataId,
                'tipo' => 'inventario_bodega_'.$event,
                'resumen' => $summary,
                'metadata' => [
                    'estado_fuente' => $delivery?->estado_fuente,
                    'flujo_inventario' => $delivery?->flujo_inventario,
                    'entrega_bodega_id' => $delivery?->id,
                    'inventario_aplicado' => $delivery?->inventarioAplicacion?->estado === 'APLICADA',
                ],
                'ip' => $ip,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => $summary,
                'estado_fuente' => $delivery?->estado_fuente,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Error en webhook Kizeo de Bodega.', [
                'form_id' => $formId,
                'data_id' => $dataId,
                'event' => $eventType,
                'error' => $exception->getMessage(),
            ]);
            WebhookLog::logError([
                'origen' => 'kizeo',
                'form_id' => $formId,
                'data_id' => $dataId,
                'tipo' => 'inventario_bodega_'.strtolower(trim($eventType)),
                'resumen' => 'No se pudo conciliar el webhook de Bodega.',
                'error_message' => $exception->getMessage(),
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'error', 'message' => 'No se pudo sincronizar el comprobante de Bodega'], 500);
        }
    }

    /**
     * Handler para formularios de Vehículos (Entrega/Devolución).
     */
    private function handleVehiculo(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            // Obtener campos del registro
            $fields = $payload['data']['fields'] ?? null;
            $recordMeta = $payload['data'] ?? [];

            if (!$fields) {
                Log::info("Campos no encontrados en payload, consultando API de Kizeo...", ['formId' => $formId, 'dataId' => $dataId]);
                $record = $this->kizeo->getRecord($formId, $dataId);
                if (!$record || !isset($record['fields'])) {
                    Log::warning('No se pudieron obtener campos de la API de Kizeo', ['response' => $record]);
                    return response()->json(['status' => 'error', 'message' => 'No se pudieron obtener datos del formulario'], 200);
                }
                $fields = $record['fields'];
                $recordMeta = $record;
            }

            // Helper para extraer campos del payload de Kizeo
            $getVal = function (string $key) use ($fields, $formId, $dataId) {
                if (!isset($fields[$key])) return '-';

                $field = $fields[$key];
                $res = $field['result'] ?? $field['value'] ?? $field;

                if ($res === null) return '-';

                // Si es un string simple, devolverlo
                if (is_string($res)) return $res;

                // Lista de selección múltiple (kit de seguridad, patentes)
                if (is_array($res) && !isset($res['value'])) {
                    if (!empty($res) && isset($res[0]['value']['code'])) {
                        return collect($res)->map(function ($r) use ($key) {
                            $code = $r['value']['code'];
                            if ($key === 'lista' && isset(self::PATENTES_MAP[$code])) {
                                return self::PATENTES_MAP[$code];
                            }
                            return $code;
                        })->implode(', ');
                    }
                    // Array de strings simples
                    if (!empty($res) && is_string($res[0] ?? null)) {
                        return implode(', ', $res);
                    }
                    return json_encode($res);
                }

                // Objeto complejo (fecha, geo, firma, dibujo, lista simple)
                if (isset($res['value'])) {
                    $val = $res['value'];
                    if (is_array($val)) {
                        if (isset($val['code'])) {
                            if ($key === 'lista' && isset(self::PATENTES_MAP[$val['code']])) {
                                return self::PATENTES_MAP[$val['code']];
                            }
                            return $val['code'];
                        }
                        if (isset($val['date'], $val['hour'])) return $val['date'] . ' ' . $val['hour'];
                        if (isset($val['lat'], $val['long'])) return $val['lat'] . ', ' . $val['long'];
                        if (isset($val['file'])) {
                            return $this->fetchMediaBase64($formId, $dataId, $val['file']);
                        }
                        return json_encode($val);
                    }
                    if (is_bool($val)) return $val ? 'Sí, conforme' : 'No';
                    return (string) $val;
                }

                return is_string($res) ? $res : json_encode($res);
            };

            // Extraer todos los campos
            $data = [
                'gestion'                   => $getVal('gestion'),
                'codigo_reserva_saep'        => $getVal((string) config('services.kizeo.vehicle_reservation_code_field', 'codigo_de_reserva_saep')),
                'fecha_hora'                => $getVal('fecha_y_hora'),
                'marca_modelo'              => $getVal('marca_modelo'),
                'patente'                   => $getVal('lista'),
                'kilometraje_entrega'       => $getVal('kilometraje_de_entrega'),
                'kit_seguridad'             => $getVal('kit_de_seguridad_y_emergencia'),
                'declaracion_recepcion'     => $getVal('declaracion_de_recepcion_cust'),
                'he_leido_acepto'           => $getVal('he_leido_comprendo_y_acepto_l'),
                'firma_entrega'             => $getVal('firma'),
                'firma_encargado'           => $getVal('firma_encargado'),
                'geo_entrega'               => $getVal('geolocalizacion'),
                'dibujo'                    => $getVal('dibujo'),
                // Campos de Devolución
                'fecha_hora_devolucion'     => $getVal('fecha_y_hora1'),
                'kilometraje_devolucion'    => $getVal('kilometraje_de_devolucion1'),
                'danos_nuevos'              => $getVal('el_vehiculo_presenta_danos_nu'),
                'kit_completo'              => $getVal('se_devuelve_el_kit_de_herrami1'),
                'articulos_faltantes'       => $getVal('que_articulos_faltan_'),
                'observaciones_adicionales' => $getVal('observaciones_adicionales'),
                'firma_devolucion'          => $getVal('firma1'),
                'geo_devolucion'            => $getVal('geolocalizacion1'),
                // Datos del conductor (del formulario o metadatos del registro)
                'conductor_nombre'          => '-',
                'conductor_rut'             => '-',
                // Metadatos del documento
                'folio'                     => strtoupper(substr(md5($dataId ?? uniqid()), 0, 8)),
                'data_id'                   => $dataId ?? '-',
                // Datos empresa (desde config/env)
                'empresa_razon_social'      => env('SAEP_RAZON_SOCIAL', 'SAEP'),
                'empresa_rut'               => env('SAEP_RUT', ''),
                'empresa_direccion'         => env('SAEP_DIRECCION', ''),
                'empresa_ciudad'            => env('SAEP_CIUDAD', 'Santiago'),
                'empresa_responsable'       => env('SAEP_RESPONSABLE_FIRMA', 'Encargado de Flota'),
            ];

            // ── Resolver conductor_nombre y conductor_rut con detección inteligente ──
            // Patrón RUT: 1-99 millones + guión + dígito verificador (0-9 o K)
            $esRut = fn($v) => $v && $v !== '-' && preg_match('/^\d{1,2}\.?\d{3}\.?\d{3}-[\dkK]$/i', trim($v));

            // Recopilar candidatos de nombre y RUT desde múltiples campos
            $candidatos = [
                $getVal('conductor'),
                $getVal('nombre_conductor'),
                trim(($recordMeta['first_name'] ?? '') . ' ' . ($recordMeta['last_name'] ?? '')),
                $recordMeta['user_name'] ?? null,
            ];
            $candidatosRut = [
                $getVal('rut_conductor'),
                $getVal('rut'),
            ];

            foreach ($candidatos as $c) {
                if (!$c || $c === '-' || trim($c) === '') continue;
                if ($esRut($c)) {
                    // Si parece RUT, usarlo como RUT si aún no tenemos uno
                    if ($data['conductor_rut'] === '-') {
                        $data['conductor_rut'] = trim($c);
                    }
                } else {
                    // Es un nombre real
                    if ($data['conductor_nombre'] === '-') {
                        $data['conductor_nombre'] = trim($c);
                    }
                }
            }
            foreach ($candidatosRut as $r) {
                if ($r && $r !== '-' && $data['conductor_rut'] === '-') {
                    $data['conductor_rut'] = trim($r);
                }
            }

            // Limpiar campos que Kizeo devuelve como JSON oculto ({"result":null,"hidden":true})
            $cleanKizeo = function ($val) {
                if (!is_string($val)) return $val;
                $trimmed = trim($val);
                if ($trimmed === '' || $trimmed === '-') return '-';
                // Detectar JSON con hidden:true o result:null
                if (preg_match('/^\s*\{.*"hidden"\s*:\s*true/i', $trimmed) ||
                    preg_match('/^\s*\{.*"result"\s*:\s*null/i', $trimmed)) {
                    return '-';
                }
                return $val;
            };
            foreach (['articulos_faltantes', 'geo_entrega', 'geo_devolucion', 'observaciones_adicionales', 'dibujo'] as $campo) {
                $data[$campo] = $cleanKizeo($data[$campo]);
            }

            // Detectar tipo de acta
            $esDevolucion = str_contains($data['gestion'], 'Devoluci');
            $tipoActa = $esDevolucion ? 'Devolucion' : 'Entrega';
            $pdfView = $esDevolucion ? 'pdf.vehiculo_devolucion' : 'pdf.vehiculo_entrega';
            $fechaRef = $esDevolucion ? $data['fecha_hora_devolucion'] : $data['fecha_hora'];

            // Generar PDF con DomPDF
            $pdf = Pdf::loadView($pdfView, ['data' => $data, 'logoUrl' => public_path('brand/wp/Logo_Saep.svg')])
                ->setPaper('a4', 'portrait')
                ->setOptions([
                    'isRemoteEnabled'      => true,
                    'isHtml5ParserEnabled'  => true,
                    'defaultFont'           => 'DejaVu Sans',
                ]);

            $filename = "Acta_{$tipoActa}_Vehiculo_{$data['patente']}_" . preg_replace('/[^a-zA-Z0-9]/', '', $fechaRef) . "_Registro_{$dataId}.pdf";
            $pdfContent = $pdf->output();

            // Subir PDF a OneDrive (carpeta por patente)
            $conductorSlug = $this->cleanPathSegment($data['conductor_nombre'], 'Sin conductor', 80);
            $fechaSlug = date('Y-m-d');
            $remotePath = "{$data['patente']}/{$tipoActa}_{$fechaSlug}_{$conductorSlug}_Registro_{$dataId}.pdf";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, "Acta de {$tipoActa}", false);

            $reservaSync = $this->vehicleReservations->registrarActaRecibida(
                $formId,
                $dataId,
                $data['codigo_reserva_saep'],
                $tipoActa,
                $fechaRef,
                $sharepointPath,
            );

            // Enviar correo con PDF adjunto
            $emailEnviado = false;
            $destinatarios = [];
            $envioActivo = Configuracion::get('kizeo_vehiculos_activo', '1');
            if ($envioActivo === '1' || $envioActivo === 'true') {
                $destinatariosRaw = Configuracion::get(
                    'kizeo_vehiculos_destinatarios',
                    config('services.kizeo.notify_email', 'brayan@bmachero.com')
                );
                $destinatarios = array_filter(array_map('trim', explode(',', $destinatariosRaw)));

                $mailable = $esDevolucion
                    ? new VehiculoDevolucionMail($data, $pdfContent, $filename)
                    : new VehiculoEntregaMail($data, $pdfContent, $filename);

                Mail::to($destinatarios)->send($mailable);
                $emailEnviado = true;

                // Notificación in-app
                $tipoActaLabel = $esDevolucion ? 'devolución' : 'entrega';
                foreach ($destinatarios as $destEmail) {
                    User::where('email', $destEmail)->first()?->notify(new AppNotification(
                        "Acta vehículo {$tipoActaLabel}",
                        "PPU: {$data['patente']}",
                        'info'
                    ));
                }

                Log::info("Acta de {$tipoActa} generada y enviada", [
                    'patente' => $data['patente'],
                    'destinatarios' => $destinatarios,
                ]);
            } else {
                Log::info("Acta de {$tipoActa} generada (envío email desactivado)", ['patente' => $data['patente']]);
            }

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'vehiculo_' . strtolower($tipoActa),
                'resumen'         => "Acta de {$tipoActa} - {$data['patente']} ({$data['conductor_nombre']})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => $emailEnviado,
                'destinatarios'   => $destinatarios,
                'metadata'        => [
                    'patente'   => $data['patente'],
                    'conductor' => $data['conductor_nombre'],
                    'fecha'     => $fechaRef,
                    'codigo_reserva_saep' => $data['codigo_reserva_saep'],
                    'reserva_sync' => $reservaSync['estado'],
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => "Acta de {$tipoActa} procesada correctamente"]);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Vehículo): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'vehiculo',
                'resumen'       => 'Error al procesar acta de vehículo',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Handler para formularios de Charla de Seguridad SST (Form 973784).
     * Descarga el PDF generado por Kizeo y lo sube a SharePoint.
     *
     * Campos del formulario:
     * supervisor, fecha_de_actividad_, hora_inicial_, hora_termino_,
     * duracion_actividad, lugar_de_la_capacitacion, nombre_relator_,
     * firma_relator_, nombre_relator_cphs_, firma_relator_cphs_, notas,
     * antecedentes, actividad_de_, otro_especificar_, titulo_actividad,
     * descripcion_, foto1, asistentes/asistentes2 (tabla: rut, nombre_y_apellidos1, cargo, firma1)
     */
    private function handleCharlaSst(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            // Obtener registro completo desde la API de Kizeo
            $record = $this->kizeo->getRecord($formId, $dataId);
            $fields = $record['fields'] ?? [];
            $recordMeta = $record ?? [];

            // Helper para extraer valor simple de un campo
            $getVal = fn (string $key) => $this->getKizeoFieldValue($fields, $key);

            // Extraer datos del formulario de Charla SST
            $fecha      = $getVal('fecha_de_actividad_');
            $titulo     = $getVal('titulo_actividad');
            $actividad  = $getVal('actividad_de_');
            $relator    = $getVal('nombre_relator_');
            $supervisor = $getVal('supervisor');
            $lugar      = $this->automations->fieldDisplayValue($formId, $fields, 'lugar_de_la_capacitacion');
            if (\Illuminate\Support\Str::isUuid($lugar)) {
                throw new \RuntimeException('No se pudo resolver el centro de la charla en la lista de Kizeo.');
            }
            if ($lugar === '') $lugar = '-';
            // Mantener la carpeta histórica del centro tras el cambio de etiqueta en Kizeo.
            if ($lugar === 'SODIMAC CONT LO ESPEJO SUB') $lugar = 'SODIMAC CONT. LO ESPEJO SUB';

            // Fallbacks
            if ($fecha === '-') $fecha = date('Y-m-d');
            if ($titulo === '-') $titulo = $actividad !== '-' ? $actividad : 'Charla SST';
            if ($relator === '-') {
                $relator = trim(($recordMeta['first_name'] ?? '') . ' ' . ($recordMeta['last_name'] ?? ''));
                if (!$relator || trim($relator) === '') {
                    $relator = $recordMeta['user_name'] ?? 'Desconocido';
                }
            }

            // Limpiar fecha para slug (solo YYYY-MM-DD)
            $fechaSlug = preg_replace('/[^0-9-]/', '', substr($fecha, 0, 10));
            if (!$fechaSlug) $fechaSlug = date('Y-m-d');

            // Extraer componentes de fecha para carpetas
            $ts = strtotime($fechaSlug) ?: time();
            $anio = date('Y', $ts);
            $mesNum = date('m', $ts);
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                       '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $mesNombre = "{$mesNum} - " . ($meses[$mesNum] ?? $mesNum);

            // Sanitizar nombres de carpeta (quitar caracteres no válidos para paths)
            $sanitize = fn($v) => trim(preg_replace('/[\\\\\/\:*?"<>|]/u', '', $v)) ?: 'Sin especificar';

            $lugarFolder    = $sanitize($lugar !== '-' ? $lugar : 'Sin CD');
            $actividadFolder = $sanitize($actividad !== '-' ? $actividad : 'General');

            Log::info("Procesando Charla SST", [
                'formId' => $formId, 'dataId' => $dataId,
                'fecha' => $fecha, 'titulo' => $titulo, 'relator' => $relator,
                'lugar' => $lugar, 'actividad' => $actividad,
            ]);

            $download = $this->downloadPreferredKizeoPdf($formId, $dataId, [
                'export_id' => config('services.kizeo.charla_export_id'),
                'export_name' => config('services.kizeo.charla_export_name', 'Formato charla Prevención Riesgo'),
            ]);
            $pdfContent = $download['content'];

            if (!$this->isValidPdfContent($pdfContent)) {
                Log::warning('PDF de Charla SST vacío o inválido', [
                    'size' => strlen($pdfContent ?? ''),
                    'source' => $download['source'] ?? 'unknown',
                ]);
                return response()->json(['status' => 'error', 'message' => 'PDF descargado está vacío'], 200);
            }

            // Nombre unico para evitar reemplazos en SharePoint cuando se repite tema/relator.
            $filename = $this->uniqueKizeoFilename($fechaSlug, $titulo, $relator, $dataId);

            // Estructura: Charlas SST / 2026 / 03 - Marzo / CD Santiago / Capacitación / archivo.pdf
            $rootFolder = config('services.kizeo.charla_sharepoint_folder', 'Charlas SST');
            $remotePath = "{$rootFolder}/{$anio}/{$mesNombre}/{$lugarFolder}/{$actividadFolder}/{$filename}";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, 'Charla SST');

            // Enviar email con PDF adjunto (desactivado por defecto, activar desde Configuración)
            $emailEnviado = false;
            $destinatarios = [];
            $envioActivo = Configuracion::get('kizeo_charla_sst_email_activo', '0');
            if ($envioActivo === '1' || $envioActivo === 'true') {
                $destinatariosRaw = Configuracion::get(
                    'kizeo_charla_sst_destinatarios',
                    config('services.kizeo.notify_email', 'brayan@bmachero.com')
                );
                $destinatarios = array_filter(array_map('trim', explode(',', $destinatariosRaw)));

                if (!empty($destinatarios)) {
                    $cuerpo = "Se adjunta el registro de Charla de Seguridad SST.\n\n"
                        . "Título: {$titulo}\n"
                        . "Fecha: {$fecha}\n"
                        . "Relator: {$relator}\n"
                        . ($lugar !== '-' ? "Lugar: {$lugar}\n" : '')
                        . ($supervisor !== '-' ? "Supervisor: {$supervisor}\n" : '')
                        . "\nDocumento generado automáticamente desde Kizeo Forms.";

                    Mail::raw($cuerpo, function ($message) use ($destinatarios, $pdfContent, $filename, $fecha, $titulo) {
                        $message->to($destinatarios)
                            ->subject("Charla SST - {$titulo} ({$fecha})")
                            ->attachData($pdfContent, $filename, ['mime' => 'application/pdf']);
                    });
                    foreach ($destinatarios as $destEmail) {
                        User::where('email', $destEmail)->first()?->notify(new AppNotification(
                            'Charla SST registrada',
                            "{$titulo} ({$fecha})",
                            'success'
                        ));
                    }
                    $emailEnviado = true;
                    Log::info("Email de Charla SST enviado", ['destinatarios' => $destinatarios]);
                }
            }

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'charla_sst',
                'resumen'         => "Charla SST - {$titulo} ({$relator})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => $emailEnviado,
                'destinatarios'   => $destinatarios,
                'metadata'        => [
                    'titulo'    => $titulo,
                    'actividad' => $actividad,
                    'relator'   => $relator,
                    'lugar'     => $lugar,
                    'fecha'     => $fecha,
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Charla SST procesada correctamente']);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Charla SST): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'charla_sst',
                'resumen'       => 'Error al procesar Charla SST',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Handler para formulario Observación de Conducta.
     * Descarga el PDF generado por Kizeo y lo sube a SharePoint.
     *
     * Campos: nombre_del_observador, cargo, centro_de_distribucion, fecha,
     * tipo_de_observacion, negativa_1, conducta_observada, medida_de_control,
     * registro_de_retroalimentacion, nombre_del_trabajador (RUT),
     * nombre_trabajador_observado, cargo1, firma_observador, firma_colaborador
     */
    private function handleObservacionConducta(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            $record = $this->kizeo->getRecord($formId, $dataId);
            $fields = $record['fields'] ?? [];
            $recordMeta = $record ?? [];

            $getVal = fn (string $key) => $this->getKizeoFieldValue($fields, $key);

            // Extraer datos
            $fecha        = $getVal('fecha');
            $observador   = $getVal('nombre_del_observador');
            $cargoObs     = $getVal('cargo');
            $cd           = $getVal('centro_de_distribucion');
            $tipoObs      = $getVal('tipo_de_observacion');
            $trabajador   = $getVal('nombre_trabajador_observado');
            $rutTrabajador = $getVal('nombre_del_trabajador');
            $conducta     = $getVal('conducta_observada');

            // Fallbacks
            if ($fecha === '-') $fecha = date('Y-m-d');
            if ($observador === '-') {
                $observador = trim(($recordMeta['first_name'] ?? '') . ' ' . ($recordMeta['last_name'] ?? ''));
                if (!$observador || trim($observador) === '') {
                    $observador = $recordMeta['user_name'] ?? 'Desconocido';
                }
            }
            if ($trabajador === '-') $trabajador = 'Trabajador';
            if ($tipoObs === '-') $tipoObs = 'Observación';

            // Slug de fecha
            $fechaSlug = preg_replace('/[^0-9-]/', '', substr($fecha, 0, 10));
            if (!$fechaSlug) $fechaSlug = date('Y-m-d');

            // Componentes de fecha para carpetas
            $ts = strtotime($fechaSlug) ?: time();
            $anio = date('Y', $ts);
            $mesNum = date('m', $ts);
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                       '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $mesNombre = "{$mesNum} - " . ($meses[$mesNum] ?? $mesNum);

            $sanitize = fn($v) => trim(preg_replace('/[\\\\\/\:*?"<>|]/u', '', $v)) ?: 'Sin especificar';

            $cdFolder = $sanitize($cd !== '-' ? $cd : 'Sin CD');

            Log::info("Procesando Observación de Conducta", [
                'formId' => $formId, 'dataId' => $dataId,
                'fecha' => $fecha, 'observador' => $observador,
                'trabajador' => $trabajador, 'tipo' => $tipoObs, 'cd' => $cd,
            ]);

            // Descargar PDF de Kizeo
            $pdfContent = $this->kizeo->downloadPdf($formId, $dataId);

            if (!$pdfContent || strlen($pdfContent) < 100) {
                Log::warning('PDF de Observación Conducta vacío o inválido', ['size' => strlen($pdfContent ?? '')]);
                return response()->json(['status' => 'error', 'message' => 'PDF descargado está vacío'], 200);
            }

            // Nombre unico para evitar reemplazos en SharePoint cuando se repite observador/tipo.
            $filename = $this->uniqueKizeoFilename($fechaSlug, $observador, $tipoObs, $dataId);

            // Estructura: Observaciones Conducta / 2026 / 04 - Abril / CD Santiago / archivo.pdf
            $rootFolder = config('services.kizeo.observacion_sharepoint_folder', 'Observaciones Conducta');
            $remotePath = "{$rootFolder}/{$anio}/{$mesNombre}/{$cdFolder}/{$filename}";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, 'Observación de Conducta');

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'observacion_conducta',
                'resumen'         => "Obs. Conducta - {$trabajador} ({$tipoObs})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => false,
                'destinatarios'   => [],
                'metadata'        => [
                    'observador'  => $observador,
                    'trabajador'  => $trabajador,
                    'rut'         => $rutTrabajador,
                    'tipo'        => $tipoObs,
                    'conducta'    => substr($conducta, 0, 200),
                    'cd'          => $cd,
                    'fecha'       => $fecha,
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Observación de Conducta procesada correctamente']);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Observación Conducta): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'observacion_conducta',
                'resumen'       => 'Error al procesar Observación de Conducta',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Handler para formulario Inspección SST.
     * Descarga el PDF generado por Kizeo y lo sube a SharePoint.
     *
     * Campos: centro_de_distribucion, fecha_, hora_, responsable_area_,
     * inspeccion_efectuada_por_, cargo_, areas_inspeccionadas_, objetivo_1,
     * descripcion_de_la_accion_o_co, medidas_correctivas_preventiv, frecuencia,
     * responsable_de_ejecucion, verificacion
     */
    private function handleInspeccionSst(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            $record = $this->kizeo->getRecord($formId, $dataId);
            $fields = $record['fields'] ?? [];
            $recordMeta = $record ?? [];

            $getVal = fn (string $key) => $this->getKizeoFieldValue($fields, $key);

            // Extraer datos
            $fecha       = $getVal('fecha_');
            $cd = $this->automations->fieldDisplayValue($formId, $fields, 'cd');
            if ($cd === '' || \Illuminate\Support\Str::isUuid($cd)) {
                $cd = $this->automations->fieldDisplayValue($formId, $fields, 'centro_de_distribucion');
            }
            if (\Illuminate\Support\Str::isUuid($cd)) {
                throw new \RuntimeException('No se pudo resolver el centro de la inspeccion.');
            }
            $cd = $cd !== '' ? $cd : '-';
            $inspector   = $getVal('inspeccion_efectuada_por_');
            $cargoInsp   = $getVal('cargo_');
            $responsable = $getVal('responsable_area_');
            $areas       = $getVal('areas_inspeccionadas_');
            $objetivo    = $getVal('objetivo_1');

            // Fallbacks
            if ($fecha === '-') $fecha = date('Y-m-d');
            if ($inspector === '-') {
                $inspector = trim(($recordMeta['first_name'] ?? '') . ' ' . ($recordMeta['last_name'] ?? ''));
                if (!$inspector || trim($inspector) === '') {
                    $inspector = $recordMeta['user_name'] ?? 'Desconocido';
                }
            }
            if ($areas === '-') $areas = 'Inspección General';

            // Slug de fecha
            $fechaSlug = preg_replace('/[^0-9-]/', '', substr($fecha, 0, 10));
            if (!$fechaSlug) $fechaSlug = date('Y-m-d');

            // Componentes de fecha para carpetas
            $ts = strtotime($fechaSlug) ?: time();
            $anio = date('Y', $ts);
            $mesNum = date('m', $ts);
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                       '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $mesNombre = "{$mesNum} - " . ($meses[$mesNum] ?? $mesNum);

            $sanitize = fn($v) => trim(preg_replace('/[\\\\\/\:*?"<>|]/u', '', $v)) ?: 'Sin especificar';

            $cdFolder = $sanitize($cd !== '-' ? $cd : 'Sin CD');

            Log::info("Procesando Inspección SST", [
                'formId' => $formId, 'dataId' => $dataId,
                'fecha' => $fecha, 'inspector' => $inspector,
                'areas' => $areas, 'cd' => $cd,
            ]);

            // Descargar PDF de Kizeo
            $pdfContent = $this->kizeo->downloadPdf($formId, $dataId);

            if (!$pdfContent || strlen($pdfContent) < 100) {
                Log::warning('PDF de Inspección SST vacío o inválido', ['size' => strlen($pdfContent ?? '')]);
                return response()->json(['status' => 'error', 'message' => 'PDF descargado está vacío'], 200);
            }

            // Nombre unico para evitar reemplazos en SharePoint cuando se repite area/inspector.
            $filename = $this->uniqueKizeoFilename($fechaSlug, $areas, $inspector, $dataId);

            // Estructura: Inspecciones SST / 2026 / 04 - Abril / CD Santiago / archivo.pdf
            $rootFolder = config('services.kizeo.inspeccion_sharepoint_folder', 'Inspecciones SST');
            $remotePath = "{$rootFolder}/{$anio}/{$mesNombre}/{$cdFolder}/{$filename}";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, 'Inspección SST');

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'inspeccion_sst',
                'resumen'         => "Inspección SST - {$areas} ({$inspector})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => false,
                'destinatarios'   => [],
                'metadata'        => [
                    'inspector'   => $inspector,
                    'cargo'       => $cargoInsp,
                    'responsable' => $responsable,
                    'areas'       => $areas,
                    'objetivo'    => substr($objetivo, 0, 200),
                    'cd'          => $cd,
                    'fecha'       => $fecha,
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Inspección SST procesada correctamente']);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Inspección SST): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'inspeccion_sst',
                'resumen'       => 'Error al procesar Inspección SST',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Handler para formulario Visita a Terreno.
     * Descarga el PDF generado por Kizeo y lo sube a SharePoint.
     *
     * Campos: centro_de_costo, fecha, seccion_area_sector, participantes,
     * listado_de_actividades, temas_tratados_acuerdos_o,
     * nombre_de_quien_realiza_el_re, recibido_por
     */
    private function handleVisitaTerreno(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            $record = $this->kizeo->getRecord($formId, $dataId);
            $fields = $record['fields'] ?? [];
            $recordMeta = $record ?? [];

            $getVal = fn (string $key) => $this->getKizeoFieldValue($fields, $key);

            // Extraer datos
            $fecha      = $getVal('fecha');
            $cd         = $getVal('centro_de_costo');
            $seccion    = $getVal('seccion_area_sector');
            $realizador = $getVal('nombre_de_quien_realiza_el_re');
            $recibido   = $getVal('recibido_por');

            // Fallbacks
            if ($fecha === '-') $fecha = date('Y-m-d');
            if ($realizador === '-') {
                $realizador = trim(($recordMeta['first_name'] ?? '') . ' ' . ($recordMeta['last_name'] ?? ''));
                if (!$realizador || trim($realizador) === '') {
                    $realizador = $recordMeta['user_name'] ?? 'Desconocido';
                }
            }
            if ($seccion === '-') $seccion = 'General';

            // Slug de fecha
            $fechaSlug = preg_replace('/[^0-9-]/', '', substr($fecha, 0, 10));
            if (!$fechaSlug) $fechaSlug = date('Y-m-d');

            // Componentes de fecha para carpetas
            $ts = strtotime($fechaSlug) ?: time();
            $anio = date('Y', $ts);
            $mesNum = date('m', $ts);
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                       '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $mesNombre = "{$mesNum} - " . ($meses[$mesNum] ?? $mesNum);

            $sanitize = fn($v) => trim(preg_replace('/[\\\\\/\:*?"<>|]/u', '', $v)) ?: 'Sin especificar';

            $cdFolder = $sanitize($cd !== '-' ? $cd : 'Sin CD');

            Log::info("Procesando Visita a Terreno", [
                'formId' => $formId, 'dataId' => $dataId,
                'fecha' => $fecha, 'realizador' => $realizador,
                'seccion' => $seccion, 'cd' => $cd,
            ]);

            // Descargar PDF de Kizeo
            $pdfContent = $this->kizeo->downloadPdf($formId, $dataId);

            if (!$pdfContent || strlen($pdfContent) < 100) {
                Log::warning('PDF de Visita Terreno vacío o inválido', ['size' => strlen($pdfContent ?? '')]);
                return response()->json(['status' => 'error', 'message' => 'PDF descargado está vacío'], 200);
            }

            // Nombre unico para evitar reemplazos en SharePoint cuando se repite seccion/realizador.
            $filename = $this->uniqueKizeoFilename($fechaSlug, $seccion, $realizador, $dataId);

            // Estructura: Visitas Terreno / 2026 / 04 - Abril / CD Santiago / archivo.pdf
            $rootFolder = config('services.kizeo.visita_sharepoint_folder', 'Visitas Terreno');
            $remotePath = "{$rootFolder}/{$anio}/{$mesNombre}/{$cdFolder}/{$filename}";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, 'Visita Terreno');

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'visita_terreno',
                'resumen'         => "Visita Terreno - {$cd} / {$seccion} ({$realizador})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => false,
                'destinatarios'   => [],
                'metadata'        => [
                    'realizador' => $realizador,
                    'recibido'   => $recibido,
                    'seccion'    => $seccion,
                    'cd'         => $cd,
                    'fecha'      => $fecha,
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Visita Terreno procesada correctamente']);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Visita Terreno): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'visita_terreno',
                'resumen'       => 'Error al procesar Visita Terreno',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Handler para formulario Informe Preliminar de Accidente (<24 Hrs).
     * Descarga el PDF generado por Kizeo y lo sube a SharePoint.
     *
     * Campos: rut_del_lesionado, nombre_del_lesionado, cargo_del_lesionado,
     * centro_de_distribucion, tipo_de_incidente, area_o_linea_donde_ocurrio,
     * fecha_del_accidente, hora_del_accidente, descripcion_del_evento,
     * parte_de_cuerpo_afectada, responsable_de_informe, fecha_del_informe
     */
    private function handleAccidenteSst(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            $record = $this->kizeo->getRecord($formId, $dataId);
            $fields = $record['fields'] ?? [];
            $recordMeta = $record ?? [];

            $getVal = fn (string $key) => $this->getKizeoFieldValue($fields, $key);

            // Extraer datos
            $fechaAccidente = $getVal('fecha_del_accidente');
            $cd             = $getVal('centro_de_distribucion');
            $lesionado      = $getVal('nombre_del_lesionado');
            $rutLesionado   = $getVal('rut_del_lesionado');
            $cargoLesionado = $getVal('cargo_del_lesionado');
            $tipoIncidente  = $getVal('tipo_de_incidente');
            $area           = $getVal('area_o_linea_donde_ocurrio');
            $responsable    = $getVal('responsable_de_informe');
            $parteCuerpo    = $getVal('parte_de_cuerpo_afectada');

            // Fallbacks
            if ($fechaAccidente === '-') $fechaAccidente = date('Y-m-d');
            if ($lesionado === '-') $lesionado = 'Trabajador';
            if ($tipoIncidente === '-') $tipoIncidente = 'Accidente';

            // Slug de fecha
            $fechaSlug = preg_replace('/[^0-9-]/', '', substr($fechaAccidente, 0, 10));
            if (!$fechaSlug) $fechaSlug = date('Y-m-d');

            // Componentes de fecha para carpetas
            $ts = strtotime($fechaSlug) ?: time();
            $anio = date('Y', $ts);
            $mesNum = date('m', $ts);
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                       '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $mesNombre = "{$mesNum} - " . ($meses[$mesNum] ?? $mesNum);

            $sanitize = fn($v) => trim(preg_replace('/[\\\\\/\:*?"<>|]/u', '', $v)) ?: 'Sin especificar';

            $cdFolder = $sanitize($cd !== '-' ? $cd : 'Sin CD');

            Log::info("Procesando Accidente SST", [
                'formId' => $formId, 'dataId' => $dataId,
                'fecha' => $fechaAccidente, 'lesionado' => $lesionado,
                'tipo' => $tipoIncidente, 'cd' => $cd,
            ]);

            // Descargar PDF de Kizeo
            $pdfContent = $this->kizeo->downloadPdf($formId, $dataId);

            if (!$pdfContent || strlen($pdfContent) < 100) {
                Log::warning('PDF de Accidente SST vacío o inválido', ['size' => strlen($pdfContent ?? '')]);
                return response()->json(['status' => 'error', 'message' => 'PDF descargado está vacío'], 200);
            }

            // Nombre unico para evitar reemplazos en SharePoint cuando se repite trabajador/tipo.
            $filename = $this->uniqueKizeoFilename($fechaSlug, $lesionado, $tipoIncidente, $dataId);

            // Estructura: Accidentes SST / 2026 / 04 - Abril / CD Santiago / archivo.pdf
            $rootFolder = config('services.kizeo.accidente_sharepoint_folder', 'Accidentes SST');
            $remotePath = "{$rootFolder}/{$anio}/{$mesNombre}/{$cdFolder}/{$filename}";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, 'Accidente SST');

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'accidente_sst',
                'resumen'         => "Accidente - {$lesionado} ({$tipoIncidente})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => false,
                'destinatarios'   => [],
                'metadata'        => [
                    'lesionado'    => $lesionado,
                    'rut'          => $rutLesionado,
                    'cargo'        => $cargoLesionado,
                    'tipo'         => $tipoIncidente,
                    'area'         => $area,
                    'parte_cuerpo' => $parteCuerpo,
                    'responsable'  => $responsable,
                    'cd'           => $cd,
                    'fecha'        => $fechaAccidente,
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Accidente SST procesado correctamente']);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Accidente SST): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'accidente_sst',
                'resumen'       => 'Error al procesar Accidente SST',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Handler para formulario Declaración de Incidente/Accidente (Form 997877).
     * Descarga el PDF generado por Kizeo y lo sube a SharePoint.
     *
     * Campos: nombre_trabajador, rut_trabajador, encargado_de_turno,
     * fecha_y_hora1, centro_de_distribucion, parte_del_cuerpo_afectada,
     * parte_del_cuerpo_lesionada1, declaracion, declaracion_por_voz,
     * foto1, subir_audio_whatsapp, firma1
     */
    private function handleDeclaracionIncidente(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            $record = $this->kizeo->getRecord($formId, $dataId);
            $fields = $record['fields'] ?? [];
            $recordMeta = $record ?? [];

            $getVal = fn (string $key) => $this->getKizeoFieldValue($fields, $key);

            // Extraer datos
            $fechaHora     = $getVal('fecha_y_hora1');
            $cd            = $getVal('centro_de_distribucion');
            $trabajador    = $getVal('nombre_trabajador');
            $rutTrabajador = $getVal('rut_trabajador');
            $encargado     = $getVal('encargado_de_turno');
            $parteCuerpo   = $getVal('parte_del_cuerpo_afectada');
            $parteLesion   = $getVal('parte_del_cuerpo_lesionada1');
            $declaracion   = $getVal('declaracion');

            // Fallbacks
            if ($fechaHora === '-') $fechaHora = date('Y-m-d');
            if ($trabajador === '-') {
                $trabajador = trim(($recordMeta['first_name'] ?? '') . ' ' . ($recordMeta['last_name'] ?? ''));
                if (!$trabajador || trim($trabajador) === '') {
                    $trabajador = $recordMeta['user_name'] ?? 'Desconocido';
                }
            }

            // Slug de fecha (extraer solo YYYY-MM-DD de un posible datetime)
            $fechaSlug = preg_replace('/[^0-9-]/', '', substr($fechaHora, 0, 10));
            if (!$fechaSlug) $fechaSlug = date('Y-m-d');

            // Componentes de fecha para carpetas
            $ts = strtotime($fechaSlug) ?: time();
            $anio = date('Y', $ts);
            $mesNum = date('m', $ts);
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                       '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $mesNombre = "{$mesNum} - " . ($meses[$mesNum] ?? $mesNum);

            $sanitize = fn($v) => trim(preg_replace('/[\\\\\/\:*?"<>|]/u', '', $v)) ?: 'Sin especificar';

            $cdFolder = $sanitize($cd !== '-' ? $cd : 'Sin CD');

            Log::info("Procesando Declaración de Incidente", [
                'formId' => $formId, 'dataId' => $dataId,
                'fecha' => $fechaHora, 'trabajador' => $trabajador,
                'cd' => $cd, 'parteCuerpo' => $parteCuerpo,
            ]);

            // Descargar PDF de Kizeo
            $pdfContent = $this->kizeo->downloadPdf($formId, $dataId);

            if (!$pdfContent || strlen($pdfContent) < 100) {
                Log::warning('PDF de Declaración Incidente vacío o inválido', ['size' => strlen($pdfContent ?? '')]);
                return response()->json(['status' => 'error', 'message' => 'PDF descargado está vacío'], 200);
            }

            // Nombre unico para evitar reemplazos en SharePoint cuando se repite trabajador/fecha.
            $filename = $this->uniqueKizeoFilename($fechaSlug, $trabajador, 'Declaracion Incidente', $dataId);

            // Estructura: Declaraciones SST / 2026 / 04 - Abril / CD Santiago / archivo.pdf
            $rootFolder = config('services.kizeo.declaracion_sharepoint_folder', 'Declaraciones SST');
            $remotePath = "{$rootFolder}/{$anio}/{$mesNombre}/{$cdFolder}/{$filename}";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, 'Declaración de Incidente');

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'declaracion_incidente',
                'resumen'         => "Declaración Incidente - {$trabajador} ({$cd})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => false,
                'destinatarios'   => [],
                'metadata'        => [
                    'trabajador'     => $trabajador,
                    'rut'            => $rutTrabajador,
                    'encargado'      => $encargado,
                    'parte_cuerpo'   => $parteCuerpo,
                    'parte_lesion'   => $parteLesion,
                    'declaracion'    => substr($declaracion, 0, 200),
                    'cd'             => $cd,
                    'fecha'          => $fechaHora,
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Declaración de Incidente procesada correctamente']);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Declaración Incidente): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'declaracion_incidente',
                'resumen'       => 'Error al procesar Declaración de Incidente',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    /**
     * Handler para formulario PDR Reunión CPHS (Form 1121217).
     * Descarga el PDF generado por Kizeo y lo sube a SharePoint.
     *
     * Campos clave: fecha_y_hora_reunion, mes_de_reunion, centro_de_trabajo,
     * duracion_de_reunion, asistentes (tabla), temas_tratados_en_reunion_act,
     * compromisos_proxima_reunion, nombre_presidente, nombre_secretario.
     */
    private function handleReunionCphs(string $formId, string $dataId, array $payload, ?string $ip = null)
    {
        try {
            $record     = $this->kizeo->getRecord($formId, $dataId);
            $fields     = $record['fields'] ?? [];
            $recordMeta = $record ?? [];

            $getVal = fn (string $key) => $this->getKizeoFieldValue($fields, $key);

            // Extraer campos principales
            $fechaHora   = $getVal('fecha_y_hora_reunion');
            $mes         = $getVal('mes_de_reunion');
            $centro      = $getVal('centro_de_trabajo');
            $duracion    = $getVal('duracion_de_reunion');
            $presidente  = $getVal('nombre_presidente');
            $secretario  = $getVal('nombre_secretario');
            $temas       = $getVal('temas_tratados_en_reunion_act');

            // Fallback de fecha desde metadatos del registro
            if ($fechaHora === '-') {
                $fechaHora = $recordMeta['answer_time'] ?? $recordMeta['_answer_time'] ?? date('Y-m-d');
            }
            if ($presidente === '-') {
                $presidente = trim(($recordMeta['first_name'] ?? '') . ' ' . ($recordMeta['last_name'] ?? ''));
                if (!$presidente || trim($presidente) === '') {
                    $presidente = $recordMeta['user_name'] ?? 'Desconocido';
                }
            }
            if ($centro === '-') $centro = 'Sin Centro';
            if ($mes === '-')    $mes    = date('m');

            // Slug de fecha limpio (YYYY-MM-DD)
            $fechaSlug = preg_replace('/[^0-9-]/', '', substr($fechaHora, 0, 10));
            if (!$fechaSlug) $fechaSlug = date('Y-m-d');

            // Componentes de fecha para estructura de carpetas
            $ts = strtotime($fechaSlug) ?: time();
            $anio   = date('Y', $ts);
            $mesNum = date('m', $ts);
            $meses  = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                       '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $mesNombre = "{$mesNum} - " . ($meses[$mesNum] ?? $mesNum);

            $sanitize = fn($v) => trim(preg_replace('/[\\\\\/\:*?"<>|]/u', '', $v)) ?: 'Sin especificar';

            $centroFolder = $sanitize($centro);

            Log::info("Procesando Reunión CPHS", [
                'formId'     => $formId,
                'dataId'     => $dataId,
                'fecha'      => $fechaHora,
                'mes'        => $mes,
                'centro'     => $centro,
                'presidente' => $presidente,
            ]);

            // Descargar PDF generado por Kizeo
            $pdfContent = $this->kizeo->downloadPdf($formId, $dataId);

            if (!$pdfContent || strlen($pdfContent) < 100) {
                Log::warning('PDF de Reunión CPHS vacío o inválido', ['size' => strlen($pdfContent ?? '')]);
                return response()->json(['status' => 'error', 'message' => 'PDF descargado está vacío'], 200);
            }

            // Nombre unico para evitar reemplazos en SharePoint cuando se repite centro/mes.
            $mesLabel    = $meses[$mesNum] ?? $mesNum;
            $filename    = $this->uniqueKizeoFilename($fechaSlug, 'Reunion CPHS - ' . $centro, $mesLabel, $dataId, 70);

            // Estructura SharePoint: Reuniones CPHS / 2026 / 04 - Abril / Centro Santiago / archivo.pdf
            $rootFolder = config('services.kizeo.cphs_sharepoint_folder', 'Reuniones CPHS');
            $remotePath = "{$rootFolder}/{$anio}/{$mesNombre}/{$centroFolder}/{$filename}";
            $sharepointPath = $this->uploadPdfToSharePoint($pdfContent, $remotePath, 'Reunión CPHS');

            // Registrar en webhook_logs
            WebhookLog::logSuccess([
                'origen'          => 'kizeo',
                'form_id'         => $formId,
                'data_id'         => $dataId,
                'tipo'            => 'reunion_cphs',
                'resumen'         => "Reunión CPHS - {$centro} ({$mesLabel} {$anio})",
                'archivo'         => $filename,
                'sharepoint_path' => $sharepointPath,
                'email_enviado'   => false,
                'destinatarios'   => [],
                'metadata'        => [
                    'centro'      => $centro,
                    'mes'         => $mes,
                    'fecha'       => $fechaHora,
                    'duracion'    => $duracion,
                    'presidente'  => $presidente,
                    'secretario'  => $secretario,
                    'temas'       => substr($temas, 0, 200),
                ],
                'ip' => $ip,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Reunión CPHS procesada correctamente']);

        } catch (\Throwable $e) {
            Log::error('Error en Kizeo Webhook (Reunión CPHS): ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            WebhookLog::logError([
                'origen'        => 'kizeo',
                'form_id'       => $formId,
                'data_id'       => $dataId,
                'tipo'          => 'reunion_cphs',
                'resumen'       => 'Error al procesar Reunión CPHS',
                'error_message' => $e->getMessage(),
                'ip'            => $ip,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Internal processing error'], 500);
        }
    }

    private function uploadPdfToSharePoint(string $pdfContent, string $remotePath, string $label, bool $absolute = true): string
    {
        $remotePath = $this->cleanSharePointPath($remotePath);
        $oneDrive = app(OneDriveService::class);

        if (!$oneDrive->isConfigured()) {
            throw new \RuntimeException("SharePoint no configurado para {$label}");
        }

        if (!$oneDrive->uploadFile($pdfContent, $remotePath, 'application/pdf', $absolute)) {
            $lastError = $oneDrive->getLastError();
            $detail = $lastError['message'] ?? 'sin detalle';
            throw new \RuntimeException("SharePoint upload falló para {$label}: {$detail}");
        }

        Log::info("{$label} subido a SharePoint", ['path' => $remotePath]);

        return $remotePath;
    }

    private function downloadPreferredKizeoPdf(string $formId, string $dataId, array $documentConfig): array
    {
        $exportId = trim((string) ($documentConfig['export_id'] ?? ''));
        $exportName = trim((string) ($documentConfig['export_name'] ?? ''));

        if ($exportId === '') {
            $export = $this->resolveKizeoExport($formId, $exportName);
            $exportId = (string) ($export['id'] ?? '');
            $exportName = (string) ($export['name'] ?? $exportName);
        }

        if ($exportId !== '') {
            try {
                $content = $this->kizeo->downloadExportPdf($formId, $dataId, $exportId);
                if ($this->isValidPdfContent($content)) {
                    return [
                        'content' => $content,
                        'source' => 'custom_export',
                        'export_id' => $exportId,
                        'export_name' => $exportName ?: null,
                    ];
                }

                Log::warning('Kizeo export personalizado no devolvió un PDF válido; usando PDF estándar', [
                    'formId' => $formId,
                    'dataId' => $dataId,
                    'export_id' => $exportId,
                    'size' => strlen($content ?? ''),
                ]);
            } catch (\Throwable $e) {
                Log::warning('No se pudo descargar export personalizado de Kizeo; usando PDF estándar', [
                    'formId' => $formId,
                    'dataId' => $dataId,
                    'export_id' => $exportId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'content' => $this->kizeo->downloadPdf($formId, $dataId),
            'source' => 'standard_pdf',
            'export_id' => null,
            'export_name' => null,
        ];
    }

    private function resolveKizeoExport(string $formId, string $preferredName = ''): ?array
    {
        try {
            $exports = array_values(array_filter(
                $this->kizeo->getExports($formId),
                fn (array $export) => !($export['deleted'] ?? false)
            ));
        } catch (\Throwable $e) {
            Log::warning('No se pudo obtener lista de exports Kizeo', [
                'formId' => $formId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if ($exports === []) {
            return null;
        }

        $normalize = fn ($value) => mb_strtolower(trim((string) $value));
        $preferred = $normalize($preferredName);

        if ($preferred !== '') {
            foreach ($exports as $export) {
                $name = $normalize($export['name'] ?? '');
                if ($name === $preferred || str_contains($name, $preferred) || str_contains($preferred, $name)) {
                    return $export;
                }
            }
        }

        foreach ($exports as $export) {
            if (($export['is_default'] ?? false) && ($export['type'] ?? '') === 'word') {
                return $export;
            }
        }

        foreach ($exports as $export) {
            if (($export['type'] ?? '') === 'word') {
                return $export;
            }
        }

        return $exports[0] ?? null;
    }

    private function isValidPdfContent(?string $content): bool
    {
        return is_string($content)
            && strlen($content) >= 100
            && str_contains(substr($content, 0, 32), '%PDF');
    }

    private function getKizeoFieldValue(array $fields, string $key, string $default = '-'): string
    {
        if (!array_key_exists($key, $fields)) {
            return $default;
        }

        $value = $this->extractKizeoFieldValue($fields[$key]);

        return $value !== '' ? $value : $default;
    }

    private function extractKizeoFieldValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Si' : 'No';
        }

        if (is_scalar($value) || $value === null) {
            return trim((string) $value);
        }

        if (!is_array($value)) {
            return '';
        }

        if (array_key_exists('result', $value)) {
            $result = $this->extractKizeoFieldValue($value['result']);

            if ($result !== '') {
                return $result;
            }
        }

        if (array_key_exists('value', $value)) {
            $result = $this->extractKizeoFieldValue($value['value']);

            if ($result !== '') {
                return $result;
            }
        }

        if (array_key_exists('text', $value)) {
            $result = $this->extractKizeoFieldValue($value['text']);

            if ($result !== '') {
                return $result;
            }
        }

        if (isset($value['date'], $value['hour'])) {
            return trim($value['date'] . ' ' . $value['hour']);
        }

        if (isset($value['date'])) {
            return trim((string) $value['date']);
        }

        foreach (['label', 'name', 'title', 'code', 'file'] as $key) {
            if (isset($value[$key])) {
                $result = $this->extractKizeoFieldValue($value[$key]);

                if ($result !== '') {
                    return $result;
                }
            }
        }

        if (array_is_list($value)) {
            return collect($value)
                ->map(fn ($item) => $this->extractKizeoFieldValue($item))
                ->filter(fn ($item) => $item !== '')
                ->implode(', ');
        }

        return '';
    }

    private function uniqueKizeoFilename(string $fechaSlug, string $title, string $suffix, string $dataId, int $maxTitle = 60): string
    {
        $title = $this->cleanPathSegment($title, 'Sin especificar', $maxTitle);
        $suffix = $this->cleanPathSegment($suffix, 'Sin especificar', 80);
        $recordId = $this->cleanPathSegment($dataId, 'Sin registro', 40);

        return "{$fechaSlug} - {$title} ({$suffix}) - Registro {$recordId}.pdf";
    }

    private function cleanSharePointPath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $segments = explode('/', $path);
        $last = array_key_last($segments);
        foreach ($segments as $index => &$segment) {
            $limit = $index === $last && str_ends_with(strtolower($segment), '.pdf') ? 255 : 120;
            $segment = $this->cleanPathSegment($segment, 'Sin especificar', $limit);
        }
        unset($segment);

        return trim(implode('/', $segments), '/');
    }

    private function cleanPathSegment(?string $value, string $fallback = 'Sin especificar', int $maxLength = 120): string
    {
        $value = (string) ($value ?? '');
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
        $value = str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|', '#', '%', '{', '}', '~', '&'], '_', $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value, " \t\n\r\0\x0B.");

        if ($value === '') {
            $value = $fallback;
        }

        return mb_strcut($value, 0, $maxLength, 'UTF-8');
    }

    /**
     * Descargar media de Kizeo y devolver como data URI base64.
     */
    private function fetchMediaBase64(?string $formId, ?string $dataId, string $mediaId): string
    {
        if (!$formId || !$dataId) return '[Sin referencia de formulario]';

        try {
            $media = $this->kizeo->getMedia($formId, $dataId, $mediaId);
            if ($media && !empty($media['base64'])) {
                $type = $media['type'] ?? 'image/jpeg';
                return "data:{$type};base64,{$media['base64']}";
            }
            return '[Imagen no disponible]';
        } catch (\Exception $e) {
            Log::warning("Error descargando media Kizeo: {$e->getMessage()}");
            return '[Error descargando imagen]';
        }
    }
}
