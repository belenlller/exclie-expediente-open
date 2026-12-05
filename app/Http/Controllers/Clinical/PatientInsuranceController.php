<?php

namespace App\Http\Controllers\Clinical;

use App\Models\Patient;
use App\Models\PatientInsurance;
use Illuminate\Http\Request;

class PatientInsuranceController extends ClinicalBaseController
{
    /**
     * Get all insurances for a patient
     */
    public function index(Patient $patient)
    {
        return response()->json([
            'insurances' => $patient->insurances()->orderBy('is_active', 'desc')->orderBy('created_at', 'desc')->get(),
        ]);
    }

    /**
     * Store a new insurance for a patient
     */
    public function store(Request $request, Patient $patient)
    {
        $validated = $request->validate([
            'insurance_company' => 'required|string|max:255',
            'policy_number' => 'nullable|string|max:255',
            'certificate_number' => 'nullable|string|max:255',
            'plan_type' => 'nullable|string|max:255',
            'effective_date' => 'nullable|date',
            'expiration_date' => 'nullable|date|after_or_equal:effective_date',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $patient->insurances()->create($validated);

        return redirect()->back()->with('success', 'Seguro agregado correctamente');
    }

    /**
     * Update an existing insurance
     */
    public function update(Request $request, Patient $patient, PatientInsurance $insurance)
    {
        // Ensure the insurance belongs to the patient
        if ($insurance->patient_id !== $patient->id) {
            abort(403, 'Unauthorized');
        }

        $validated = $request->validate([
            'insurance_company' => 'required|string|max:255',
            'policy_number' => 'nullable|string|max:255',
            'certificate_number' => 'nullable|string|max:255',
            'plan_type' => 'nullable|string|max:255',
            'effective_date' => 'nullable|date',
            'expiration_date' => 'nullable|date|after_or_equal:effective_date',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $insurance->update($validated);

        return redirect()->back()->with('success', 'Seguro actualizado correctamente');
    }

    /**
     * Delete an insurance
     */
    public function destroy(Patient $patient, PatientInsurance $insurance)
    {
        // Ensure the insurance belongs to the patient
        if ($insurance->patient_id !== $patient->id) {
            abort(403, 'Unauthorized');
        }

        $insurance->delete();

        return redirect()->back()->with('success', 'Seguro eliminado correctamente');
    }
}
