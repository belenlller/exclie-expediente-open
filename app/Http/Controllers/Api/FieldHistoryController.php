<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DoctorFieldHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldHistoryController extends Controller
{
    /**
     * Get field suggestions for autocomplete
     */
    public function suggestions(Request $request): JsonResponse
    {
        $request->validate([
            'field_name' => 'required|string|in:visit_kind,reason,prescription_dosage,prescription_frequency,prescription_duration,prescription_notes,vaccine_name',
            'limit' => 'nullable|integer|min:1|max:20',
        ]);

        $user = $request->user();
        $organizationId = $user->current_organization_id;
        $fieldName = $request->input('field_name');
        $limit = $request->input('limit', 10);

        $suggestions = DoctorFieldHistory::getSuggestions(
            $user->id,
            $organizationId,
            $fieldName,
            $limit
        );

        return response()->json([
            'suggestions' => $suggestions,
            'field_name' => $fieldName,
        ]);
    }
}
