<?php

namespace App\Console\Commands;

use App\Services\PersonnelReviewService;
use Illuminate\Console\Command;

class RefreshPersonnelReviewCommand extends Command
{
    protected $signature = 'kizeo:review-personnel';

    protected $description = 'Actualiza la comparación privada de personal leyendo Kizeo, sin modificar la lista';

    public function handle(PersonnelReviewService $review): int
    {
        $review->refreshSnapshot();
        $this->info('Lectura de personal Kizeo actualizada.');

        return self::SUCCESS;
    }
}
