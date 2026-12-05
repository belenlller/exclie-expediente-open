<?php

namespace App\Domain\Clinical\Actions\Dermatomes;

use App\Domain\Clinical\DTOs\Dermatomes\CreateDermatomeAssessmentDTO;
use App\Domain\Clinical\Events\DermatomeAssessmentCreated;
use App\Models\DermatomeAssessment;
use Illuminate\Support\Facades\DB;

final class CreateDermatomeAssessmentAction
{
    public function execute(CreateDermatomeAssessmentDTO $dto): DermatomeAssessment
    {
        return DB::transaction(function () use ($dto) {
            $assessment = DermatomeAssessment::create([
                'patient_id' => $dto->patientId,
                'consultation_id' => $dto->consultationId,
                'doctor_id' => $dto->doctorId,
                'organization_id' => $dto->organizationId,
                'figure' => $dto->figure,
                'event_label' => $dto->eventLabel,
                'notes' => $dto->notes,
                'source_type' => 'native',
                'immutable' => false,
            ]);

            DB::afterCommit(fn () => DermatomeAssessmentCreated::dispatch($assessment));

            return $assessment;
        }, attempts: 3);
    }
}
