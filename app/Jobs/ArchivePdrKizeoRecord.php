<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Support\PdrArchiveCatalog;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ArchivePdrKizeoRecord implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public $tries = 5;

    public $timeout = 300;

    public $uniqueFor = 7200;

    public bool $manualRecovery = false;

    public function __construct(public string $formId, public string $dataId, public ?string $ip = null, bool $manualRecovery = false)
    {
        $this->manualRecovery = $manualRecovery;
        // Cola persistente existente: su reserva dura 900 s, más que este trabajo.
        $this->onConnection('dashboard_sync')->onQueue('dashboard-sync');
    }

    public function uniqueId(): string
    {
        return $this->formId.':'.$this->dataId;
    }

    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    public function handle(KizeoAutomationService $automation): void
    {
        if (! PdrArchiveCatalog::supports($this->formId)) {
            throw new \RuntimeException('Formulario fuera del catálogo de archivo PDR.');
        }
        try {
            if ($this->manualRecovery) {
                $record = app(KizeoService::class)->getRecord($this->formId, $this->dataId);
                if (empty($record['create_time'])) {
                    throw new \RuntimeException('No se pudo comprobar la fecha de creación para la recuperación.');
                }
                if (substr($record['create_time'], 0, 10) < '2026-11-01') {
                    WebhookLog::logIgnored(['origen' => 'kizeo', 'form_id' => $this->formId, 'data_id' => $this->dataId, 'tipo' => 'pdr_archive_out_of_scope', 'resumen' => 'Registro anterior a noviembre; no se recupera en carpetas nuevas.']);

                    return;
                }
            }
            // El servicio consulta siempre el registro completo actual de Kizeo.
            $payload = ['queued_archive' => true];
            if ($this->manualRecovery) {
                $payload['manual_archive'] = true;
            }
            $result = $automation->process($this->formId, $this->dataId, $payload, $this->ip);
            if (($result['failed'] ?? 0) > 0 || ($result['succeeded'] ?? 0) < 1) {
                throw new \RuntimeException(implode('; ', $result['errors'] ?? []) ?: 'Ninguna regla confirmó el guardado del PDF.');
            }
        } catch (\Throwable $e) {
            // También cubre fallos al obtener campos, anteriores a crear una ejecución.
            WebhookLog::logError([
                'origen' => 'kizeo', 'form_id' => $this->formId, 'data_id' => $this->dataId,
                'tipo' => 'pdr_archive_retry', 'resumen' => 'Guardado PDR pendiente de reintento automático.',
                'error_message' => mb_substr($e->getMessage(), 0, 2000), 'ip' => $this->ip,
            ]);
            throw $e;
        }
    }

    public function failed(?\Throwable $e): void
    {
        WebhookLog::logError([
            'origen' => 'kizeo', 'form_id' => $this->formId, 'data_id' => $this->dataId,
            'tipo' => 'pdr_archive_failed', 'resumen' => 'Se agotaron los reintentos del guardado PDR; requiere revisión.',
            'error_message' => mb_substr($e?->getMessage() ?? 'Proceso interrumpido.', 0, 2000), 'ip' => $this->ip,
        ]);
    }
}
