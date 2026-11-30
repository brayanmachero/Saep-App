<?php

namespace App\Console\Commands;

use App\Services\PreliminaresPdrService;
use Illuminate\Console\Command;

class SyncPreliminaresPdr extends Command
{
    protected $signature = 'kizeo:sync-preliminares-pdr';

    protected $description = 'Sincroniza reportes preliminares PDR terminados';

    public function handle(PreliminaresPdrService $service): int
    {
        $this->info(json_encode($service->sync(), JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
