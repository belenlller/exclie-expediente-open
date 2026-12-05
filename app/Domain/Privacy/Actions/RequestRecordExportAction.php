<?php

namespace App\Domain\Privacy\Actions;

use App\Jobs\Privacy\BuildPatientRecordExportJob;
use App\Models\Patient;
use App\Models\PatientRecordExport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** "Descargar mi expediente": encola la generación del ZIP. Una a la vez y máximo 3 por día. */
final class RequestRecordExportAction
{
    public function execute(User $user, Patient $patient): PatientRecordExport
    {
        $recent = PatientRecordExport::where('patient_id', $patient->id)->where('created_at', '>=', now()->subDay());
        if ((clone $recent)->whereIn('status', ['pending', 'running'])->exists()) {
            throw ValidationException::withMessages(['export' => 'Ya estamos preparando tu expediente; te avisamos aquí mismo cuando esté listo.']);
        }
        if ($recent->count() >= 3) {
            throw ValidationException::withMessages(['export' => 'Puedes pedir tu expediente completo hasta 3 veces al día. Intenta mañana.']);
        }

        return DB::transaction(function () use ($user, $patient) {
            $export = PatientRecordExport::create([
                'uuid' => (string) Str::uuid(),
                'patient_id' => $patient->id,
                'user_id' => $user->id,
                'status' => 'pending',
            ]);
            DB::afterCommit(fn () => BuildPatientRecordExportJob::dispatch($export->id));

            return $export;
        }, attempts: 3);
    }
}
