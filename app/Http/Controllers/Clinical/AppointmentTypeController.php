<?php

namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use App\Models\AppointmentType;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

class AppointmentTypeController extends Controller
{
    use AuthorizesRequests;

    /**
     * Get all appointment types for the authenticated user
     */
    public function index(Request $request)
    {
        $types = AppointmentType::forUser($request->user()->id)
            ->ordered()
            ->get();

        return response()->json($types);
    }

    /**
     * Store a new appointment type
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'color' => 'required|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'duration' => 'nullable|integer|min:5|max:480',
            'order' => 'nullable|integer',
        ]);

        $validated['user_id'] = $request->user()->id;
        $validated['duration'] = $validated['duration'] ?? 30;

        // If no order specified, put it at the end
        if (! isset($validated['order'])) {
            $maxOrder = AppointmentType::forUser($request->user()->id)->max('order') ?? 0;
            $validated['order'] = $maxOrder + 1;
        }

        $type = AppointmentType::create($validated);

        return response()->json([
            'message' => 'Tipo de cita creado exitosamente',
            'type' => $type,
        ], 201);
    }

    /**
     * Update an appointment type
     */
    public function update(Request $request, AppointmentType $appointmentType)
    {
        // Verify ownership
        if ($appointmentType->user_id !== $request->user()->id) {
            abort(403, 'No autorizado');
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'color' => 'sometimes|required|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'duration' => 'sometimes|nullable|integer|min:5|max:480',
            'order' => 'sometimes|nullable|integer',
        ]);

        $appointmentType->update($validated);

        return response()->json([
            'message' => 'Tipo de cita actualizado exitosamente',
            'type' => $appointmentType,
        ]);
    }

    /**
     * Delete an appointment type
     */
    public function destroy(Request $request, AppointmentType $appointmentType)
    {
        // Verify ownership
        if ($appointmentType->user_id !== $request->user()->id) {
            abort(403, 'No autorizado');
        }

        // Check if there are appointments using this type
        if ($appointmentType->appointments()->count() > 0) {
            return response()->json([
                'message' => 'No se puede eliminar este tipo porque tiene citas asociadas',
            ], 422);
        }

        $appointmentType->delete();

        return response()->json([
            'message' => 'Tipo de cita eliminado exitosamente',
        ]);
    }

    /**
     * Reorder appointment types
     */
    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'types' => 'required|array',
            'types.*.id' => 'required|exists:appointment_types,id',
            'types.*.order' => 'required|integer',
        ]);

        foreach ($validated['types'] as $typeData) {
            $type = AppointmentType::find($typeData['id']);

            // Verify ownership
            if ($type->user_id !== $request->user()->id) {
                continue;
            }

            $type->update(['order' => $typeData['order']]);
        }

        return response()->json([
            'message' => 'Orden actualizado exitosamente',
        ]);
    }
}
