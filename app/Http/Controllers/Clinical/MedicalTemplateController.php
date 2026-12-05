<?php

namespace App\Http\Controllers\Clinical;

use App\Models\MedicalTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicalTemplateController extends ClinicalBaseController
{
    /**
     * Display a listing of the user's templates.
     */
    public function index(Request $request): JsonResponse
    {
        $templates = MedicalTemplate::query()
            ->where('user_id', auth()->id())
            ->when($request->type, function ($query, $type) {
                $query->where('type', $type);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'content', 'type']);

        return response()->json($templates);
    }

    /**
     * Store a newly created template.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'content' => 'required|string',
            'type' => 'required|in:Laboratorio,Gabinete,Internamiento,Otro',
        ]);

        $template = MedicalTemplate::create([
            'user_id' => auth()->id(),
            ...$validated,
        ]);

        return response()->json([
            'message' => 'Plantilla guardada exitosamente',
            'template' => $template,
        ], 201);
    }

    /**
     * Update the specified template.
     */
    public function update(Request $request, MedicalTemplate $template): JsonResponse
    {
        if ($template->user_id !== auth()->id()) {
            return response()->json(['message' => 'No autorizado para editar esta plantilla'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'content' => 'sometimes|string',
            'type' => 'sometimes|in:Laboratorio,Gabinete,Internamiento,Otro',
        ]);

        $template->update($validated);

        return response()->json([
            'message' => 'Plantilla actualizada exitosamente',
            'template' => $template,
        ]);
    }

    /**
     * Remove the specified template.
     */
    public function destroy(MedicalTemplate $template): JsonResponse
    {
        // Ensure the user owns this template
        if ($template->user_id !== auth()->id()) {
            return response()->json([
                'message' => 'No autorizado para eliminar esta plantilla',
            ], 403);
        }

        $template->delete();

        return response()->json([
            'message' => 'Plantilla eliminada exitosamente',
        ]);
    }
}
