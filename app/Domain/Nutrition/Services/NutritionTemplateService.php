<?php

namespace App\Domain\Nutrition\Services;

use App\Models\NutritionPlan;
use App\Models\NutritionTemplate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NutritionTemplateService
{
    /**
     * Convert a nutrition plan to a reusable template
     */
    public function createTemplateFromPlan(
        NutritionPlan $plan,
        ?string $customName = null,
        bool $isPublic = false
    ): NutritionTemplate {
        return DB::transaction(function () use ($plan, $customName, $isPublic) {
            // Generate auto-name if not provided
            $name = $customName ?? $this->generateAutoName($plan);

            Log::info('Creating template from plan', [
                'plan_id' => $plan->id,
                'template_name' => $name,
                'is_public' => $isPublic,
            ]);

            // Create template
            $template = NutritionTemplate::create([
                'organization_id' => $plan->organization_id,
                'created_by_user_id' => $plan->created_by_user_id,
                'name' => $name,
                'description' => "Auto-generated from plan #{$plan->id}",
                'is_public' => $isPublic,
                'duration_days' => $plan->days->count(),
                'target_kcal_daily' => $plan->target_kcal_daily,
                'target_macros' => $plan->target_macros,
                'tags' => array_merge($plan->tags ?? [], ['auto-generated']),
            ]);

            // Clone days
            foreach ($plan->days()->orderBy('day_of_week')->get() as $index => $day) {
                $templateDay = $template->days()->create([
                    'day_number' => $index + 1,
                    'day_label' => $this->getDayLabel($index + 1),
                ]);

                // Clone meals
                foreach ($day->meals as $meal) {
                    $templateMeal = $templateDay->meals()->create([
                        'meal_code' => $meal->meal_code,
                        'scheduled_time' => $meal->scheduled_time,
                        'totals_cache' => $meal->totals_cache,
                    ]);

                    // Clone meal items
                    foreach ($meal->items as $item) {
                        $templateMeal->items()->create([
                            'item_type' => $item->item_type,
                            'food_id' => $item->food_id,
                            'recipe_id' => $item->recipe_id,
                            'quantity' => $item->quantity,
                            'unit' => $item->unit,
                        ]);
                    }
                }
            }

            Log::info('Template created successfully', [
                'template_id' => $template->id,
                'days_count' => $template->days->count(),
            ]);

            return $template->load('days.meals.items');
        });
    }

    /**
     * Create a new plan from a template
     */
    public function createPlanFromTemplate(
        NutritionTemplate $template,
        int $patientId,
        Carbon $startDate,
        ?int $userId = null
    ): NutritionPlan {
        $userId = $userId ?? auth()->id();

        $template->markAsUsed();

        Log::info('Creating plan from template', [
            'template_id' => $template->id,
            'patient_id' => $patientId,
            'start_date' => $startDate->toDateString(),
        ]);

        return DB::transaction(function () use ($template, $patientId, $startDate, $userId) {
            // Create plan
            $plan = NutritionPlan::create([
                'organization_id' => $template->organization_id,
                'patient_id' => $patientId,
                'created_by_user_id' => $userId,
                'title' => "Plan: {$template->name}",
                'starts_on' => $startDate,
                'ends_on' => $startDate->copy()->addDays($template->duration_days - 1),
                'target_kcal_daily' => $template->target_kcal_daily,
                'target_macros' => $template->target_macros,
                'notes' => "Generated from template: {$template->name} (ID: {$template->id})",
            ]);

            // Clone days with proper dates
            foreach ($template->days()->orderBy('day_number')->get() as $day) {
                $dayDate = $startDate->copy()->addDays($day->day_number - 1);

                $planDay = $plan->days()->create([
                    'day_date' => $dayDate,
                    'day_of_week' => $dayDate->dayOfWeek,
                ]);

                // Clone meals
                foreach ($day->meals as $meal) {
                    $planMeal = $planDay->meals()->create([
                        'meal_code' => $meal->meal_code,
                        'scheduled_time' => $meal->scheduled_time,
                        'totals_cache' => $meal->totals_cache,
                    ]);

                    // Clone meal items
                    foreach ($meal->items as $item) {
                        $planMeal->items()->create([
                            'item_type' => $item->item_type,
                            'food_id' => $item->food_id,
                            'recipe_id' => $item->recipe_id,
                            'quantity' => $item->quantity,
                            'unit' => $item->unit,
                        ]);
                    }
                }
            }

            Log::info('Plan created from template successfully', [
                'plan_id' => $plan->id,
                'template_id' => $template->id,
            ]);

            return $plan->load('days.meals.items');
        });
    }

    /**
     * Generate auto-name for template
     */
    private function generateAutoName(NutritionPlan $plan): string
    {
        $duration = $plan->days->count();
        $kcal = $plan->target_kcal_daily ?? 'Custom';

        return "Plan {$duration}D - {$kcal}kcal - ".now()->format('d/m/Y');
    }

    /**
     * Get day label
     */
    private function getDayLabel(int $dayNumber): string
    {
        $dayNames = [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            7 => 'Domingo',
        ];

        return $dayNames[$dayNumber] ?? "Día {$dayNumber}";
    }
}
