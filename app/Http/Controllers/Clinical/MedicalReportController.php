<?php

namespace App\Http\Controllers\Clinical;

use App\Models\Consultation;
use App\Models\MedicalReport;
use App\Models\PrescriptionTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class MedicalReportController extends ClinicalBaseController
{
    /**
     * Store medical report data and generate PDF
     */
    public function store(Request $request, Consultation $consultation)
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        // H8 (2026-11-28): paciente visible para quien genera el informe, además del establecimiento.
        abort_unless($request->user()->can('readRecord', $consultation), 404);

        $validated = $request->validate([
            'template_id' => 'required|exists:prescription_templates,id',
            'policy_number' => 'nullable|string|max:255',
            'claim_id' => 'nullable|string|max:255',
            'accident_date' => 'nullable|date',
            'additional_observations' => 'nullable|string',
        ]);

        // Verify template belongs to user and is insurance_report type
        $template = PrescriptionTemplate::where('id', $validated['template_id'])
            ->where('user_id', auth()->id())
            ->where('type', 'insurance_report')
            ->firstOrFail();

        // Prepare external data
        $externalData = [
            'policy_number' => $validated['policy_number'] ?? null,
            'claim_id' => $validated['claim_id'] ?? null,
            'accident_date' => $validated['accident_date'] ?? null,
            'additional_observations' => $validated['additional_observations'] ?? null,
        ];

        // Create medical report record
        $report = MedicalReport::create([
            'consultation_id' => $consultation->id,
            'template_id' => $template->id,
            'external_data' => $externalData,
            'generated_at' => now(),
        ]);

        // Generate PDF
        return $this->generatePdf($report, $request->boolean('with_background', true));
    }

    /**
     * Regenerate PDF from existing medical report
     */
    public function regenerate(MedicalReport $report, Request $request)
    {
        $orgId = $this->currentOrganizationId();
        $consultation = $report->consultation;
        abort_unless($consultation && (int) $consultation->organization_id === $orgId, 404);
        abort_unless($request->user()->can('readRecord', $consultation), 404); // H8

        return $this->generatePdf($report, $request->boolean('with_background', true));
    }

    /**
     * Generate PDF with unified data
     */
    private function generatePdf(MedicalReport $report, bool $withBackground = true)
    {
        // Load all necessary relationships
        $report->load([
            'consultation.patient:id,first_name,paternal_last_name,maternal_last_name,sex,birth_date',
            'consultation.doctor:id,first_name,paternal_last_name,maternal_last_name,professional_license,specialty,logo_path,signature_path,institution',
            'consultation.diagnoses',
            'consultation.prescriptions',
            'template',
        ]);

        $consultation = $report->consultation;
        $patient = $consultation->patient;

        $age = $patient?->age;

        // Get authenticated user (doctor) with all profile fields
        $authDoctor = auth()->user();

        // Unified data object (LA GRAN FUSIÓN)
        $data = (object) [
            // Clinical data from consultation
            'clinical' => $consultation,

            // Patient demographic data
            'patient' => $patient,
            'age' => $age,

            // Doctor/User legal data
            'doctor' => $authDoctor,

            // External/Bureaucratic data (insurance-specific)
            'report' => (object) $report->external_data,

            // Template configuration
            'template' => $report->template,
            'withBackground' => $withBackground,
        ];

        // Generate PDF using the unified template
        $pdf = Pdf::loadView('clinical.pdf.medical_report_template', [
            'consultation' => $consultation,
            'patient' => $patient,
            'doctor' => $authDoctor,
            'age' => $age,
            'template' => $report->template,
            'withBackground' => $withBackground,
            'reportData' => $report->external_data,
        ]);

        return $pdf->stream('informe-medico-'.$consultation->id.'-'.$report->id.'.pdf');
    }

    /**
     * Get list of medical reports for a consultation
     */
    public function index(Consultation $consultation)
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        abort_unless(auth()->user()->can('readRecord', $consultation), 404); // H14: mismo piso que H8

        $reports = MedicalReport::where('consultation_id', $consultation->id)
            ->with('template:id,name,type')
            ->orderBy('generated_at', 'desc')
            ->get();

        return response()->json($reports);
    }
}
