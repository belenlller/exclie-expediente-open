<?php

namespace App\Domain\Clinical\Actions\Dermatomes;

use App\Models\DermatomeAssessmentMark;
use DomainException;
use Illuminate\Support\Facades\DB;

final class UpdateMarkAction
{
    /**
     * @param  array<string,mixed>  $data
     */
    public function execute(DermatomeAssessmentMark $mark, array $data): DermatomeAssessmentMark
    {
        if ($mark->assessment?->immutable) {
            throw new DomainException(
                'No se puede editar un mark cuyo assessment está firmado e inmutable.'
            );
        }

        return DB::transaction(function () use ($mark, $data) {
            $mark->fill(array_filter($data, fn ($v) => $v !== null, ARRAY_FILTER_USE_BOTH));
            $mark->save();
            return $mark->refresh();
        }, attempts: 3);
    }
}
