<?php

namespace App\Http\Controllers\Api;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Controllers\Controller;
use App\Models\ArchivoMedico;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ArchivoMedicoController extends Controller
{
    /**
     * GET /api/pacientes/{patient}/archivos
     *
     * Lists private medical files for a patient (each item includes a signed URL).
     */
    public function indexByPatient(Request $request, Patient $patient)
    {
        $user = $request->user();
        $orgId = (int) ($user?->current_organization_id ?? 0);

        if (! (bool) ($user?->is_admin) && ($orgId <= 0 || (int) $patient->organization_id !== $orgId)) {
            abort(403, 'No tienes permiso para ver archivos de este paciente.');
        }
        PatientAccessLogger::log($patient, 'view_files', $request);

        return response()->json(
            ArchivoMedico::query()
                ->where('paciente_id', (int) $patient->id)
                ->orderByDesc('id')
                ->get()
        );
    }

    /**
     * POST /api/archivos/subir
     *
     * Stores a private medical file in GCS and returns the DB record (incl. signed URL).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'paciente_id' => ['required', 'integer', 'exists:patients,id'],
            'consulta_id' => ['nullable', 'integer', 'exists:consultations,id'],
            'tipo' => ['required', 'string', 'in:audio_consulta,resultado_laboratorio,imagen_rx,otro'],
            'archivo' => [
                'required',
                'file',
                // 20MB max (KB).
                'max:20480',
                // Allow: images, PDFs, and common audio formats.
                'mimetypes:application/pdf,image/jpeg,image/png,audio/mpeg,audio/mp4,audio/wav,audio/ogg,audio/webm',
            ],
        ]);

        $user = $request->user();

        // Access control: ensure the patient belongs to the user's active organization (or admin).
        /** @var Patient $patient */
        $patient = Patient::query()
            ->whereKey($validated['paciente_id'])
            ->firstOrFail();

        $orgId = (int) ($user?->current_organization_id ?? 0);
        if (! (bool) ($user?->is_admin) && ($orgId <= 0 || (int) $patient->organization_id !== $orgId)) {
            abort(403, 'No tienes permiso para subir archivos para este paciente.');
        }

        if (! empty($validated['consulta_id'])) {
            /** @var Consultation $consultation */
            $consultation = Consultation::query()
                ->whereKey($validated['consulta_id'])
                ->firstOrFail();

            if ((int) $consultation->patient_id !== (int) $patient->id) {
                abort(422, 'La consulta no pertenece al paciente indicado.');
            }

            if (! (bool) ($user?->is_admin) && ($orgId <= 0 || (int) $consultation->organization_id !== $orgId)) {
                abort(403, 'No tienes permiso para asociar esta consulta.');
            }
        }

        $file = $request->file('archivo');
        $originalName = (string) ($file?->getClientOriginalName() ?? 'archivo');
        $mimeType = (string) ($file?->getClientMimeType() ?? $file?->getMimeType() ?? 'application/octet-stream');
        $sizeBytes = (int) ($file?->getSize() ?? 0);

        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === '') {
            $ext = strtolower((string) $file->extension());
        }

        $base = pathinfo($originalName, PATHINFO_FILENAME);
        $slug = Str::slug($base);
        if ($slug === '') {
            $slug = 'archivo';
        }

        $ts = now()->format('Ymd_His');
        $rand = Str::lower(Str::random(6));
        $filename = $ext !== '' ? "{$ts}_{$rand}_{$slug}.{$ext}" : "{$ts}_{$rand}_{$slug}";

        // Required folder structure: pacientes/{paciente_id}/{tipo}/{timestamp}_{nombre_limpio}
        $dir = "pacientes/{$patient->id}/{$validated['tipo']}";
        $path = "{$dir}/{$filename}";

        // Always private. Never use public URLs for medical files.
        Storage::disk('gcs')->putFileAs(
            $dir,
            $file,
            $filename,
            [
                // With Uniform Bucket-Level Access (recommended on GCS), object ACLs are disabled.
                // Do not set visibility/ACL here; rely on IAM + signed URLs.
                'mimetype' => $mimeType,
            ]
        );

        $record = ArchivoMedico::create([
            'paciente_id' => $patient->id,
            'consulta_id' => $validated['consulta_id'] ?? null,
            'tipo' => $validated['tipo'],
            'ruta_archivo' => $path,
            'nombre_original' => $originalName,
            'mime_type' => $mimeType,
            'tamano_bytes' => $sizeBytes,
        ]);
        ClinicalAuditLogger::log('archivo_medico.created', $record, $request, [
            'paciente_id' => (int) $patient->id,
            'consulta_id' => $validated['consulta_id'] ?? null,
            'tipo' => $validated['tipo'],
        ]);

        return response()->json($record->fresh(), 201);
    }

    /**
     * DELETE /api/archivos/{archivoMedico}
     *
     * Deletes the DB record and the underlying object in GCS.
     */
    public function destroy(Request $request, ArchivoMedico $archivoMedico)
    {
        $user = $request->user();
        $orgId = (int) ($user?->current_organization_id ?? 0);

        /** @var Patient $patient */
        $patient = Patient::query()
            ->whereKey((int) $archivoMedico->paciente_id)
            ->firstOrFail();

        if (! (bool) ($user?->is_admin) && ($orgId <= 0 || (int) $patient->organization_id !== $orgId)) {
            abort(403, 'No tienes permiso para borrar archivos de este paciente.');
        }

        // Best-effort delete on GCS (record deletion still proceeds if not found).
        try {
            Storage::disk('gcs')->delete((string) $archivoMedico->ruta_archivo);
        } catch (\Throwable $ignored) {
            // Intentional: avoid leaking storage details; DB remains source-of-truth for the UI.
        }

        $archivoMedico->delete();
        ClinicalAuditLogger::log('archivo_medico.deleted', $archivoMedico, $request, ['paciente_id' => (int) $patient->id]);

        return response()->noContent();
    }
}
