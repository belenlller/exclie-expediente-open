<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\AcceptLegalDocumentsDTO;
use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Registra la aceptación versionada (fecha, IP, navegador, medio) de los documentos legales vigentes. */
final class AcceptLegalDocumentsAction
{
    /** @param iterable<LegalDocument> $documents documentos vigentes que el usuario debe aceptar */
    public function execute(User $user, ?Patient $patient, iterable $documents, AcceptLegalDocumentsDTO $dto): int
    {
        $pending = collect($documents)->filter(fn (LegalDocument $d) => in_array($d->id, $dto->documentIds, true));

        return DB::transaction(function () use ($user, $patient, $pending, $dto) {
            foreach ($pending as $doc) {
                LegalAcceptance::create([
                    'legal_document_id' => $doc->id,
                    'type' => $doc->type,
                    'version' => $doc->version,
                    'user_id' => $user->id,
                    'patient_id' => $patient?->id,
                    'channel' => $dto->channel,
                    'accepted_at' => now(),
                    'ip' => $dto->ip,
                    'user_agent' => $dto->userAgent,
                ]);
            }

            return $pending->count();
        }, attempts: 3);
    }
}
