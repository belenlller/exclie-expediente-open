<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRadiologyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('report');

        return $this->user() !== null && $report->canBeEdited();
    }

    public function rules(): array
    {
        return [
            'findings_text' => ['nullable', 'string', 'max:10000'],
            'impression_text' => ['nullable', 'string', 'max:5000'],
            'technique_text' => ['nullable', 'string', 'max:2000'],
            'clinical_info' => ['nullable', 'string', 'max:2000'],
            'comparison_text' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
