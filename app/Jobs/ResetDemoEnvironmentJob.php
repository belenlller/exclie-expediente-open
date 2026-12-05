<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Demo\Actions\ResetDemoEnvironmentAction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Fallback lazy del reset demo (lo despacha LoginDemoUserAction cuando el
 * cron de las 8am no corrió). La Action ya se serializa con Cache::lock;
 * ShouldBeUnique evita además encolar duplicados.
 */
class ResetDemoEnvironmentJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function handle(ResetDemoEnvironmentAction $action): void
    {
        if (! config('demo.enabled')) {
            return;
        }

        $action->execute();
    }
}
