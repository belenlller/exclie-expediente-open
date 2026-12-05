<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Models\Consultation;
use App\Models\ConsultationVersion;

/**
 * Guarda la versión previa completa de una consulta antes de modificarla (NOM-024 3.42: reconstruir estados
 * anteriores). Es el mismo camino para la edición normal, lo que agrega el Residente y el dictado (D-15).
 * Se llama dentro de la transacción que hace el cambio, para que se revierta con él.
 *
 * La versión entra a la cadena de huellas de consultation_versions (NOM-024 6.6.2): aquí solo se inserta; se sella
 * después del commit, sin candados globales dentro de la transacción clínica. Antes de leer la versión previa y su
 * número se toma el candado de ESTA consulta (el mismo renglón que la edición va a cambiar): dos ediciones de la misma
 * consulta ya no leen el mismo estado ni el mismo número, y las de otras consultas no esperan.
 */
final class RecordConsultationVersionAction
{
    public function execute(Consultation $consultation, ?string $editReason = null, ?int $editedByUserId = null): ConsultationVersion
    {
        Consultation::withoutGlobalScopes()->whereKey($consultation->id)->lockForUpdate()->first(['id']);

        $snapshot = $consultation->fresh()->load([
            'diagnoses',
            'prescriptions',
            'orders',
            'studyOrders',
            'vaccines',
            'surgicalNote',
            'presentIllnesses',
        ])->toArray();

        $version = new ConsultationVersion([
            'consultation_id' => $consultation->id,
            'version' => ((int) $consultation->versions()->max('version')) + 1,
            'snapshot' => $snapshot,
            'edited_by_user_id' => $editedByUserId ?? auth()->id(),
            'edit_reason' => $editReason !== null && trim($editReason) !== '' ? trim($editReason) : null,
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255) ?: null,
        ]);
        CadenaDeHuellas::agregar($version, (int) $consultation->organization_id);

        return $version;
    }
}
