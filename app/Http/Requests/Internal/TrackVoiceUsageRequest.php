<?php

namespace App\Http\Requests\Internal;

use Illuminate\Foundation\Http\FormRequest;

class TrackVoiceUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'feature' => 'required|string|max:64',
            'model_string' => 'required|string|max:128',
            'input_tokens' => 'required|integer|min:0',
            'output_tokens' => 'required|integer|min:0',
            'response_ms' => 'nullable|integer|min:0',
            'context' => 'nullable|string|max:255',
        ];
    }
}
