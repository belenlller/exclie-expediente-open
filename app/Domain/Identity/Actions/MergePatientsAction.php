<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Identity\DTOs\MergePatientsDTO;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fusiona desde el expediente un paciente duplicado (dado de alta como "primera vez" cuando ya
 * existía; una médica usuaria, 2026-10-28). Usa el mismo comando que soporte,
 * exclie:datos:fusionar-pacientes: ensayo para la vista previa y --apply para fusionar. Nada se
 * borra: el duplicado queda dado de baja con merged_into_patient_id, todo lo suyo pasa al que se
 * conserva y el respaldo queda en storage/app/data-fixes/.
 */
class MergePatientsAction
{
    /** Tablas que se nombran en la vista previa; el resto se suma en "Otros registros". */
    private const LABELS = [
        'consultations.patient_id' => 'Consultas',
        'patient_antecedents.patient_id' => 'Antecedentes',
        'appointments.patient_id' => 'Citas',
        'clinical_results.patient_id' => 'Resultados de laboratorio',
        'clinical_media.patient_id' => 'Fotos clínicas',
        'radiology_uploads.patient_id' => 'Estudios de imagen',
        'radiology_reports.patient_id' => 'Informes de radiología',
        'biosignal_studies.patient_id' => 'Bioseñales',
        'patient_vaccines.patient_id' => 'Vacunas',
        'patient_allergies.patient_id' => 'Alergias',
        'patient_medications.patient_id' => 'Medicamentos',
        'issued_documents.patient_id' => 'Documentos firmados',
        'questionnaire_applications.patient_id' => 'Cuestionarios',
        'receipts.patient_id' => 'Recibos',
        'payments.patient_id' => 'Pagos',
        'archivos_medicos.paciente_id' => 'Archivos',
    ];

