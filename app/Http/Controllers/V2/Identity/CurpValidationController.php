<?php

namespace App\Http\Controllers\V2\Identity;

use App\Domain\Identity\Services\VerificamexCurpService;
use App\Http\Controllers\Controller;
use App\Models\CurpValidation;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CurpValidationController extends Controller
{
    public function validateCurp(Request $request, VerificamexCurpService $verificamex): JsonResponse
    {
        $data = $request->validate([
            'curp' => 'required|string|size:18',
            'patient_id' => 'nullable|integer|exists:patients,id',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $curp = strtoupper($data['curp']);

        // Si ya está verificado para este paciente/usuario con este mismo CURP, evitar re-consulta
        if (! empty($data['patient_id'])) {
            $patient = Patient::find($data['patient_id']);
            if ($patient && $patient->curp === $curp && $patient->curp_verified_at) {
                return response()->json([
                    'status' => 'valid',
                    'cached' => true,
                    'message' => 'CURP ya verificado previamente',
                    'citizen' => null,
                    'diff' => [],
                ]);
            }
        }

        if (! empty($data['user_id'])) {
            $user = User::find($data['user_id']);
            if ($user && $user->curp === $curp && $user->curp_verified_at) {
                return response()->json([
                    'status' => 'valid',
                    'cached' => true,
                    'message' => 'CURP ya verificado previamente',
                    'citizen' => null,
                    'diff' => [],
                ]);
            }
        }

        $result = $verificamex->validate($curp);

        CurpValidation::create([
            'user_id' => $request->user()?->id,
            'curp' => $curp,
            'status' => $result['status'],
            'response' => $result['raw'],
            'error_message' => $result['status'] === 'error' ? $result['message'] : null,
        ]);

        $diff = [];
        if ($result['status'] === 'valid' && ! empty($data['patient_id'])) {
            $diff = $this->computePatientDiff(Patient::find($data['patient_id']), $result['citizen']);
        }

        return response()->json([
            'status' => $result['status'],
            'cached' => false,
            'message' => $result['message'],
            'citizen' => $result['citizen'],
            'diff' => $diff,
        ]);
    }

    public function applyRenapoData(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => 'nullable|integer|exists:patients,id',
            'user_id' => 'nullable|integer|exists:users,id',
            'curp' => 'required|string|size:18',
            'fields' => 'required|array',
        ]);

        DB::transaction(function () use ($data) {
            if (! empty($data['patient_id'])) {
                $patient = Patient::findOrFail($data['patient_id']);
                $allowed = array_intersect_key($data['fields'], array_flip([
                    'first_name', 'paternal_last_name', 'maternal_last_name',
                    'sex', 'birth_date', 'nationality',
                ]));
                $patient->fill($allowed);
                $patient->curp = $data['curp'];
                $patient->curp_verified_at = now();
                $patient->save();
            }

            if (! empty($data['user_id'])) {
                $user = User::findOrFail($data['user_id']);
                $user->curp = $data['curp'];
                $user->curp_verified_at = now();
                $user->save();
            }
        }, attempts: 3);

        return response()->json(['success' => true]);
    }

    private function computePatientDiff(?Patient $patient, ?array $citizen): array
    {
        if (! $patient || ! $citizen) {
            return [];
        }

        $map = [
            'first_name' => 'first_name',
            'paternal_last_name' => 'paternal_last_name',
            'maternal_last_name' => 'maternal_last_name',
            'sex' => 'sex',
            'birth_date' => 'birth_date',
        ];

        $diff = [];
        foreach ($map as $patientField => $citizenField) {
            $current = $patient->{$patientField};
            $new = $citizen[$citizenField] ?? null;

            if ($patientField === 'birth_date' && $current) {
                $current = $current instanceof \DateTimeInterface ? $current->format('Y-m-d') : (string) $current;
            }

            if (strcasecmp((string) $current, (string) $new) !== 0) {
                $diff[$patientField] = [
                    'current' => $current,
                    'renapo' => $new,
                ];
            }
        }

        return $diff;
    }
}
