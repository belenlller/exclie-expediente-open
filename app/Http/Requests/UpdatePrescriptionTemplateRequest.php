<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePrescriptionTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template && $template->user_id === $this->user()?->id;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'type' => 'required|in:prescription,insurance_report,study_order,receipt',
            'layout_data' => 'required|array',
            'background_image' => 'nullable|image|max:2048',
            'remove_background' => 'boolean',
            'is_active' => 'boolean',
            // Hoja pre-impresa (solo texto). Vacío = plantilla clásica con fondo, carta.
            'paper_preset' => 'nullable|in:'.implode(',', array_keys(\App\Models\PrescriptionTemplate::PAPER_PRESETS)),
            'offset_x_pt' => 'nullable|numeric|between:-72,72',
            'offset_y_pt' => 'nullable|numeric|between:-72,72',
            // Giro para impresoras que meten la hoja de pie (solo hoja pre-impresa).
            'print_rotation' => 'nullable|integer|in:'.implode(',', \App\Models\PrescriptionTemplate::PRINT_ROTATIONS),
        ];
    }
}