    /** Solo el médico titular de ambos expedientes (o Super Admin) fusiona. */
    public function canMerge(User $user, Patient $patient): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        return DB::table('doctor_patient')
            ->where('patient_id', $patient->id)->where('user_id', $user->id)->where('role', 'owner')
            ->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '>', now()))
            ->exists();
    }

    public function preview(User $user, MergePatientsDTO $dto): array
    {
        [$patient, $other, $keep, $dup] = $this->resolve($user, $dto);
        $report = $this->run($keep, $dup, false, '');

        return [
            'keep' => $keep->id,
            'suggested_keep' => $this->suggestedKeep($patient, $other)->id,
            'patients' => [$this->summary($patient), $this->summary($other)],
            'moves' => $this->moves($report['tablas'] ?? []),
            'fills' => $report['campos_a_completar'] ?? [],
            'same_name_and_birth_date' => (bool) ($report['misma_clave_nombre_fecha'] ?? false),
        ];
    }

    /** @return array{keep: int, consultations: int} */
    public function execute(User $user, MergePatientsDTO $dto, Request $request): array
    {
        [, , $keep, $dup] = $this->resolve($user, $dto);
        $report = $this->run($keep, $dup, true, "Fusionado en el expediente {$keep->id} desde Exclie por {$user->name} (duplicado)");

        // El comando deja su bitácora sin usuario (corre como artisan): aquí queda quién lo pidió y desde dónde.
        CadenaDeHuellas::agregar(new AuditLog([
            'organization_id' => $keep->organization_id,
            'actor_user_id' => $user->id,
            'action' => 'patient.merge_requested',
            'entity_type' => Patient::class,
            'entity_id' => $keep->id,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'context' => ['sobreviviente' => $keep->id, 'duplicado' => $dup->id, 'reporte' => $report['dir'] ?? null],
        ]), (int) $keep->organization_id);
        PatientAccessLogger::log($keep->id, 'merge_patient', $request);
        PatientAccessLogger::log($dup->id, 'merge_patient', $request);

        return ['keep' => $keep->id, 'consultations' => (int) ($report['tablas']['consultations.patient_id']['movidas'] ?? 0)];
    }

    /** @return array{0: Patient, 1: Patient, 2: Patient, 3: Patient} [el de la página, el otro, se conserva, duplicado] */
    private function resolve(User $user, MergePatientsDTO $dto): array
    {
        $patient = Patient::findOrFail($dto->patientId);
        $other = Patient::visibleTo($user)->whereKey($dto->otherId)->first();
        if (! $other || $other->id === $patient->id || (int) $other->organization_id !== (int) $patient->organization_id) {
            throw ValidationException::withMessages(['other' => 'Elige otro expediente de tus pacientes.']);
        }
        abort_unless($this->canMerge($user, $patient) && $this->canMerge($user, $other), 403,
            'Solo el médico titular de los dos expedientes puede fusionarlos.');

        $keepId = $dto->keepId ?? $this->suggestedKeep($patient, $other)->id;
        if (! in_array($keepId, [$patient->id, $other->id], true)) {
            throw ValidationException::withMessages(['keep' => 'Elige cuál expediente se conserva.']);
        }

        return $keepId === $patient->id ? [$patient, $other, $patient, $other] : [$patient, $other, $other, $patient];
    }

    /** Se sugiere conservar el expediente con la primera consulta más antigua (el original). */
    private function suggestedKeep(Patient $a, Patient $b): Patient
    {
        $first = fn (Patient $p) => DB::table('consultations')->where('patient_id', $p->id)->whereNull('deleted_at')->min('consulted_at');
        [$fa, $fb] = [$first($a), $first($b)];
        if ($fa && $fb && $fa !== $fb) {
            return $fa < $fb ? $a : $b;
        }
        if ($fa xor $fb) {
            return $fa ? $a : $b;
        }

        return $a->id < $b->id ? $a : $b;
    }

    private function summary(Patient $p): array
    {
        $stats = DB::table('consultations')->where('patient_id', $p->id)->whereNull('deleted_at')
            ->selectRaw('count(*) as total, min(consulted_at) as first, max(consulted_at) as last')->first();
        // consulted_at es hora de pared: se muestra la fecha tal cual, sin zona.
        $date = fn ($v) => $v ? implode('/', array_reverse(explode('-', substr((string) $v, 0, 10)))) : null;

        return [
            'id' => $p->id,
            'name' => trim(implode(' ', array_filter([$p->first_name, $p->paternal_last_name, $p->maternal_last_name]))),
            'birth_date' => $date($p->birth_date?->format('Y-m-d')),
            'mobile_phone' => $p->mobile_phone,
            'consultations' => (int) $stats->total,
            'first_consultation' => $date($stats->first),
            'last_consultation' => $date($stats->last),
            'registered' => $date($p->created_at?->format('Y-m-d')),
        ];
    }

    /** @return list<array{label: string, count: int}> */
    private function moves(array $tables): array
    {
        $named = [];
        $others = 0;
        foreach ($tables as $key => $stats) {
            $count = (int) ($stats['movidas'] ?? 0) + (int) ($stats['fusionadas'] ?? 0);
            if ($count === 0) {
                continue;
            }
            if (isset(self::LABELS[$key])) {
                $named[self::LABELS[$key]] = ($named[self::LABELS[$key]] ?? 0) + $count;
            } else {
                $others += $count;
            }
        }
        $order = array_flip(array_values(self::LABELS));
        uksort($named, fn ($a, $b) => $order[$a] <=> $order[$b]);
        $out = array_map(fn ($label, $count) => ['label' => $label, 'count' => $count], array_keys($named), $named);
        if ($others) {
            $out[] = ['label' => 'Otros registros', 'count' => $others];
        }

        return $out;
    }

    /** Corre el comando de soporte (ensayo o --apply) y devuelve su reporte. */
    private function run(Patient $keep, Patient $dup, bool $apply, string $motivo): array
    {
        $dir = storage_path('app/data-fixes/'.now()->format('Y-m-d').'/'.now()->format('His').'-expediente-fusionar-'.$keep->id.'-'.$dup->id
            .($apply ? '' : '-ensayo-'.Str::lower(Str::random(6))));
        $args = ['sobreviviente' => $keep->id, 'duplicado' => $dup->id, '--dir' => $dir];
        if ($apply) {
            $args += ['--apply' => true, '--motivo' => $motivo];
        }

        $code = Artisan::call('exclie:datos:fusionar-pacientes', $args);
        $path = $dir.'/reporte.json';
        if ($code !== 0 || ! is_file($path)) {
            if (! $apply) {
                File::deleteDirectory($dir);
            }
            throw ValidationException::withMessages(['other' => trim(Artisan::output()) ?: 'No se pudo fusionar.']);
        }

        $report = json_decode((string) file_get_contents($path), true) ?: [];
        if ($apply) {
            $report['dir'] = $dir;
        } else {
            File::deleteDirectory($dir);
        }

        return $report;
    }
}
