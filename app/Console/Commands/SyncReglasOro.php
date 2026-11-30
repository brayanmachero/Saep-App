<?php

namespace App\Console\Commands;

use App\Services\ReglasOroService;
use Illuminate\Console\Command;

class SyncReglasOro extends Command
{
    protected $signature = 'kizeo:sync-reglas-oro';

    protected $description = 'Sincroniza observaciones terminadas SOP y PDR de Reglas de Oro';

    public function handle(ReglasOroService $service): int
    {
        $this->info(json_encode($service->sync(), JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
