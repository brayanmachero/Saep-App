<?php

namespace App\Console\Commands;

use App\Services\RecruitmentTalanaCenters;
use Illuminate\Console\Command;

class SyncRecruitmentCenters extends Command
{
    protected $signature = 'recruitment:sync-centers';

    protected $description = 'Actualiza los centros vigentes de Talana para Recruit, sin modificar maestros operacionales';

    public function handle(RecruitmentTalanaCenters $centers): int
    {
        $snapshot = $centers->refresh();
        $this->info(count($snapshot['centers']).' centros vigentes sincronizados.');

        return self::SUCCESS;
    }
}
