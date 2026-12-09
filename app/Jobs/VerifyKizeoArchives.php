<?php

namespace App\Jobs;

use App\Services\KizeoArchiveVerificationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class VerifyKizeoArchives implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public $timeout = 840;

    public $tries = 2;

    public $uniqueFor = 3600;

    public function __construct(public int $checkId)
    {
        $this->onConnection('dashboard_sync')->onQueue('dashboard-sync');
    }

    public function uniqueId(): string
    {
        return (string) $this->checkId;
    }

    public function backoff(): int
    {
        return 60;
    }

    public function handle(KizeoArchiveVerificationService $service): void
    {
        $service->run($this->checkId);
    }

    public function failed(?\Throwable $e): void
    {
        DB::table('kizeo_archive_checks')->where('id', $this->checkId)->whereIn('status', ['queued', 'running'])->update(['status' => 'failed', 'error' => 'La comprobación se interrumpió. Los resultados parciales no acreditan que se revisaron todos los formularios.', 'finished_at' => now(), 'updated_at' => now()]);
    }
}
