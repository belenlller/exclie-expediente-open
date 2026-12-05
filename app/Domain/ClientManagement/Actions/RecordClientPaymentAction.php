<?php

namespace App\Domain\ClientManagement\Actions;

use App\Models\ClientPayment;
use Illuminate\Support\Facades\DB;

final class RecordClientPaymentAction
{
    public function execute(array $attributes): ClientPayment
    {
        return DB::transaction(function () use ($attributes) {
            return ClientPayment::create($attributes);
        }, attempts: 3);
    }
}
