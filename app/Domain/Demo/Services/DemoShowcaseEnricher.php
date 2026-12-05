<?php

declare(strict_types=1);

namespace App\Domain\Demo\Services;

use App\Models\Appointment;
use App\Models\BiosignalStudy;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\NutritionPlan;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\RadiologyReport;
use App\Models\Receipt;
use App\Models\User;

/**
 * Enriquece UN paciente del escenario demo con todo lo que hace que la
 * plataforma se venda sola: antecedentes, laboratorio con interpretación IA,
 * mastografía + ultrasonido con BI-RADS y su informe combinado, bioseñal
 * evaluada, plan de alimentación, cita futura y recibo.
 *
 * Los textos de IA vienen PRECOCINADOS a propósito: el visitante ve output real
 * de calidad sin que cada sesión demo dispare gasto de créditos. La IA en vivo
 * sigue disponible con su propio cap (ver config/demo.php).
 */
final class DemoShowcaseEnricher
{
    public function enrich(Organization $org, User $demoUser, Doctor $doctor, Patient $patient): void
    {
        $this->antecedents($org, $patient, $demoUser);
        $consultation = $this->latestConsultation($patient);
        $this->labResultWithAi($org, $patient, $consultation, $demoUser);
        $this->breastImagingCombo($org, $patient, $demoUser);
        $this->biosignal($org, $patient, $consultation, $demoUser);
        $this->nutritionPlan($org, $patient, $demoUser);
        $this->futureAppointment($patient, $demoUser, $doctor);
        $this->receipt($patient, $consultation, $demoUser);
    }

    private function latestConsultation(Patient $patient): ?Consultation
    {
        return Consultation::withoutGlobalScopes()
            ->where('patient_id', $patient->id)
            ->latest('consulted_at')
            ->first();
    }

    private function antecedents(Organization $org, Patient $patient, User $user): void
    {
        $rows = [
            ['NO_PATOLOGICO', 'Actividad física: caminata 40 min, 5 veces por semana. No fuma.'],
            ['PATOLOGICO', 'Hipertensión arterial diagnosticada en 2019, controlada con losartán.'],
            ['HEREDOFAMILIAR', 'Madre con cáncer de mama a los 52 años. Padre con diabetes tipo 2.'],
            ['QUIRURGICO', 'Colecistectomía laparoscópica (2017), sin complicaciones.'],
            ['GINECOLOGICO', 'Menarca a los 12 años. G2 P2 A0. Último Papanicolaou en 2025: negativo.'],
        ];

        foreach ($rows as [$type, $description]) {
            PatientAntecedent::create([
                'organization_id' => $org->id,
                'patient_id' => $patient->id,
                'antecedent_type' => $type,
                'description' => $description,
                'is_denied' => false,
                'created_by_user_id' => $user->id,
            ]);
        }
    }

