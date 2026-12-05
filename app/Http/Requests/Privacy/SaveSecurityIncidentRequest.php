<?php

namespace App\Http\Requests\Privacy;

use App\Http\Requests\Privacy\Concerns\ValidatesSecurityIncidentText;
use App\Models\SecurityIncident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Alta y edición de una vulneración. Solo Super Admin (SecurityIncidentPolicy). */
class SaveSecurityIncidentRequest extends FormRequest
{
    use ValidatesSecurityIncidentText;

    public function authorize(): bool
    {
        $user = $this->user();
        $incident = $this->route('securityIncident');

        return $user !== null && ($incident instanceof SecurityIncident
            ? $user->can('update', $incident)
            : $user->can('create', SecurityIncident::class));
    }

    public function rules(): array
    {
        $text = fn (int $max, bool $required = false) => [$required ? 'required' : 'nullable', 'string', 'max:'.$max, $this->withoutPersonalIdentifiers()];

        return [
            'title' => $text(160, true),
            'type' => ['required', Rule::in(array_keys(SecurityIncident::TYPES))],
            'detected_at' => ['required', 'string', $this->localDateTimeNotInFuture()],
            'occurred_at' => ['nullable', 'string', $this->localDateTimeNotInFuture()],
            'description' => $text(10000, true),
            'data_categories' => ['required', 'array', 'min:1'],
            'data_categories.*' => ['string', 'distinct', Rule::in(array_keys(SecurityIncident::DATA_CATEGORIES))],
            'establishments' => ['present', 'array', 'max:500'],
            'establishments.*.organization_id' => ['required', 'integer', 'distinct', 'exists:organizations,id'],
            'establishments.*.affected_patients_count' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'affected_staff_count' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'counts_are_estimates' => ['boolean'],
            'containment_measures' => $text(5000),
            'holder_summary' => $text(5000),
            'holder_recommendations' => $text(5000),
            'post_review' => $text(10000),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $detected = self::parseLocal($this->input('detected_at'));
            $occurred = self::parseLocal($this->input('occurred_at'));
            if ($detected && $occurred && $occurred->gt($detected)) {
                $v->errors()->add('occurred_at', 'La fecha en que ocurrió no puede ser posterior a la de detección.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Ponle un título corto, sin nombres de personas.',
            'description.required' => 'Describe qué pasó, sin nombres ni datos de personas.',
            'data_categories.required' => 'Marca al menos una categoría de datos.',
            'establishments.*.organization_id.distinct' => 'Ese establecimiento ya está en la lista.',
        ];
    }
}
