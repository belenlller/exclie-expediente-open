<?php

namespace App\Http\Requests\SystemSetting;

use Illuminate\Foundation\Http\FormRequest;

class BulkUpdateSystemSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'settings' => 'required|array',
            'settings.*.key' => 'required|string',
            'settings.*.value' => 'required',
            'settings.*.type' => 'nullable|in:string,json,boolean,encrypted,number',
            'settings.*.category' => 'nullable|string',
            'settings.*.description' => 'nullable|string',
            'settings.*.is_encrypted' => 'nullable|boolean',
            'settings.*.is_system' => 'nullable|boolean',
        ];
    }
}
