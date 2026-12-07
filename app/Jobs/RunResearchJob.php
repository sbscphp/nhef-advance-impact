<?php

namespace App\Jobs;

use App\Services\Research\ResearchRunService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunResearchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public readonly string $runUuid) {}

    public function handle(ResearchRunService $researchRunService): void
    {
        $researchRunService->execute($this->runUuid);
    }
}
