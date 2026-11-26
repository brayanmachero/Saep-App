<?php

namespace App\Console\Commands;

use App\Services\PdrActivityService;
use Illuminate\Console\Command;

class SyncPdrActivities extends Command
{
    protected $signature = 'kizeo:sync-actividades-pdr {form : Código del formulario}';

    protected $description = 'Sincroniza indicadores PDR de integrales, compromisos, retroalimentación o CPHS.';

    public function handle(PdrActivityService $service): int
    {
        $form = (string) $this->argument('form');
        $this->info(json_encode($service->sync($form)));
        if ($form === '1121217') {
            $service->syncCenters();
        }

        return self::SUCCESS;
    }
}
