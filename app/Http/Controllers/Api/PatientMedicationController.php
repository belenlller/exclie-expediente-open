<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientMedication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Mis medicamentos" del paciente — captura manual estilo Apple Health.
 * CAPA REPORTADA (no es la receta legal del médico). El paciente lleva el
 * control de lo que toma; el médico lo ve como reportado por el paciente.
 */
class PatientMedicationController extends Controller
{
    public const FORMS = ['capsula', 'pastilla', 'liquido', 'topico', 'aerosol', 'crema', 'dispositivo', 'espuma', 'gel', 'gotas', 'inhalador', 'inyeccion', 'locion', 'parche', 'polvo', 'pomada', 'supositorio'];

    private function patient(Request $request): Patient
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);
        $p = $user->primaryPatientRecord();
        abort_if($p === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

        return $p;
    }

    public function index(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $items = PatientMedication::where('patient_id', $p->id)->where('active', true)
            ->orderByDesc('id')->get()
            ->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'form' => $m->form, 'strength' => $m->strength,
                'frequency' => $m->frequency, 'schedule_times' => $m->schedule_times ?? [],
                'reminders' => $m->reminders, 'notes' => $m->notes,
            ]);

        return response()->json(['forms' => self::FORMS, 'items' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $v = $request->validate([
            'name' => 'required|string|max:120',
            'form' => 'nullable|in:'.implode(',', self::FORMS),
            'strength' => 'nullable|string|max:60',
            'frequency' => 'nullable|string|max:80',
            'schedule_times' => 'nullable|array',
            'schedule_times.*' => 'string|max:5',
            'reminders' => 'boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $m = PatientMedication::create([
            'patient_id' => $p->id, 'user_id' => $request->user()->id,
            'name' => $v['name'], 'form' => $v['form'] ?? null, 'strength' => $v['strength'] ?? null,
            'frequency' => $v['frequency'] ?? null, 'schedule_times' => $v['schedule_times'] ?? null,
            'reminders' => $v['reminders'] ?? false, 'notes' => $v['notes'] ?? null,
            'active' => true, 'started_at' => now(),
        ]);
        ClinicalAuditLogger::log('patient_medication.created', $m, $request, ['paciente_id' => (int) $p->id, 'via' => 'app_paciente']);

        return response()->json(['ok' => true, 'id' => $m->id], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $p = $this->patient($request);
        $afectadas = PatientMedication::where('patient_id', $p->id)->where('id', $id)->update(['active' => false]);
        if ($afectadas > 0) {
            // Sin leer el renglón: basta su id para la bitácora.
            ClinicalAuditLogger::log('patient_medication.deactivated', (new PatientMedication)->forceFill(['id' => $id]), $request,
                ['paciente_id' => (int) $p->id, 'via' => 'app_paciente']);
        }

        return response()->json(['ok' => true]);
    }
}
