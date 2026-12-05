<?php

namespace App\Http\Controllers\PatientPortal;

use App\Domain\Clinical\Services\LegacyAssetService;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Controllers\Controller;
use App\Models\ClinicalResult;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Archivo de un resultado de laboratorio, abierto desde el portal del paciente.
 *
 * El portal entregaba el enlace vacío (no cargaba la relación `file`) y, para los resultados heredados del sistema
 * anterior, uno que apunta a una ruta de `can:access-clinical` (403 para el paciente). Esta ruta sirve los dos casos
 * con una sola regla: el dueño del expediente, o el personal que puede ver ese expediente (vista previa del médico).
 * Cualquier otro caso responde 404 para no revelar que el resultado existe.
 */
class PortalLabResultFileController extends Controller
{
    /** Una lectura de archivos por usuario y paciente cada 6 h en patient_record_views (igual que /storage). */
    private const LOG_EVERY_SECONDS = 21600;

    public function __invoke(Request $request, int $result, LegacyAssetService $legacy): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = ClinicalResult::withoutDoctorPatientScope()->with('file')->find($result);
        abort_unless($record && $this->canSeePatient($user, (int) $record->patient_id), 404);

        if (Cache::add("file-view:{$user->id}:{$record->patient_id}", 1, self::LOG_EVERY_SECONDS)) {
            PatientAccessLogger::log((int) $record->patient_id, 'view_file', $request);
        }

        $headers = [
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (! empty($record->legacy_filename)) {
            $legacyId = (int) Patient::withoutGlobalScopes()->whereKey($record->patient_id)->value('legacy_id');
            $path = 'archivos/'.$legacyId.'/'.basename((string) $record->legacy_filename);
            abort_unless($legacyId > 0 && $legacy->exists($path), 404);
            $stream = $legacy->readStream($path);
            abort_unless($stream, 502, 'No se pudo leer el archivo.');

            return response()->stream(function () use ($stream) {
                fpassthru($stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }, 200, $headers + [
                'Content-Type' => $record->mime_type,
                'Content-Disposition' => $this->disposition($record->mime_type, $this->safeName((string) $record->title, 'resultado')),
            ]);
        }

        $file = $record->file;
        abort_unless($file && $file->path && Storage::disk($file->disk)->exists($file->path), 404);
        $mime = (string) ($file->mime_type ?: 'application/octet-stream');

        return Storage::disk($file->disk)->response($file->path, null, $headers + [
            'Content-Type' => $mime,
            'Content-Disposition' => $this->disposition($mime, $this->safeName((string) $file->original_name, 'resultado')),
        ]);
    }

    /** El propio paciente (cualquier expediente de su cuenta) o quien ve el expediente: misma regla que /storage. */
    private function canSeePatient(User $user, int $patientId): bool
    {
        if ($user->hasRole('Paciente') && Patient::withoutGlobalScopes()->whereKey($patientId)->where('user_id', $user->id)->exists()) {
            return true;
        }

        return ! $user->isPatientOnly() && Patient::withoutGlobalScopes()->visibleTo($user)->whereKey($patientId)->exists();
    }

    /** PDF e imágenes se abren en el navegador; lo demás se descarga (nunca HTML ni SVG en línea). */
    private function disposition(string $mime, string $name): string
    {
        $inline = $mime === 'application/pdf' || (str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml');

        return ($inline ? 'inline' : 'attachment').'; filename="'.$name.'"';
    }

    private function safeName(string $name, string $fallback): string
    {
        $clean = trim((string) preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename($name)));

        return $clean !== '' ? $clean : $fallback;
    }
}
