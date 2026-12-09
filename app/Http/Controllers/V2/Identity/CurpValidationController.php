<?php

namespace App\Http\Controllers\V2\Identity;

use App\Domain\Identity\Actions\ApplyRenapoDataAction;
use App\Domain\Identity\DTOs\ApplyRenapoDataDTO;
use App\Domain\Identity\Services\VerificamexCurpService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\ApplyRenapoDataRequest;
use App\Http\Requests\Identity\ValidateCurpRequest;
use App\Models\CurpValidation;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class CurpValidationController extends Controller
{
    /**
     * Cada consulta que no esté en caché cobra en Verificamex. Quién puede consultar y sobre qué paciente lo decide
     * ValidateCurpRequest; la ruta pone acceso clínico y un límite por minuto.
     */
    public function validateCurp(ValidateCurpRequest $request, VerificamexCurpService $verificamex): JsonResponse
    {
        $data = $request->validated();

        $curp = strtoupper($data['curp']);

        // Si ya está verificado para este paciente/usuario con este mismo CURP, evitar re-consulta
        if (! empty($data['patient_id'])) {
            $patient = Patient::withoutGlobalScopes()->find($data['patient_id']);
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
            $diff = $this->computePatientDiff(Patient::withoutGlobalScopes()->find($data['patient_id']), $result['citizen']);
        }

        return response()->json([
            'status' => $result['status'],
            'cached' => false,
            'message' => $result['message'],
            'citizen' => $result['citizen'],
            'diff' => $diff,
        ]);
    }

    /**
     * Aplica los datos oficiales de RENAPO. Los valores salen de la validación guardada, no del navegador
     * (ApplyRenapoDataAction); quién puede aplicar lo decide ApplyRenapoDataRequest.
     */
    public function applyRenapoData(ApplyRenapoDataRequest $request, ApplyRenapoDataAction $action): JsonResponse
    {
        $action->execute($request->user(), ApplyRenapoDataDTO::fromRequest($request), $request);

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
