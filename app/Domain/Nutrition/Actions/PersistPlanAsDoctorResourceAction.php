<?php

declare(strict_types=1);

namespace App\Domain\Nutrition\Actions;

use App\Domain\Nutrition\Services\GeminiChefService;
use App\Models\DoctorResource;
use App\Models\NutritionPlan;
use App\Models\PatientResourceApplication;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Browsershot\Browsershot;

/**
 * Generates a PDF for a NutritionPlan, persists it to the configured filesystem,
 * creates the StoredFile + DoctorResource (category=diet), and optionally
 * shares it with the plan's patient via PatientResourceApplication.
 *
 * Returns [DoctorResource $resource, ?PatientResourceApplication $application].
 */
final class PersistPlanAsDoctorResourceAction
{
    public function execute(NutritionPlan $plan, User $doctor): array
    {
        $orgId = (int) $plan->organization_id;
        $plan->load('days.meals.items.recipe.items.food', 'patient');

        $html = $this->renderHtml($plan, $doctor, $orgId);
        $pdf = $this->generatePdfBinary($html);

        $disk = $this->resolveDisk();
        $path = $this->buildStoragePath($plan, $orgId, $doctor->id);
        Storage::disk($disk)->put($path, $pdf);

        $file = StoredFile::create([
            'uploaded_by_user_id' => $doctor->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => 'plan-'.$plan->id.'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($pdf),
        ]);

        // Persist the path on the plan so the /pdf endpoint can serve it.
        // The endpoint serves from GCS, so we only set it when the file lives there.
        if ($disk === 'gcs') {
            $plan->pdf_path = $path;
            $plan->save();
        }

        $resource = DoctorResource::create([
            'user_id' => $doctor->id,
            'organization_id' => $orgId,
            'name' => $plan->title ?: 'Plan nutricional',
            'description' => $this->buildDescription($plan),
            'category' => 'diet',
            'content' => null,
            'file_id' => $file->id,
            'is_active' => true,
            'tags' => ['ia', 'plan-semanal'],
        ]);

        $application = null;
        if ($plan->patient_id) {
            $application = PatientResourceApplication::create([
                'patient_id' => $plan->patient_id,
                'consultation_id' => null,
                'doctor_resource_id' => $resource->id,
                'applied_by_user_id' => $doctor->id,
                'custom_notes' => null,
                'applied_at' => now(),
            ]);

            $resource->increment('usage_count');
        }

        Log::info('PersistPlanAsDoctorResource: ok', [
            'plan_id' => $plan->id,
            'doctor_resource_id' => $resource->id,
            'patient_application_id' => $application?->id,
            'disk' => $disk,
            'path' => $path,
        ]);

        return [$resource, $application];
    }

    /**
     * Reuse the same Blade view the controller uses for synchronous PDF generation.
     * Replicates the data shape (kept inline to avoid coupling to the controller).
     */
    private function renderHtml(NutritionPlan $plan, User $doctor, int $orgId): string
    {
        $patient = $plan->patient;
        $age = $patient?->age;
        $weight = null;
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

        if ($plan->shopping_list_cache) {
            $shoppingList = $plan->shopping_list_cache;
        } else {
            $shoppingList = GeminiChefService::buildShoppingList(['days' => $days], $orgId);
            $plan->shopping_list_cache = $shoppingList;
            $plan->save();
        }

        return view('nutrition.pdf.weekly-plan', [
            'plan' => $plan,
            'doctor' => $doctor,
            'patient' => $patient,
            'age' => $age,
            'weight' => $weight,
            'days' => $days,
            'shoppingList' => $shoppingList,
        ])->render();
    }

    private function generatePdfBinary(string $html): string
    {
        return Browsershot::html($html)
            ->setChromePath(config('services.browsershot.chrome_path', '/usr/bin/chromium'))
            ->noSandbox()
            ->setOption('args', ['--disable-gpu', '--no-first-run', '--disable-dev-shm-usage'])
            ->format('Letter')
            ->margins(0, 0, 0, 0)
            ->showBackground()
            ->waitUntilNetworkIdle()
            ->pdf();
    }

    private function resolveDisk(): string
    {
        // Prefer GCS — that's where the rest of the nutrition PDF code
        // (NutritionPlanController::generatePdf/printPlan) reads/writes from.
        // env() returns null when config:cache is applied, so we check the
        // resolved filesystems config which Laravel caches.
        $gcsConfigured = (bool) config('filesystems.disks.gcs.bucket')
            || (bool) config('filesystems.disks.gcs.key_file');

        return $gcsConfigured ? 'gcs' : 'public';
    }

    private function buildStoragePath(NutritionPlan $plan, int $orgId, int $userId): string
    {
        return sprintf(
            'doctor-resources/org_%d/user_%d/nutrition-plan-%d-%d.pdf',
            $orgId,
            $userId,
            $plan->id,
            now()->timestamp
        );
    }

    private function buildDescription(NutritionPlan $plan): string
    {
        $start = $plan->starts_on?->format('d/m/Y') ?? '';
        $end = $plan->ends_on?->format('d/m/Y') ?? '';
        $patientName = $plan->patient
            ? trim(($plan->patient->first_name ?? '').' '.($plan->patient->paternal_last_name ?? ''))
            : null;

        $parts = ["Plan nutricional generado con IA del {$start} al {$end}"];
        if ($patientName) {
            $parts[] = "Paciente: {$patientName}";
        }
        if ($plan->target_kcal_daily) {
            $parts[] = "Objetivo: {$plan->target_kcal_daily} kcal/día";
        }

        return implode('. ', $parts).'.';
    }
}
