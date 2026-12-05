<?php

declare(strict_types=1);

namespace App\Export;

use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Models\Appointment;
use App\Models\ClinicalResult;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use App\Models\Scopes\DoctorPatientScope;
use App\Models\User;
use Exclie\DataExport\Contracts\ExportProfile;
use Exclie\DataExport\DTO\FileSource;
use Exclie\DataExport\DTO\Section;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Qué exporta Exclie y cómo lo acota al médico que lo pide.
 *
 * Esta clase es lo ÚNICO específico de Exclie en todo el flujo de respaldo. El paquete
 * exclie/laravel-data-export no conoce pacientes ni consultas: recibe queries ya filtradas.
 *
 * ── REGLA DE SEGURIDAD (verificada 2026-08-19, revisión Fable) ──────────────────────
 * El global scope DoctorPatientScope hace `if (! Auth::check()) return;` — en un job de
 * cola NO FILTRA NADA (DoctorPatientScope.php:38, comportamiento documentado como
 * intencional para jobs/seeders). Por lo tanto:
 *
 *   PROHIBIDO en este archivo: Modelo::query() a secas.
 *   Solo dos formas válidas de acotar una sección:
 *     (a) el alcance de la copia:  ExportScope::for($owner)->patientsQuery() / ->consultationsQuery()
 *     (b) subconsulta sobre pacientes del alcance:
 *         Modelo::whereIn('patient_id', $scope->patientsQuery()->select('patients.id'))
 *
 * Cualquier sección nueva que no use (a) o (b) exporta la base entera de todos los
 * médicos. Ese es EL bug de este diseño; no hay segundo lugar.
 *
 * 2026-11-28: antes se acotaba con Patient::visibleTo($owner), que en la cola no revisa la caducidad de los accesos
 * temporales y deja pasar a los pacientes del titular de un equipo (un médico se llevaba pacientes de otro). Ahora
 * rige ExportScope, el mismo de «Mi copia»: el médico se lleva lo suyo y el administrador, su establecimiento.
 * ─────────────────────────────────────────────────────────────────────────────────────
 */
final class ExclieExportProfile implements ExportProfile
{
    public function label(): string
    {
        return 'Expediente clínico';
    }

    /** @return array<int, Section> */
    public function sections(Authenticatable $owner): array
    {
        /** @var User $owner */
        $scope = ExportScope::for($owner);
        if ($scope === null) {
            // Solo el dueño de los datos o el administrador de su establecimiento exportan (2026-11-28). La ruta ya
            // lo niega; esto cubre el comando de consola y cualquier llamada directa.
            return [];
        }

        // Subconsulta reutilizable: los pacientes del alcance (forma (b) de arriba, con parámetro explícito).
        $patientIds = fn () => $scope->patientsQuery()->select('patients.id');

        return [
            new Section('pacientes', fn () => $scope->patientsQuery()),
            new Section('consultas', fn () => $scope->consultationsQuery(), chunkSize: 200),

            // Hijos por paciente del alcance. Sin el scope global (en cola no filtra) para que el resultado sea el
            // mismo en una petición, en un job o en una prueba.
            new Section('citas', fn () => Appointment::withoutGlobalScope(DoctorPatientScope::class)->whereIn('patient_id', $patientIds())),
            new Section('resultados', fn () => ClinicalResult::withoutGlobalScope(DoctorPatientScope::class)->whereIn('patient_id', $patientIds())),
            new Section('alergias', fn () => PatientAllergy::withoutGlobalScope(DoctorPatientScope::class)->whereIn('patient_id', $patientIds())),
            new Section('antecedentes', fn () => PatientAntecedent::withoutGlobalScope(DoctorPatientScope::class)->whereIn('patient_id', $patientIds())),

            // La copia completa (recetas, diagnósticos, órdenes, imágenes, bioseñales, documentos, bitácora, visor y
            // cifrado) es «Mi copia»: App\Domain\Privacy\Services\FullRecordExport. Este respaldo en JSON Lines se
            // conserva tal cual para quien ya lo usa.
        ];
    }

    /**
     * Adjuntos del titular, por disco. StoredFile no tiene patient_id: se llega a él vía
     * las referencias de los registros clínicos visibles (ClinicalResult.file_id y
     * ai_summary_file_id). Cada StoredFile guarda su propio `disk`, así que las fuentes se
     * arman dinámicamente por disco — nunca una lista fija que se desactualice.
     *
     * v1: resultados clínicos. TODO ampliar con las demás tablas que referencien archivos
     * (informes de aseguradoras, imágenes de consulta, biosignals) usando el mismo patrón.
     *
     * @return array<int, FileSource>
     */
    public function fileSources(Authenticatable $owner): array
    {
        /** @var User $owner */
        $scope = ExportScope::for($owner);
        if ($scope === null) {
            return [];
        }
        $visiblePatientIds = $scope->patientsQuery()->select('patients.id');

        $fileIdsQuery = fn () => \App\Models\StoredFile::query()
            ->where(function ($q) use ($visiblePatientIds) {
                $q->whereIn('id', ClinicalResult::withoutGlobalScope(DoctorPatientScope::class)->whereIn('patient_id', $visiblePatientIds)
                    ->whereNotNull('file_id')->select('file_id'))
                  ->orWhereIn('id', ClinicalResult::withoutGlobalScope(DoctorPatientScope::class)->whereIn('patient_id', $visiblePatientIds)
                    ->whereNotNull('ai_summary_file_id')->select('ai_summary_file_id'));
            });

        $disks = (clone $fileIdsQuery())->distinct()->pluck('disk')->filter()->values();

        return $disks->map(fn (string $disk) => new FileSource(
            disk: $disk,
            paths: function () use ($fileIdsQuery, $disk) {
                foreach ($fileIdsQuery()->where('disk', $disk)->lazyById(500) as $file) {
                    yield $file->path;
                }
            },
            prefix: 'resultados',
        ))->all();
    }

    public function ownerLabel(Authenticatable $owner): string
    {
        /** @var User $owner */
        return $owner->name ?? 'medico';
    }
}
