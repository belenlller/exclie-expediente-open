<?php

namespace App\Jobs;

use App\Models\NutritionPlan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Browsershot\Browsershot;

class GenerateNutritionPlanPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 2;

    public function __construct(
        private readonly int $planId,
        private readonly string $html,
    ) {
        $this->afterCommit = true;
    }

    public function handle(): void
    {
        $plan = NutritionPlan::find($this->planId);
        if (! $plan) {
            return;
        }

        try {
            $pdf = Browsershot::html($this->html)
                ->setChromePath(config('services.browsershot.chrome_path', '/usr/bin/chromium-browser'))
                ->noSandbox()
                ->setOption('args', ['--disable-gpu', '--no-first-run', '--disable-dev-shm-usage'])
                ->format('Letter')
                ->margins(0, 0, 0, 0)
                ->showBackground()
                ->waitUntilNetworkIdle()
                ->pdf();

            $filename = 'nutrition-plans/plan-'.$plan->id.'-'.time().'.pdf';
            Storage::disk('gcs')->put($filename, $pdf);

            $plan->update(['pdf_path' => $filename]);

            Log::info('GenerateNutritionPlanPdfJob: PDF generado', [
                'plan_id' => $plan->id,
                'path' => $filename,
            ]);
        } catch (\Throwable $e) {
            Log::error('GenerateNutritionPlanPdfJob: Error generando PDF', [
                'plan_id' => $plan->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
