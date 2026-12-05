<?php

namespace App\Http\Controllers;

use App\Http\Requests\PatientPortal\PatientSelfUpdateRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\MxState;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        $isPaciente = $user->hasRole('Paciente');
        $patientRecord = $isPaciente
            ? $user->primaryPatientRecord($user->current_organization_id ?? null) ?? $user->primaryPatientRecord()
            : null;

        $patientData = $patientRecord ? [
            'id' => $patientRecord->id,
            'first_name' => $patientRecord->first_name,
            'paternal_last_name' => $patientRecord->paternal_last_name,
            'maternal_last_name' => $patientRecord->maternal_last_name,
            'sex' => $patientRecord->sex,
            'birth_date' => optional($patientRecord->birth_date)->format('Y-m-d'),
            'birth_place' => $patientRecord->birth_place,
            'birth_state_id' => $patientRecord->birth_state_id,
            'nationality' => $patientRecord->nationality,
            'curp' => $patientRecord->curp,
            'rfc' => $patientRecord->rfc,
            'nss' => $patientRecord->nss,
            'passport_number' => $patientRecord->passport_number,
            'email' => $patientRecord->email,
            'mobile_phone' => $patientRecord->mobile_phone,
            'home_phone' => $patientRecord->home_phone,
            'emergency_contact_name' => $patientRecord->emergency_contact_name,
            'emergency_phone' => $patientRecord->emergency_phone,
            'emergency_contact_relationship' => $patientRecord->emergency_contact_relationship,
            'marital_status' => $patientRecord->marital_status,
            'blood_type' => $patientRecord->blood_type,
            'occupation' => $patientRecord->occupation,
            'education_level' => $patientRecord->education_level,
            'religion' => $patientRecord->religion,
            'address_street' => $patientRecord->address_street,
            'address_ext_number' => $patientRecord->address_ext_number,
            'address_int_number' => $patientRecord->address_int_number,
            'address_neighborhood' => $patientRecord->address_neighborhood,
            'address_postal_code' => $patientRecord->address_postal_code,
            'address_state_id' => $patientRecord->address_state_id,
            'address_reference' => $patientRecord->address_reference,
            'referred_by' => $patientRecord->referred_by,
            'affiliation' => $patientRecord->affiliation,
            'dependency' => $patientRecord->dependency,
        ] : null;

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'logo_url' => $user->logo_path
                ? Storage::url($user->logo_path)
                : null,
            'profileData' => [
                'professional_title' => $user->professional_title ?? 'Dr.',
                'name' => $user->name,
                'email' => $user->email,
                'first_name' => $user->first_name,
                'last_name_paternal' => $user->last_name_paternal,
                'last_name_maternal' => $user->last_name_maternal,
                'mobile_phone' => $user->mobile_phone,
                'home_phone' => $user->home_phone,
                'professional_license' => $user->professional_license,
                'specialty_license' => $user->specialty_license,
                'specialty' => $user->specialty,
                'ssa_registry' => $user->ssa_registry,
                'university' => $user->university,
                'institution' => $user->institution,
                'office_hours_start' => $user->office_hours_start,
                'office_hours_end' => $user->office_hours_end,
                'professional_statement' => $user->professional_statement,
                'rfc' => $user->rfc,
                'curp' => $user->curp,
                'clabe' => $user->clabe,
                // Google: identidad (login) y agenda (Calendar) son cosas distintas.
                'google_linked' => ! empty($user->google_id),
                'google_email' => $user->google_email,
                'google_calendar_enabled' => (bool) $user->google_calendar_enabled,
            ],
            'patientData' => $patientData,
            'states' => $isPaciente
                ? MxState::query()->orderBy('name')->get(['id', 'name'])
                : [],
        ]);
    }

    /**
     * Update the user's profile information (V1 — redirige a /profile).
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $this->performProfileUpdate($request);

        return Redirect::route('profile.edit');
    }

    /**
     * Update the user's profile information (V2 — redirige a /v2/profile).
     */
    public function updateV2(ProfileUpdateRequest $request): RedirectResponse
    {
        $this->performProfileUpdate($request);

        return Redirect::route('v2.profile.edit');
    }

    /**
     * Shared logic for profile update (used by V1 and V2).
     */
    private function performProfileUpdate(ProfileUpdateRequest $request): void
    {
        Log::info('Profile update request received', [
            'validated_data' => $request->validated(),
            'user_id' => $request->user()->id,
        ]);

        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        // Una CURP nueva invalida la verificación RENAPO de la anterior.
        if ($request->user()->isDirty('curp')) {
            $request->user()->curp_verified_at = null;
        }

        $request->user()->save();

        Log::info('Profile updated successfully', [
            'user_id' => $request->user()->id,
            'updated_fields' => $request->user()->getChanges(),
        ]);
    }

    /**
     * Self-update endpoint for users with role Paciente.
     * Updates the patients table (NOT users), targeting the Patient record
     * linked via FK patients.user_id.
     */
    public function updatePatientSelf(PatientSelfUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $patient = $user->primaryPatientRecord($user->current_organization_id ?? null)
            ?? $user->primaryPatientRecord();

        if (! $patient) {
            return Redirect::route('v2.profile.edit')->withErrors([
                'patient' => 'No se encontró tu expediente asociado.',
            ]);
        }

        $patient->fill($request->validated());
        $patient->save();

        Log::info('Patient self-profile updated', [
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'updated_fields' => $patient->getChanges(),
        ]);

        return Redirect::route('v2.profile.edit');
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'max:2048'],
        ]);

        $user = $request->user();

        if ($user->logo_path) {
            Storage::disk('public')->delete($user->logo_path);
        }

        $path = $request->file('logo')->store('doctor-logos', 'public');
        $user->update(['logo_path' => $path]);

        return back();
    }

    public function deleteLogo(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->logo_path) {
            Storage::disk('public')->delete($user->logo_path);
            $user->update(['logo_path' => null]);
        }

        return back();
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
