<?php

namespace App\Domain\Clinical\Actions\Dermatomes;

use App\Domain\Clinical\DTOs\Dermatomes\DermatomeMarkDTO;
use App\Models\DermatomeAssessment;
use App\Models\DermatomeAssessmentMark;
use DomainException;
use Illuminate\Support\Facades\DB;

final class AddMarkAction
{
    public function execute(DermatomeAssessment $assessment, DermatomeMarkDTO $dto): DermatomeAssessmentMark
    {
        if ($assessment->immutable) {
            throw new DomainException(
                'No se pueden agregar marks a un assessment firmado e inmutable.'
            );
        }

        return DB::transaction(function () use ($assessment, $dto) {
            return DermatomeAssessmentMark::create([
                'dermatome_assessment_id' => $assessment->id,
                'dermatome_id' => $dto->dermatomeId,
                'side' => $dto->side,
                'color' => $dto->color,
                'pain_level' => $dto->painLevel,
                'pain_type' => $dto->painType,
                'notes' => $dto->notes,
            ]);
        }, attempts: 3);
    }
}
