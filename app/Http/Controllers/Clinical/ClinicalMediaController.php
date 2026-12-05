<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Models\ClinicalMedia;
use App\Models\Consultation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClinicalMediaController extends ClinicalBaseController
{
    /**
     * GET /consultations/{consultation}/media
     */
    public function index(Consultation $consultation): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        // H8 (2026-11-28): paciente visible para quien lee, además del establecimiento.
        abort_unless(auth()->user()->can('readRecord', $consultation), 404);
        PatientAccessLogger::log((int) $consultation->patient_id, 'view_clinical_media', request());

        $media = $consultation->clinicalMedia()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ClinicalMedia $m) => array_merge($m->toArray(), ['url' => $m->url]));

        return response()->json($media);
    }

    /**
     * POST /consultations/{consultation}/media
     */
    public function store(Request $request, Consultation $consultation): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        // H5 (2026-11-28): suben el autor, el titular y su equipo o el Administrador con «subir fotos clinicas».
        $this->authorize('uploadMedia', $consultation);

        $request->validate([
            'file' => ['required', 'file', 'max:20480'], // 20MB
            'media_type' => ['nullable', 'in:photo,document,ecg,other'],
            'context' => ['nullable', 'in:before,after,baseline,followup,evidence,unknown'],
            'specialty_code' => ['nullable', 'string', 'max:50'],
            'body_region' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string'],
            'taken_at' => ['nullable', 'date'],
        ]);

        $file = $request->file('file');
        $disk = 'public';
        $path = $file->store("clinical_media/{$consultation->patient_id}", $disk);

        $media = ClinicalMedia::create([
            'patient_id' => $consultation->patient_id,
            'consultation_id' => $consultation->id,
            'specialty_code' => $request->input('specialty_code', $consultation->specialty_code),
            'media_type' => $request->input('media_type', 'photo'),
            'context' => $request->input('context', 'unknown'),
            'body_region' => $request->input('body_region'),
            'notes' => $request->input('notes'),
            'disk' => $disk,
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'taken_at' => $request->input('taken_at'),
            'created_by_user_id' => auth()->id(),
        ]);
        ClinicalAuditLogger::log('clinical_media.created', $media, $request, [
            'paciente_id' => (int) $consultation->patient_id,
            'consulta_id' => (int) $consultation->id,
        ]);

        return response()->json(array_merge($media->toArray(), ['url' => $media->url]), 201);
    }
}
