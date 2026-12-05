<?php

namespace App\Domain\Clinical\Services;

use App\Models\QuestionnaireInstrument;

/**
 * Serializa la definición data-driven de un instrumento de cuestionario para la UI.
 *
 * Fuente única de verdad del árbol (instrumento → subdominios → ítems), reusada por la
 * API del catálogo (médico autenticado) y por la página pública del magic link.
 *
 * Frontera de licencia: solo estructura + escalas; ninguna tabla normativa, ningún puntaje.
 */
class QuestionnaireInstrumentPresenter
{
    /** Carga un instrumento activo por código con subdominios e ítems ordenados. */
    public function findByCode(string $code): ?QuestionnaireInstrument
    {
        return QuestionnaireInstrument::with(['subdomains.items' => function ($q) {
            $q->orderBy('number');
        }])
            ->where('code', $code)
            ->where('is_active', true)
            ->first();
    }

    /** Árbol serializado del instrumento (mismo shape que consume QuestionnaireForm.vue). */
    public function present(QuestionnaireInstrument $instrument): array
    {
        return [
            'code' => $instrument->code,
            'name' => $instrument->name,
            'short_name' => $instrument->short_name,
            'version' => $instrument->version,
            'form' => $instrument->form,
            'language' => $instrument->language,
            'basal_pre_start_value' => (int) $instrument->basal_pre_start_value,
            'basal_pre_start_pending_validation' => (bool) $instrument->basal_pre_start_pending_validation,
            'ceiling_consecutive_zeros' => (int) $instrument->ceiling_consecutive_zeros,
            'metadata' => $instrument->metadata,
            'subdomains' => $instrument->subdomains->map(fn ($sd) => [
                'code' => $sd->code,
                'name' => $sd->name,
                'label' => $sd->label,
                'domain_code' => $sd->domain_code,
                'domain_name' => $sd->domain_name,
                'kind' => $sd->kind,
                'item_count' => (int) $sd->item_count,
                'is_problem_behavior' => (bool) $sd->is_problem_behavior,
                'reverse_meaning' => (bool) $sd->reverse_meaning,
                'start_points' => $sd->start_points,
                'scale_default' => $sd->scale_default,
                'items' => $sd->items->map(fn ($it) => [
                    'number' => (int) $it->number,
                    'text' => $it->text,
                    'scale' => $it->scale,
                    'help' => $it->help,
                ])->values(),
            ])->values(),
        ];
    }
}
