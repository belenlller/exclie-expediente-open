<?php

namespace App\Http\Requests\Clinical;

use App\Models\DoctorResource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDoctorResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['required', Rule::in(array_keys(DoctorResource::CATEGORIES))],
            'content' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'max:10240'],
            'tags' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ];
    }
}
