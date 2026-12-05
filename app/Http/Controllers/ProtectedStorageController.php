<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\DoctorResourceFileAccess;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Clinical\Services\ProtectedStorageResolver;
use App\Models\ConsultationFile;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sirve los archivos de storage/app/public (`/storage/{path}`) con sesión y autorización por
 * paciente. Sustituye al enlace simbólico public/storage, que los dejaba públicos (P0 del
 * 2026-11-02). Las URLs del frontend no cambian.
 *
 * En producción nginx entrega el archivo por X-Accel-Redirect (fastcgi_param HTTP_X_SENDFILE_TYPE
 * y HTTP_X_ACCEL_MAPPING); sin esos parámetros Laravel lo transmite directo.
 */
class ProtectedStorageController extends Controller
{
    /** Una lectura de archivos por usuario y paciente cada 6 h en patient_record_views. */
    private const LOG_EVERY_SECONDS = 21600;

    public function show(Request $request, string $path, ProtectedStorageResolver $resolver): BinaryFileResponse
    {
        $user = $request->user();
        $owner = $resolver->resolve($path);

        $allowed = match ($owner['kind']) {
            'shared' => true,
            'doctor_resource' => app(DoctorResourceFileAccess::class)->canAccessPath($user, $path),
            'user' => $owner['user_id'] === (int) $user->id,
            'patient' => $this->canSeePatient($user, $owner['patient_id'], $path),
            default => false,
        };
        abort_unless($allowed, 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        if ($owner['kind'] === 'patient' && Cache::add("file-view:{$user->id}:{$owner['patient_id']}", 1, self::LOG_EVERY_SECONDS)) {
            PatientAccessLogger::log($owner['patient_id'], 'view_file', $request);
        }

        BinaryFileResponse::trustXSendfileTypeHeader();
        $mime = $disk->mimeType($path) ?: 'application/octet-stream';
        // PDF e imágenes rasterizadas se abren en el navegador; lo demás se descarga. Nunca un SVG en línea: es un
        // documento con script que correría con la sesión del usuario en este origen (mismo criterio que
        // PortalLabResultFileController::disposition).
        $tipo = strtolower($mime);
        $inline = $tipo === 'application/pdf' || (str_starts_with($tipo, 'image/') && ! str_contains($tipo, 'svg'));

        $response = response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.basename($path).'"',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // BinaryFileResponse nace "public"; nunca cacheable por intermediarios. SecurityHeaders (global)
        // remata con no-store para las rutas con PHI.
        $response->setPrivate();

        return $response;
    }

    /**
     * Misma visibilidad que el expediente (médico, equipo, admin de la organización) o el propio paciente.
     * El paciente, además, no abre los adjuntos de consulta que el médico no marcó como visibles
     * (consultation_files.patient_visible): sin esto la bandera sería cosmética, porque la URL es adivinable.
     */
    private function canSeePatient($user, int $patientId, string $path): bool
    {
        if (Patient::withoutGlobalScopes()->visibleTo($user)->whereKey($patientId)->exists()) {
            return true;
        }

        if (! $user->hasRole('Paciente') || ! Patient::withoutGlobalScopes()->whereKey($patientId)->where('user_id', $user->id)->exists()) {
            return false;
        }

        $files = ConsultationFile::query()->where('file_path', $path)->get(['id', 'patient_visible', 'uploaded_by_patient']);

        return $files->isEmpty() || $files->contains(fn (ConsultationFile $f) => $f->isVisibleToPatient());
    }
}
