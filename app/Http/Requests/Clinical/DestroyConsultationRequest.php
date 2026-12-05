<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Borrar (soft delete) una consulta exige motivo — NOM-004, auditoría calidad 2026-10-02.
 * Solo Super Admin puede borrar.
 */
class DestroyConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Super Admin');
    }

    public function rules(): array
    {
        return [
            'deleted_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['deleted_reason' => 'motivo de la eliminación'];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'Solo Super Admin puede eliminar consultas.');
    }
}
