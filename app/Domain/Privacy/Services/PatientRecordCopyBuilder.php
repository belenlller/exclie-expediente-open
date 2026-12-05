<?php

namespace App\Domain\Privacy\Services;

use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\Patient;
use App\Models\PatientVaccine;
use App\Models\Scopes\DoctorPatientScope;
use Illuminate\Support\Facades\DB;

/**
 * "Mi copia" del expediente (derecho de acceso, LFPDPPP 2025): historia clínica, diagnósticos, tratamientos,
 * resultados, vacunas y documentos emitidos. Lista BLANCA de campos: nunca sale el SOAP (subjetivo, objetivo,
 * análisis, plan), notas privadas, interrogatorio ni exploración física; esas notas son del médico (NOM-004).
 */
final class PatientRecordCopyBuilder
{
    public function build(Patient $patient): array
    {
        $consultations = Consultation::withoutGlobalScope(DoctorPatientScope::class)
            ->where('patient_id', $patient->id)
            ->with(['prescriptions', 'studyOrders', 'diagnoses', 'vaccines', 'createdByUser:id,name'])
            ->orderByDesc('consulted_at')
            ->get();

        return [
            'generated_at' => now()->toIso8601String(),
            'patient' => [
                'full_name' => $patient->full_name,
                'birth_date' => $patient->birth_date?->format('Y-m-d'),
                'sex' => $patient->sex,
                'blood_type' => $patient->blood_type,
                'curp' => $patient->curp,
                'email' => $patient->email,
                'mobile_phone' => $patient->mobile_phone,
            ],
            'antecedents' => DB::table('patient_antecedents')->where('patient_id', $patient->id)->whereNull('deleted_at')
                ->orderBy('antecedent_type')->get(['antecedent_type', 'description', 'is_denied', 'since_text'])
                ->map(fn ($a) => (array) $a)->all(),
            'allergies' => DB::table('patient_allergies')->where('patient_id', $patient->id)
                ->whereNull('deleted_at')
                ->orderBy('allergen')->get(['allergen', 'allergy_type', 'severity', 'reaction_description'])
                ->map(fn ($a) => (array) $a)->all(),
            'diagnoses' => collect($patient->allDiagnoses())->map(fn ($d) => [
                'code' => $d->code, 'name' => $d->name, 'date' => $d->date ? substr((string) $d->date, 0, 10) : null,
            ])->values()->all(),
            'consultations' => $consultations->map(fn (Consultation $c) => [
                'date' => $c->consulted_at?->format('Y-m-d'),
                'doctor' => $c->createdByUser?->name,
                'vital_signs' => array_filter([
                    'Peso (kg)' => $c->weight_kg, 'Talla (m)' => $c->height_m, 'IMC' => $c->bmi,
                    'Presión arterial' => $c->bp_systolic ? $c->bp_systolic.'/'.$c->bp_diastolic : null,
                    'Pulso' => $c->pulse, 'Temperatura (°C)' => $c->temperature_c,
                    'Saturación O₂ (%)' => $c->oxygen_saturation, 'Glucosa (mg/dL)' => $c->glucose_mg_dl,
                ], fn ($v) => $v !== null && $v !== ''),
                'diagnoses' => $c->diagnoses->map(fn ($d) => trim(($d->code ? $d->code.' ' : '').$d->description))->values()->all(),
                'prescriptions' => $c->prescriptions->map(fn ($p) => [
                    'medication' => is_string($p->medication) ? $p->medication : ($p->medicationCatalog?->name ?? null),
                    'dosage' => $p->dosage, 'frequency' => $p->frequency, 'duration' => $p->duration, 'route' => $p->route,
                ])->values()->all(),
                'study_orders' => $c->studyOrders->map(fn ($o) => [
                    'study' => $o->study_name, 'instructions' => $o->instructions,
                ])->values()->all(),
            ])->values()->all(),
            'vaccines' => $consultations->flatMap(fn (Consultation $c) => $c->vaccines->map(fn ($v) => [
                'name' => $v->vaccine_name, 'dose' => $v->dose_type, 'date' => $v->application_date?->format('Y-m-d'),
                'lot' => $v->lot_number, 'expiry' => $v->expiry_date?->format('Y-m-d'), 'manufacturer' => $v->manufacturer,
                'source' => 'Aplicada en consulta',
            ]))->merge(PatientVaccine::where('patient_id', $patient->id)->orderByDesc('applied_on')->get()->map(fn ($v) => [
                'name' => $v->vaccine_name, 'dose' => $v->dose_label, 'date' => $v->applied_on?->format('Y-m-d'),
                'lot' => $v->lot_number, 'expiry' => null, 'manufacturer' => $v->manufacturer,
                'source' => $v->validated_at ? 'Registrada por ti, validada por tu médico' : 'Registrada por ti',
            ]))->values()->all(),
            'results' => $this->results($patient),
            'radiology_reports' => DB::table('radiology_reports')->where('patient_id', $patient->id)->whereNotNull('signed_at')
                ->whereNull('deleted_at')
                ->orderByDesc('signed_at')->get(['modality', 'body_part', 'findings_text', 'impression_text', 'signed_at'])
                ->map(fn ($r) => (array) $r)->all(),
            'signed_documents' => SignedDocumentCatalog::forPatients([$patient->id])
                ->map(fn ($d) => SignedDocumentCatalog::toPortalArray($d))->values()->all(),
        ];
    }

    /** Resultados con su archivo (si lo hay): de laboratorio/gabinete y los archivos que compartió el médico. */
    public function results(Patient $patient): array
    {
        $results = ClinicalResult::withoutGlobalScope(DoctorPatientScope::class)
            ->where('patient_id', $patient->id)->with('file')->orderByDesc('created_at')->get()
            ->map(fn (ClinicalResult $r) => [
                'kind' => 'result', 'id' => $r->id, 'title' => $r->title, 'text' => $r->result_text,
                'date' => ($r->observed_at ?? $r->created_at)?->format('Y-m-d'),
                'file' => $r->file?->path ? ['disk' => $r->file->disk ?: 'public', 'path' => $r->file->path, 'name' => $r->file->original_name] : null,
            ]);

        $files = ConsultationFile::query()
            ->where(fn ($q) => $q
                ->whereIn('consultation_id', Consultation::withoutGlobalScope(DoctorPatientScope::class)->where('patient_id', $patient->id)->select('id'))
                // Documentos que el paciente subió desde el portal sin atarlos a una consulta.
                ->orWhere('patient_id', $patient->id))
            // Misma regla que «Mis documentos»: adjuntos internos del médico no entran en la copia del paciente.
            ->visibleToPatient()
            ->orderByDesc('created_at')->get()
            ->map(fn (ConsultationFile $f) => [
                'kind' => 'file', 'id' => $f->id, 'title' => $f->description ?: $f->file_name, 'text' => null,
                'date' => ($f->document_date ? substr((string) $f->document_date, 0, 10) : $f->created_at?->format('Y-m-d')),
                'file' => $f->file_path ? ['disk' => 'public', 'path' => $f->file_path, 'name' => $f->file_name] : null,
            ]);

        // toBase(): sin resultados, $results sigue siendo una colección Eloquent y su merge() truena con arreglos.
        return $results->toBase()->merge($files)->values()->all();
    }
}
