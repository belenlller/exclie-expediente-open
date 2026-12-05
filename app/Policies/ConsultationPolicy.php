<?php

namespace App\Policies;

use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Models\Consultation;
use App\Models\DoctorTeamMember;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ConsultationPolicy
{
    // Mensajes de las negativas (en español: llegan tal cual al navegador como 403).
    public const MSG_EDITAR = 'Solo quien escribió la consulta o su médico titular puede editarla.';

    public const MSG_ROL_SIN_EDICION = 'Tu rol no tiene permiso para editar consultas.';

    public const MSG_VENTANA_CERRADA = 'Esta consulta ya no se puede editar; agrégale una nota aclaratoria.';

    public const MSG_DIAGNOSTICOS = 'Solo quien escribió la consulta o su médico titular puede cambiar sus diagnósticos.';

    public const MSG_SUBIR_ARCHIVOS = 'Solo quien escribió la consulta, su médico titular o el personal de su equipo con permiso para subir fotos clínicas puede agregarle archivos.';

    public const MSG_BORRAR_FOTOS = 'Solo quien escribió la consulta o su médico titular puede borrar sus fotos.';

    /**
     * Leer los impresos, documentos e hijos de la consulta (receta, orden, informes, formatos, diagnósticos, fotos,
     * multimedia), H8 de la verificación del 2026-11-28. En el establecimiento actual:
     *  - el autor, el médico titular y el equipo activo de cualquiera de los dos pasan primero, como en view y en el
     *    scope global (que aceptan al creador de la consulta aunque ya no «vea» al paciente);
     *  - los demás, si el paciente es visible según la barrera común ConsultationAccessGuard::patientIsVisible.
     * Es un piso: la vista por consulta (view_all_consultations, método view) espera la decisión del dueño (H4/H9).
     */
    public function readRecord(User $user, Consultation $consultation): bool
    {
        $orgId = (int) $user->current_organization_id;
        if ($orgId <= 0 || (int) $consultation->organization_id !== $orgId) {
            return false;
        }

        if ($this->isAuthorTitularOrTheirTeam($user, $consultation)) {
            return true;
        }

        return app(ConsultationAccessGuard::class)->patientIsVisible($user, (int) $consultation->patient_id, $orgId);
    }

    /**
     * Subir fotos o archivos a la consulta (o ligarle un adjunto del Residente). Pueden: el autor, el médico titular,
     * Super Admin y quien tenga el permiso «subir fotos clinicas» y sea del equipo activo del autor o del titular, o
     * Administrador del mismo establecimiento. Un colega que no es nada de eso no sube (H5).
     */
    public function uploadMedia(User $user, Consultation $consultation): Response
    {
        if ($user->hasRole('Super Admin') || $this->isAuthorOrTitular($user, $consultation)) {
            return Response::allow();
        }

        if ($user->can('subir fotos clinicas')) {
            if ($user->hasRole('Administrador')
                && (int) $consultation->organization_id === (int) $user->current_organization_id) {
                return Response::allow();
            }

            if ($this->isActiveTeamMemberOf($user, $this->ownerUserIds($consultation))) {
                return Response::allow();
            }
        }

        return Response::deny(self::MSG_SUBIR_ARCHIVOS);
    }

    /**
     * Borrar fotos de la consulta: el autor, el médico titular o Super Admin. «Quien subió la foto» no se puede saber:
     * consultation_images no guarda quién la subió (agregarlo pide una migración, fuera de este cambio).
     */
    public function deleteMedia(User $user, Consultation $consultation): Response
    {
        if ($user->hasRole('Super Admin') || $this->isAuthorOrTitular($user, $consultation)) {
            return Response::allow();
        }

        return Response::deny(self::MSG_BORRAR_FOTOS);
    }

    /**
     * Only clinical roles can create consultations.
     */
    public function create(User $user): bool
    {
        return $user->can('crear consulta');
    }

    /**
     * View a consultation — requires permission + organization match + doctor_patient access.
     */
    public function view(User $user, Consultation $consultation): bool
    {
        if (! $user->can('ver consultas')) {
            return false;
        }

        // Super Admin ve todo
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        // Administrador ve todo en su organización
        if ($user->hasRole('Administrador')) {
            return (int) $consultation->organization_id === (int) $user->current_organization_id;
        }

        // El creador siempre ve su consulta
        if ((int) $consultation->created_by_user_id === (int) $user->id) {
            return true;
        }

        // Otros médicos: solo si tienen acceso al paciente Y permiso view_all_consultations
        $patient = $consultation->patient;
        if (! $patient || ! $patient->isAccessibleBy($user)) {
            return false;
        }

        $pivot = $patient->doctors()->where('users.id', $user->id)->first()?->pivot;
        $permissions = $pivot?->permissions;
        if (is_string($permissions)) {
            $permissions = json_decode($permissions, true);
        }

        // Caso self_only: acceso post-separación, solo ve sus propias consultas
        $pivotRole = $pivot?->role;
        if ($pivotRole === 'self_only') {
            return (int) $consultation->created_by_user_id === (int) $user->id;
        }

        return ! empty($permissions['view_all_consultations']);
    }

    /**
     * Update a consultation — el creador o el médico titular. Sin límite de días desde 2026-10-02
     * (Consultation::EDIT_WINDOW_DAYS = null): cada edición guarda la versión previa completa,
     * el motivo (obligatorio pasadas 24 h) y bitácora, así nunca se pierde el hilo (NOM-004/NOM-024).
     */
    public function update(User $user, Consultation $consultation): Response
    {
        if (! $consultation->isWithinEditWindow()) {
            return Response::deny(self::MSG_VENTANA_CERRADA);
        }

        // Super Admin puede editar cualquier consulta (dentro de la ventana)
        if ($user->hasRole('Super Admin')) {
            return Response::allow();
        }

        if (! $user->can('editar consulta')) {
            return Response::deny(self::MSG_ROL_SIN_EDICION);
        }

        return $this->isAuthorOrTitular($user, $consultation) ? Response::allow() : Response::deny(self::MSG_EDITAR);
    }

    /**
     * Crear un addendum — creador o médico titular, en cualquier momento
     * (es la vía de corrección cuando la ventana de edición ya venció).
     */
    public function addendum(User $user, Consultation $consultation): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if (! $user->can('editar consulta')) {
            return false;
        }

        return $this->isAuthorOrTitular($user, $consultation);
    }

    /**
     * Aprobar la consulta que capturó enfermería (H11, verificación del 2026-11-28): la aprueba el médico titular de
     * la consulta, con el permiso «aprobar consulta enfermeria» y en su establecimiento; Super Admin también. Quien la
     * capturó no se la aprueba a sí mismo.
     */
    public function approve(User $user, Consultation $consultation): bool
    {
        if ((int) $consultation->organization_id !== (int) $user->current_organization_id) {
            return false;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if (! $user->can('aprobar consulta enfermeria')) {
            return false;
        }

        $doctorUserId = $consultation->doctor?->user_id;

        return $doctorUserId !== null && (int) $doctorUserId === (int) $user->id;
    }

    /**
     * Fuente de confianza (NOM-024 3.31): el usuario que elaboró la nota
     * o el usuario del médico titular de la consulta.
     */
    private function isAuthorOrTitular(User $user, Consultation $consultation): bool
    {
        if ((int) $consultation->created_by_user_id === (int) $user->id) {
            return true;
        }

        $doctorUserId = $consultation->doctor?->user_id;

        return $doctorUserId !== null && (int) $doctorUserId === (int) $user->id;
    }

    /** Usuarios dueños de la consulta: quien la escribió y el usuario del médico titular (sin nulos). */
    private function ownerUserIds(Consultation $consultation): array
    {
        return array_values(array_unique(array_filter([
            (int) $consultation->created_by_user_id,
            (int) ($consultation->doctor?->user_id ?? 0),
        ])));
    }

    private function isAuthorTitularOrTheirTeam(User $user, Consultation $consultation): bool
    {
        $owners = $this->ownerUserIds($consultation);

        return in_array((int) $user->id, $owners, true) || $this->isActiveTeamMemberOf($user, $owners);
    }

    /** Miembro activo del equipo de alguno de esos principales (misma definición de «activo» que el scope global). */
    private function isActiveTeamMemberOf(User $user, array $principalIds): bool
    {
        return $principalIds !== [] && DoctorTeamMember::query()
            ->active()
            ->forMember((int) $user->id)
            ->whereIn('principal_user_id', $principalIds)
            ->exists();
    }

    /**
     * Delete a consultation — only creator (and Super Admin).
     */
    public function delete(User $user, Consultation $consultation): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if (! $user->can('eliminar consulta')) {
            return false;
        }

        return (int) $consultation->created_by_user_id === (int) $user->id;
    }

    /**
     * Manage diagnoses for a consultation.
     */
    public function manageDiagnoses(User $user, Consultation $consultation): Response
    {
        $edicion = $this->update($user, $consultation);

        return $edicion->allowed() || $edicion->message() !== self::MSG_EDITAR
            ? $edicion
            : Response::deny(self::MSG_DIAGNOSTICOS);
    }

    /**
     * Manage media for a consultation. Se conserva el nombre; la regla vigente es la de subir (uploadMedia).
     */
    public function manageMedia(User $user, Consultation $consultation): Response
    {
        return $this->uploadMedia($user, $consultation);
    }
}
