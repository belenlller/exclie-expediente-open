<?php

namespace App\Domain\Clinical\Services;

use App\Models\ClinicalResult;
use App\Models\ConsultationFile;
use App\Models\ConsultationImage;
use App\Models\Patient;
use App\Models\StoredFile;

/**
 * Dice de quién es un archivo del disco `public` (storage/app/public) para poder autorizar su
 * lectura. Hasta 2026-11-02 ese disco se servía por el enlace public/storage sin sesión: fotos
 * clínicas, resultados y bioseñales de pacientes reales eran públicos para quien tuviera la URL.
 *
 * Tres clases de archivo:
 *  - patient: pertenece a un paciente (se autoriza con la visibilidad del expediente);
 *  - user: pertenece a un usuario (solo él lo ve);
 *  - shared: material del consultorio sin datos de pacientes (logos, fondos de receta, recetas de
 *    nutrición): cualquier usuario autenticado;
 *  - doctor_resource: biblioteca del médico (`doctor-resources/...`). Puede llevar datos de pacientes (planes de
 *    alimentación), así que no es material compartido: decide DoctorResourceFileAccess.
 * Lo que no se reconoce no se sirve.
 */
final class ProtectedStorageResolver
{
    /** Prefijos cuyo segundo segmento es el id del paciente dueño. */
    private const PATIENT_ID_PREFIXES = ['clinical_photos', 'patients', 'clinical_media', 'patient-uploads'];

    /** Prefijos con `.../patients/{id}/...`. */
    private const PATIENT_NESTED_PREFIXES = ['biosignals', 'dermatomes'];

    /** Material del consultorio sin PHI. */
    private const SHARED_PREFIXES = ['doctor-logos', 'logos', 'prescription-backgrounds', 'recipes', 'residente-staging'];

    /**
     * @return array{kind: 'patient'|'user'|'shared'|'doctor_resource'|'unknown', patient_id?: int, user_id?: int}
     */
    public function resolve(string $path): array
    {
        if (! self::isSafePath($path)) {
            return ['kind' => 'unknown'];
        }

        $segments = explode('/', $path);
        $prefix = $segments[0];

        if (in_array($prefix, self::SHARED_PREFIXES, true)) {
            return ['kind' => 'shared'];
        }

        if ($prefix === DoctorResourceFileAccess::PREFIX) {
            return ['kind' => 'doctor_resource'];
        }

        if (in_array($prefix, self::PATIENT_ID_PREFIXES, true) && isset($segments[1]) && ctype_digit($segments[1])) {
            return ['kind' => 'patient', 'patient_id' => (int) $segments[1]];
        }

        if (in_array($prefix, self::PATIENT_NESTED_PREFIXES, true) && ($segments[1] ?? null) === 'patients'
            && isset($segments[2]) && ctype_digit($segments[2])) {
            return ['kind' => 'patient', 'patient_id' => (int) $segments[2]];
        }

        if ($prefix === 'patient-photos') {
            $patientId = Patient::withoutGlobalScopes()->where('profile_photo_path', $path)->value('id');

            return $patientId ? ['kind' => 'patient', 'patient_id' => (int) $patientId] : ['kind' => 'unknown'];
        }

        // Archivos cuya carpeta no dice el dueño: se busca en la base.
        $patientId = ConsultationFile::query()->where('file_path', $path)
            ->join('consultations', 'consultations.id', '=', 'consultation_files.consultation_id')
            ->value('consultations.patient_id');
        if ($patientId) {
            return ['kind' => 'patient', 'patient_id' => (int) $patientId];
        }

        $patientId = ConsultationImage::query()->where('consultation_images.path', $path)
            ->join('consultations', 'consultations.id', '=', 'consultation_images.consultation_id')
            ->value('consultations.patient_id');
        if ($patientId) {
            return ['kind' => 'patient', 'patient_id' => (int) $patientId];
        }

        $stored = StoredFile::query()->where('path', $path)->first(['id', 'uploaded_by_user_id']);
        if ($stored) {
            $patientId = ClinicalResult::withoutGlobalScopes()->where('file_id', $stored->id)->value('patient_id');
            if ($patientId) {
                return ['kind' => 'patient', 'patient_id' => (int) $patientId];
            }

            return ['kind' => 'user', 'user_id' => (int) $stored->uploaded_by_user_id];
        }

        return ['kind' => 'unknown'];
    }

    /** Sin `..`, sin rutas absolutas, solo caracteres de nombre de archivo. */
    public static function isSafePath(string $path): bool
    {
        return $path !== ''
            && ! str_contains($path, '..')
            && ! str_starts_with($path, '/')
            && preg_match('#^[A-Za-z0-9._\-]+(/[A-Za-z0-9._\-]+)*$#', $path) === 1;
    }
}
