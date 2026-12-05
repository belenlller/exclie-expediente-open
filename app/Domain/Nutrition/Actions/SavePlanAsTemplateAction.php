<?php

namespace App\Domain\Nutrition\Actions;

use App\Domain\Nutrition\Services\NutritionTemplateService;
use App\Models\NutritionPlan;
use App\Models\NutritionTemplate;

final class SavePlanAsTemplateAction
{
    public function __construct(
        private NutritionTemplateService $templateService,
    ) {}

    public function execute(NutritionPlan $plan, ?string $name = null, bool $isPublic = false): NutritionTemplate
    {
        return $this->templateService->createTemplateFromPlan(
            plan: $plan->load('days.meals.items'),
            customName: $name,
            isPublic: $isPublic,
        );
    }
}
