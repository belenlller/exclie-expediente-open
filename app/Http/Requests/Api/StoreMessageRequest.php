<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermissionTo('enviar mensajes') ?? false;
    }

    public function rules(): array
    {
        return [
            'body' => 'required|string',
            'subject' => 'nullable|string|max:255',
            'receiver_id' => 'required|exists:users,id',
        ];
    }
}
