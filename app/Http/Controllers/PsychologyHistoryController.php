<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Models\Patient;
use App\Models\PsychologyHistory;
use Illuminate\Http\Request;

class PsychologyHistoryController extends Controller
{
    public function store(Request $request, Patient $patient)
    {
        // TODO: Add specific permission check if needed (e.g., 'edit psychology_history')
        // For now relying on route middleware 'can:access-clinical'

        $validated = $request->validate([
            'family_history' => 'nullable|string',
            'medical_history' => 'nullable|string',
            'substance_use' => 'nullable|string',
            'social_history' => 'nullable|string',
        ]);

        $history = PsychologyHistory::updateOrCreate(
            ['patient_id' => $patient->id],
            $validated
        );
        ClinicalAuditLogger::log('psychology_history.saved', $history, $request, [
            'paciente_id' => (int) $patient->id,
            'campos' => array_values(array_diff(array_keys($history->wasRecentlyCreated ? $history->getAttributes() : $history->getChanges()), ['id', 'patient_id', 'created_at', 'updated_at'])),
        ]);

        return back()->with('success', 'Historia psicológica actualizada.');
    }
}
