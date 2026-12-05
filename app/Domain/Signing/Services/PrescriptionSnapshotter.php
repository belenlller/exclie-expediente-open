<?php

namespace App\Domain\Signing\Services;

use App\Models\Consultation;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Lo que se firma de una receta: datos legales del médico (RAM arts. 64-65, RIS arts. 29-31), del paciente y los
 * medicamentos de UN grupo COFEPRIS. Sin diagnóstico (no es requisito de la receta y la verificación es pública).
 * Todo como texto/enteros: CanonicalJson no admite decimales.
 */
final class PrescriptionSnapshotter
{
    public const COFEPRIS_LABELS = [
        'I' => 'Fracción I — Estupefacientes',
        'II' => 'Fracción II — Psicotrópicos',
        'III' => 'Fracción III — Psicotrópicos (receta que se surte hasta 3 veces)',
        'IV' => 'Fracción IV — Receta médica (antibióticos: se retiene)',
        'V' => 'Fracción V — Medicamento sin receta',
        null => 'Receta médica',
    ];

    /** @return array<string|null, Collection> grupo => recetas */
    public function groups(Consultation $consultation): array
    {
        $out = [];
        foreach (['I', 'II', 'III', 'IV', 'V', null] as $g) {
            $items = $consultation->prescriptions->filter(fn ($p) => ($p->controlled_group ?: null) === $g)->values();
            if ($items->isNotEmpty()) {
                $out[$g ?? ''] = $items;
            }
        }

        return $out;
    }

    /** Contexto de la receta: la consulta de origen. */
    public function context(Consultation $consultation): array
    {
        return [
            // Hora de pared del consultorio, tal cual (ver consulted_at, 2026-10-14).
            'fecha_consulta' => $consultation->consulted_at?->format('Y-m-d H:i'),
            'consulta' => (int) $consultation->id,
        ];
    }

    /** Medicamentos de UN grupo COFEPRIS. */
    public function content(?string $group, Collection $items): array
    {
        return [
            'grupo_cofepris' => $group,
            'leyenda' => self::COFEPRIS_LABELS[$group],
            'medicamentos' => $items->map(fn ($p) => array_filter([
                'medicamento' => (string) $p->medication,
                'generico' => (string) ($p->medicationCatalog?->generic_name ?? ''),
                'presentacion' => (string) $p->presentation,
                'dosis' => (string) $p->dosage,
                'via' => (string) $p->route,
                'frecuencia' => (string) $p->frequency,
                'duracion' => (string) $p->duration,
                'indicaciones' => (string) $p->notes,
            ], fn ($v) => $v !== ''))->values()->all(),
        ];
    }

    /** Lo que exige la ley antes de firmar: si falta, no se emite (y se dice qué completar). */
    public static function missingIssuerData(User $doctor): array
    {
        return array_keys(array_filter([
            'RFC' => ! $doctor->rfc,
            'cédula profesional' => ! $doctor->professional_license,
            'institución que expidió el título' => ! $doctor->institution,
            'domicilio del consultorio' => ! $doctor->consultory_address,
            'cédula de especialidad' => $doctor->specialty && ! $doctor->specialty_license,
        ]));
    }
}
