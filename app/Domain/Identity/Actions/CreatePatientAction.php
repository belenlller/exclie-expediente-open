<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Clinical\Events\PatientCreated as PatientCreatedEvent;
use App\Domain\Identity\DTOs\PatientDTO;
use App\Models\CurpValidation;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\PatientCreatedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreatePatientAction
{
    /**
     * Create a new patient or return an existing one if CURP matches.
     *
     * Uses $patient->wasRecentlyCreated to distinguish new vs existing.
     *
     * @throws ValidationException If CURP exists but identifiers don't match.
     */
    public function execute(PatientDTO $dto, int $orgId, User $user, ?UploadedFile $photo = null): Patient
    {
        if ($dto->curp()) {
            $existing = $this->findExistingByCurp($dto, $orgId);

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($dto, $orgId, $user, $photo) {
            $attributes = $dto->toPatientAttributes();

            if ($photo) {
                $attributes['profile_photo_path'] = $photo->store('patient-photos', 'public');
            }

            $attributes['curp_verified_at'] = $this->getRecentCurpVerification($dto->curp(), $user);

            $patient = Patient::create([
                'organization_id' => $orgId,
                'created_by_user_id' => $user->id,
                ...$attributes,
            ]);

            $this->notifyDoctorsIfNeeded($patient, $user, $orgId);

            // Disparar después del commit para que el listener vea el paciente ya persistido
            DB::afterCommit(fn () => PatientCreatedEvent::dispatch($patient, $user));

            return $patient;
        }, attempts: 3);
    }

    private function findExistingByCurp(PatientDTO $dto, int $orgId): ?Patient
    {
        $existing = Patient::where('organization_id', $orgId)
            ->where('curp', $dto->curp())
            ->first();

        if (! $existing) {
            return null;
        }

        if ($this->countMatchingIdentifiers($existing, $dto) >= 2) {
            return $existing;
        }

        throw ValidationException::withMessages([
            'curp' => 'Ya existe un paciente con este CURP pero los datos capturados no coinciden. Verifica la información.',
        ]);
    }

    private function countMatchingIdentifiers(Patient $existing, PatientDTO $dto): int
    {
        $fields = [
            'first_name',
            'paternal_last_name',
            'maternal_last_name',
            'birth_date',
            'email',
            'mobile_phone',
        ];

        $matches = 0;

        foreach ($fields as $field) {
            $existingValue = $existing->{$field};
            $incomingValue = $dto->get($field);

            if ($existingValue === null || $incomingValue === null || $incomingValue === '') {
                continue;
            }

            $existingNorm = $field === 'birth_date'
                ? $this->normalizeDate($existingValue)
                : $this->normalizeValue($existingValue);

            $incomingNorm = $field === 'birth_date'
                ? $this->normalizeDate($incomingValue)
                : $this->normalizeValue($incomingValue);

            if ($existingNorm !== null && $existingNorm === $incomingNorm) {
                $matches++;
            }
        }

        return $matches;
    }

    private function normalizeValue(mixed $value): ?string
    {
        $stringValue = trim((string) $value);

        return $stringValue === '' ? null : mb_strtolower($stringValue, 'UTF-8');
    }

    private function normalizeDate(mixed $value): ?string
    {
        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function getRecentCurpVerification(?string $curp, User $user): ?\Illuminate\Support\Carbon
    {
        if (! $curp) {
            return null;
        }

        $recent = CurpValidation::where('curp', strtoupper($curp))
            ->where('status', 'valid')
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subMinutes(15))
            ->latest()
            ->first();

        return $recent?->created_at;
    }

    private function notifyDoctorsIfNeeded(Patient $patient, User $user, int $orgId): void
    {
        if (! $user->hasRole(['Asistente', 'Enfermería'])) {
            return;
        }

        $doctors = User::role('Médico')
            ->where('current_organization_id', $orgId)
            ->where('is_active', true)
            ->get();

        foreach ($doctors as $doctor) {
            $doctor->notify(new PatientCreatedNotification($patient, $user));
        }
    }
}
