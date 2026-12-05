<?php

namespace App\Domain\Signing\Actions;

use App\Models\IssuedDocument;
use App\Models\SigningEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpCfdi\Credentials\Credential;

/** Cancela un documento emitido con motivo, firmando la cancelación. Nunca se edita ni se borra. */
final class CancelIssuedDocumentAction
{
    public function execute(User $doctor, IssuedDocument $doc, string $reason, Credential $credential, ?IssuedDocument $replacedBy = null): IssuedDocument
    {
        if ($doc->isCancelled()) {
            throw ValidationException::withMessages(['reason' => 'El documento ya estaba cancelado.']);
        }

        return DB::transaction(function () use ($doctor, $doc, $reason, $credential, $replacedBy) {
            $at = now();
            $chain = 'CANCEL|'.$doc->uuid.'|'.$doc->content_sha256.'|'.$reason.'|'.$at->copy()->utc()->format('Y-m-d\TH:i:s\Z');
            $doc->update([
                'status' => IssuedDocument::STATUS_CANCELLED,
                'cancelled_at' => $at,
                'cancelled_by' => $doctor->id,
                'cancellation_reason' => $reason,
                'cancellation_signature' => base64_encode($credential->sign($chain, OPENSSL_ALGO_SHA256)),
                'replaced_by_id' => $replacedBy?->id,
            ]);
            SigningEvent::record('cancelled', $doctor, ['certificate_id' => $doc->certificate_id, 'issued_document_id' => $doc->id], ['motivo' => $reason]);

            return $doc->fresh();
        }, attempts: 3);
    }
}
