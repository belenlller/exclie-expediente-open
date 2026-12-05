<?php

namespace App\Domain\Signing\Contracts;

use App\Domain\Signing\DTOs\DocumentDraft;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Un tipo de documento firmable: qué se firma (content/context del snapshot), con qué serie de folio y si el paciente
 * lo recibe. El encabezado (folio, emisor, paciente, certificado) lo arma IssueDocumentAction igual para todos.
 */
interface DocumentSnapshotter
{
    /** Valor de issued_documents.type y nombre de la vista resources/views/clinical/pdf/signed/{type}.blade.php */
    public function type(): string;

    /** Serie de folio propia del tipo (consecutivo por médico). */
    public function series(): string;

    public function patientVisible(): bool;

    /** true = una sola versión vigente por fuente: emitir otra cancela (firmado) la anterior y la liga. */
    public function supersedesPrevious(): bool;

    /** Valida y arma lo que se va a firmar. Lanza ValidationException con el motivo si falta algo. */
    public function draft(User $doctor, Model $source, array $input): DocumentDraft;

    /** Efectos en la fuente al emitir (p. ej. marcar el informe radiológico como firmado). Corre dentro de la transacción. */
    public function issued(User $doctor, Model $source): void;
}
