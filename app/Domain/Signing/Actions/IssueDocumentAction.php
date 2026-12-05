<?php

namespace App\Domain\Signing\Actions;

use App\Domain\Signing\Contracts\DocumentSnapshotter;
use App\Domain\Signing\DTOs\DocumentDraft;
use App\Domain\Signing\Services\CanonicalJson;
use App\Domain\Signing\Services\ComplianceRollout;
use App\Domain\Signing\Services\FolioAllocator;
use App\Domain\Signing\Services\Nom151Stamper;
use App\Jobs\StampIssuedDocumentNom151Job;
use App\Models\Consultation;
use App\Domain\Signing\Services\PrescriptionSnapshotter;
use App\Domain\Signing\Services\SnapshotParts;
use App\Models\IssuedDocument;
use App\Models\Organization;
use App\Models\SigningCertificate;
use App\Models\SigningEvent;
use App\Models\SigningUnlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpCfdi\Credentials\Credential;

/**
 * Emisor genérico de documentos firmados: folio de la serie del tipo, snapshot inmutable (encabezado + emisor +
 * paciente + lo propio del tipo), SHA-256 de la cadena canónica y sello RSA-SHA256 con la e.firma del médico.
 * Si el tipo admite una sola versión vigente, la anterior se cancela con firma y queda ligada a la nueva.
 */
final class IssueDocumentAction
{
    public function __construct(
        private readonly FolioAllocator $folios,
        private readonly CancelIssuedDocumentAction $cancel,
    ) {}

    /** @param array{credential:Credential,certificate:SigningCertificate,unlock:SigningUnlock} $open */
    public function execute(User $doctor, DocumentSnapshotter $type, Model $source, array $input, array $open): IssuedDocument
    {
        if ($missing = PrescriptionSnapshotter::missingIssuerData($doctor)) {
            throw ValidationException::withMessages(['perfil' => 'Para firmar documentos completa en tu perfil: '.implode(', ', $missing).'.']);
        }
        $draft = $type->draft($doctor, $source, $input);
        $previous = $type->supersedesPrevious() ? $this->current($type->type(), $source) : null;
        if ($previous && CanonicalJson::encode($previous->snapshotData()['content'] ?? []) === CanonicalJson::encode($draft->content)) {
            throw ValidationException::withMessages(['documento' => "Ya está firmado ({$previous->folio_display}) y no ha cambiado desde entonces."]);
        }
        // H12 (2026-11-28): sustituir cancela la versión vigente, y cancelar solo lo puede su emisor
        // (CancelIssuedDocumentRequest). Sobre una consulta (orden de estudios, nota) no se sustituye la de otro médico.
        if ($previous && $source instanceof Consultation && (int) $previous->issuer_user_id !== (int) $doctor->id) {
            throw ValidationException::withMessages(['documento' => "La versión vigente ({$previous->folio_display}) la firmó otro médico; solo quien la firmó puede sustituirla o cancelarla."]);
        }

        return DB::transaction(function () use ($doctor, $type, $source, $draft, $open, $previous) {
            $type->issued($doctor, $source);
            $doc = $this->sign($doctor, $type->type(), $type->series(), $draft, $open, $type->patientVisible(), $previous);
            if ($previous) {
                $this->cancel->execute($doctor, $previous, "Sustituido por {$doc->folio_display}", $open['credential'], $doc);
            }

            return $doc;
        }, attempts: 3);
    }

    /**
     * Firma y guarda UN documento. Llamar dentro de una transacción (el folio se reserva con bloqueo).
     *
     * @param  array{credential:Credential,certificate:SigningCertificate,unlock:SigningUnlock}  $open
     */
    public function sign(User $doctor, string $type, string $series, DocumentDraft $draft, array $open, bool $patientVisible, ?IssuedDocument $replaces = null): IssuedDocument
    {
        $cert = $open['certificate'];
        $issuedAt = now();
        $ids = [
            'uuid' => (string) Str::uuid(),
            'series' => $series,
            'folio' => $this->folios->next($doctor, $series),
            'issued_at' => $issuedAt,
            'certificate_serial' => $cert->serial_number,
        ];
        $org = $draft->organizationId ? Organization::find($draft->organizationId) : null;
        $snapshot = SnapshotParts::header($type, $ids) + [
            'issuer' => SnapshotParts::issuer($doctor, $org, $cert->serial_number),
            'patient' => SnapshotParts::patient($draft->patient),
            'context' => $draft->context,
            'content' => $draft->content,
        ];
        $canonical = CanonicalJson::signable($snapshot);

        $doc = IssuedDocument::create([
            'uuid' => $ids['uuid'],
            'verification_token' => Str::random(32),
            'organization_id' => $draft->organizationId,
            'issuer_user_id' => $doctor->id,
            'patient_id' => $draft->patient->id,
            'type' => $type,
            'source_type' => $draft->source::class,
            'source_id' => $draft->source->getKey(),
            'series' => $series,
            'folio' => $ids['folio'],
            'folio_display' => $series.'-'.str_pad((string) $ids['folio'], 6, '0', STR_PAD_LEFT),
            'schema_version' => 1,
            'snapshot' => CanonicalJson::encode($snapshot),
            'canonical_string' => $canonical,
            'content_sha256' => hash('sha256', $canonical),
            'signature' => base64_encode($open['credential']->sign($canonical, OPENSSL_ALGO_SHA256)),
            'certificate_id' => $cert->id,
            'certificate_serial' => $cert->serial_number,
            'issued_at' => $issuedAt,
            'status' => IssuedDocument::STATUS_ISSUED,
            'patient_visible' => $patientVisible,
            'replaces_id' => $replaces?->id,
        ]);

        SigningEvent::record('signed', $doctor, [
            'certificate_id' => $cert->id, 'unlock_id' => $open['unlock']->id, 'issued_document_id' => $doc->id,
        ], ['tipo' => $type, 'folio' => $doc->folio_display, 'sha256' => $doc->content_sha256]);

        // NOM-151: constancia de conservación del PSC, fuera de la transacción (no frena la firma si el PSC tarda).
        $nom151 = app(Nom151Stamper::class);
        if ($nom151->enabled() && (! $nom151->isDemo() || ComplianceRollout::enabledFor($doctor))) {
            $doc->update(['nom151_status' => Nom151Stamper::PENDING]);
            DB::afterCommit(fn () => StampIssuedDocumentNom151Job::dispatch($doc->id));
        }

        return $doc;
    }

    /** Versión vigente (no cancelada) de un tipo para una fuente. */
    public function current(string $type, Model $source): ?IssuedDocument
    {
        return IssuedDocument::where('type', $type)->where('source_type', $source::class)->where('source_id', $source->getKey())
            ->where('status', IssuedDocument::STATUS_ISSUED)->latest('id')->first();
    }
}
