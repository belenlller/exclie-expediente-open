<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Services\StudyOrderTypeNormalizer;
use App\Models\Consultation;
use Illuminate\Support\Facades\DB;

/**
 * Anexa recetas y/u órdenes de estudio a una consulta EXISTENTE dentro de su
 * ventana de edición. Snapshot del estado previo en consultation_versions
 * (NOM-024 3.42) — la autorización (ConsultationPolicy::update) es del caller.
 */
final class AppendConsultationItemsAction
{
    public function __construct(private readonly RecordConsultationVersionAction $recordVersion) {}

    /**
     * @param  array<int, array<string, mixed>>  $prescriptions
     * @param  array<int, array<string, mixed>>  $studyOrders
     */
    public function execute(Consultation $consultation, array $prescriptions = [], array $studyOrders = []): Consultation
    {
        return DB::transaction(function () use ($consultation, $prescriptions, $studyOrders) {
            $this->recordVersion->execute($consultation);

            foreach ($prescriptions as $rx) {
                $consultation->prescriptions()->create([
                    'medication' => $rx['medication'],
                    'dosage' => $rx['dosage'],
                    'frequency' => $rx['frequency'],
                    'duration' => $rx['duration'],
                    'route' => $rx['route'] ?? null,
                    'notes' => $rx['notes'] ?? null,
                ]);
            }

            foreach ($studyOrders as $order) {
                $consultation->studyOrders()->create([
                    'study_name' => $order['study_name'],
                    'instructions' => $order['instructions'] ?? null,
                    // Sin tipo, o con "imagen"/"otro", la columna enum rechazaba el estudio: error 500 (D-10).
                    'type' => StudyOrderTypeNormalizer::normalize($order['type'] ?? null, (string) $order['study_name']),
                ]);
            }

            return $consultation->refresh();
        }, attempts: 3);
    }
}
