<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Consultation;

/**
 * Lectura de una consulta al lado de la línea de tiempo del expediente (rediseño del 28-nov-2026).
 *
 * Es la nota de «consultas anteriores» (ConsultationQuickViewService::detail, sin cambios) más lo
 * que la línea de tiempo antes mostraba como chips y aquí se lee completo: órdenes médicas, órdenes
 * de estudio y nota quirúrgica. Solo lectura; la autorización la hace quien llama
 * (ConsultationPolicy::view), igual que la vista de la consulta.
 */
final class ConsultationReadingService
{
    public function __construct(private readonly ConsultationQuickViewService $quickView) {}

    /** @return array<string, mixed> */
    public function detail(Consultation $c): array
    {
        $c->loadMissing(['orders', 'studyOrders', 'surgicalNote']);

        $note = $c->surgicalNote;

        return $this->quickView->detail($c) + [
            // `content` es HTML del editor de la consulta: el navegador lo pasa por DOMPurify antes de pintarlo.
            'orders' => $c->orders->map(fn ($o) => [
                'type' => $o->type,
                'content' => $o->content,
                'notes' => $o->notes,
            ])->values()->all(),
            'study_orders' => $c->studyOrders->map(fn ($o) => [
                'study_name' => $o->study_name,
                'instructions' => $o->instructions,
                'type' => $o->type,
            ])->values()->all(),
            'surgical_note' => $note ? array_filter([
                'Cirujano' => $note->surgeon,
                'Anestesiólogo' => $note->anesthesiologist,
                'Ayudantes' => $note->assistants,
                'Diagnóstico preoperatorio' => $note->diagnosis_pre_op,
                'Diagnóstico posoperatorio' => $note->diagnosis_post_op,
                'Tiempo quirúrgico (min)' => $note->surgery_time !== null ? (string) $note->surgery_time : null,
                'Hallazgos' => $note->findings,
                'Procedimiento' => $note->procedure_description,
            ], fn ($v) => filled($v)) : null,
        ];
    }
}
