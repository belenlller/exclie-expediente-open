<?php

namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\Request;

class TaxProfileController extends Controller
{
    /**
     * Get tax profile for a patient
     */
    public function index(Patient $patient)
    {
        $taxProfile = $patient->taxProfiles()->latest()->first();

        return response()->json([
            'taxProfile' => $taxProfile,
        ]);
    }

    /**
     * Store or update tax profile for a patient
     */
    public function store(Patient $patient, Request $request)
    {
        $validated = $request->validate([
            'tax_id' => 'required|string|max:13',
            'legal_name' => 'required|string|max:255',
            'tax_regimen' => 'required|string|max:10',
            'zip_code' => 'required|string|max:5',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string',
        ]);

        // Update or create tax profile
        $taxProfile = $patient->taxProfiles()->updateOrCreate(
            ['patient_id' => $patient->id],
            $validated
        );

        return response()->json([
            'message' => 'Datos fiscales guardados exitosamente',
            'taxProfile' => $taxProfile,
        ], 201);
    }
}
