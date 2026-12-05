<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\InsuranceTemplate;
use App\Models\InsuranceFieldMap;
use App\Models\InsuranceFormatTransform;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;

class InsuranceTemplateController extends Controller
{
    public function index()
    {
        $templates = InsuranceTemplate::orderBy('is_active', 'desc')->orderBy('name')->get();

        return Inertia::render('V2/Admin/InsuranceTemplates/Index', [
            'templates' => $templates,
        ]);
    }

    public function show(InsuranceTemplate $template)
    {
        $template->load('fieldMaps');
        $transforms = InsuranceFormatTransform::orderBy('name')->get();

        $clinicalFields = [
            'patient.full_name', 'patient.first_name', 'patient.last_name', 'patient.paternal_last_name', 'patient.maternal_last_name', 'patient.birth_date', 'patient.age', 'patient.sex', 'patient.curp', 'patient.phone', 'patient.email', 'patient.address', 'patient.blood_type',
            'doctor.full_name', 'doctor.specialty', 'doctor.license', 'doctor.phone', 'doctor.email', 'doctor.address', 'doctor.rfc',
            'consultation.date', 'consultation.chief_complaint', 'consultation.symptoms', 'consultation.physical_exam', 'consultation.diagnosis_code', 'consultation.diagnosis_description', 'consultation.treatment', 'consultation.prognosis', 'consultation.notes',
            'vitals.weight', 'vitals.height', 'vitals.bmi', 'vitals.blood_pressure', 'vitals.heart_rate', 'vitals.respiratory_rate', 'vitals.temperature', 'vitals.spo2', 'vitals.glucose',
            'insurance.policy_number', 'insurance.certificate', 'insurance.company',
            'history.pathological', 'history.non_pathological', 'history.hereditary', 'history.allergies', 'history.medications', 'history.surgical', 'history.obstetric',
            'hospital.name', 'hospital.admission_date', 'hospital.discharge_date', 'hospital.stay_type',
            'other.date_today', 'other.signature_doctor', 'other.signature_patient', 'other.observations',
            '_skip',
        ];

        return Inertia::render('V2/Admin/InsuranceTemplates/Show', [
            'template' => $template,
            'fieldMaps' => $template->fieldMaps,
            'transforms' => $transforms,
            'clinicalFields' => $clinicalFields,
        ]);
    }

    public function updateFieldMap(Request $request, InsuranceFieldMap $fieldMap)
    {
        $validated = $request->validate([
            'clinical_field' => 'nullable|string',
            'format_rule' => 'nullable|string',
            'transform' => 'nullable|string',
            'default_value' => 'nullable|string',
            'is_verified' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $fieldMap->update($validated);
        $fieldMap->template->recalculateCounts();

        return response()->json([
            'success' => true,
            'fieldMap' => $fieldMap->fresh(),
        ]);
    }

    public function runAutoMap(InsuranceTemplate $template)
    {
        Artisan::call('insurance:auto-map', ['template' => $template->slug]);
        $output = Artisan::output();

        return response()->json([
            'success' => true,
            'output' => $output,
            'template' => $template->fresh(),
        ]);
    }

    public function preview(InsuranceTemplate $template, int $consultation)
    {
        return response()->json([
            'success' => false,
            'message' => 'Preview no implementado aún.',
        ]);
    }

    public function toggleActive(InsuranceTemplate $template)
    {
        $template->update(['is_active' => ! $template->is_active]);

        return response()->json([
            'success' => true,
            'is_active' => $template->is_active,
        ]);
    }

    public function servePdf(InsuranceTemplate $template)
    {
        if (! $template->pdf_filename) {
            abort(404, 'Este template no tiene PDF asociado.');
        }

        $path = \App\Domain\Clinical\Services\InformesAseguradoraService::rutaFormato($template->pdf_filename);

        if (! file_exists($path)) {
            abort(404, 'PDF no encontrado.');
        }

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$template->pdf_filename.'"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
