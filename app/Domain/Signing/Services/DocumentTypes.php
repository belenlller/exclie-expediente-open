<?php

namespace App\Domain\Signing\Services;

use App\Domain\Signing\Contracts\DocumentSnapshotter;
use App\Domain\Signing\Services\Snapshotters\BiosignalReportSnapshotter;
use App\Domain\Signing\Services\Snapshotters\ConsultationNoteSnapshotter;
use App\Domain\Signing\Services\Snapshotters\MedicalCertificateSnapshotter;
use App\Domain\Signing\Services\Snapshotters\MedicalReportSnapshotter;
use App\Domain\Signing\Services\Snapshotters\RadiologyReportSnapshotter;
use App\Domain\Signing\Services\Snapshotters\ReferralSnapshotter;
use App\Domain\Signing\Services\Snapshotters\StudyOrderSnapshotter;
use InvalidArgumentException;

/** Catálogo de tipos de documento firmado: etiqueta pública y quién arma su snapshot. */
final class DocumentTypes
{
    public const LABELS = [
        'prescription' => 'Receta',
        'study_order' => 'Orden de estudios',
        'medical_report' => 'Informe médico',
        'referral' => 'Referencia / contrarreferencia',
        'medical_certificate' => 'Constancia médica',
        'radiology_report' => 'Informe radiológico',
        'biosignal_report' => 'Informe de bioseñales',
        'consultation_note' => 'Nota médica',
    ];

    private const SNAPSHOTTERS = [
        'study_order' => StudyOrderSnapshotter::class,
        'medical_report' => MedicalReportSnapshotter::class,
        'referral' => ReferralSnapshotter::class,
        'medical_certificate' => MedicalCertificateSnapshotter::class,
        'radiology_report' => RadiologyReportSnapshotter::class,
        'biosignal_report' => BiosignalReportSnapshotter::class,
        'consultation_note' => ConsultationNoteSnapshotter::class,
    ];

    /** Documentos de texto libre que redacta el médico desde la consulta: segmento de URL → tipo. */
    public const NARRATIVE_SLUGS = [
        'informe' => 'medical_report',
        'referencia' => 'referral',
        'constancia' => 'medical_certificate',
    ];

    public static function label(string $type): string
    {
        return self::LABELS[$type] ?? 'Documento';
    }

    public static function snapshotter(string $type): DocumentSnapshotter
    {
        $class = self::SNAPSHOTTERS[$type] ?? throw new InvalidArgumentException("Tipo de documento desconocido: {$type}");

        return app($class);
    }
}
