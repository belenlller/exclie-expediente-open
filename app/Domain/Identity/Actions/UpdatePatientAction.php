<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\DTOs\PatientDTO;
use App\Models\Patient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class UpdatePatientAction
{
    public function execute(Patient $patient, PatientDTO $dto, ?UploadedFile $photo = null): Patient
    {
        return DB::transaction(function () use ($patient, $dto, $photo) {
            $attributes = $dto->toPatientAttributes();

            if ($photo) {
                if ($patient->profile_photo_path) {
                    Storage::disk('public')->delete($patient->profile_photo_path);
                }

                $attributes['profile_photo_path'] = $photo->store('patient-photos', 'public');
            }

            $patient->update($attributes);

            return $patient;
        }, attempts: 3);
    }
}
