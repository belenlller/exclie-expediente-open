<?php

namespace App\Domain\Clinical\Actions;

use App\Models\RadiologyReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SignRadiologyReportAction
{
    public function execute(RadiologyReport $report, User $doctor): RadiologyReport
    {
        return DB::transaction(function () use ($report, $doctor) {
            $report->update([
                'status' => 'signed',
                'reviewed_by_user_id' => $doctor->id,
                'signed_by_user_id' => $doctor->id,
                'signed_at' => now(),
            ]);

            return $report->fresh();
        }, attempts: 3);
    }
}
