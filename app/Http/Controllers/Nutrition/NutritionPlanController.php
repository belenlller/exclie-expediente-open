<?php

namespace App\Http\Controllers\Nutrition;

use App\Domain\Nutrition\Actions\CreateNutritionPlanAction;
use App\Domain\Nutrition\Actions\SavePlanAsTemplateAction;
use App\Domain\Nutrition\Actions\SwapMealRecipeAction;
use App\Domain\Nutrition\Actions\UpdateNutritionPlanAction;
use App\Domain\Nutrition\DTOs\NutritionPlanDTO;
use App\Domain\Nutrition\Services\Calculators\NutritionCalculator;
use App\Domain\Nutrition\Services\GeminiChefService;
use App\Domain\Nutrition\Services\NutritionTeamScopeResolver;
use App\Domain\Nutrition\Services\NutritionTemplateService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nutrition\ListNutritionPlansRequest;
use App\Http\Requests\Nutrition\SavePlanAsTemplateRequest;
use App\Http\Requests\Nutrition\StoreNutritionPlanRequest;
use App\Http\Requests\Nutrition\SwapMealRecipeRequest;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanMeal;
use App\Models\NutritionRecipe;
use App\Models\Organization;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Spatie\Browsershot\Browsershot;

class NutritionPlanController extends Controller
{
    public function __construct(
        private readonly NutritionCalculator $calculator,
        private readonly NutritionTemplateService $templateService,
        private readonly NutritionTeamScopeResolver $teamScope,
    ) {}

    public function index(ListNutritionPlansRequest $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);

        // La pestaña de Nutrición de un paciente pide la lista con patient_id. Antes se ignoraba y la pestaña mostraba
        // los planes de todos los pacientes del médico y su equipo. El paciente pedido debe ser visible para el
        // usuario; si no, 404 sin decir si existe (seguimiento 2 de la revisión de seguridad, 2026-11-25).
        // Seguimiento 3: «visible» es lo mismo que pide abrir su expediente (v2.patients.show): el scope global
        // DoctorPatientScope del route binding y la organización actual (PatientController::show). Patient::visibleTo
        // pide además ser el creador o estar en la pivote (él o su titular), y dejaba fuera al paciente que creó el
        // titular del equipo sin fila en doctor_patient, que el miembro sí abre. La lista sigue acotada a la
        // organización y al equipo (created_by_user_id), como sin patient_id.
        $patientId = $request->validated('patient_id');
        if ($patientId !== null) {
            abort_unless(Patient::query()->where('organization_id', $orgId)->whereKey((int) $patientId)->exists(), 404);
        }

        $plans = NutritionPlan::query()
            ->where('organization_id', $orgId)
            ->whereIn('created_by_user_id', $userIds)
            ->when($patientId !== null, fn ($q) => $q->where('patient_id', (int) $patientId))
            ->with('patient:id,organization_id,first_name,paternal_last_name')
            ->orderByDesc('updated_at')
            ->paginate(20);

