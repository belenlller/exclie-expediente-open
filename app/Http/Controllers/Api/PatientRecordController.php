<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expediente del paciente para la APP MÓVIL (specs/02-expediente).
 * SOLO lectura de lo del médico; el aporte del paciente (capa reportada +
 * validación) es un spec posterior. Datos del propio paciente únicamente.
 */
class PatientRecordController extends Controller
{
    private function patient(Request $request): Patient
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);
        $patient = $user->primaryPatientRecord();
        abort_if($patient === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

        return $patient;
    }

    /** Contadores para las tarjetas del Expediente. */
    public function summary(Request $request): JsonResponse
    {
        $p = $this->patient($request);

        return response()->json([
            'consultas' => $p->consultations()->count(),
            'recetas' => \App\Models\ConsultationPrescription::whereHas('consultation', fn ($q) => $q->where('patient_id', $p->id))->count(),
            'antecedentes' => $p->antecedents()->count(),
            'diagnosticos' => \App\Models\ConsultationDiagnosis::whereHas('consultation', fn ($q) => $q->where('patient_id', $p->id))->count(),
            'alergias' => \App\Models\PatientAllergy::where('patient_id', $p->id)->count(),
            'estudios' => \App\Models\ClinicalResult::where('patient_id', $p->id)->count(),
        ]);
    }

    /** Lista de una sección del expediente. */
    public function section(Request $request, string $section): JsonResponse
    {
        $p = $this->patient($request);

        $items = match ($section) {
            'consultas' => $p->consultations()
                ->with('diagnoses:id,consultation_id,code,description')
                ->orderByDesc('consulted_at')->limit(100)->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'date' => $c->consulted_at?->locale('es')->isoFormat('D MMM YYYY'),
                    'title' => $c->diagnoses->first()->description ?? ($c->reason ?: 'Consulta'),
                    'kind' => $c->visit_kind,
                ]),
            'recetas' => \App\Models\ConsultationPrescription::whereHas('consultation', fn ($q) => $q->where('patient_id', $p->id))
                ->with('consultation:id,consulted_at')
                ->orderByDesc('id')->limit(100)->get()
                ->map(fn ($rx) => [
                    'id' => $rx->id,
                    'title' => is_object($rx->medication) ? ($rx->medication->name ?? '') : $rx->medication,
                    'detail' => trim(($rx->dosage ?? '').' · '.($rx->frequency ?? '').' · '.($rx->duration ?? ''), ' ·'),
                    'date' => $rx->consultation?->consulted_at?->locale('es')->isoFormat('D MMM YYYY'),
                    'consultation_id' => $rx->consultation_id,
                ]),
            'antecedentes' => $p->antecedents()->orderBy('antecedent_type')->get()
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'title' => $a->description,
                    'detail' => $a->antecedent_type,
                ]),
            'diagnosticos' => \App\Models\ConsultationDiagnosis::whereHas('consultation', fn ($q) => $q->where('patient_id', $p->id))
                ->with('consultation:id,consulted_at')
                ->orderByDesc('id')->limit(100)->get()
                ->map(fn ($d) => [
                    'id' => $d->id,
                    'title' => $d->description,
                    'detail' => trim(($this->codeSystemLabel($d->code_system)).' '.$d->code),
                    'date' => $d->consultation?->consulted_at?->locale('es')->isoFormat('D MMM YYYY'),
                ]),
            'alergias' => \App\Models\PatientAllergy::where('patient_id', $p->id)->get()
                ->map(fn ($a) => ['id' => $a->id, 'title' => $a->allergen ?? '', 'detail' => $a->severity ?? '']),
            'estudios' => \App\Models\ClinicalResult::where('patient_id', $p->id)
                ->orderByDesc('id')->limit(100)->get()
                ->map(fn ($r) => ['id' => $r->id, 'title' => $r->title ?? 'Resultado', 'detail' => $r->result_type ?? '']),
            default => abort(404),
        };

        return response()->json(['section' => $section, 'items' => $items->values()]);
    }

    private function codeSystemLabel(?string $sys): string
    {
        return match ($sys) {
            'icd10' => 'CIE-10', 'icd11' => 'CIE-11', 'loinc' => 'LOINC',
            'custom' => 'Personalizado', default => strtoupper((string) $sys),
        };
    }

    /**
     * Detalle de UNA consulta para el paciente: fecha, diagnósticos, recetas y
     * órdenes de esa visita. SIN nota SOAP/medical_notes (clínico-legal, igual
     * que el portal web filtra). Solo la consulta del propio paciente.
     */
    public function consultation(Request $request, int $id): JsonResponse
    {
        $p = $this->patient($request);
        $c = \App\Models\Consultation::where('id', $id)->where('patient_id', $p->id)
            ->with(['diagnoses', 'prescriptions', 'studyOrders', 'doctor:id,first_name,paternal_last_name'])
            ->firstOrFail();

        return response()->json([
            'id' => $c->id,
            'date' => $c->consulted_at?->locale('es')->isoFormat('D [de] MMMM YYYY · H:mm'),
            'visit_kind' => $c->visit_kind,
            'doctor' => $c->doctor ? trim('Dr. '.$c->doctor->first_name.' '.$c->doctor->paternal_last_name) : null,
            'reason' => $c->reason,
            'diagnoses' => $c->diagnoses->map(fn ($d) => [
                'code' => $d->code, 'description' => $d->description, 'is_primary' => (bool) $d->is_primary,
                'system' => $this->codeSystemLabel($d->code_system),
            ])->values(),
            'prescriptions' => $c->prescriptions->map(fn ($rx) => [
                'medication' => is_object($rx->medication) ? ($rx->medication->name ?? '') : $rx->medication,
                'dosage' => $rx->dosage, 'frequency' => $rx->frequency, 'duration' => $rx->duration,
            ])->values(),
            'study_orders' => $c->studyOrders->map(fn ($o) => [
                'type' => $o->type, 'study_name' => $o->study_name, 'instructions' => $o->instructions,
            ])->values(),
        ]);
    }

    /**
     * URL FIRMADA temporal del PDF de receta de una consulta (para abrir en el
     * navegador del móvil, sin sesión web). Solo consulta del propio paciente.
     */
    public function prescriptionPdfUrl(Request $request, int $id): JsonResponse
    {
        $p = $this->patient($request);
        $c = \App\Models\Consultation::where('id', $id)->where('patient_id', $p->id)->firstOrFail();
        abort_if($c->prescriptions()->count() === 0, 404, 'Esta consulta no tiene receta.');

        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'patient.prescription.pdf', now()->addMinutes(15),
            ['consultation' => $c->id, 'patient' => $p->public_id]
        );

        return response()->json(['url' => $url]);
    }
}
