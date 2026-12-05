<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Patient;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * ¿Puede este usuario ver este estudio DICOM? Misma regla que la lista de estudios del expediente
 * (rutas clinical.patients.pacs.*): gate access-clinical + paciente de su organización actual +
 * (Super Admin / Administrador, o vínculo vigente en doctor_patient vía Patient::isAccessibleBy).
 *
 * El visor (OHIF → /api/dicomweb) y el proxy de Healthcare reciben ids o UIDs sueltos, sin {patient}
 * en la ruta: aquí se resuelve el paciente dueño del estudio antes de servir un solo byte.
 */
final class DicomStudyAccess
{
    private const LOCAL_UID = '/^(LOCAL|LEGACY)-([1-9][0-9]*)$/';

    private const DICOM_UID = '/^[0-9]+(\.[0-9]+)*$/';

    /** LOCAL-{stored_file_id} o LEGACY-{consultation_file_id}, sin nada extra. */
    public static function isWellFormedLocalUid(string $uid): bool
    {
        return preg_match(self::LOCAL_UID, $uid) === 1;
    }

    /** Paciente dueño de un estudio local; null si no existe (o está borrado). */
    public function patientIdForLocalUid(string $localUid): ?int
    {
        if (preg_match(self::LOCAL_UID, $localUid, $m) !== 1) {
            return null;
        }

        if ($m[1] === 'LOCAL') {
            // stored_files no tiene patient_id: la ruta es patients/{id}/… (así la lista el expediente).
            $file = StoredFile::query()->find((int) $m[2]);

            return $file && preg_match('#^patients/([1-9][0-9]*)/#', (string) $file->path, $p) === 1 ? (int) $p[1] : null;
        }

        $patientId = DB::table('consultation_files')
            ->join('consultations', 'consultations.id', '=', 'consultation_files.consultation_id')
            ->where('consultation_files.id', (int) $m[2])
            ->whereNull('consultations.deleted_at')
            ->value('consultations.patient_id');

        return $patientId ? (int) $patientId : null;
    }

    /**
     * Pacientes cuyas subidas registraron este StudyInstanceUID en Google Healthcare.
     *
     * @return array<int, int>
     */
    public function patientIdsForHealthcareUid(string $studyUid): array
    {
        if (strlen($studyUid) > 64 || preg_match(self::DICOM_UID, $studyUid) !== 1) {
            return [];
        }

        return RadiologyUpload::query()
            ->where('studies_json', 'like', '%'.$studyUid.'%')
            ->get(['id', 'patient_id', 'studies_json'])
            ->filter(fn (RadiologyUpload $u) => collect(is_array($u->studies_json) ? $u->studies_json : [])
                ->contains(fn ($s) => is_array($s) && ($s['study_instance_uid'] ?? null) === $studyUid))
            ->map(fn (RadiologyUpload $u) => (int) $u->patient_id)
            ->unique()
            ->values()
            ->all();
    }

    public function userCanSeePatient(?User $user, ?int $patientId): bool
    {
        if (! $user || ! $patientId) {
            return false;
        }

        if (Gate::forUser($user)->denies('access-clinical')) {
            return false;
        }

        $patient = Patient::withoutDoctorPatientScope()->find($patientId);
        if (! $patient || (int) $patient->organization_id !== (int) $user->current_organization_id) {
            return false;
        }

        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return true;
        }

        return $patient->isAccessibleBy($user);
    }

    public function userCanSeeLocalStudy(?User $user, string $localUid): bool
    {
        return $this->userCanSeePatient($user, $this->patientIdForLocalUid($localUid));
    }

    public function userCanSeeHealthcareStudy(?User $user, string $studyUid, ?int $patientId = null): bool
    {
        $owners = $this->patientIdsForHealthcareUid($studyUid);
        if ($patientId !== null) {
            $owners = in_array($patientId, $owners, true) ? [$patientId] : [];
        }

        foreach ($owners as $owner) {
            if ($this->userCanSeePatient($user, $owner)) {
                return true;
            }
        }

        return false;
    }
}
