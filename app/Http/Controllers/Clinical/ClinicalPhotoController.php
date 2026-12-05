<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\ConsultationImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ClinicalPhotoController extends Controller
{
    /**
     * Store a newly created clinical image.
     */
    public function store(Request $request, Consultation $consultation): JsonResponse
    {
        // H10 (2026-11-28): la consulta es del establecimiento actual (el alcance global no lo filtra para Administrador).
        $this->ensureCurrentOrganization($consultation);
        // H5 (2026-11-28): suben el autor, el titular y su equipo o el Administrador con «subir fotos clinicas».
        $this->authorize('uploadMedia', $consultation);

        // Qué se hizo y sobre qué consulta, sin contenido clínico: ni el texto de las notas ni el nombre original del
        // archivo, que suele llevar el nombre del paciente (defecto del 2026-11-29). La nota se guarda en la foto.
        \Illuminate\Support\Facades\Log::info('Image upload attempted', [
            'consultation_id' => $consultation->id,
            'user_id' => auth()->id(),
            'has_file' => $request->hasFile('image'),
            'file_size' => $request->hasFile('image') ? $request->file('image')->getSize() : null,
            'file_type' => $request->hasFile('image') ? $request->file('image')->getMimeType() : null,
            'has_notes' => $request->filled('notes'),
        ]);

        $validator = Validator::make($request->all(), [
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'], // Max 10MB
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            \Illuminate\Support\Facades\Log::warning('Image upload validation failed', $validator->errors()->toArray());
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
                'message' => 'El archivo no es una imagen válida o excede los 10MB.'
            ], 422);
        }

        try {
            $file = $request->file('image');
            $patientId = $consultation->patient_id;

            // Generate unique filename
            $filename = time().'_'.uniqid().'.'.$file->getClientOriginalExtension();

            // Store in clinical_photos/{patient_id} directory
            $path = $file->storeAs(
                "clinical_photos/{$patientId}",
                $filename,
                'public'
            );

            // Create database record
            $image = ConsultationImage::create([
                'consultation_id' => $consultation->id,
                'path' => $path,
                'notes' => $request->input('notes'),
            ]);

            ClinicalAuditLogger::log('consultation_image.created', $image, $request, [
                'paciente_id' => (int) $patientId,
                'consulta_id' => (int) $consultation->id,
            ]);

            // Load the consultation relationship for the response
            $image->load('consultation');

            return response()->json([
                'success' => true,
                'image' => [
                    'id' => $image->id,
                    'path' => $image->path,
                    'url' => $image->url,
                    'thumbnail_url' => $image->thumbnail_url,
                    'notes' => $image->notes,
                    'created_at' => $image->created_at->toISOString(),
                    'consultation' => [
                        'id' => $image->consultation->id,
                        'consulted_at' => $image->consultation->consulted_at,
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al guardar la imagen: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified clinical image.
     */
    public function destroy(Consultation $consultation, ConsultationImage $image): JsonResponse
    {
        // H5 (2026-11-28): borra fotos de la consulta su autor o el médico titular. Que el borrado sea físico (archivo y
        // fila) no se cambia aquí: lo decide el dueño (retención NOM-004).
        $this->ensureCurrentOrganization($consultation); // H10
        $this->authorize('deleteMedia', $consultation);

        // Ensure the image belongs to this consultation
        if ($image->consultation_id !== $consultation->id) {
            return response()->json([
                'success' => false,
                'message' => 'La imagen no pertenece a esta consulta.',
            ], 403);
        }

        try {
            // Delete the file from storage
            if (Storage::disk('public')->exists($image->path)) {
                Storage::disk('public')->delete($image->path);
            }

            // Delete the database record
            $image->delete();
            ClinicalAuditLogger::log('consultation_image.deleted', $image, request(), [
                'paciente_id' => (int) $consultation->patient_id,
                'consulta_id' => (int) $consultation->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Imagen eliminada correctamente.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar la imagen: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all images for a consultation.
     */
    public function index(Consultation $consultation): JsonResponse
    {
        // H8 y H10 (2026-11-28): establecimiento actual y paciente visible (no había ninguna de las dos).
        abort_unless(auth()->user()->can('readRecord', $consultation), 404);
        PatientAccessLogger::log((int) $consultation->patient_id, 'view_consultation_photos', request());

        $images = $consultation->images()
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($image) {
                return [
                    'id' => $image->id,
                    'path' => $image->path,
                    'url' => $image->url,
                    'thumbnail_url' => $image->thumbnail_url,
                    'notes' => $image->notes,
                    'created_at' => $image->created_at->toISOString(),
                ];
            });

        return response()->json([
            'success' => true,
            'images' => $images,
        ]);
    }

    /**
     * H10 (2026-11-28): DoctorPatientScope deja pasar a Administrador sin filtro de establecimiento, así que la
     * consulta de la URL se compara con el establecimiento actual del usuario.
     */
    private function ensureCurrentOrganization(Consultation $consultation): void
    {
        abort_unless((int) $consultation->organization_id === (int) auth()->user()?->current_organization_id, 404);
    }
}
