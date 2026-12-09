<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Identity\DTOs\ApplyRenapoDataDTO;
use App\Domain\Identity\Services\VerificamexCurpService;
use App\Models\CurpValidation;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aplica los datos oficiales de RENAPO a la ficha de un paciente o a la propia cuenta.
 *
 * Los valores nunca vienen del navegador: salen de la validación válida más reciente de ESA CURP hecha por quien aplica
 * dentro de la vigencia (CurpValidation::latestValidFor). Sin esa validación no se escribe nada. Lo que RENAPO no trae
 * o no se reconoce no se aplica (nunca se vacía un campo). El cambio queda en audit_logs con valores antes y después.
 * La autorización (PatientPolicy::update o la propia cuenta) la hace ApplyRenapoDataRequest.
 */
final class ApplyRenapoDataAction
{
    public function __construct(private readonly VerificamexCurpService $verificamex) {}

    public function execute(User $actor, ApplyRenapoDataDTO $dto, ?Request $request = null): void
    {
        $validation = CurpValidation::latestValidFor($dto->curp, $actor->id);
        $citizen = $validation ? $this->verificamex->citizenFromValidation($validation) : null;
        if ($validation === null || $citizen === null) {
            throw ValidationException::withMessages([
                'curp' => 'No hay una validación RENAPO reciente y válida de esta CURP hecha por ti: valídala de nuevo antes de aplicar los datos.',
            ]);
        }

        $curp = strtoupper((string) $validation->curp);
        $values = $this->officialValues($citizen, $dto->fields);

        DB::transaction(function () use ($actor, $dto, $request, $validation, $curp, $values) {
            if ($dto->patientId !== null) {
                $patient = Patient::withoutGlobalScopes()->lockForUpdate()->findOrFail($dto->patientId);
                $patient->fill($values);
                $patient->curp = $curp;
                $patient->curp_verified_at = now();
                $this->saveAndLog($actor, $patient, 'patient.renapo_applied', $validation, $request);
            }

            if ($dto->userId !== null) {
                $user = User::lockForUpdate()->findOrFail($dto->userId);
                // curp_verified_at no es fillable en User: se asigna explícito.
                $user->forceFill(['curp' => $curp, 'curp_verified_at' => now()]);
                $this->saveAndLog($actor, $user, 'user.renapo_applied', $validation, $request);
            }
        }, attempts: 3);
    }

    /** Guarda y deja en la bitácora los campos que cambiaron, con su valor anterior y el nuevo. */
    private function saveAndLog(User $actor, Model $model, string $action, CurpValidation $validation, ?Request $request): void
    {
        $antes = [];
        $despues = [];
        foreach (array_keys($model->getDirty()) as $key) {
            $antes[$key] = $this->auditValue($key, $model->getOriginal($key));
            $despues[$key] = $this->auditValue($key, $model->getAttribute($key));
        }

        $model->save();

        ClinicalAuditLogger::logAs($actor, $action, $model, $request, [
            'curp_validation_id' => $validation->id,
            'campos' => array_keys($despues),
            'antes' => $antes,
            'despues' => $despues,
        ]);
    }

    /**
     * Valores de la validación para los campos pedidos. Un valor vacío, desconocido o que no cabe en la columna se
     * deja fuera (el campo se queda como está).
     *
     * @param  list<string>  $fields
     * @return array<string,string>
     */
    private function officialValues(array $citizen, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = match ($field) {
                'sex' => in_array($citizen['sex'] ?? null, ['M', 'F'], true) ? $citizen['sex'] : null,
                'birth_date' => $this->isoDate($citizen['birth_date'] ?? null),
                'nationality' => $this->text($citizen['nationality'] ?? null, 50),
                default => $this->text($citizen[$field] ?? null, 100),
            };
            if ($value !== null) {
                $values[$field] = $value;
            }
        }

        return $values;
    }

    private function text(mixed $value, int $max): ?string
    {
        $v = trim((string) $value);

        return $v === '' || mb_strlen($v) > $max ? null : $v;
    }

    /** RENAPO entrega «dd/mm/aaaa»; la ficha guarda «aaaa-mm-dd». Una fecha que no se reconoce no se aplica. */
    private function isoDate(mixed $value): ?string
    {
        $v = trim((string) $value);
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $v, $m)) {
            [$day, $month, $year] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            [$year, $month, $day] = [$m[1], $m[2], $m[3]];
        } else {
            return null;
        }

        return checkdate((int) $month, (int) $day, (int) $year) ? "{$year}-{$month}-{$day}" : null;
    }

    private function auditValue(string $key, mixed $value): mixed
    {
        return $value instanceof \DateTimeInterface
            ? $value->format($key === 'birth_date' ? 'Y-m-d' : 'Y-m-d H:i:s')
            : $value;
    }
}
