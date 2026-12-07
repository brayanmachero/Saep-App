<?php

namespace App\Jobs;

use App\Services\PersonnelReviewService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshPersonnelReview implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public $timeout = 300;

    public $tries = 1;

    public $uniqueFor = 360;

    public function uniqueId(): string
    {
        return 'personnel-review';
    }

    public function handle(PersonnelReviewService $service): void
    {
        $service->refreshSnapshot();
    }
}
