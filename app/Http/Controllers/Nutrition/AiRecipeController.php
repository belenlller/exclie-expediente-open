<?php

namespace App\Http\Controllers\Nutrition;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Nutrition\Actions\GenerateAiRecipeAction;
use App\Domain\Nutrition\Actions\GenerateWeeklyPlanAction;
use App\Domain\Nutrition\Services\GeminiChefService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nutrition\GenerateAiRecipeRequest;
use App\Jobs\GenerateWeeklyPlanJob;
use App\Models\AiJob;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiRecipeController extends Controller
{
    public function generate(GenerateAiRecipeRequest $request, GenerateAiRecipeAction $action): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $recipe = $action->execute($orgId, $request->user()->id, $request->input('food_ids'), $request->input('meal_type'));

        if ($usage = $action->getLastChefUsage()) {
            app(AiUsageTracker::class)->trackGeminiUsage(
                user: $request->user(),
                usageData: $usage,
                feature: AiFeature::NUTRICION_IA,
                modelString: $action->getLastChefModel() ?? config('services.gemini.model', 'gemini-2.5-flash'),
            );
        }

        return response()->json($recipe, 201);
    }

    public function generateWeeklyPlan(Request $request, GenerateWeeklyPlanAction $action): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);

        $request->validate([
            'title' => 'nullable|string|max:255',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'target_kcal' => 'nullable|integer|min:500|max:10000',
            'notes' => 'nullable|string|max:1000',
            'recipe_ids' => 'nullable|array',
            'recipe_ids.*' => 'integer|exists:nutrition_recipes,id',
            'patient_id' => 'nullable|integer|exists:patients,id',
        ]);

        $plan = $action->execute(
            orgId: $orgId,
            userId: $request->user()->id,
            title: $request->input('title'),
            startsOn: $request->input('starts_on'),
            endsOn: $request->input('ends_on'),
            targetKcal: $request->input('target_kcal'),
            notes: $request->input('notes'),
            recipeIds: $request->input('recipe_ids'),
            patientId: $request->input('patient_id'),
        );

        if ($usage = $action->getLastChefUsage()) {
            app(AiUsageTracker::class)->trackGeminiUsage(
                user: $request->user(),
                usageData: $usage,
                feature: AiFeature::NUTRICION_IA,
                modelString: $action->getLastChefModel() ?? config('services.gemini.model', 'gemini-2.5-flash'),
            );
        }

        return response()->json($plan, 201);
    }

    /**
     * Async variant: dispatch a queued job and return immediately with job_id.
     * The client opens a dedicated tab that polls /nutrition/jobs/{id}/status.
     */
    public function generateWeeklyPlanAsync(Request $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'target_kcal' => 'nullable|integer|min:500|max:10000',
            'notes' => 'nullable|string|max:1000',
            'recipe_ids' => 'nullable|array',
            'recipe_ids.*' => 'integer|exists:nutrition_recipes,id',
            'patient_id' => 'nullable|integer|exists:patients,id',
        ]);

        $aiJob = AiJob::create([
            'user_id' => $request->user()->id,
            'organization_id' => $orgId,
            'type' => AiJob::TYPE_NUTRITION_WEEKLY_PLAN,
            'status' => AiJob::STATUS_QUEUED,
            'current_step' => 'En cola...',
            'progress_current' => 0,
            'progress_total' => 3,
            'payload' => $validated,
        ]);

        GenerateWeeklyPlanJob::dispatch($aiJob->id);

        return response()->json([
            'job_id' => $aiJob->id,
            'status_url' => route('nutrition.jobs.status', ['aiJob' => $aiJob->id]),
            'view_url' => route('v2.jobs.show', ['aiJob' => $aiJob->id]),
        ], 202);
    }

    public function generateInstructions(Request $request): JsonResponse
    {
        $this->requireOrgAndEnabled($request);

        $request->validate([
            'recipe_name' => 'required|string|max:255',
            'ingredients' => 'required|array|min:1',
            'ingredients.*' => 'string|max:255',
        ]);

        abort_unless(GeminiChefService::isConfigured(), 503, 'Gemini API no está configurada.');

        $chef = new GeminiChefService;
        $instructions = $chef->generateInstructions(
            $request->input('recipe_name'),
            $request->input('ingredients'),
        );

        if ($usage = $chef->getLastUsage()) {
            app(AiUsageTracker::class)->trackGeminiUsage(
                user: $request->user(),
                usageData: $usage,
                feature: AiFeature::NUTRICION_IA,
                modelString: $chef->getLastUsedModel() ?? config('services.gemini.model', 'gemini-2.5-flash'),
            );
        }

        return response()->json(['instructions' => $instructions]);
    }

    private function requireOrgAndEnabled(Request $request): int
    {
        $orgId = (int) ($request->user()?->current_organization_id ?? 0);
        abort_unless($orgId > 0, 403);

        if ($request->user()?->hasRole('Super Admin')) {
            return $orgId;
        }

        $org = Organization::query()->find($orgId);
        abort_unless($org && (bool) ($org->diets_enabled ?? false), 403);

        return $orgId;
    }
}
