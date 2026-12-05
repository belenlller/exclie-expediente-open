<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class StoreBiosignalChannelTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'signal_type' => ['required', 'string', 'in:neurologia,cardiologia,ginecologia,general'],
            'is_shared' => ['required', 'boolean'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', 'max:64'],
            'filters' => ['nullable', 'array'],
            'filters.enabled' => ['nullable', 'array'],
            'filters.enabled.lowpass' => ['nullable', 'boolean'],
            'filters.enabled.highpass' => ['nullable', 'boolean'],
            'filters.enabled.notch' => ['nullable', 'boolean'],
            'filters.values' => ['nullable', 'array'],
            'filters.values.lowpass' => ['nullable', 'numeric', 'between:0,1000'],
            'filters.values.highpass' => ['nullable', 'numeric', 'between:0,1000'],
            'filters.values.notch' => ['nullable', 'numeric', 'between:0,1000'],
            'filters.sensitivity' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'La plantilla necesita un nombre.',
            'channels.min' => 'Selecciona al menos un canal para guardar la plantilla.',
        ];
    }
}
