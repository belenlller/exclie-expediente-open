<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMedicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'commercial_name' => 'sometimes|string|max:255',
            'generic_name' => 'nullable|string|max:255',
            'presentation' => 'nullable|string|max:100',
            'concentration' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'image_url' => 'nullable|url|max:500',
            'laboratory' => 'nullable|string|max:255',
            'tags' => 'nullable|array',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
