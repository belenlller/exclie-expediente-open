<?php

declare(strict_types=1);

namespace App\Domain\Demo\Actions;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;

/**
 * Borra TODO el contenido clínico de la organización demo.
 *
 * Orden obligado: consultations y patients se borran vía Eloquent (chunked,
 * forceDelete) para que Scout des-indexe de Meilisearch — un cascade puro de
 * DB dejaría documentos huérfanos en el índice. Los hijos (diagnósticos,
 * recetas, antecedentes, alergias, pivote doctor_patient) sí cascadean en DB.
 */
final class WipeDemoDataAction
{
    /** @return array{appointments: int, consultations: int, patients: int} */
    public function execute(Organization $org, User $demoUser): array
    {
        $counts = ['appointments' => 0, 'consultations' => 0, 'patients' => 0];

        $counts['appointments'] = Appointment::withoutGlobalScopes()
            ->where('user_id', $demoUser->id)
            ->forceDelete();

        Consultation::withoutGlobalScopes()
            ->withTrashed()
            ->where('organization_id', $org->id)
            ->chunkById(200, function ($consultations) use (&$counts) {
                foreach ($consultations as $consultation) {
                    $consultation->forceDelete();
                    $counts['consultations']++;
                }
            });

        Patient::withoutGlobalScopes()
            ->withTrashed()
            ->where('organization_id', $org->id)
            ->chunkById(200, function ($patients) use (&$counts) {
                foreach ($patients as $patient) {
                    $patient->forceDelete();
                    $counts['patients']++;
                }
            });

        return $counts;
    }
}
