<?php

namespace App\Domain\ClientManagement\Actions;

use App\Domain\ClientManagement\DTOs\ClientStaffDTO;
use App\Models\ClientStaff;
use Illuminate\Support\Facades\DB;

final class ManageClientStaffAction
{
    public function addStaff(ClientStaffDTO $dto): ClientStaff
    {
        return DB::transaction(function () use ($dto) {
            return ClientStaff::create($dto->toAttributes());
        }, attempts: 3);
    }

    public function removeStaff(ClientStaff $staff): void
    {
        DB::transaction(function () use ($staff) {
            $staff->update([
                'is_active' => false,
                'terminated_at' => now(),
            ]);
            $staff->delete();
        }, attempts: 3);
    }
}
