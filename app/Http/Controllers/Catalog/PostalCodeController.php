<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\MxPostalCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostalCodeController extends Controller
{
    /**
     * Search postal codes by code.
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'cp' => 'required|string|size:5',
        ]);

        $postalCode = $request->input('cp');

        $results = MxPostalCode::with(['state', 'municipality'])
            ->where('postal_code', $postalCode)
            ->get()
            ->map(function ($item) {
                return [
                    'postal_code' => $item->postal_code,
                    'settlement' => $item->settlement,
                    'settlement_type' => $item->settlement_type,
                    'municipality' => $item->municipality?->name,
                    'municipality_id' => $item->municipality_id,
                    'state' => $item->state?->name,
                    'state_id' => $item->state_id,
                    'city' => $item->city,
                    'zone_type' => $item->zone_type,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $results,
            'count' => $results->count(),
        ]);
    }

    /**
     * Get all settlements for a postal code.
     */
    public function getByPostalCode(string $postalCode): JsonResponse
    {
        if (! preg_match('/^\d{5}$/', $postalCode)) {
            return response()->json([
                'success' => false,
                'message' => 'Código postal inválido. Debe tener 5 dígitos.',
            ], 422);
        }

        $results = MxPostalCode::with(['state', 'municipality'])
            ->where('postal_code', $postalCode)
            ->get();

        if ($results->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Código postal no encontrado.',
            ], 404);
        }

        // Get unique state and municipality
        $first = $results->first();

        return response()->json([
            'success' => true,
            'data' => [
                'postal_code' => $postalCode,
                'state' => $first->state?->name,
                'state_id' => $first->state_id,
                'municipality' => $first->municipality?->name,
                'municipality_id' => $first->municipality_id,
                'city' => $first->city,
                'settlements' => $results->map(function ($item) {
                    return [
                        'name' => $item->settlement,
                        'type' => $item->settlement_type,
                        'zone_type' => $item->zone_type,
                    ];
                }),
            ],
        ]);
    }
}
