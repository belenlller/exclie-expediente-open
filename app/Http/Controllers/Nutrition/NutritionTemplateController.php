<?php

namespace App\Http\Controllers\Nutrition;

use App\Http\Controllers\Controller;
use App\Models\NutritionTemplate;
use App\Models\Organization;
use App\Domain\Nutrition\Services\NutritionTemplateService;
use App\Domain\Nutrition\Services\NutritionTeamScopeResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NutritionTemplateController extends Controller
{
    public function __construct(
        private readonly NutritionTemplateService $templateService,
        private readonly NutritionTeamScopeResolver $teamScope,
    ) {}

    /**
     * List accessible templates
     */
    public function index(Request $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);

        $templates = NutritionTemplate::accessible($userIds, $orgId)
            ->with(['creator:id,name', 'days'])
            ->withCount('days')
            ->orderByDesc('usage_count')
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json($templates);
    }

    /**
     * Show template details
     */
    public function show(Request $request, NutritionTemplate $template): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $template, $orgId);

        $template->load([
            'days.meals.items.food',
            'days.meals.items.recipe',
            'creator:id,name',
        ]);

        return response()->json($template);
    }

    /**
     * Create plan from template (instantiate)
     */
    public function instantiate(Request $request, NutritionTemplate $template): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $template, $orgId);

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'start_date' => 'required|date',
        ]);

        $startDate = Carbon::parse($validated['start_date']);

        $plan = $this->templateService->createPlanFromTemplate(
            $template,
            $validated['patient_id'],
            $startDate,
            $request->user()->id
        );

        return response()->json($plan->load('days.meals.items'), 201);
    }

    /**
     * Update template (name, description, visibility)
     */
    public function update(Request $request, NutritionTemplate $template): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        abort_unless((int) $template->organization_id === $orgId, 404);

        // Only creator can edit (unless admin)
        $isCreator = (int) $template->created_by_user_id === $request->user()->id;
        $isAdmin = $request->user()->hasRole('Super Admin');

        abort_unless($isCreator || $isAdmin, 403, 'Only the template creator can edit it');

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'is_public' => 'sometimes|boolean',
            'tags' => 'sometimes|array',
        ]);

        $template->update($validated);

        return response()->json($template);
    }

    /**
     * Delete template
     */
    public function destroy(Request $request, NutritionTemplate $template): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        abort_unless((int) $template->organization_id === $orgId, 404);

        // Only creator can delete (unless admin)
        $isCreator = (int) $template->created_by_user_id === $request->user()->id;
        $isAdmin = $request->user()->hasRole('Super Admin');

        abort_unless($isCreator || $isAdmin, 403, 'Only the template creator can delete it');

        $template->delete();

        return response()->json(['message' => 'Template deleted successfully']);
    }

    /**
     * Get popular templates
     */
    public function popular(Request $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);

        $templates = NutritionTemplate::accessible($userIds, $orgId)
            ->popular()
            ->with(['creator:id,name'])
            ->withCount('days')
            ->limit(10)
            ->get();

        return response()->json($templates);
    }

    /**
     * Visibility for view-only ops: org match + (is_public OR team scope OR Super Admin).
     */
    private function authorizeView(Request $request, NutritionTemplate $template, int $orgId): void
    {
        abort_unless((int) $template->organization_id === $orgId, 404);

        if ((bool) ($template->is_public ?? false)) {
            return;
        }

        if ($request->user()?->hasRole('Super Admin')) {
            return;
        }

        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);
        abort_unless(in_array((int) $template->created_by_user_id, $userIds, true), 404);
    }

    /**
     * Require organization and module enabled
     */
    private function requireOrgAndEnabled(Request $request): int
    {
        $orgId = (int) ($request->user()?->current_organization_id ?? 0);
        abort_unless($orgId > 0, 403);

        // Check if diets module is enabled
        $org = Organization::find($orgId);
        abort_unless($org && (bool) ($org->diets_enabled ?? false), 403);

        return $orgId;
    }
}
