<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Actions\ImportDicomStudyAction;
use App\Domain\Clinical\Actions\UploadDicomAction;
use App\Domain\Clinical\Services\LocalDicomService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\StorePacsUploadRequest;
use App\Models\ConsultationFile;
use App\Models\Patient;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PacsController extends Controller
{
    public function import(Request $request, Patient $patient)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        $request->validate([
            'pacs_url' => 'required|url',
            'consultation_id' => 'nullable|integer|exists:consultations,id',
        ]);

        $pacsUrl = $request->input('pacs_url');

        $host = parse_url($pacsUrl, PHP_URL_HOST) ?: 'PACS';

        RadiologyUpload::create([
            'organization_id' => (int) $patient->organization_id,
            'patient_id' => $patient->id,
            'consultation_id' => $request->input('consultation_id'),
            'uploaded_by_user_id' => auth()->id(),
            'upload_uuid' => (string) Str::uuid(),
            'status' => 'completed',
            'original_name' => "Enlace PACS — {$host}",
            'mime_type' => 'text/uri-list',
            'size_bytes' => 0,
            'total_chunks' => 0,
            'uploaded_chunks' => 0,
            'studies_json' => [RadiologyUpload::encryptPacsLink($pacsUrl) + [
                'description' => 'Enlace PACS externo',
                'imported_at' => now()->toIso8601String(),
            ]],
        ]);

        return back()->with('success', 'Enlace PACS guardado correctamente.');
    }

    /**
     * Legacy upload endpoint (single request).
     * Se mantiene por compatibilidad, pero el flujo recomendado usa uploadInit/uploadChunk/uploadComplete.
     */
    public function upload(StorePacsUploadRequest $request, Patient $patient, UploadDicomAction $action)
    {
        $stored = $action->uploadLegacy($patient, $request->file('file'), auth()->id());

        return response()->json([
            'success' => true,
            'message' => 'Archivo DICOM subido correctamente.',
            'file_id' => $stored->id,
        ]);
    }

    public function uploadInit(Request $request, Patient $patient, UploadDicomAction $action)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        $validated = $request->validate([
            'file_name' => 'required|string|max:255',
            'mime_type' => 'nullable|string|max:120',
            'size_bytes' => 'required|integer|min:1|max:'.UploadDicomAction::DICOM_MAX_UPLOAD_BYTES,
            'total_chunks' => 'required|integer|min:1|max:100000',
            'consultation_id' => 'nullable|integer|exists:consultations,id',
        ]);

        return response()->json($action->init($patient, $validated, auth()->id()));
    }

    public function uploadChunk(Request $request, Patient $patient, UploadDicomAction $action)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        $validated = $request->validate([
            'upload_uuid' => 'required|string|max:64',
            'chunk_index' => 'required|integer|min:0',
            'chunk' => 'required|file|max:'.UploadDicomAction::DICOM_MAX_UPLOAD_KB,
        ]);

        return response()->json($action->receiveChunk(
            $patient,
            $validated['upload_uuid'],
            (int) $validated['chunk_index'],
            $request->file('chunk'),
        ));
    }

    public function uploadComplete(Request $request, Patient $patient, UploadDicomAction $action)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        $validated = $request->validate([
            'upload_uuid' => 'required|string|max:64',
        ]);

        try {
            return response()->json($action->complete($patient, $validated['upload_uuid']));
        } catch (\Throwable $e) {
            Log::error('PACS uploadComplete error', [
                'upload_uuid' => $validated['upload_uuid'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Error al iniciar procesamiento: '.$e->getMessage(),
            ], 500);
        }
    }

    public function uploadStatus(Request $request, Patient $patient, string $uploadUuid)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        /** @var RadiologyUpload|null $upload */
        $upload = RadiologyUpload::query()
            ->where('upload_uuid', $uploadUuid)
            ->where('patient_id', $patient->id)
            ->where('organization_id', (int) $patient->organization_id)
            ->first();

        if (! $upload) {
            return response()->json(['success' => false, 'error' => 'Carga no encontrada.'], 404);
        }

        return response()->json([
            'success' => true,
            'upload' => [
                'upload_uuid' => $upload->upload_uuid,
                'status' => $upload->status,
                'uploaded_chunks' => (int) $upload->uploaded_chunks,
                'total_chunks' => (int) $upload->total_chunks,
                'progress_percent' => (int) floor(((int) $upload->uploaded_chunks / max(1, (int) $upload->total_chunks)) * 100),
                'error_message' => $upload->error_message,
                'processed_at' => optional($upload->processed_at)->toIso8601String(),
            ],
        ]);
    }

    public function studies(Request $request, Patient $patient)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        $completedUploads = RadiologyUpload::query()
            ->where('patient_id', $patient->id)
            ->where('organization_id', (int) $patient->organization_id)
            ->where('status', 'completed')
            ->orderByDesc('processed_at')
            ->get();

        $localPathsBackedByHealthcare = $completedUploads
            ->filter(function (RadiologyUpload $upload): bool {
                if (empty($upload->file_path) || ! is_array($upload->studies_json)) {
                    return false;
                }

                // Solo excluir si el upload tiene al menos un estudio con UID real de Healthcare API
                return collect($upload->studies_json)->contains(
                    fn (array $study) => ! empty($study['study_instance_uid'])
                );
            })
            ->pluck('file_path')
            ->values()
            ->all();

        $patientPrefix = "patients/{$patient->id}/";
        $dicomPrefixes = [
            "{$patientPrefix}radiology/dicom/",
            "{$patientPrefix}dicom/",
            "{$patientPrefix}dicom_uploads/",
        ];

        $files = StoredFile::query()
            ->where(function ($query) use ($dicomPrefixes) {
                foreach ($dicomPrefixes as $prefix) {
                    $query->orWhere('path', 'like', $prefix.'%');
                }
            })
            ->when(! empty($localPathsBackedByHealthcare), function ($query) use ($localPathsBackedByHealthcare) {
                $query->whereNotIn('path', $localPathsBackedByHealthcare);
            })
            ->orderByDesc('created_at')
            ->get();

        $dicomService = app(LocalDicomService::class);

        $studies = $files->map(function (StoredFile $file) use ($patient, $dicomService) {
            $syntheticUid = 'LOCAL-'.$file->id;
            $modalities = $dicomService->getModalitiesFromCache($syntheticUid)
                ?? [$this->guessModality($file->original_name)];

            return [
                'id' => $file->id,
                // RadiologyReportPanel lo manda a /radiology-reports/generate para que la IA vea el ZIP.
                'stored_file_id' => $file->id,
                'patient_id' => $patient->id,
                'study_instance_uid' => $syntheticUid,
                'study_date' => optional($file->created_at)->toDateString(),
                'modalities' => $modalities,
                'description' => $file->original_name,
                'number_of_instances' => 1,
                'file_url' => route('clinical.patients.pacs.study-file', [
                    'patient' => $patient->id,
                    'studyId' => (string) $file->id,
                ]),
                'size_bytes' => (int) $file->size_bytes,
                'disk' => $file->disk,
                'created_at' => optional($file->created_at)->toIso8601String(),
                'viewer_available' => true,
            ];
        })->values();

        // Compatibilidad con registros legacy en consultation_files (disco public).
        $legacyStudies = ConsultationFile::query()
            ->whereHas('consultation', fn ($query) => $query->where('patient_id', $patient->id))
            ->where(function ($query) {
                $query->where('file_type', 'like', '%zip%')
                    ->orWhere('file_name', 'like', '%.zip')
                    ->orWhere('file_name', 'like', '%.dcm');
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(function (ConsultationFile $file) use ($patient, $dicomService) {
                $syntheticUid = 'LEGACY-'.$file->id;
                $modalities = $dicomService->getModalitiesFromCache($syntheticUid)
                    ?? [$this->guessModality($file->file_name)];

                return [
                    'id' => 'legacy-'.$file->id,
                    'patient_id' => $patient->id,
                    'study_instance_uid' => $syntheticUid,
                    'study_date' => optional($file->created_at)->toDateString(),
                    'modalities' => $modalities,
                    'description' => $file->file_name,
                    'number_of_instances' => 1,
                    'file_url' => route('clinical.patients.pacs.study-file', [
                        'patient' => $patient->id,
                        'studyId' => 'legacy-'.$file->id,
                    ]),
                    'size_bytes' => (int) ($file->file_size ?? 0),
                    'disk' => 'public',
                    'created_at' => optional($file->created_at)->toIso8601String(),
                    'viewer_available' => true,
                ];
            })
            ->values();

        $healthcareStudies = $completedUploads
            ->flatMap(function (RadiologyUpload $upload) {
                $studiesJson = is_array($upload->studies_json) ? $upload->studies_json : [];

                return collect($studiesJson)
                    // Solo incluir estudios que tienen UID real (Healthcare API) o son enlaces PACS
                    ->filter(fn (array $study) => ! empty($study['study_instance_uid']) || RadiologyUpload::studyHasPacsLink($study))
                    ->map(function (array $study) use ($upload) {
                        $isPacsLink = RadiologyUpload::studyHasPacsLink($study);

                        return [
                            'id' => $isPacsLink
                                ? 'pacs-'.$upload->id
                                : 'hc-'.($study['study_instance_uid'] ?? Str::uuid()->toString()),
                            'patient_id' => $upload->patient_id,
                            'study_instance_uid' => $study['study_instance_uid'] ?? null,
                            'study_date' => $study['study_date'] ?? optional($upload->created_at)->toDateString(),
                            'modalities' => $study['modalities'] ?? ($isPacsLink ? ['OT'] : []),
                            'description' => $isPacsLink
                                ? ($study['description'] ?? 'Enlace PACS externo')
                                : ($study['description'] ?? ($upload->original_name ?: 'Estudio DICOM')),
                            'number_of_instances' => (int) ($study['number_of_instances'] ?? 0),
                            'size_bytes' => (int) ($upload->size_bytes ?? 0),
                            'disk' => $upload->file_disk,
                            'file_url' => null,
                            // Nunca la URL original (trae credenciales del PACS): ruta propia que autoriza, registra y redirige
                            'pacs_url' => $isPacsLink
                                ? route('clinical.patients.pacs.link', ['patient' => $upload->patient_id, 'upload' => $upload->id])
                                : null,
                            'pacs_host' => $isPacsLink
                                ? ($study['pacs_host'] ?? (parse_url((string) ($study['pacs_url'] ?? ''), PHP_URL_HOST) ?: 'PACS'))
                                : null,
                            'source' => $isPacsLink ? 'pacs_link' : 'healthcare',
                            'viewer_available' => ! empty($study['study_instance_uid']),
                            'created_at' => optional($upload->processed_at ?: $upload->created_at)->toIso8601String(),
                        ];
                    });
            })
            ->unique('id')
            ->values();

        $localStudies = $studies
            ->concat($legacyStudies)
            ->map(function (array $study) {
                $study['source'] = 'local';
                $study['viewer_available'] = (bool) ($study['viewer_available'] ?? ! empty($study['file_url']));
                $study['patient_id'] = $study['patient_id'] ?? null;

                return $study;
            });

        $pendingUploads = RadiologyUpload::query()
            ->where('patient_id', $patient->id)
            ->where('organization_id', (int) $patient->organization_id)
            ->whereIn('status', ['initiated', 'uploading', 'processing', 'failed'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (RadiologyUpload $upload) => [
                'upload_uuid' => $upload->upload_uuid,
                'status' => $upload->status,
                'uploaded_chunks' => (int) $upload->uploaded_chunks,
                'total_chunks' => (int) $upload->total_chunks,
                'original_name' => $upload->original_name,
                'error_message' => $upload->error_message,
                'created_at' => optional($upload->created_at)->toIso8601String(),
            ]);

        $allStudies = $healthcareStudies
            ->concat($localStudies)
            ->sortByDesc('created_at')
            ->values();

        return response()->json([
            'success' => true,
            'studies' => $allStudies,
            'total' => $allStudies->count(),
            'max_upload_bytes' => UploadDicomAction::DICOM_MAX_UPLOAD_BYTES,
            'chunk_size' => UploadDicomAction::CHUNK_SIZE_BYTES,
            'pending_uploads' => $pendingUploads,
        ]);
    }

    /**
     * Abre un enlace de PACS externo: autoriza (organización + visibilidad del paciente), deja bitácora y redirige.
     */
    public function openLink(Request $request, Patient $patient, int $upload)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        $row = RadiologyUpload::query()
            ->whereKey($upload)
            ->where('patient_id', $patient->id)
            ->where('organization_id', (int) $patient->organization_id)
            ->firstOrFail();

        $study = collect(is_array($row->studies_json) ? $row->studies_json : [])
            ->first(fn (array $s) => RadiologyUpload::studyHasPacsLink($s));
        $url = $study ? RadiologyUpload::pacsLinkFrom($study) : null;
        abort_unless(is_string($url) && preg_match('#^https?://#i', $url), 404);

        \App\Domain\Clinical\Services\PatientAccessLogger::log($patient, 'open_pacs_link', $request);

        return redirect()->away($url)->header('Referrer-Policy', 'no-referrer');
    }

    public function studyFile(Request $request, Patient $patient, string $studyId)
    {
        $this->ensurePatientBelongsToCurrentOrganization($patient);

        if (Str::startsWith($studyId, 'legacy-')) {
            return $this->streamLegacyStudyFile($patient, $studyId);
        }

        abort_unless(ctype_digit($studyId), 404);

        /** @var StoredFile|null $file */
        $file = StoredFile::query()->find((int) $studyId);
        abort_unless($file !== null, 404);
        abort_unless($this->isPatientStudyPath($patient, $file->path), 404);

        return $this->streamFileFromDisk(
            (string) $file->disk,
            (string) $file->path,
            (string) ($file->mime_type ?: 'application/octet-stream'),
            (string) ($file->original_name ?: basename($file->path)),
            (int) ($file->size_bytes ?? 0),
        );
    }

    private function ensurePatientBelongsToCurrentOrganization(Patient $patient): void
    {
        $orgId = (int) (auth()->user()?->current_organization_id ?? 0);
        abort_unless($orgId > 0 && (int) $patient->organization_id === $orgId, 404);
    }

    private function streamLegacyStudyFile(Patient $patient, string $studyId)
    {
        $legacyId = (int) Str::after($studyId, 'legacy-');
        abort_unless($legacyId > 0, 404);

        /** @var ConsultationFile|null $file */
        $file = ConsultationFile::query()
            ->whereKey($legacyId)
            ->whereHas('consultation', fn ($query) => $query->where('patient_id', $patient->id))
            ->first();

        abort_unless($file !== null, 404);

        return $this->streamFileFromDisk(
            'public',
            (string) $file->file_path,
            (string) ($file->file_type ?: 'application/octet-stream'),
            (string) ($file->file_name ?: basename((string) $file->file_path)),
            (int) ($file->file_size ?? 0),
        );
    }

    private function streamFileFromDisk(string $disk, string $path, string $mimeType, string $downloadName, int $sizeBytes)
    {
        abort_unless(Storage::disk($disk)->exists($path), 404);

        $stream = Storage::disk($disk)->readStream($path);
        abort_unless(is_resource($stream), 404);

        $safeName = str_replace('"', '', basename($downloadName));
        $lowerMime = Str::lower($mimeType ?: '');
        $isZip = str_contains($lowerMime, 'zip') || Str::endsWith(Str::lower($safeName), '.zip');
        $disposition = $isZip ? 'attachment' : 'inline';

        $headers = [
            'Content-Type' => $mimeType ?: 'application/octet-stream',
            'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
            'Cache-Control' => 'private, max-age=300',
        ];

        if ($sizeBytes > 0) {
            $headers['Content-Length'] = (string) $sizeBytes;
        }

        return response()->stream(function () use ($stream) {
            while (ob_get_level()) {
                ob_end_flush();
            }

            while (! feof($stream)) {
                echo fread($stream, 65536); // 64 KB chunks
                flush();
            }

            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, $headers);
    }

    private function isPatientStudyPath(Patient $patient, string $path): bool
    {
        $prefixes = [
            "patients/{$patient->id}/radiology/dicom/",
            "patients/{$patient->id}/dicom/",
            "patients/{$patient->id}/dicom_uploads/",
        ];

        foreach ($prefixes as $prefix) {
            if (Str::startsWith($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function guessModality(?string $filename): string
    {
        $name = Str::lower($filename ?? '');

        if (str_contains($name, 'tomografia') || str_contains($name, 'ct')) {
            return 'CT';
        }

        if (str_contains($name, 'resonancia') || str_contains($name, 'mri') || str_contains($name, 'rm')) {
            return 'MR';
        }

        if (str_contains($name, 'mastografia') || str_contains($name, 'masto')) {
            return 'MG';
        }

        if (str_contains($name, 'ultra') || str_contains($name, 'usg')) {
            return 'US';
        }

        if (str_contains($name, 'rx') || str_contains($name, 'rayos') || str_contains($name, 'radiografia')) {
            return 'XR';
        }

        return 'OT';
    }

}
