<?php

namespace App\Http\Requests\Signing;

use App\Domain\Signing\Services\ComplianceRollout;
use Illuminate\Foundation\Http\FormRequest;

/** Emitir un documento firmado: solo médicos con el programa Cumplimiento 2026 activo. */
class IssueSignedDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ComplianceRollout::enabledFor($user) && $user->hasAnyRole(['Médico', 'Super Admin']);
    }

    public function rules(): array
    {
        return [];
    }
}
