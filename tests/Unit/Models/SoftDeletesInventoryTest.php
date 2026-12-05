<?php

namespace Tests\Unit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * SGSI, control A.8.10 (borrado y retención) de ISO/IEC 27001; NOM-004 pide conservar el
 * expediente al menos 5 años, y la regla del repo es SoftDeletes en toda
 * entidad clínica.
 *
 * Prueba pura (sin BD ni boot): recorre `app/Models`, toma los modelos que
 * guardan `patient_id` o `consultation_id` y exige que cada uno use
 * SoftDeletes o esté clasificado abajo. Un modelo clínico nuevo sin
 * SoftDeletes, o uno que pierda el trait, falla aquí con su nombre.
 *
 * Las listas son el inventario del 2026-11-16 (ciclo autónomo). HUECO es la
 * lista de pendientes para el responsable del producto: no se arreglan aquí porque agregar
 * `deleted_at` es migración y cambia qué pasa con lo que hoy se borra en duro.
 */
class SoftDeletesInventoryTest extends TestCase
{
    /** Registros que por diseño solo se insertan: bitácoras, versiones, addendums, documentos firmados. */
    private const INMUTABLE = [
        'AiProvenance',
        'ConsultationAddendum',
        'ConsultationVersion',
        'IssuedDocument',
        'LegalAcceptance',
        'PatientConsentEvent',
        'PatientRecordExport',
        'PatientRecordView',
    ];

    /** Llevan el id del paciente pero no son contenido del expediente: cobro, enlaces, preferencias, demo, solicitudes. */
    private const FUERA_DEL_EXPEDIENTE = [
        'ArcoRequest',
        'DemoSession',
        'PatientConsent',
        'PatientConsultationAccessRequest',
        'PatientShare',
        'PatientSummaryLink',
        'Payment',
        'Receipt',
        'TaxProfile',
        'UserPinnedPatient',
    ];

    /** Contenido clínico sin SoftDeletes: hueco NOM-004 conocido, pendiente de decisión de producto. */
    private const HUECO = [
        'ClinicalMedia',
        'ClinicalObservation',
        'ConsultationFile',
        'ConsultationImage',
        'ConsultationInsuranceReport',
        'DietPlanAssignment',
        'MedicalReport',
        'PatientResourceApplication',
        'PresentIllness',
        'PsychologyHistory',
        'RadiologyUpload',
        'VisualArtifact',
    ];

    /** @return array<string, bool> nombre corto => usa SoftDeletes (solo modelos con patient_id/consultation_id) */
    private function modelosClinicos(): array
    {
        $dir = dirname(__DIR__, 3).'/app/Models';
        $out = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($dir) + 1, -4);
            $class = 'App\\Models\\'.str_replace('/', '\\', $relative);
            if (! class_exists($class)) {
                continue;
            }
            $ref = new ReflectionClass($class);
            if ($ref->isAbstract() || ! $ref->isSubclassOf(Model::class)) {
                continue;
            }
            $fillable = $ref->getDefaultProperties()['fillable'] ?? [];
            if (! array_intersect(['patient_id', 'consultation_id'], (array) $fillable)) {
                continue;
            }
            $out[$relative] = in_array(SoftDeletes::class, class_uses_recursive($class), true);
        }

        ksort($out);

        return $out;
    }

    public function test_el_nucleo_del_expediente_usa_soft_deletes(): void
    {
        foreach (['Patient', 'Consultation', 'User'] as $name) {
            $this->assertContains(
                SoftDeletes::class,
                class_uses_recursive('App\\Models\\'.$name),
                "{$name} debe usar SoftDeletes (NOM-004, retención de 5 años)"
            );
        }
    }

    public function test_todo_modelo_clinico_usa_soft_deletes_o_esta_clasificado(): void
    {
        $modelos = $this->modelosClinicos();
        $this->assertGreaterThan(40, count($modelos), 'El recorrido de app/Models no encontró los modelos clínicos');

        $clasificados = array_merge(self::INMUTABLE, self::FUERA_DEL_EXPEDIENTE, self::HUECO);
        $sinClasificar = [];
        foreach ($modelos as $name => $usaSoftDeletes) {
            if (! $usaSoftDeletes && ! in_array($name, $clasificados, true)) {
                $sinClasificar[] = $name;
            }
        }

        $this->assertSame(
            [],
            $sinClasificar,
            'Modelos con patient_id/consultation_id sin SoftDeletes y sin clasificar. Agrega `use SoftDeletes` '
            .'(con su migración aditiva de deleted_at) o clasifícalos en esta prueba con su motivo: '
            .implode(', ', $sinClasificar)
        );
    }

    public function test_las_listas_no_quedan_rancias(): void
    {
        $modelos = $this->modelosClinicos();

        foreach (array_merge(self::INMUTABLE, self::FUERA_DEL_EXPEDIENTE, self::HUECO) as $name) {
            $this->assertArrayHasKey($name, $modelos, "{$name} ya no existe o ya no guarda patient_id/consultation_id: sácalo de la lista");
            $this->assertFalse($modelos[$name], "{$name} ya usa SoftDeletes: sácalo de la lista (si estaba en HUECO, actualiza la fila A.8.10 del anexo SGSI)");
        }
    }

    public function test_las_listas_no_se_enciman(): void
    {
        $todos = array_merge(self::INMUTABLE, self::FUERA_DEL_EXPEDIENTE, self::HUECO);

        $this->assertSame(array_values(array_unique($todos)), $todos, 'Un modelo no puede estar en dos listas');
    }
}
