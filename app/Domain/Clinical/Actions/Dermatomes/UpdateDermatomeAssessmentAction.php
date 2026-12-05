<?php

namespace App\Domain\Clinical\Actions\Dermatomes;

use App\Models\DermatomeAssessment;
use DomainException;
use Illuminate\Support\Facades\DB;

final class UpdateDermatomeAssessmentAction
{
    /**
     * @param  array<string,mixed>  $data
     */
    public function execute(DermatomeAssessment $assessment, array $data): DermatomeAssessment
    {
        if ($assessment->immutable) {
            throw new DomainException(
                'Assessment está firmado e inmutable. Crea uno nuevo para registrar evolución.'
            );
        }

        return DB::transaction(function () use ($assessment, $data) {
            $assessment->fill(array_filter($data, fn ($v) => $v !== null, ARRAY_FILTER_USE_BOTH));
            $assessment->save();
            return $assessment->refresh();
        }, attempts: 3);
    }
}
