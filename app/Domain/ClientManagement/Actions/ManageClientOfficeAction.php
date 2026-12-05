<?php

namespace App\Domain\ClientManagement\Actions;

use App\Domain\ClientManagement\DTOs\ClientOfficeDTO;
use App\Models\ClientOffice;
use Illuminate\Support\Facades\DB;

final class ManageClientOfficeAction
{
    public function create(ClientOfficeDTO $dto): ClientOffice
    {
        return DB::transaction(function () use ($dto) {
            return ClientOffice::create($dto->toAttributes());
        }, attempts: 3);
    }

    public function update(ClientOffice $office, ClientOfficeDTO $dto): ClientOffice
    {
        return DB::transaction(function () use ($office, $dto) {
            $office->update($dto->toAttributes());

            return $office->refresh();
        }, attempts: 3);
    }
}
