<?php

namespace App\Console\Commands;

use App\Services\InspeccionPreventivaPdrSyncService;
use Illuminate\Console\Command;

class SyncInspeccionesPreventivasPdr extends Command
{
    protected $signature = 'kizeo:sync-inspecciones-preventivas
                            {--limit=250 : Máximo de respuestas a consultar por ejecución}
                            {--force : Vuelve a consultar también respuestas ya sincronizadas}
                            {--repair-labels : Recupera rótulos de centros e inspectores en los registros existentes}
                            {--backfill-detail : Recupera las medidas individuales de las inspecciones existentes}';

    protected $description = 'Sincroniza PDR Inspección Preventiva de Kizeo para su dashboard local.';

    public function handle(InspeccionPreventivaPdrSyncService $sync): int
    {
        $limit = max(1, (int) $this->option('limit'));
        if ($this->option('backfill-detail')) {
            $summary = $sync->backfillDetail($limit);
            $this->info(sprintf(
                'Detalle de inspecciones PDR: %d actualizadas, %d con error, %d pendientes.',
                $summary['updated'], $summary['failed'], $summary['remaining'],
            ));

            return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
        }

        if ($this->option('repair-labels')) {
            $summary = $sync->repairLabels($limit);
            $this->info(sprintf(
                'Etiquetas de inspecciones PDR: %d revisadas, %d corregidas, %d con error, %d fuera del límite.',
                $summary['checked'], $summary['updated'], $summary['failed'], $summary['remaining'],
            ));

            return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
        }

        $summary = $sync->sync($limit, (bool) $this->option('force'));

        $this->info(sprintf(
            'Inspecciones preventivas: %d creadas, %d actualizadas, %d con error. Fuente: %d.',
            $summary['created'], $summary['updated'], $summary['failed'], $summary['total_source'],
        ));
        if ($summary['remaining'] > 0) {
            $this->warn("Quedan {$summary['remaining']} registros pendientes para una próxima ejecución.");
        }

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
