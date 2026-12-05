<?php

namespace App\Domain\Clinical\Services;

use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use Carbon\Carbon;

/**
 * Calcula la vigencia de una receta médica para el portal del paciente.
 *
 * Reglas COFEPRIS (México):
 * - Grupo I (estupefacientes): NO se emiten en formato común — usan recetario especial.
 *   Vigencia 30 días desde emisión. Aquí se trata como 5 días por prudencia.
 * - Grupo II (psicotrópicos): vigencia 30 días. Receta única.
 * - Grupo III (benzodiacepinas/opioides menores): vigencia 6 meses, hasta 3 surtidos.
 * - Grupo IV (antibióticos/hormonales): vigencia 6 meses, surtido único.
 * - Grupo V (venta libre con prescripción): no vencen formalmente — 12 meses default.
 * - Sin grupo (no controlados): 12 meses default (común en consultorios privados).
 *
 * Nota: el paciente puede imprimir incluso vencidas como referencia (marca de agua).
 * La vigencia solo controla la marca de agua, no bloquea la impresión.
 */
final class PrescriptionVigencyService
{
    public function isPrescriptionExpired(Consultation $consultation, ?ConsultationPrescription $prescription = null): bool
    {
        return $this->daysUntilExpiry($consultation, $prescription) < 0;
    }

    /**
     * @return int Negativo si está vencida (días desde vencimiento), positivo si vigente
     */
    public function daysUntilExpiry(Consultation $consultation, ?ConsultationPrescription $prescription = null): int
    {
        $expiry = $this->expiryDate($consultation, $prescription);

        if ($expiry === null) {
            return 0;
        }

        return (int) Carbon::today()->diffInDays($expiry, false);
    }

    public function expiryDate(Consultation $consultation, ?ConsultationPrescription $prescription = null): ?Carbon
    {
        $consultedAt = $consultation->consulted_at;
        if (! $consultedAt) {
            return null;
        }

        $days = $this->resolveValidityDays($prescription);

        return Carbon::parse($consultedAt)->startOfDay()->addDays($days);
    }

    /**
     * Determina cuántos días dura la receta según grupo COFEPRIS y duration_text.
     * Si el texto de duration contiene un número de días, intenta usarlo como mínimo
     * (no como vigencia legal, sino como duración del tratamiento).
     */
    public function resolveValidityDays(?ConsultationPrescription $prescription = null): int
    {
        $group = $prescription?->controlled_group;

        return match ($group) {
            'I' => 5,
            'II' => 30,
            'III', 'IV' => 180,
            'V' => 365,
            default => 365,
        };
    }

    /**
     * Etiqueta humana de la vigencia.
     */
    public function vigencyLabel(Consultation $consultation, ?ConsultationPrescription $prescription = null): string
    {
        $days = $this->daysUntilExpiry($consultation, $prescription);

        if ($days < 0) {
            return 'Vencida hace '.abs($days).' '.(abs($days) === 1 ? 'día' : 'días');
        }

        if ($days === 0) {
            return 'Vence hoy';
        }

        if ($days === 1) {
            return 'Vence mañana';
        }

        if ($days <= 30) {
            return 'Vigente · '.$days.' días restantes';
        }

        if ($days <= 60) {
            return 'Vigente · '.round($days / 30).' meses restantes';
        }

        return 'Vigente';
    }

    /**
     * Estado simbólico: 'active' | 'expired' | 'expiring_soon' (< 7 días)
     */
    public function statusKey(Consultation $consultation, ?ConsultationPrescription $prescription = null): string
    {
        $days = $this->daysUntilExpiry($consultation, $prescription);

        return match (true) {
            $days < 0 => 'expired',
            $days <= 7 => 'expiring_soon',
            default => 'active',
        };
    }
}
