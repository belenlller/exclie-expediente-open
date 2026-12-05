<?php

namespace App\Http\Requests\SystemSetting;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $key = $this->route('key');

        return [
            'key' => "sometimes|required|string|max:255|unique:system_settings,key,{$key},key",
            'value' => 'required',
            'type' => 'nullable|in:string,json,boolean,encrypted,number',
            'category' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'is_encrypted' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'key.unique' => 'Esta clave ya existe.',
            'value.required' => 'El valor es obligatorio.',
            'type.in' => 'El tipo debe ser: string, json, boolean, encrypted o number.',
        ];
    }
}
