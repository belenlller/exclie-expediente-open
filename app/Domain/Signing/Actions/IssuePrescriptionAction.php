<?php

namespace App\Domain\Signing\Actions;

use App\Domain\Signing\DTOs\DocumentDraft;
use App\Domain\Signing\Services\PrescriptionSnapshotter;
use App\Models\Consultation;
use App\Models\IssuedDocument;
use App\Models\SigningCertificate;
use App\Models\SigningUnlock;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpCfdi\Credentials\Credential;

/**
 * Firma y emite la receta de una consulta: un documento por grupo COFEPRIS, cada uno con su folio, snapshot
 * inmutable, SHA-256 de la cadena canónica y sello RSA-SHA256 con la e.firma del médico (vía IssueDocumentAction).
 * La fracción I (estupefacientes) NO se emite aquí: requiere el recetario especial de COFEPRIS.
 *
 * @return array<int, IssuedDocument>
 */
final class IssuePrescriptionAction
{
    public const SERIES = 'R';

    public function __construct(
        private readonly PrescriptionSnapshotter $snapshotter,
        private readonly IssueDocumentAction $issuer,
    ) {}

    public function execute(User $doctor, Consultation $consultation, Credential $credential, SigningCertificate $cert, SigningUnlock $unlock): array
    {
        $consultation->loadMissing(['patient', 'organization', 'prescriptions.medicationCatalog']);

        if ($missing = PrescriptionSnapshotter::missingIssuerData($doctor)) {
            throw ValidationException::withMessages(['perfil' => 'Para firmar la receta completa en tu perfil: '.implode(', ', $missing).'.']);
        }
        $groups = $this->snapshotter->groups($consultation);
        if (! $groups) {
            throw ValidationException::withMessages(['receta' => 'La consulta no tiene medicamentos.']);
        }
        if (isset($groups['I'])) {
            throw ValidationException::withMessages(['receta' => 'Los estupefacientes (fracción I) requieren el recetario especial con código de barras de COFEPRIS; no se emiten como receta electrónica. Quítalos de esta receta y emítelos en ese recetario.']);
        }

        $open = ['credential' => $credential, 'certificate' => $cert, 'unlock' => $unlock];

        return DB::transaction(function () use ($doctor, $consultation, $open, $groups) {
            $docs = [];
            foreach ($groups as $group => $items) {
                $group = $group === '' ? null : $group;
                $draft = new DocumentDraft($consultation, $consultation->patient, $consultation->organization_id,
                    $this->snapshotter->context($consultation), $this->snapshotter->content($group, $items));
                $docs[] = $this->issuer->sign($doctor, 'prescription', self::SERIES, $draft, $open, patientVisible: true);
            }

            return $docs;
        }, attempts: 3);
    }
}
