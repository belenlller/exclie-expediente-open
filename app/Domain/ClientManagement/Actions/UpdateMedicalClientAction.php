<?php

namespace App\Domain\ClientManagement\Actions;

use App\Domain\ClientManagement\DTOs\MedicalClientDTO;
use App\Models\MedicalClient;
use Illuminate\Support\Facades\DB;

final class UpdateMedicalClientAction
{
    public function execute(MedicalClient $client, MedicalClientDTO $dto): MedicalClient
    {
        return DB::transaction(function () use ($client, $dto) {
            $client->update($dto->toAttributes());

            return $client->refresh();
        }, attempts: 3);
    }
}
