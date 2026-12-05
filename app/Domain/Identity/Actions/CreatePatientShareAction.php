<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\DTOs\PatientShareDTO;
use App\Models\PatientShare;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreatePatientShareAction
{
    public function execute(PatientShareDTO $dto): PatientShare
    {
        // P1-3: si el paciente revocó «compartir con otros médicos», solo él puede compartir (desde su portal).
        // (StorePatientShareRequest ya garantiza que un Paciente solo comparte su propio expediente.)
        $actor = auth()->user();
        $isThePatient = $actor && $actor->hasRole('Paciente');
        if (! $isThePatient) {
            \App\Domain\Privacy\Services\PatientConsentGate::ensure($dto->patientId, 'share_doctors', 'doctor_email');
        }

        return DB::transaction(function () use ($dto) {
            $existingDoctor = $this->findExistingDoctor($dto);

            $this->ensureNoDuplicate($dto, $existingDoctor);

            return PatientShare::create([
                'patient_id' => $dto->patientId,
                'patient_user_id' => $dto->patientUserId,
                'doctor_id' => $existingDoctor?->id,
                'doctor_email' => $dto->doctorEmail,
                'doctor_name' => $dto->doctorName,
                'doctor_phone' => $dto->doctorPhone,
                'shared_categories' => $dto->sharedCategories,
                'message' => $dto->message,
                'status' => $existingDoctor ? 'active' : 'pending',
                'accepted_at' => $existingDoctor ? now() : null,
                'expires_at' => $dto->expiresInDays
                    ? now()->addDays($dto->expiresInDays)
                    : null,
            ]);
        }, attempts: 3);
    }

    private function findExistingDoctor(PatientShareDTO $dto): ?User
    {
        if (empty($dto->doctorEmail)) {
            return null;
        }

        return User::where('email', $dto->doctorEmail)
            ->whereHas('roles', fn ($q) => $q->where('name', 'Médico'))
            ->first();
    }

    private function ensureNoDuplicate(PatientShareDTO $dto, ?User $existingDoctor): void
    {
        $query = PatientShare::byPatient($dto->patientId)
            ->where(function ($q) use ($dto, $existingDoctor) {
                if ($existingDoctor) {
                    $q->where('doctor_id', $existingDoctor->id);
                } elseif (! empty($dto->doctorEmail)) {
                    $q->where('doctor_email', $dto->doctorEmail);
                }
            })
            ->whereIn('status', ['pending', 'active']);

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'doctor_email' => 'Ya existe un acceso activo o pendiente para este médico.',
            ]);
        }
    }
}
