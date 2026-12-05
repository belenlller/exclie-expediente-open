<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Signing\Services\DocumentTypes;
use App\Models\IssuedDocument;
use Illuminate\Support\Collection;

/** Documentos firmados que el paciente puede ver y descargar (issued_documents.patient_visible), de cualquier clase. */
final class SignedDocumentCatalog
{
    public static function label(string $type): string
    {
        return DocumentTypes::label($type);
    }

    /**
     * @param  list<int>  $patientIds
     * @return Collection<int, IssuedDocument>
     */
    public static function forPatients(array $patientIds): Collection
    {
        return IssuedDocument::query()
            ->whereIn('patient_id', $patientIds)
            ->where('patient_visible', true)
            ->with(['issuer:id,name', 'replacedBy:id,uuid,folio_display,type'])
            ->orderByDesc('issued_at')
            ->get();
    }

    public static function toPortalArray(IssuedDocument $d): array
    {
        return [
            'uuid' => $d->uuid,
            'type' => $d->type,
            'type_label' => self::label($d->type),
            'folio' => $d->folio_display,
            'issued_at' => $d->issued_at?->toIso8601String(),
            'issuer' => $d->issuer?->name,
            'status' => $d->isCancelled() ? 'cancelled' : 'valid',
            'cancelled_at' => $d->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $d->isCancelled() ? $d->cancellation_reason : null,
            'replaced_by' => $d->replacedBy ? [
                'uuid' => $d->replacedBy->uuid,
                'folio' => $d->replacedBy->folio_display,
                'type_label' => self::label($d->replacedBy->type),
            ] : null,
            'pdf_url' => route('c26.portal.signed-documents.pdf', $d->uuid),
            'verify_url' => $d->verificationUrl(),
        ];
    }
}
