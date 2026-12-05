<?php

namespace App\Http\Controllers\Clinical;

use App\Models\Consultation;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use setasign\Fpdi\Fpdi;

class InsuranceFormController extends ClinicalBaseController
{
    /**
     * Generate a filled insurance form PDF
     *
     * @param  string  $insurer  The insurance company code (e.g., 'axa', 'gnp')
     * @return Response
     */
    public function generate(Consultation $consultation, string $insurer)
    {
        // H8 y H10 (2026-11-28): establecimiento actual y paciente visible (no había ninguna de las dos).
        abort_unless(auth()->user()->can('readRecord', $consultation), 404);

        // Log the request for debugging
        Log::info('Insurance form generation requested', [
            'consultation_id' => $consultation->id,
            'insurer' => $insurer,
            'user_id' => auth()->id(),
        ]);

        // Load consultation with relationships
        $consultation->load([
            'patient.insurances' => function ($query) use ($insurer) {
                $query->where('insurance_company', strtoupper($insurer))->where('is_active', true);
            },
            'doctor',
            'createdByUser', // The actual doctor/user who created the consultation
            'diagnoses',
        ]);

        // Check template exists
        $templatePath = storage_path("app/insurance_templates/{$insurer}.pdf");
        $hasTemplate = file_exists($templatePath);

        Log::info('Checking for template file', [
            'template_path' => $templatePath,
            'file_exists' => $hasTemplate,
        ]);

        try {
            Log::info('Starting PDF generation');

            // Initialize FPDI
            $pdf = new Fpdi;
            Log::info('FPDI initialized');

            if ($hasTemplate) {
                // Use existing PDF template as background
                $pageCount = $pdf->setSourceFile($templatePath);
                $templateId = $pdf->importPage(1);
                $size = $pdf->getTemplateSize($templateId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($templateId);
                Log::info('Template applied', ['page_count' => $pageCount]);
            } else {
                // No template PDF available — generate blank A4 page with header
                Log::info('No template PDF found, generating standalone report', ['insurer' => $insurer]);
                $pdf->AddPage('P', [210, 297]); // A4 portrait

                // Header con nombre de aseguradora
                $pdf->SetFont('Arial', 'B', 14);
                $pdf->SetXY(20, 15);
                $pdf->Write(0, 'INFORME MEDICO — '.strtoupper($insurer));

                $pdf->SetFont('Arial', '', 8);
                $pdf->SetXY(20, 22);
                $pdf->Write(0, 'Generado por Exclie EMR — '.now()->format('d/m/Y H:i'));

                $pdf->Line(20, 27, 190, 27);
            }

            // Set font for text overlay
            $pdf->SetFont('Arial', '', 10);
            $pdf->SetTextColor(0, 0, 0);

            // Fill fields based on insurer
            Log::info('Filling fields for insurer', ['insurer' => $insurer]);
            $this->fillFields($pdf, $consultation, $insurer);
            Log::info('Fields filled successfully');

            // Output PDF to browser
            $pdfOutput = $pdf->Output('S');
            Log::info('PDF generated successfully', ['size' => strlen($pdfOutput)]);

            return response($pdfOutput, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$insurer.'_'.$consultation->patient->full_name.'_'.now()->format('Y-m-d').'.pdf"',
            ]);

        } catch (\Exception $e) {
            Log::error('Error generating PDF', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            abort(500, 'Error generating PDF: '.$e->getMessage());
        }
    }

    /**
     * Fill PDF fields based on insurer template
     *
     * @return void
     */
    private function fillFields(Fpdi $pdf, Consultation $consultation, string $insurer)
    {
        switch (strtolower($insurer)) {
            case 'axa':
                $this->fillAxaTemplate($pdf, $consultation);
                break;

            case 'gnp':
                $this->fillGnpTemplate($pdf, $consultation);
                break;

            case 'metlife':
                $this->fillMetlifeTemplate($pdf, $consultation);
                break;

            case 'monterrey':
                $this->fillMonterreyTemplate($pdf, $consultation);
                break;

            case 'qualitas':
                $this->fillQualitasTemplate($pdf, $consultation);
                break;

            case 'banorte':
                $this->fillBanorteTemplate($pdf, $consultation);
                break;

            default:
                // Generic fallback - basic info only
                $this->fillGenericTemplate($pdf, $consultation);
                break;
        }
    }

    /**
     * Fill AXA insurance template
     *
     * @return void
     */
    private function fillAxaTemplate(Fpdi $pdf, Consultation $consultation)
    {
        // Patient Name
        $pdf->SetXY(40, 55);
        $pdf->Write(0, $consultation->patient->full_name);

        // Date
        $pdf->SetXY(160, 20);
        $pdf->Write(0, $consultation->consulted_at->format('d/m/Y'));

        // Patient Age
        $pdf->SetXY(40, 65);
        $pdf->Write(0, $consultation->patient->age.' años');

        // Patient Gender
        $pdf->SetXY(120, 65);
        $pdf->Write(0, $consultation->patient->sex === 'M' ? 'Masculino' : 'Femenino');

        // Get the doctor (user) information
        $doctor = $consultation->createdByUser ?? $consultation->doctor;

        // Doctor Name
        $pdf->SetXY(40, 75);
        $doctorName = $doctor->name ?? '';
        if (isset($doctor->last_name_paternal)) {
            $doctorName = trim($doctor->name.' '.$doctor->last_name_paternal.' '.($doctor->last_name_maternal ?? ''));
        }
        $pdf->Write(0, $doctorName);

        // Professional License (Cédula Profesional)
        if (isset($doctor->professional_license) && $doctor->professional_license) {
            $pdf->SetXY(140, 75);
            $pdf->Write(0, 'Cédula: '.$doctor->professional_license);
        }

        // RFC
        if (isset($doctor->rfc) && $doctor->rfc) {
            $pdf->SetXY(40, 85);
            $pdf->Write(0, 'RFC: '.$doctor->rfc);
        }

        // Specialty
        if (isset($doctor->specialty) && $doctor->specialty) {
            $pdf->SetXY(120, 85);
            $pdf->Write(0, $doctor->specialty);
        }

        // Insurance Information
        $insurance = $consultation->patient->insurances->first();
        if ($insurance) {
            $pdf->SetXY(40, 95);
            $pdf->Write(0, 'Póliza: '.($insurance->policy_number ?? 'N/A'));

            $pdf->SetXY(120, 95);
            $pdf->Write(0, 'Certificado: '.($insurance->certificate_number ?? 'N/A'));
        }

        // Consultation Date
        $pdf->SetXY(40, 105);
        $pdf->Write(0, $consultation->consulted_at->format('d/m/Y H:i'));

        // Reason for Visit
        $pdf->SetXY(20, 120);
        $pdf->MultiCell(170, 5, $consultation->reason ?? 'N/A', 0, 'L');

        // Diagnosis
        $diagnosisText = $this->getDiagnosisText($consultation);
        $pdf->SetXY(20, 140);
        $pdf->MultiCell(170, 5, $diagnosisText, 0, 'L');

        // Treatment/Plan
        if ($consultation->plan) {
            $pdf->SetXY(20, 170);
            $pdf->MultiCell(170, 5, $consultation->plan, 0, 'L');
        }

        // Vital Signs
        $vitalSigns = $this->getVitalSignsText($consultation);
        $pdf->SetXY(20, 200);
        $pdf->MultiCell(170, 5, $vitalSigns, 0, 'L');

        // Patient Additional Info
        $pdf->SetXY(20, 230);
        $additionalInfo = [];
        if ($consultation->patient->birth_place) {
            $additionalInfo[] = 'Lugar de Nacimiento: '.$consultation->patient->birth_place;
        }
        if ($consultation->patient->nationality) {
            $additionalInfo[] = 'Nacionalidad: '.$consultation->patient->nationality;
        }
        if ($consultation->patient->civil_status) {
            $additionalInfo[] = 'Estado Civil: '.$consultation->patient->civil_status;
        }
        if ($consultation->patient->occupation) {
            $additionalInfo[] = 'Ocupación: '.$consultation->patient->occupation;
        }
        if (! empty($additionalInfo)) {
            $pdf->MultiCell(170, 5, implode(' | ', $additionalInfo), 0, 'L');
        }
    }

    /**
     * Fill GNP insurance template
     *
     * @return void
     */
    private function fillGnpTemplate(Fpdi $pdf, Consultation $consultation)
    {
        $doctor = $consultation->createdByUser ?? $consultation->doctor;
        $doctorName = $this->buildDoctorName($doctor);
        $insurance = $consultation->patient->insurances->first();

        // Encabezado — Fecha
        $pdf->SetXY(155, 22);
        $pdf->Write(0, $consultation->consulted_at->format('d/m/Y'));

        // Datos del Asegurado
        $pdf->SetXY(45, 50);
        $pdf->Write(0, $consultation->patient->full_name);

        $pdf->SetXY(45, 58);
        $pdf->Write(0, $consultation->patient->age.' anios');

        $pdf->SetXY(120, 58);
        $pdf->Write(0, $consultation->patient->sex === 'M' ? 'Masculino' : 'Femenino');

        if ($insurance) {
            $pdf->SetXY(45, 66);
            $pdf->Write(0, 'Poliza: '.($insurance->policy_number ?? 'N/A'));

            $pdf->SetXY(120, 66);
            $pdf->Write(0, 'Certificado: '.($insurance->certificate_number ?? 'N/A'));
        }

        // Datos del Medico
        $pdf->SetXY(45, 80);
        $pdf->Write(0, $doctorName);

        if (isset($doctor->professional_license) && $doctor->professional_license) {
            $pdf->SetXY(140, 80);
            $pdf->Write(0, 'Cedula: '.$doctor->professional_license);
        }

        if (isset($doctor->specialty) && $doctor->specialty) {
            $pdf->SetXY(45, 88);
            $pdf->Write(0, $doctor->specialty);
        }

        // Motivo de consulta
        $pdf->SetXY(20, 105);
        $pdf->MultiCell(170, 5, 'Motivo: '.($consultation->reason ?? 'N/A'), 0, 'L');

        // Diagnostico
        $diagnosisText = $this->getDiagnosisText($consultation);
        $pdf->SetXY(20, 125);
        $pdf->MultiCell(170, 5, 'Diagnostico: '.$diagnosisText, 0, 'L');

        // Plan de tratamiento
        if ($consultation->plan) {
            $pdf->SetXY(20, 155);
            $pdf->MultiCell(170, 5, 'Tratamiento: '.$consultation->plan, 0, 'L');
        }

        // Signos vitales
        $vitalSigns = $this->getVitalSignsText($consultation);
        if ($vitalSigns) {
            $pdf->SetXY(20, 190);
            $pdf->MultiCell(170, 5, $vitalSigns, 0, 'L');
        }
    }

    /**
     * Fill MetLife insurance template
     *
     * @return void
     */
    private function fillMetlifeTemplate(Fpdi $pdf, Consultation $consultation)
    {
        $doctor = $consultation->createdByUser ?? $consultation->doctor;
        $doctorName = $this->buildDoctorName($doctor);
        $insurance = $consultation->patient->insurances->first();

        // Fecha
        $pdf->SetXY(150, 18);
        $pdf->Write(0, $consultation->consulted_at->format('d/m/Y'));

        // Nombre del paciente
        $pdf->SetXY(35, 48);
        $pdf->Write(0, $consultation->patient->full_name);

        // Edad y Sexo
        $pdf->SetXY(35, 56);
        $pdf->Write(0, $consultation->patient->age.' anios');
        $pdf->SetXY(110, 56);
        $pdf->Write(0, $consultation->patient->sex === 'M' ? 'Masculino' : 'Femenino');

        // Datos del seguro
        if ($insurance) {
            $pdf->SetXY(35, 64);
            $pdf->Write(0, 'Poliza: '.($insurance->policy_number ?? 'N/A'));
            $pdf->SetXY(120, 64);
            $pdf->Write(0, 'Plan: '.($insurance->plan_type ?? 'N/A'));
        }

        // Datos del medico
        $pdf->SetXY(35, 78);
        $pdf->Write(0, $doctorName);

        if (isset($doctor->professional_license) && $doctor->professional_license) {
            $pdf->SetXY(130, 78);
            $pdf->Write(0, 'Cedula: '.$doctor->professional_license);
        }

        if (isset($doctor->rfc) && $doctor->rfc) {
            $pdf->SetXY(35, 86);
            $pdf->Write(0, 'RFC: '.$doctor->rfc);
        }

        if (isset($doctor->specialty) && $doctor->specialty) {
            $pdf->SetXY(110, 86);
            $pdf->Write(0, $doctor->specialty);
        }

        // Motivo de consulta
        $pdf->SetXY(20, 100);
        $pdf->MultiCell(170, 5, $consultation->reason ?? 'N/A', 0, 'L');

        // Diagnostico
        $diagnosisText = $this->getDiagnosisText($consultation);
        $pdf->SetXY(20, 125);
        $pdf->MultiCell(170, 5, $diagnosisText, 0, 'L');

        // Plan
        if ($consultation->plan) {
            $pdf->SetXY(20, 155);
            $pdf->MultiCell(170, 5, $consultation->plan, 0, 'L');
        }

        // Signos vitales
        $vitalSigns = $this->getVitalSignsText($consultation);
        if ($vitalSigns) {
            $pdf->SetXY(20, 195);
            $pdf->MultiCell(170, 5, $vitalSigns, 0, 'L');
        }

        // Informacion adicional del paciente
        $this->fillPatientAdditionalInfo($pdf, $consultation, 220);
    }

    /**
     * Fill Seguros Monterrey template
     *
     * @return void
     */
    private function fillMonterreyTemplate(Fpdi $pdf, Consultation $consultation)
    {
        $doctor = $consultation->createdByUser ?? $consultation->doctor;
        $doctorName = $this->buildDoctorName($doctor);
        $insurance = $consultation->patient->insurances->first();

        // Fecha
        $pdf->SetXY(148, 20);
        $pdf->Write(0, $consultation->consulted_at->format('d/m/Y'));

        // Paciente
        $pdf->SetXY(42, 52);
        $pdf->Write(0, $consultation->patient->full_name);

        $pdf->SetXY(42, 60);
        $pdf->Write(0, $consultation->patient->age.' anios');

        $pdf->SetXY(115, 60);
        $pdf->Write(0, $consultation->patient->sex === 'M' ? 'Masculino' : 'Femenino');

        // Datos del seguro
        if ($insurance) {
            $pdf->SetXY(42, 70);
            $pdf->Write(0, 'Poliza: '.($insurance->policy_number ?? 'N/A'));

            $pdf->SetXY(120, 70);
            $pdf->Write(0, 'Certificado: '.($insurance->certificate_number ?? 'N/A'));

            if ($insurance->plan_type) {
                $pdf->SetXY(42, 78);
                $pdf->Write(0, 'Plan: '.$insurance->plan_type);
            }
        }

        // Medico
        $pdf->SetXY(42, 90);
        $pdf->Write(0, $doctorName);

        if (isset($doctor->professional_license) && $doctor->professional_license) {
            $pdf->SetXY(130, 90);
            $pdf->Write(0, 'Cedula: '.$doctor->professional_license);
        }

        if (isset($doctor->specialty) && $doctor->specialty) {
            $pdf->SetXY(42, 98);
            $pdf->Write(0, $doctor->specialty);
        }

        // Motivo de consulta
        $pdf->SetXY(20, 115);
        $pdf->MultiCell(170, 5, 'Motivo de consulta: '.($consultation->reason ?? 'N/A'), 0, 'L');

        // Diagnostico
        $diagnosisText = $this->getDiagnosisText($consultation);
        $pdf->SetXY(20, 140);
        $pdf->MultiCell(170, 5, 'Diagnostico: '.$diagnosisText, 0, 'L');

        // Tratamiento
        if ($consultation->plan) {
            $pdf->SetXY(20, 170);
            $pdf->MultiCell(170, 5, 'Tratamiento: '.$consultation->plan, 0, 'L');
        }

        // Signos vitales
        $vitalSigns = $this->getVitalSignsText($consultation);
        if ($vitalSigns) {
            $pdf->SetXY(20, 205);
            $pdf->MultiCell(170, 5, $vitalSigns, 0, 'L');
        }
    }

    /**
     * Fill Qualitas insurance template
     *
     * @return void
     */
    private function fillQualitasTemplate(Fpdi $pdf, Consultation $consultation)
    {
        $doctor = $consultation->createdByUser ?? $consultation->doctor;
        $doctorName = $this->buildDoctorName($doctor);
        $insurance = $consultation->patient->insurances->first();

        // Fecha
        $pdf->SetXY(155, 20);
        $pdf->Write(0, $consultation->consulted_at->format('d/m/Y'));

        // Datos del paciente
        $pdf->SetXY(40, 50);
        $pdf->Write(0, $consultation->patient->full_name);

        $pdf->SetXY(40, 58);
        $pdf->Write(0, $consultation->patient->age.' anios');

        $pdf->SetXY(120, 58);
        $pdf->Write(0, $consultation->patient->sex === 'M' ? 'Masculino' : 'Femenino');

        // Poliza
        if ($insurance) {
            $pdf->SetXY(40, 68);
            $pdf->Write(0, 'Poliza: '.($insurance->policy_number ?? 'N/A'));

            $pdf->SetXY(120, 68);
            $pdf->Write(0, 'Certificado: '.($insurance->certificate_number ?? 'N/A'));
        }

        // Medico tratante
        $pdf->SetXY(40, 82);
        $pdf->Write(0, $doctorName);

        if (isset($doctor->professional_license) && $doctor->professional_license) {
            $pdf->SetXY(135, 82);
            $pdf->Write(0, 'Cedula: '.$doctor->professional_license);
        }

        if (isset($doctor->specialty) && $doctor->specialty) {
            $pdf->SetXY(40, 90);
            $pdf->Write(0, 'Especialidad: '.$doctor->specialty);
        }

        // Motivo de consulta
        $pdf->SetXY(20, 108);
        $pdf->MultiCell(170, 5, 'Motivo: '.($consultation->reason ?? 'N/A'), 0, 'L');

        // Diagnostico
        $diagnosisText = $this->getDiagnosisText($consultation);
        $pdf->SetXY(20, 130);
        $pdf->MultiCell(170, 5, 'Diagnostico: '.$diagnosisText, 0, 'L');

        // Plan
        if ($consultation->plan) {
            $pdf->SetXY(20, 160);
            $pdf->MultiCell(170, 5, 'Tratamiento: '.$consultation->plan, 0, 'L');
        }

        // Signos vitales
        $vitalSigns = $this->getVitalSignsText($consultation);
        if ($vitalSigns) {
            $pdf->SetXY(20, 195);
            $pdf->MultiCell(170, 5, $vitalSigns, 0, 'L');
        }
    }

    /**
     * Fill Banorte insurance template
     *
     * @return void
     */
    private function fillBanorteTemplate(Fpdi $pdf, Consultation $consultation)
    {
        $doctor = $consultation->createdByUser ?? $consultation->doctor;
        $doctorName = $this->buildDoctorName($doctor);
        $insurance = $consultation->patient->insurances->first();

        // Fecha
        $pdf->SetXY(152, 22);
        $pdf->Write(0, $consultation->consulted_at->format('d/m/Y'));

        // Paciente
        $pdf->SetXY(38, 50);
        $pdf->Write(0, $consultation->patient->full_name);

        $pdf->SetXY(38, 60);
        $pdf->Write(0, 'Edad: '.$consultation->patient->age.' anios');

        $pdf->SetXY(115, 60);
        $pdf->Write(0, 'Sexo: '.($consultation->patient->sex === 'M' ? 'Masculino' : 'Femenino'));

        // Seguro
        if ($insurance) {
            $pdf->SetXY(38, 70);
            $pdf->Write(0, 'No. Poliza: '.($insurance->policy_number ?? 'N/A'));

            $pdf->SetXY(120, 70);
            $pdf->Write(0, 'Certificado: '.($insurance->certificate_number ?? 'N/A'));

            if ($insurance->plan_type) {
                $pdf->SetXY(38, 78);
                $pdf->Write(0, 'Tipo de Plan: '.$insurance->plan_type);
            }
        }

        // Medico
        $pdf->SetXY(38, 90);
        $pdf->Write(0, 'Dr(a). '.$doctorName);

        if (isset($doctor->professional_license) && $doctor->professional_license) {
            $pdf->SetXY(130, 90);
            $pdf->Write(0, 'Cedula: '.$doctor->professional_license);
        }

        if (isset($doctor->rfc) && $doctor->rfc) {
            $pdf->SetXY(38, 98);
            $pdf->Write(0, 'RFC: '.$doctor->rfc);
        }

        if (isset($doctor->specialty) && $doctor->specialty) {
            $pdf->SetXY(115, 98);
            $pdf->Write(0, $doctor->specialty);
        }

        // Motivo de consulta
        $pdf->SetXY(20, 115);
        $pdf->MultiCell(170, 5, 'Motivo de consulta: '.($consultation->reason ?? 'N/A'), 0, 'L');

        // Diagnostico
        $diagnosisText = $this->getDiagnosisText($consultation);
        $pdf->SetXY(20, 138);
        $pdf->MultiCell(170, 5, 'Diagnostico: '.$diagnosisText, 0, 'L');

        // Plan
        if ($consultation->plan) {
            $pdf->SetXY(20, 168);
            $pdf->MultiCell(170, 5, 'Plan de tratamiento: '.$consultation->plan, 0, 'L');
        }

        // Signos vitales
        $vitalSigns = $this->getVitalSignsText($consultation);
        if ($vitalSigns) {
            $pdf->SetXY(20, 200);
            $pdf->MultiCell(170, 5, $vitalSigns, 0, 'L');
        }

        // Informacion adicional
        $this->fillPatientAdditionalInfo($pdf, $consultation, 230);
    }

    /**
     * Generic template filler - basic information overlay
     *
     * @return void
     */
    private function fillGenericTemplate(Fpdi $pdf, Consultation $consultation)
    {
        // This is a fallback for templates without specific mappings
        // Places basic info in common positions

        $pdf->SetXY(20, 30);
        $pdf->Write(0, 'Paciente: '.($consultation->patient->full_name ?? 'N/A'));

        $pdf->SetXY(20, 40);
        $pdf->Write(0, 'Fecha: '.$consultation->consulted_at->format('d/m/Y'));

        $pdf->SetXY(20, 50);
        // Get doctor from either doctor relationship or createdByUser
        $doctor = $consultation->doctor ?? $consultation->createdByUser;
        $doctorName = $doctor ? ($doctor->full_name ?? $doctor->name ?? 'N/A') : 'N/A';
        $pdf->Write(0, 'Médico: '.$doctorName);

        $pdf->SetXY(20, 70);
        $pdf->MultiCell(170, 5, 'Diagnóstico: '.$this->getDiagnosisText($consultation), 0, 'L');
    }

    /**
     * Get formatted diagnosis text
     */
    private function getDiagnosisText(Consultation $consultation): string
    {
        $diagnoses = [];

        foreach ($consultation->diagnoses as $diagnosis) {
            $diagnoses[] = $diagnosis->code_system === 'custom'
                ? $diagnosis->description
                : $diagnosis->code.' - '.$diagnosis->description;
        }

        return ! empty($diagnoses) ? implode('; ', $diagnoses) : 'Sin diagnóstico registrado';
    }

    /**
     * Build full doctor name from user model
     */
    private function buildDoctorName($doctor): string
    {
        if (! $doctor) {
            return 'N/A';
        }

        $name = $doctor->name ?? '';
        if (isset($doctor->last_name_paternal)) {
            $name = trim($doctor->name.' '.$doctor->last_name_paternal.' '.($doctor->last_name_maternal ?? ''));
        }

        return $name ?: 'N/A';
    }

    /**
     * Fill patient additional information at a given Y position
     */
    private function fillPatientAdditionalInfo(Fpdi $pdf, Consultation $consultation, float $yPosition): void
    {
        $additionalInfo = [];
        if ($consultation->patient->birth_place) {
            $additionalInfo[] = 'Lugar de Nacimiento: '.$consultation->patient->birth_place;
        }
        if ($consultation->patient->nationality) {
            $additionalInfo[] = 'Nacionalidad: '.$consultation->patient->nationality;
        }
        if ($consultation->patient->civil_status) {
            $additionalInfo[] = 'Estado Civil: '.$consultation->patient->civil_status;
        }
        if ($consultation->patient->occupation) {
            $additionalInfo[] = 'Ocupacion: '.$consultation->patient->occupation;
        }
        if (! empty($additionalInfo)) {
            $pdf->SetXY(20, $yPosition);
            $pdf->MultiCell(170, 5, implode(' | ', $additionalInfo), 0, 'L');
        }
    }

    /**
     * Get formatted vital signs text
     */
    private function getVitalSignsText(Consultation $consultation): string
    {
        $vitals = [];

        if ($consultation->pulse) {
            $vitals[] = "FC: {$consultation->pulse} lpm";
        }

        if ($consultation->bp_systolic && $consultation->bp_diastolic) {
            $vitals[] = "TA: {$consultation->bp_systolic}/{$consultation->bp_diastolic} mmHg";
        }

        if ($consultation->respiratory_rate) {
            $vitals[] = "FR: {$consultation->respiratory_rate} rpm";
        }

        if ($consultation->temperature_c) {
            $vitals[] = "Temp: {$consultation->temperature_c}°C";
        }

        if ($consultation->oxygen_saturation) {
            $vitals[] = "SpO2: {$consultation->oxygen_saturation}%";
        }

        if ($consultation->weight_kg) {
            $vitals[] = "Peso: {$consultation->weight_kg} kg";
        }

        if ($consultation->height_m) {
            $vitals[] = "Talla: {$consultation->height_m} m";
        }

        if ($consultation->bmi) {
            $vitals[] = "IMC: {$consultation->bmi}";
        }

        return ! empty($vitals) ? 'Signos Vitales: '.implode(', ', $vitals) : '';
    }
}
