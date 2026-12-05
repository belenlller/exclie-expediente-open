<?php

namespace App\Http\Requests\Signing;

use App\Domain\Signing\Services\ComplianceRollout;
use Illuminate\Foundation\Http\FormRequest;

class UnlockSigningKeyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ComplianceRollout::enabledFor($this->user());
    }

    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:255']];
    }
}