    private function labResultWithAi(Organization $org, Patient $patient, ?Consultation $consultation, User $user): void
    {
        ClinicalResult::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'consultation_id' => $consultation?->id,
            'title' => 'Química sanguínea de 6 elementos',
            'result_text' => "Glucosa: 104 mg/dL (70-100)\nUrea: 32 mg/dL (17-43)\nCreatinina: 0.9 mg/dL (0.6-1.1)\nColesterol total: 228 mg/dL (<200)\nTriglicéridos: 186 mg/dL (<150)\nHDL: 42 mg/dL (>50)",
            'ai_summary_text' => "**Resumen del estudio**\n\nSe observa glucosa en ayuno ligeramente por encima del límite superior (104 mg/dL), compatible con glucosa alterada de ayuno. El perfil de lípidos muestra colesterol total y triglicéridos elevados con HDL bajo, patrón de dislipidemia mixta.\n\nLa función renal se encuentra dentro de parámetros normales (urea y creatinina sin alteraciones).\n\n**Sugerencias para el médico tratante**\n- Considerar hemoglobina glucosilada para descartar prediabetes.\n- Valorar intervención dietética y actividad física para el perfil lipídico.\n- Correlacionar con el antecedente heredofamiliar de diabetes.\n\n*Interpretación generada por IA como apoyo. No sustituye el juicio clínico.*",
            'ai_summary_model' => 'gemini-3.8-flash',
            'ai_summary_generated_at' => now()->subDays(2),
            'ai_summary_generated_by_user_id' => $user->id,
            'observed_at' => now()->subDays(3),
            'created_by_user_id' => $user->id,
        ]);
    }

    /**
     * El combo estrella: mastografía + US mamario + informe integrado BI-RADS.
     */
    private function breastImagingCombo(Organization $org, Patient $patient, User $user): void
    {
        $mk = function (array $data) use ($org, $patient) {
            return RadiologyReport::create(array_merge([
                'organization_id' => $org->id,
                'patient_id' => $patient->id,
                'generated_by' => 'ai',
                'status' => 'draft',
                'body_part' => 'mama',
            ], $data));
        };

        $mg = $mk([
            'ai_model' => 'medgemma-27b-it',
            'ai_prompt_version' => 'mg-breast-v1',
            'modality' => 'MG',
            'clinical_info' => 'Tamizaje anual. Antecedente heredofamiliar de cáncer de mama.',
            'technique_text' => 'Mastografía digital bilateral en proyecciones craneocaudal (CC) y oblicua mediolateral (MLO). Adecuada compresión y posicionamiento.',
            'findings_text' => "Mamas con patrón de densidad ACR categoría b (áreas dispersas de tejido fibroglandular).\n\nEn cuadrante superoexterno de mama izquierda se identifica nódulo oval, de márgenes circunscritos, de aproximadamente 12 mm, sin signos de sospecha asociados.\n\nNo se observan microcalcificaciones de morfología sospechosa, distorsión de la arquitectura ni asimetrías en desarrollo.\n\nMama derecha sin hallazgos. Regiones axilares sin adenopatías radiológicamente significativas.",
            'impression_text' => 'Nódulo probablemente benigno en cuadrante superoexterno de mama izquierda. Densidad mamaria ACR b. BI-RADS 3 — se sugiere ultrasonido complementario y control por imagen a 6 meses.',
        ]);

        $us = $mk([
            'ai_model' => 'medgemma-27b-it',
            'ai_prompt_version' => 'us-breast-v1',
            'modality' => 'US',
            'clinical_info' => 'Complementario a mastografía con hallazgo BI-RADS 3.',
            'technique_text' => 'Ultrasonido mamario bilateral con transductor lineal de alta frecuencia, complementario a mastografía.',
            'findings_text' => "En mama izquierda, radio de las 10, a 3 cm del pezón, se identifica nódulo oval, paralelo a la piel, de márgenes circunscritos, hipoecoico homogéneo, con refuerzo acústico posterior. Según anotación del equipo mide 12 x 8 mm.\n\nSin vascularidad interna anómala al Doppler color.\n\nMama derecha sin lesiones focales. Axilas con ganglios de morfología conservada.",
            'impression_text' => 'Nódulo con características ecográficas de fibroadenoma en mama izquierda, concordante con el hallazgo mastográfico. BI-RADS 3.',
        ]);

        // Informe combinado (la síntesis Opus 5.5 del flujo real, precocinada)
        $mk([
            'ai_model' => 'hybrid: medgemma + claude-opus-5-5',
            'ai_prompt_version' => 'combo-breast-v1',
            'modality' => 'MG+US',
            'clinical_info' => 'Tamizaje anual con antecedente heredofamiliar de cáncer de mama.',
            'technique_text' => 'Mastografía digital bilateral (CC y MLO) complementada con ultrasonido mamario bilateral, ambos del mismo episodio.',
            'findings_text' => "Densidad mamaria ACR categoría b.\n\nMama izquierda: nódulo único en cuadrante superoexterno, correspondiente al radio de las 10 a 3 cm del pezón, oval, de márgenes circunscritos, hipoecoico con refuerzo posterior, de 12 x 8 mm según anotación del equipo.\n\nMama derecha: sin lesiones focales ni microcalcificaciones sospechosas.\n\nRegiones axilares sin adenopatías significativas en ninguna de las dos modalidades.",
            'comparison_text' => 'Ambas modalidades identifican una única lesión focal, concordante en lateralidad, cuadrante y tamaño: el nódulo oval circunscrito visto en mastografía corresponde al nódulo documentado por ultrasonido. La concordancia entre técnicas y las características morfológicas favorecen naturaleza benigna. No existen hallazgos discordantes entre estudios.',
            'impression_text' => "1. Nódulo sólido oval, circunscrito, de 12 x 8 mm en cuadrante superoexterno de mama izquierda, con características concordantes en mastografía y ultrasonido, compatible con fibroadenoma.\n2. Mama derecha sin hallazgos.\n3. Densidad mamaria ACR b.\n\n**BI-RADS 3 (probablemente benigno).** Se recomienda control por imagen a 6 meses. Dado el antecedente heredofamiliar de cáncer de mama en la madre a los 52 años, se sugiere mantener tamizaje anual estricto y valorar consejería de riesgo.\n\n*Informe borrador generado con apoyo de IA; requiere validación y firma del médico responsable.*",
            'ai_raw_response' => json_encode(['source_report_ids' => [$mg->id, $us->id], 'demo' => true], JSON_UNESCAPED_UNICODE),
        ]);
    }

    private function biosignal(Organization $org, Patient $patient, ?Consultation $consultation, User $user): void
    {
        // Señal sintética corta: suficiente para que el visor pinte trazos.
        $channels = [];
        foreach (['Fp1-A1', 'Fp2-A2', 'C3-A1', 'C4-A2', 'O1-A1', 'O2-A2'] as $i => $name) {
            $data = [];
            for ($t = 0; $t < 600; $t++) {
                $data[] = round(18 * sin($t / (7 + $i)) + 6 * sin($t / 2.5) + random_int(-4, 4), 2);
            }
            $channels[] = ['name' => $name, 'unit' => 'uV', 'sampling_rate' => 60, 'data' => $data];
        }

        BiosignalStudy::create([
            'patient_id' => $patient->id,
            'consultation_id' => $consultation?->id,
            'organization_id' => $org->id,
            'file_type' => 'edf',
            'specialty' => 'neurologia',
            'original_filename' => 'demo_eeg_reposo.edf',
            'disk' => 'public',
            'storage_path' => 'demo/biosignals/demo_eeg_reposo.edf',
            'status' => 'ready',
            'size_bytes' => 512000,
            'uploaded_by' => $user->id,
            'processed_at' => now()->subDay(),
            'processed_data' => json_encode([
                'study_type' => 'edf',
                'channels' => $channels,
                'duration_seconds' => 10.0,
                'events' => [],
                'metadata' => ['source' => 'demo_scenario', 'num_channels' => count($channels)],
            ], JSON_UNESCAPED_UNICODE),
            // Sin `ai_evaluation`: no existe interpretación automática de bioseñales; la interpreta el especialista.
        ]);
    }

    private function nutritionPlan(Organization $org, Patient $patient, User $user): void
    {
        NutritionPlan::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $user->id,
            'title' => 'Plan cardioprotector — 1,800 kcal',
            'target_kcal_daily' => 1800,
            'target_macros' => ['protein_g' => 101, 'fat_g' => 50, 'carbs_g' => 236, 'fiber_g' => 25],
            'starts_on' => now()->startOfWeek()->toDateString(),
            'ends_on' => now()->startOfWeek()->addDays(6)->toDateString(),
            'notes' => 'Reducción de sodio, aumento de fibra soluble. Ajustado al perfil lipídico del último laboratorio.',
        ]);
    }

    private function futureAppointment(Patient $patient, User $user, Doctor $doctor): void
    {
        $start = now()->addDays(3)->setTime(10, 0);

        Appointment::create([
            'user_id' => $user->id,
            'doctor_id' => $doctor->id,
            'patient_id' => $patient->id,
            'patient_name' => trim($patient->first_name.' '.$patient->paternal_last_name),
            'title' => 'Control — revisión de laboratorio y plan de alimentación',
            'start' => $start,
            'end' => $start->copy()->addMinutes(30),
            'status' => 'scheduled',
            'is_in_office' => true,
        ]);
    }

    private function receipt(Patient $patient, ?Consultation $consultation, User $user): void
    {
        Receipt::create([
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'consultation_id' => $consultation?->id,
            'emitter_type' => 'doctor',
            'folio' => 'DEMO-'.str_pad((string) random_int(1, 999), 4, '0', STR_PAD_LEFT),
            'total_amount' => 900.00,
            'payment_method' => 'efectivo',
            'notes' => 'Consulta de seguimiento (recibo de ejemplo).',
            'issued_at' => now()->subDays(2),
        ]);
    }
}
