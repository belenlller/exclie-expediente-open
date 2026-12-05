<?php

namespace App\Listeners;

use App\Domain\Clinical\Events\PatientAccessGranted;
use App\Domain\Clinical\Events\PatientAccessRevoked;
use Illuminate\Support\Facades\DB;

class LogPatientAccessChange
{
    public function handleGranted(PatientAccessGranted $event): void
    {
        DB::table('patient_access_logs')->insert([
            'patient_id' => $event->patient->id,
            'doctor_user_id' => $event->doctor->id,
            'action_by_user_id' => $event->grantedByUserId,
            'action' => 'granted',
            'role' => $event->role,
            'notes' => $event->notes,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function handleRevoked(PatientAccessRevoked $event): void
    {
        DB::table('patient_access_logs')->insert([
            'patient_id' => $event->patient->id,
            'doctor_user_id' => $event->doctor->id,
            'action_by_user_id' => $event->revokedByUserId,
            'action' => 'revoked',
            'reason' => $event->reason,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
