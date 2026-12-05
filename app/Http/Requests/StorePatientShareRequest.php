<?php

namespace App\Http\Requests;

use App\Models\Patient;
use App\Models\PatientShare;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class StorePatientShareRequest extends FormRequest
{
    /** El 403 llega en español (sin esto Laravel responde «This action is unauthorized.»). */
    protected function failedAuthorization()
    {
        throw new AuthorizationException('No puedes compartir el expediente de este paciente.');
    }

    public function authorize(): bool
    {
        $user = $this->user();
        $patient = $this->route('patient');

        if (! $user || ! $patient) {
            return false;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        // H10 (2026-11-28): el Administrador lo es de su establecimiento (como en ConsultationPolicy::view); el binding
        // de {patient} no lo filtra porque DoctorPatientScope lo deja pasar sin organización.
        if ($user->hasRole('Administrador') && (int) $patient->organization_id === (int) $user->current_organization_id) {
            return true;
        }

        // Mismo criterio que PatientShareController::canManagePatientShares (2026-11-02): la cuenta del paciente
        // se liga por user_id; el correo queda como respaldo para cuentas viejas.
        if ($user->hasRole('Paciente')) {
            return (int) $patient->user_id === (int) $user->id
                || (filled($patient->email) && mb_strtolower($patient->email) === mb_strtolower((string) $user->email));
        }

        if ($user->hasRole('Médico')) {
            return $patient->isOwnedBy($user) || (int) $patient->created_by_user_id === (int) $user->id;
        }

        return false;
    }

    public function rules(): array
    {
        return [
            'doctor_email' => ['nullable', 'email'],
            'doctor_name' => ['nullable', 'string', 'max:255'],
            'doctor_phone' => ['nullable', 'string', 'max:20'],
            'shared_categories' => ['required', 'array', 'min:1'],
            'shared_categories.*' => ['in:' . implode(',', PatientShare::ALL_CATEGORIES)],
            'message' => ['nullable', 'string', 'max:500'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:' . PatientShare::MAX_EXPIRES_DAYS],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $data = $validator->validated();

                if (empty($data['doctor_email']) && empty($data['doctor_phone'])) {
                    $validator->errors()->add(
                        'doctor_email',
                        'Debes proporcionar al menos un correo electrónico o número de teléfono del médico.'
                    );
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'shared_categories.required' => 'Debes seleccionar al menos una categoría de información para compartir.',
        ];
    }
}
