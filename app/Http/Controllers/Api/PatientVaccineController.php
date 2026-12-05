<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientVaccine;
use App\Models\VaccineScheduleItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Esquema de vacunación del paciente (app + web), multi-país. Muestra el
 * esquema oficial de su país + COVID, y las vacunas que el paciente registra
 * (capa reportada; el médico valida). NO es el registro clínico legal.
 */
class PatientVaccineController extends Controller
{
    private function patient(Request $request): Patient
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);
        $p = $user->primaryPatientRecord();
        abort_if($p === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

        return $p;
    }

    /** País del paciente: región explícita > por idioma > MX. */
    private function countryFor($user): string
    {
        $region = strtoupper((string) ($user->preferred_region ?? ''));
        if (in_array($region, ['MX', 'US', 'CA', 'JP', 'KR'], true)) {
            return $region;
        }

        return match ((string) ($user->preferred_language ?? 'es')) {
            'ko' => 'KR', 'ja' => 'JP', 'en' => 'US', default => 'MX',
        };
    }

    /** Cartilla: esquema oficial del país + COVID + lo aplicado por el paciente. */
    public function index(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $country = $this->countryFor($request->user());

        $schedule = VaccineScheduleItem::whereIn('country', [$country, 'INTL'])
            ->orderBy('is_covid')->orderBy('sort_order')->get()
            ->map(fn ($s) => [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name,
                'disease' => $s->disease, 'recommended_age' => $s->recommended_age,
                'doses' => $s->doses, 'is_covid' => $s->is_covid,
            ]);

        $applied = PatientVaccine::where('patient_id', $p->id)->orderByDesc('applied_on')->get()
            ->map(fn ($v) => [
                'id' => $v->id, 'vaccine_name' => $v->vaccine_name, 'dose_label' => $v->dose_label,
                'applied_on' => $v->applied_on?->toDateString(), 'manufacturer' => $v->manufacturer,
                'lot_number' => $v->lot_number, 'is_covid' => $v->is_covid,
                'validated' => $v->validated_at !== null,
                'can_delete' => $v->isDeletableBy($request->user()),
            ]);

        return response()->json(['country' => $country, 'schedule' => $schedule, 'applied' => $applied]);
    }

    /** El paciente registra una vacuna aplicada. */
    public function store(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $v = $request->validate([
            'schedule_item_id' => 'nullable|integer|exists:vaccine_schedule_items,id',
            'vaccine_name' => 'required|string|max:120',
            'dose_label' => 'nullable|string|max:60',
            'applied_on' => 'nullable|date',
            'manufacturer' => 'nullable|string|max:80',
            'lot_number' => 'nullable|string|max:60',
            'is_covid' => 'boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $m = PatientVaccine::create(array_merge($v, [
            'patient_id' => $p->id, 'user_id' => $request->user()->id,
            'country' => $this->countryFor($request->user()),
        ]));
        ClinicalAuditLogger::log('patient_vaccine.created', $m, $request, ['paciente_id' => (int) $p->id, 'via' => 'app_paciente']);

        return response()->json(['ok' => true, 'id' => $m->id], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $p = $this->patient($request);
        // Igual que en el portal web: solo las que registró el propio paciente y que el médico aún no valida.
        $record = PatientVaccine::where('patient_id', $p->id)->where('id', $id)->firstOrFail();
        abort_unless($record->isDeletableBy($request->user()), 403, 'Esta vacuna ya fue validada por tu médico o no la registraste tú.');
        $record->delete();
        ClinicalAuditLogger::log('patient_vaccine.deleted', $record, $request, ['paciente_id' => (int) $p->id, 'via' => 'app_paciente']);

        return response()->json(['ok' => true]);
    }
}
