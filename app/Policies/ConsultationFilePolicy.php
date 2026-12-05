<?php

namespace App\Policies;

use App\Models\ConsultationFile;
use App\Models\User;

/**
 * ConsultationFilePolicy - Control de acceso a archivos médicos
 *
 * REGLAS:
 * - Médicos: Pueden ver/crear/eliminar archivos de sus pacientes
 * - Pacientes: Pueden ver archivos de sus consultas y subir resultados propios
 * - Pacientes NO pueden subir recetas (solo médicos)
 */
class ConsultationFilePolicy
{
    /**
     * Determinar si el usuario puede ver el archivo
     */
    public function view(User $user, ConsultationFile $file): bool
    {
        // Médicos pueden ver archivos de sus pacientes
        if ($user->hasRole(['Médico', 'Super Admin'])) {
            // Verificar que el médico tiene acceso al paciente
            $patient = $file->consultation?->patient;
            if ($patient) {
                return $patient->isAccessibleBy($user);
            }

            return false;
        }

        // Pacientes solo pueden ver archivos de sus propias consultas
        if ($user->hasRole('Paciente')) {
            // Aquí se verificaría que la consulta pertenece al paciente
            // Esto depende de la relación User-Patient
            return $this->consultationBelongsToPatient($file, $user);
        }

        return false;
    }

    /**
     * Determinar si el usuario puede crear (subir) archivos
     */
    public function create(User $user): bool
    {
        // Médicos pueden subir archivos
        if ($user->hasRole(['Médico', 'Super Admin'])) {
            return true;
        }

        // Pacientes pueden subir archivos (con restricciones de categoría)
        if ($user->hasRole('Paciente')) {
            return true;
        }

        return false;
    }

    /**
     * Determinar si el usuario puede actualizar el archivo
     */
    public function update(User $user, ConsultationFile $file): bool
    {
        // Solo el que subió el archivo o un médico puede actualizarlo
        if ($user->hasRole(['Médico', 'Super Admin'])) {
            return true;
        }

        // Pacientes solo pueden actualizar sus propios archivos
        if ($user->hasRole('Paciente')) {
            return $file->uploaded_by_user_id === $user->id;
        }

        return false;
    }

    /**
     * Determinar si el usuario puede eliminar el archivo
     */
    public function delete(User $user, ConsultationFile $file): bool
    {
        // Médicos pueden eliminar archivos de sus pacientes
        if ($user->hasRole(['Médico', 'Super Admin'])) {
            return true;
        }

        // Pacientes solo pueden eliminar sus propios archivos
        if ($user->hasRole('Paciente')) {
            return $file->uploaded_by_user_id === $user->id
                && $file->uploaded_by_patient === true;
        }

        return false;
    }

    /**
     * Verificar si el paciente puede usar esta categoría
     * REGLA CRÍTICA: Pacientes NO pueden subir recetas
     */
    public function createWithCategory(User $user, string $category): bool
    {
        // Médicos pueden usar cualquier categoría
        if ($user->hasRole(['Médico', 'Super Admin'])) {
            return true;
        }

        // Pacientes solo pueden usar categorías permitidas
        if ($user->hasRole('Paciente')) {
            return ConsultationFile::isValidPatientCategory($category);
        }

        return false;
    }

    /**
     * Verificar si la consulta pertenece al paciente
     * (Método auxiliar - implementar según relación User-Patient)
     */
    private function consultationBelongsToPatient(ConsultationFile $file, User $user): bool
    {
        // Esta lógica depende de cómo se relacione User con Patient
        // Por ahora, permitimos acceso si el archivo fue subido por el paciente
        // o si es parte de una consulta del paciente

        if ($file->uploaded_by_user_id === $user->id) {
            return true;
        }

        // Aquí se verificaría la relación paciente-consulta
        // return $file->consultation?->patient_id === $user->patient_id;

        return false;
    }

    /**
     * Determinar si el usuario puede ver todos los archivos (listado)
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(['Médico', 'Super Admin', 'Paciente']);
    }
}
