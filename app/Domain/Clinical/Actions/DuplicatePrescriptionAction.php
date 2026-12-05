<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Events\ConsultationCreated;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DuplicatePrescriptionAction
{
    /**
     * @throws ValidationException si el paciente de la consulta origen no es visible para quien duplica en su
     *                             establecimiento actual (R2 de la revisión del 2026-11-28)
     */
    public function execute(Consultation $source, User $actor): Consultation
    {
        // Duplicar crea una consulta nueva en el paciente de la consulta origen: pasa por la misma barrera que crearla.
        // Ver la consulta no basta, porque su creador siempre la ve aunque ya no tenga acceso al paciente.
        $guard = app(ConsultationAccessGuard::class);
        if (! $guard->patientIsVisible($actor, (int) $source->patient_id, (int) $source->organization_id)) {
            throw ValidationException::withMessages(['patient_id' => ConsultationAccessGuard::PATIENT_NOT_VISIBLE]);
        }

        // `$new =` y no `return`: la bitácora de abajo tiene que correr (D-17).
        $new = DB::transaction(function () use ($source, $actor) {
            $sourceDate = $source->consulted_at?->timezone(config('app.timezone'))->format('d/m/Y') ?? '—';

            $new = Consultation::create([
                'organization_id' => $source->organization_id,
                'patient_id' => $source->patient_id,
                'doctor_id' => $source->doctor_id,
                'service_id' => $source->service_id,
                'created_by_user_id' => $actor->id,
                'consulted_at' => orgNow(),
                'visit_kind' => 'SUBSECUENTE',
                'reason' => 'Renovación de receta del '.$sourceDate,
            ]);

            foreach ($source->prescriptions as $item) {
                ConsultationPrescription::create([
                    'consultation_id' => $new->id,
                    'medication_id' => $item->medication_id,
                    'medication' => $item->medication,
                    'dosage' => $item->dosage,
                    'frequency' => $item->frequency,
                    'duration' => $item->duration,
                    'route' => $item->route,
                    'presentation' => $item->presentation,
                    'notes' => $item->notes,
                    // COFEPRIS: sin el grupo, la receta renovada salía en la hoja común (D-09).
                    'controlled_group' => $item->controlled_group,
                ]);
            }

            DB::afterCommit(fn () => ConsultationCreated::dispatch($new));

            return $new;
        }, attempts: 3);

        // Toda consulta que nace queda en la bitácora, como la de la pantalla completa (D-17).
        ClinicalAuditLogger::log('consultation.created', $new, request(), [
            'via' => 'duplicar_receta',
            'source_consultation_id' => $source->id,
        ]);

        return $new;
    }
}
