<?php

namespace App\Domain\Billing\Actions;

use App\Models\AiRecharge;
use App\Models\Receipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerateRechargeReceiptAction
{
    public function execute(AiRecharge $recharge): Receipt
    {
        $existing = Receipt::where('ai_recharge_id', $recharge->id)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($recharge) {
            $folio = Receipt::generateNextFolio($recharge->user_id, 'exclie');

            $receipt = Receipt::create([
                'user_id' => $recharge->user_id,
                'patient_id' => null,
                'payment_id' => null,
                'ai_recharge_id' => $recharge->id,
                'emitter_type' => 'exclie',
                'folio' => $folio,
                'total_amount' => $recharge->amount_mxn,
                'payment_method' => 'Pago Electronico',
                'notes' => "Recarga de {$recharge->credits} créditos Exclie",
                'issued_at' => now(),
            ]);

            $packageName = $recharge->package?->name ?? 'Paquete de créditos';

            $receipt->items()->create([
                'description' => "{$packageName} - {$recharge->credits} créditos Exclie",
                'quantity' => 1,
                'unit_price' => $recharge->amount_mxn,
                'subtotal' => $recharge->amount_mxn,
            ]);

            Log::info('Receipt generado para recarga', [
                'receipt_id' => $receipt->id,
                'folio' => $receipt->folio,
                'recharge_id' => $recharge->id,
                'user_id' => $recharge->user_id,
                'amount_mxn' => $recharge->amount_mxn,
            ]);

            return $receipt;
        }, attempts: 3);
    }
}