        return response()->json($plans);
    }

    public function store(StoreNutritionPlanRequest $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $dto = NutritionPlanDTO::fromRequest($request, $orgId);
        $plan = app(CreateNutritionPlanAction::class)->execute($dto);
        $this->autoSaveAsTemplate($plan);

        return response()->json($plan->load('days.meals.items'), 201);
    }

    public function show(Request $request, NutritionPlan $plan): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $plan, $orgId);

        return response()->json($plan->load('days.meals.items'));
    }

    public function update(StoreNutritionPlanRequest $request, NutritionPlan $plan): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeMutate($request, $plan, $orgId);
        $dto = NutritionPlanDTO::fromRequest($request, $orgId);
        $plan = app(UpdateNutritionPlanAction::class)->execute($plan, $dto);

        return response()->json($plan->fresh('days.meals.items'));
    }

    public function destroy(Request $request, NutritionPlan $plan): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeMutate($request, $plan, $orgId);

        $plan->delete();

        return response()->json(null, 204);
    }

    private function authorizeView(Request $request, NutritionPlan $plan, int $orgId): void
    {
        abort_unless((int) $plan->organization_id === $orgId, 404);

        if ($request->user()?->hasRole('Super Admin')) {
            return;
        }

        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);
        abort_unless(in_array((int) $plan->created_by_user_id, $userIds, true), 404);
    }

    private function authorizeMutate(Request $request, NutritionPlan $plan, int $orgId): void
    {
        abort_unless((int) $plan->organization_id === $orgId, 404);

        if ($request->user()?->hasRole('Super Admin')) {
            return;
        }

        abort_unless((int) $plan->created_by_user_id === (int) $request->user()->id, 403, 'Solo el creador puede modificar este plan.');
    }

    public function recalculate(Request $request, NutritionPlan $plan): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        // Recalcular escribe en el plan: lo mismo que editarlo (el creador). Quien no lo ve recibe 404; su equipo, 403
        // (seguimiento de la revisión de seguridad 2026-11-25).
        $this->authorizeView($request, $plan, $orgId);
        $this->authorizeMutate($request, $plan, $orgId);

        $this->calculator->recalculatePlanTotals($plan);

        return response()->json($plan->fresh('days.meals'));
    }

    /**
     * Generate PDF with AI and save to storage (only first time)
     */
    public function generatePdf(Request $request, NutritionPlan $plan)
    {
        $orgId = $this->requireOrgAndEnabled($request);
        // Se queda con el criterio de ver (equipo), a propósito: no cambia el contenido del plan (solo guarda el PDF que
        // se arma con él), el equipo tiene el botón «Generar PDF IA» en cada plan del paciente (NutritionTabV2) y el
        // mismo PDF ya lo obtiene con printPlan. Exigir al creador es decisión de producto (revisión 2026-11-25).
        $this->authorizeView($request, $plan, $orgId);

        $plan->load('days.meals.items.recipe.items.food', 'patient');

        [$html, $plan] = $this->buildPdfData($request, $plan, $orgId);

        // Generate PDF with Chromium
        $pdf = Browsershot::html($html)
            ->setChromePath(config('services.browsershot.chrome_path', '/usr/bin/chromium-browser'))
            ->noSandbox()
            ->setOption('args', ['--disable-gpu', '--no-first-run', '--disable-dev-shm-usage'])
            ->format('Letter')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->pdf();

        // Save PDF to Google Cloud Storage
        $filename = 'nutrition-plans/plan-'.$plan->id.'-'.time().'.pdf';
        \Storage::disk('gcs')->put($filename, $pdf);

        // Update plan with PDF path
        $plan->pdf_path = $filename;
        $plan->save();

        return response()->json([
            'success' => true,
            'message' => 'PDF generado exitosamente',
            'pdf_url' => route('nutrition.plans.pdf', $plan),
        ]);
    }

    /**
     * View/download the saved PDF (or generate if not exists)
     */
    public function printPlan(Request $request, NutritionPlan $plan)
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $plan, $orgId);

        // If PDF already exists, serve it from Google Cloud Storage
        if ($plan->pdf_path && \Storage::disk('gcs')->exists($plan->pdf_path)) {
            try {
                // Generate temporary signed URL (valid for 30 minutes)
                $url = \Storage::disk('gcs')->temporaryUrl(
                    $plan->pdf_path,
                    now()->addMinutes(30)
                );

                return redirect($url);
            } catch (\Throwable $e) {
                \Log::error('Failed to generate signed URL for nutrition plan PDF', [
                    'plan_id' => $plan->id,
                    'pdf_path' => $plan->pdf_path,
                    'error' => $e->getMessage(),
                ]);
                // Fall through to regenerate PDF if signing fails
            }
        }

        // Fallback: generate on-the-fly
        $plan->load('days.meals.items.recipe.items.food', 'patient');
        [$html, $plan] = $this->buildPdfData($request, $plan, $orgId);

        $pdf = Browsershot::html($html)
            ->setChromePath(config('services.browsershot.chrome_path', '/usr/bin/chromium-browser'))
            ->noSandbox()
            ->setOption('args', ['--disable-gpu', '--no-first-run', '--disable-dev-shm-usage'])
            ->format('Letter')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->pdf();

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="plan-semanal-'.$plan->id.'.pdf"');
    }

    public function saveAsTemplate(SavePlanAsTemplateRequest $request, NutritionPlan $plan): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $plan, $orgId);
        $template = app(SavePlanAsTemplateAction::class)->execute($plan, $request->input('name'), (bool) $request->input('is_public', false));

        return response()->json($template, 201);
    }

    /**
     * Returns a signed PDF URL (valid 4 days) and patient context so the
     * frontend can compose a WhatsApp share. Logs each generation for audit.
     */
    public function whatsappLink(Request $request, NutritionPlan $plan): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $plan, $orgId);

        if (! $plan->pdf_path) {
            return response()->json(['message' => 'El PDF aún no se ha generado para este plan.'], 422);
        }

        try {
            $expiresAt = now()->addDays(4);
            $signedGcsUrl = \Storage::disk('gcs')->temporaryUrl($plan->pdf_path, $expiresAt);
        } catch (\Throwable $e) {
            Log::error('whatsappLink: failed to sign URL', [
                'plan_id' => $plan->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'No se pudo generar el enlace.'], 500);
        }

        // Wrap the long GCS signed URL with a short link under our own domain.
        // The slug-based redirector at /s/{slug} forwards to the GCS URL until
        // expires_at, then serves a friendly "expired" page.
        $shortLink = \App\Models\ShortLink::create([
            'slug' => \App\Models\ShortLink::generateUniqueSlug(8),
            'target_url' => $signedGcsUrl,
            'expires_at' => $expiresAt,
            'created_by_user_id' => $request->user()->id,
            'context_type' => 'nutrition_plan',
            'context_id' => $plan->id,
        ]);

        $plan->loadMissing('patient');
        $patient = $plan->patient;

        Log::info('whatsappLink: short link generated', [
            'plan_id' => $plan->id,
            'patient_id' => $plan->patient_id,
            'requested_by_user_id' => $request->user()->id,
            'short_link_id' => $shortLink->id,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        return response()->json([
            'pdf_url' => route('shortlink', ['slug' => $shortLink->slug]),
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_at_human' => $expiresAt->locale('es_MX')->isoFormat('D [de] MMMM [a las] HH:mm'),
            'patient_name' => $patient ? trim(($patient->first_name ?? '').' '.($patient->paternal_last_name ?? '')) : null,
            'patient_phone' => $patient?->mobile_phone,
            'doctor_name' => $request->user()->name,
            'plan_title' => $plan->title,
            'plan_starts_on' => $plan->starts_on?->format('d/m/Y'),
            'plan_ends_on' => $plan->ends_on?->format('d/m/Y'),
        ]);
    }

    public function swapMealRecipe(SwapMealRecipeRequest $request, NutritionPlan $plan, NutritionPlanMeal $meal): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        // Cambiar una comida es editar el plan: solo el creador. Quien no lo ve recibe 404; su equipo, 403 (seguimiento
        // de la revisión de seguridad 2026-11-25).
        $this->authorizeView($request, $plan, $orgId);
        $this->authorizeMutate($request, $plan, $orgId);
        // La comida de la URL debe ser de este plan: sin esto se reemplazaba la comida de cualquier plan por su id.
        abort_unless((int) $meal->day?->plan_id === (int) $plan->id, 404);
        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);
        $recipe = NutritionRecipe::where('organization_id', $orgId)->whereIn('created_by_user_id', $userIds)->findOrFail($request->integer('recipe_id'));
        app(SwapMealRecipeAction::class)->execute($meal, $recipe);

        return response()->json($plan->fresh('days.meals.items.recipe'));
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

    /**
     * Auto-save plan as template if it has generated images
     * Phase 5: Universal Diet Hub - Auto-Save Logic
     */
    private function autoSaveAsTemplate(NutritionPlan $plan): void
    {
        try {
            $template = $this->templateService->createTemplateFromPlan(
                plan: $plan->fresh('days.meals.items'),
                customName: null,
                isPublic: false,
            );

            Log::info('Auto-template created from plan', [
                'plan_id' => $plan->id,
                'template_id' => $template->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Auto-template creation failed', [
                'plan_id' => $plan->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Build PDF data (shared between generatePdf and printPlan)
     */
    private function buildPdfData(Request $request, NutritionPlan $plan, int $orgId): array
    {
        $doctor = $request->user();
        $patient = $plan->patient;
        $age = null;
        $weight = null;

        if ($patient) {
            $age = $patient->age;
        }

        $dayNames = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

        $days = $plan->days->sortBy('day_of_week')->map(function ($day) use ($dayNames) {
            $meals = $day->meals->map(function ($meal) {
                $recipe = $meal->items->first()?->recipe;
                $ingredients = [];
                $totalKcal = 0;
                $totalProtein = 0;
                $totalCarbs = 0;
                $totalFat = 0;

                if ($recipe) {
                    foreach ($recipe->items as $recipeItem) {
                        $food = $recipeItem->food;
                        if (! $food) {
                            continue;
                        }

                        $grams = (float) ($recipeItem->grams ?? $recipeItem->quantity ?? 100);
                        $factor = $grams / ($food->serving_size ?: 100);

                        $ingredients[] = [
                            'name' => $food->name,
                            'grams' => round($grams),
                            'quantity' => round($grams),
                        ];

                        $totalKcal += (float) $food->kcal * $factor;
                        $totalProtein += (float) $food->protein_g * $factor;
                        $totalCarbs += (float) $food->carbs_g * $factor;
                        $totalFat += (float) $food->fat_g * $factor;
                    }
                }

                $cached = $meal->totals_cache;
                if ($cached) {
                    $totalKcal = $cached['kcal'] ?? $totalKcal;
                    $totalProtein = $cached['protein_g'] ?? $totalProtein;
                    $totalCarbs = $cached['carbs_g'] ?? $totalCarbs;
                    $totalFat = $cached['fat_g'] ?? $totalFat;
                }

                return [
                    'meal_code' => $meal->meal_code,
                    'scheduled_time' => $meal->scheduled_time,
                    'recipe_name' => $recipe?->name ?? 'Sin receta',
                    'instructions' => $recipe?->instructions ?? '',
                    'ingredients' => $ingredients,
                    'image_url' => $recipe?->image_url ?? null,
                    'total_kcal' => $totalKcal,
                    'total_protein_g' => $totalProtein,
                    'total_carbs_g' => $totalCarbs,
                    'total_fat_g' => $totalFat,
                ];
            })->values()->toArray();

            return [
                'day' => $dayNames[$day->day_of_week] ?? 'Día '.$day->day_of_week,
                'date' => $day->day_date?->format('d/m/Y') ?? '',
                'meals' => $meals,
            ];
        })->values()->toArray();

        // Use cached shopping list if available, otherwise generate with Gemini
        if ($plan->shopping_list_cache) {
            $shoppingList = $plan->shopping_list_cache;
        } else {
            $planDataForShopping = ['days' => $days];
            $shoppingList = GeminiChefService::buildShoppingList($planDataForShopping, $orgId);

            // Cache the shopping list for future PDF generations
            $plan->shopping_list_cache = $shoppingList;
            $plan->save();
        }

        $html = view('nutrition.pdf.weekly-plan', [
            'plan' => $plan,
            'doctor' => $doctor,
            'patient' => $patient,
            'age' => $age,
            'weight' => $weight,
            'days' => $days,
            'shoppingList' => $shoppingList,
        ])->render();

        return [$html, $plan];
    }
}
