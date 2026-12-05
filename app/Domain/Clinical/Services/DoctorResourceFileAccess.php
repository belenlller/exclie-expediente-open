<?php

namespace App\Domain\Clinical\Services;

use App\Models\DoctorResource;
use App\Models\Patient;
use App\Models\PatientResourceApplication;
use App\Models\StoredFile;
use App\Models\User;

/**
 * Quién puede abrir el archivo de un recurso de la biblioteca del médico (`doctor-resources/org_{o}/user_{u}/...`).
 *
 * Hasta 2026-11-09 `/storage` los servía a cualquier usuario con sesión (incluido el paciente de otro médico que
 * conociera la ruta) y `files.download` solo a quien lo subió (el paciente destinatario recibía 403). Regla única:
 *  1. quien lo subió (dueño de la carpeta o del registro);
 *  2. quien puede ver el recurso en la biblioteca (DoctorResourcePolicy: dueño o administrador de la organización);
 *  3. el paciente al que se le compartió el recurso, y el personal que puede ver el expediente de ese paciente.
 * Ahí caben también los planes de alimentación que se guardan como recurso y llevan el nombre del paciente.
 */
final class DoctorResourceFileAccess
{
    public const PREFIX = 'doctor-resources';

    private const ORG_ADMIN_ROLES = ['Super Admin', 'Administrador', 'admin'];

    /** @return array{organization_id: int, user_id: int}|null */
    public static function parsePath(string $path): ?array
    {
        if (preg_match('#^'.self::PREFIX.'/org_(\d+)/user_(\d+)/#', $path, $m) !== 1) {
            return null;
        }

        return ['organization_id' => (int) $m[1], 'user_id' => (int) $m[2]];
    }

    /** Archivo servido por ruta (`/storage/doctor-resources/...`). */
    public function canAccessPath(User $user, string $path): bool
    {
        $owner = self::parsePath($path);
        if ($owner && $owner['user_id'] === (int) $user->id && ! $user->isPatientOnly()) {
            return true;
        }

        $files = StoredFile::query()->where('path', $path)->get(['id', 'uploaded_by_user_id']);
        if ($files->contains(fn (StoredFile $f) => (int) $f->uploaded_by_user_id === (int) $user->id)) {
            return true;
        }
        if ($files->isNotEmpty()) {
            return $this->canAccessFileIds($user, $files->pluck('id')->all());
        }

        // Archivo sin registro (huérfano): solo el administrador de esa organización, además del dueño de la carpeta.
        return $owner !== null
            && ! $user->isPatientOnly()
            && $user->hasAnyRole(self::ORG_ADMIN_ROLES)
            && (int) $user->current_organization_id === $owner['organization_id'];
    }

    /** Archivo servido por registro (`files.download`). No decide sobre archivos que no son de un recurso. */
    public function canAccessFile(User $user, StoredFile $file): bool
    {
        if ((int) $file->uploaded_by_user_id === (int) $user->id) {
            return true;
        }

        return $this->canAccessFileIds($user, [$file->id]);
    }

    /** @param  array<int, int>  $fileIds */
    private function canAccessFileIds(User $user, array $fileIds): bool
    {
        // Los recursos borrados (soft delete) no cuentan: el paciente tampoco los ve ya en su portal.
        $resources = DoctorResource::query()->whereIn('file_id', $fileIds)->get();
        if ($resources->isEmpty()) {
            return false;
        }

        if (! $user->isPatientOnly() && $resources->contains(fn (DoctorResource $r) => $user->can('view', $r))) {
            return true;
        }

        $patientIds = PatientResourceApplication::query()
            ->whereIn('doctor_resource_id', $resources->pluck('id'))
            ->pluck('patient_id')->unique()->values();
        if ($patientIds->isEmpty()) {
            return false;
        }

        // El propio paciente (cualquiera de los expedientes de su cuenta), igual que ProtectedStorageController.
        if ($user->hasRole('Paciente')
            && Patient::withoutGlobalScopes()->whereIn('id', $patientIds)->where('user_id', $user->id)
                ->whereIn('organization_id', $resources->pluck('organization_id'))->exists()) {
            return true;
        }

        return ! $user->isPatientOnly()
            && Patient::withoutGlobalScopes()->visibleTo($user)->whereIn('id', $patientIds)->exists();
    }
}
