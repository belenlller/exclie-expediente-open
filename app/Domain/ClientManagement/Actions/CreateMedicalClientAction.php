<?php

namespace App\Domain\ClientManagement\Actions;

use App\Domain\ClientManagement\DTOs\MedicalClientDTO;
use App\Models\MedicalClient;
use Illuminate\Support\Facades\DB;

final class CreateMedicalClientAction
{
    public function execute(MedicalClientDTO $dto): MedicalClient
    {
        return DB::transaction(function () use ($dto) {
            return MedicalClient::create($dto->toAttributes());
        }, attempts: 3);
    }
}
