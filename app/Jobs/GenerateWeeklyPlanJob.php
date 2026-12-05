<?php

namespace App\Jobs;

use App\Domain\Nutrition\Actions\GenerateWeeklyPlanAction;
use App\Domain\Nutrition\Actions\PersistPlanAsDoctorResourceAction;
use App\Models\AiJob;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateWeeklyPlanJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 1800; // 30 minutes — image generation per recipe can take 30-60s each

    public int $tries = 1;

    public function __construct(public int $aiJobId) {}

    public function handle(
        GenerateWeeklyPlanAction $planAction,
        PersistPlanAsDoctorResourceAction $persistAction,
    ): void {
        $aiJob = AiJob::find($this->aiJobId);
        if (! $aiJob) {
            Log::warning('GenerateWeeklyPlanJob: AiJob not found', ['id' => $this->aiJobId]);

            return;
        }

        $aiJob->markRunning('Generando plan con IA...');

        try {
            $payload = $aiJob->payload ?? [];
            $user = User::findOrFail($aiJob->user_id);

            $aiJob->setProgress('Generando recetas y plan semanal con IA...', 1, 3);

            $plan = $planAction->execute(
                orgId: (int) $aiJob->organization_id,
                userId: (int) $aiJob->user_id,
                title: $payload['title'] ?? null,
                startsOn: $payload['starts_on'] ?? null,
                endsOn: $payload['ends_on'] ?? null,
                targetKcal: $payload['target_kcal'] ?? null,
                notes: $payload['notes'] ?? null,
                recipeIds: $payload['recipe_ids'] ?? null,
                patientId: $payload['patient_id'] ?? null,
                onImageProgress: function (int $current, int $total, string $recipeName) use ($aiJob) {
                    $shortName = mb_strlen($recipeName) > 35 ? mb_substr($recipeName, 0, 32).'...' : $recipeName;
                    // Keep the macro step at 1/3; refresh only current_step with sub-detail.
                    $aiJob->update([
                        'current_step' => "Generando imagen {$current}/{$total}: {$shortName}",
                    ]);
                },
            );

            $aiJob->setProgress('Generando PDF y guardando en archivos del médico...', 2, 3);

            [$resource, $application] = $persistAction->execute($plan, $user);

            $aiJob->setProgress('Finalizando...', 3, 3);

            $aiJob->markDone([
                'plan_id' => $plan->id,
                'doctor_resource_id' => $resource->id,
                'patient_resource_application_id' => $application?->id,
                'patient_id' => $plan->patient_id,
                'pdf_path' => $plan->pdf_path,
            ]);

            Log::info('GenerateWeeklyPlanJob: completed', [
                'ai_job_id' => $aiJob->id,
                'plan_id' => $plan->id,
            ]);
        } catch (\Throwable $e) {
            Log::error('GenerateWeeklyPlanJob: failed', [
                'ai_job_id' => $aiJob->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $aiJob->markFailed($e->getMessage());
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        $aiJob = AiJob::find($this->aiJobId);
        if ($aiJob && $aiJob->status !== AiJob::STATUS_FAILED) {
            $aiJob->markFailed($exception->getMessage());
        }
    }
}
