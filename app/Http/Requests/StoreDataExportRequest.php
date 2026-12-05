<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use Illuminate\Foundation\Http\FormRequest;

class StoreDataExportRequest extends FormRequest
{
    /**
     * Solo el dueño de los datos (médico titular) o el administrador de su establecimiento (2026-11-28). Antes bastaba
     * con tener sesión: una asistente o un usuario paciente podían pedir el respaldo de los pacientes que veían.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ExportScope::for($user) !== null;
    }

    public function rules(): array
    {
        return [
            // Consentimiento explícito: protege al titular (constancia de que la copia
            // salió a su pedido) y al proveedor. No es un trámite: es un checkbox.
            'consent' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'consent.required' => 'Debes confirmar que solicitas la copia de tu expediente.',
            'consent.accepted' => 'Debes confirmar que solicitas la copia de tu expediente.',
        ];
    }
}
