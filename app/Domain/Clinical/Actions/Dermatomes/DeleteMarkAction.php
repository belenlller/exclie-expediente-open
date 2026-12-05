<?php

namespace App\Domain\Clinical\Actions\Dermatomes;

use App\Models\DermatomeAssessmentMark;
use DomainException;

final class DeleteMarkAction
{
    public function execute(DermatomeAssessmentMark $mark): void
    {
        if ($mark->assessment?->immutable) {
            throw new DomainException(
                'No se puede eliminar un mark cuyo assessment está firmado e inmutable.'
            );
        }
        $mark->delete();
    }
}
