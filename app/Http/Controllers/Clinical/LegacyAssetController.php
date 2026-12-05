<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\LegacyAssetService;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegacyAssetController extends Controller
{
    public function __construct(private readonly LegacyAssetService $legacy) {}

    /**
     * Stream foto de perfil legacy del paciente.
     */
    public function profilePhoto(Request $request, Patient $patient): StreamedResponse
    {
        $this->ensureAccess($request, $patient);

        $legacyId = (int) $patient->legacy_id;
        abort_if($legacyId <= 0, 404, 'Patient sin legacy_id');

        $path = $this->legacy->profilePhotoPath($legacyId);
        abort_unless($path, 404, 'Foto de perfil legacy no encontrada');

        $this->registrarLectura($request, (int) $patient->id);

        return $this->stream($path);
    }

    /**
     * Stream imagen de consulta legacy (de driveg/{filename}).
     */
    public function consultationImage(Request $request, \App\Models\Consultation $consultation, string $filename): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $orgId = (int) $user->current_organization_id;
        abort_unless((int) $consultation->organization_id === $orgId, 403);

        if (! $user->hasAnyRole(['Super Admin', 'Administrador'])) {
            $patient = $consultation->patient;
            abort_unless($patient && $user->hasAccessToPatient($patient), 403, 'Sin acceso al paciente');
        }

        $clean = basename($filename);
        // H6 (2026-11-28): driveg/ es un directorio plano con las fotos de consulta de todos los pacientes del sistema
        // anterior. Solo se sirve el archivo registrado en una consulta de este mismo paciente.
        abort_unless($this->isLegacyImageOfPatient($consultation, $clean), 404, 'Imagen legacy no encontrada');
        $path = "driveg/{$clean}";

        abort_unless($this->legacy->exists($path), 404, 'Imagen legacy no encontrada');

        $this->registrarLectura($request, (int) $consultation->patient_id);

        return $this->stream($path);
    }

    /**
     * ¿El archivo está en consultation_images de alguna consulta del paciente de la URL? Misma regla con que
     * ConsultationImage::getUrlAttribute arma la URL (basename de legacy_drive_filename o, si falta, del path).
     */
    private function isLegacyImageOfPatient(\App\Models\Consultation $consultation, string $filename): bool
    {
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return false;
        }

        $endsWith = '%'.addcslashes($filename, '\\%_');

        return \App\Models\ConsultationImage::query()
            ->whereIn('consultation_id', \App\Models\Consultation::query()->where('patient_id', $consultation->patient_id)->select('id'))
            ->where('path', 'like', 'legacy/%')
            ->where(fn ($q) => $q->where('legacy_drive_filename', 'like', $endsWith)->orWhere('path', 'like', $endsWith))
            ->get(['path', 'legacy_drive_filename'])
            ->contains(fn ($img) => basename((string) $img->legacy_drive_filename) === $filename
                || basename((string) $img->path) === $filename);
    }

    /**
     * Stream archivo legacy del paciente. Busca en orden:
     *   archivos/{legacy_id}/{file}              (PDFs, ECGs, labs)
     *   imagenes/pacientes/{legacy_id}/{file}    (adjuntos a notas quirúrgicas, fotos misc)
     */
    public function file(Request $request, Patient $patient, string $filename): StreamedResponse
    {
        $this->ensureAccess($request, $patient);

        $legacyId = (int) $patient->legacy_id;
        abort_if($legacyId <= 0, 404, 'Patient sin legacy_id');

        $clean = basename($filename);
        $candidates = [
            "archivos/{$legacyId}/{$clean}",
            "imagenes/pacientes/{$legacyId}/{$clean}",
        ];

        foreach ($candidates as $path) {
            if ($this->legacy->exists($path)) {
                $this->registrarLectura($request, (int) $patient->id);

                return $this->stream($path);
            }
        }

        abort(404, 'Archivo legacy no encontrado');
    }

    /**
     * Stream del archivo asociado a un ClinicalResult legacy.
     *
     * Resuelve el path automáticamente:
     *   archivos/{patient.legacy_id}/{result.legacy_filename}
     *
     * Y deriva el Content-Type desde `$result->mime_type`, que parsea la
     * extensión del título (los archivos en GCS no tienen extensión,
     * sólo el title la conserva).
     */
    public function clinicalResultFile(Request $request, \App\Models\ClinicalResult $result): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $orgId = (int) $user->current_organization_id;
        abort_unless((int) $result->organization_id === $orgId, 403);

        $patient = $result->patient;
        abort_unless($patient, 404, 'Resultado sin paciente asociado');

        if (! $user->hasAnyRole(['Super Admin', 'Administrador'])) {
            abort_unless($user->hasAccessToPatient($patient), 403, 'Sin acceso al paciente');
        }

        abort_unless(! empty($result->legacy_filename), 404, 'Resultado sin filename legacy');

        $patientLegacyId = (int) $patient->legacy_id;
        abort_if($patientLegacyId <= 0, 404, 'Paciente sin legacy_id');

        $clean = basename($result->legacy_filename);
        $path = "archivos/{$patientLegacyId}/{$clean}";

        abort_unless($this->legacy->exists($path), 404, 'Archivo legacy no encontrado');

        $this->registrarLectura($request, (int) $patient->id);

        return $this->stream($path, $result->mime_type);
    }

    /** Bitácora de lecturas: una por usuario y paciente cada 6 h, con la misma llave que ProtectedStorageController. */
    private function registrarLectura(Request $request, int $patientId): void
    {
        $user = $request->user();
        if ($user && Cache::add("file-view:{$user->id}:{$patientId}", 1, 21600)) {
            PatientAccessLogger::log($patientId, 'view_file', $request);
        }
    }

    private function stream(string $path, ?string $forceMime = null): StreamedResponse
    {
        $stream = $this->legacy->readStream($path);
        abort_unless($stream, 502, 'No se pudo leer el archivo del bucket legacy');

        $mime = $forceMime ?: $this->legacy->mimeType($path);
        $name = basename($path);

        return response()->stream(function () use ($stream) {
            while (! feof($stream)) {
                echo fread($stream, 8192);
                @ob_flush();
                @flush();
            }
            @fclose($stream);
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.addslashes($name).'"',
            'Cache-Control' => 'private, max-age=300',
            'X-Legacy-Source' => 'v1',
        ]);
    }

    private function ensureAccess(Request $request, Patient $patient): void
    {
        $user = $request->user();
        abort_unless($user, 401);

        $orgId = (int) $user->current_organization_id;
        abort_unless((int) $patient->organization_id === $orgId, 403);

        if ($user->hasAnyRole(['Super Admin', 'Administrador'])) {
            return;
        }

        abort_unless($user->hasAccessToPatient($patient), 403, 'Sin acceso al paciente');
    }
}
