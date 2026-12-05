<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Nutrition\Services\CalorieCalculatorService;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PatientAnthropometricController extends Controller
{
    public function __construct(private readonly CalorieCalculatorService $calc) {}

    public function index(Request $request, Patient $patient): JsonResponse
    {
        $this->authorizePatient($request, $patient);

        $list = PatientAnthropometric::where('patient_id', $patient->id)
            ->with('recordedBy:id,name')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $latest = $list->first();
        $age = $patient->birth_date ? $patient->birth_date->age : null;

        $estimate = null;
        if ($latest && $latest->weight_kg && $latest->height_cm && $age && $patient->gender) {
            $estimate = $this->calc->calculate(
                weightKg: (float) $latest->weight_kg,
                heightCm: (float) $latest->height_cm,
                age: (int) $age,
                sex: (string) $patient->gender,
                activity: 'moderate',
                goal: 'maintain',
            );
        }

        return response()->json([
            'measurements' => $list,
            'latest' => $latest,
            'patient' => [
                'id' => $patient->id,
                'age' => $age,
                'gender' => $patient->gender,
            ],
            'maintenance_estimate' => $estimate,
        ]);
    }

    public function store(Request $request, Patient $patient): JsonResponse
    {
        $this->authorizePatient($request, $patient);

        $data = $request->validate([
            'recorded_at' => 'nullable|date',
            'weight_kg' => 'nullable|numeric|min:1|max:500',
            'height_cm' => 'nullable|numeric|min:30|max:280',
            'body_fat_pct' => 'nullable|numeric|min:0|max:80',
            'waist_cm' => 'nullable|numeric|min:20|max:300',
            'hip_cm' => 'nullable|numeric|min:20|max:300',
            'neck_cm' => 'nullable|numeric|min:10|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        $data['patient_id'] = $patient->id;
        $data['recorded_by_user_id'] = $request->user()->id;
        $data['recorded_at'] = $data['recorded_at'] ?? now();

        $measurement = PatientAnthropometric::create($data);

        return response()->json($measurement->load('recordedBy:id,name'), 201);
    }

    /**
     * Standalone calculator endpoint — caller passes anthropometric data
     * inline (no measurement persisted). Useful from the Dieta IA wizard
     * when the doctor wants to play with sliders.
     */
    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'weight_kg' => 'required|numeric|min:1|max:500',
            'height_cm' => 'required|numeric|min:30|max:280',
            'age' => 'required|integer|min:1|max:120',
            'sex' => 'required|string',
            'activity' => 'required|string|in:'.implode(',', array_keys(CalorieCalculatorService::ACTIVITY_LEVELS)),
            'goal' => 'required|string|in:'.implode(',', array_keys(CalorieCalculatorService::GOALS)),
            'method' => 'nullable|string|in:'.implode(',', array_keys(CalorieCalculatorService::METHODS)),
            'waist_cm' => 'nullable|numeric|min:20|max:300',
            'hip_cm' => 'nullable|numeric|min:20|max:300',
            // Reparto de macros (opcional): proteína por peso (g/kg) o por % del VCT, y % de grasa.
            'protein_g_per_kg' => 'nullable|numeric|min:0.5|max:3',
            'protein_pct' => 'nullable|numeric|min:0.05|max:0.40',
            'fat_pct' => 'nullable|numeric|min:0.10|max:0.45',
        ]);

        return response()->json($this->calc->calculate(
            (float) $data['weight_kg'],
            (float) $data['height_cm'],
            (int) $data['age'],
            (string) $data['sex'],
            (string) $data['activity'],
            (string) $data['goal'],
            (string) ($data['method'] ?? 'mifflin'),
            isset($data['waist_cm']) ? (float) $data['waist_cm'] : null,
            isset($data['hip_cm']) ? (float) $data['hip_cm'] : null,
            isset($data['protein_g_per_kg']) ? (float) $data['protein_g_per_kg'] : null,
            isset($data['protein_pct']) ? (float) $data['protein_pct'] : null,
            isset($data['fat_pct']) ? (float) $data['fat_pct'] : null,
        ));
    }

    private function authorizePatient(Request $request, Patient $patient): void
    {
        $user = $request->user();
        abort_unless($user, 401);
        // Use the Patient::visibleTo scope to enforce clinical visibility.
        $exists = Patient::query()->where('id', $patient->id)->visibleTo($user)->exists();
        abort_unless($exists, 404);
    }
}
