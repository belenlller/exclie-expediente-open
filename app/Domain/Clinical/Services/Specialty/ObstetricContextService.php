<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services\Specialty;

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Contexto gineco-obstétrico de una paciente a partir de sus consultas.
 *
 * Tolera las tres formas históricas de `specialty_data`:
 *  - `ob` (formulario actual): {embarazo: {fum, ...}}
 *  - `OBSTET_IMPORTADA` (migrada de FileMaker): {fum, fpp, semanas_embarazo, ...}
 *  - `gyn_ob` (legado): {ago: {fum, ...}}
 *
 * Fechado del embarazo por regla de Naegele (FPP = FUM + 280 días) y edad gestacional
 * = (fecha de la consulta − FUM) en semanas completas + días, igual que el expediente
 * FileMaker de una médica usuaria.
 */
final class ObstetricContextService
{
    public const OBSTETRIC_CODES = ['ob', 'OBSTET_IMPORTADA', 'gyn_ob'];

    public const GYNECOLOGIC_CODES = ['gyn', 'GINECO_IMPORTADA'];

    /** Una FUM más vieja que esto ya no corresponde a un embarazo en curso (42 sem + margen). */
    public const PREGNANCY_WINDOW_DAYS = 300;

    public const NAEGELE_DAYS = 280;

    /** FUM (Y-m-d) de un specialty_data en cualquiera de sus formas, o null. */
    public static function fumFrom(mixed $data): ?string
    {
        if (is_string($data)) {
            $data = json_decode($data, true);
        }
        if (! is_array($data)) {
            return null;
        }

        foreach (['embarazo.fum', 'ago.fum', 'fum'] as $key) {
            $fum = data_get($data, $key);
            if (is_string($fum) && preg_match('/^\d{4}-\d{2}-\d{2}/', $fum)) {
                return substr($fum, 0, 10);
            }
        }

        return null;
    }

    /**
     * Edad gestacional y FPP a una fecha dada.
     *
     * @return array{fum: string, fpp: string, semanas: int, dias: int, texto: string, trimestre: int|null}|null
     */
    public static function dating(string $fum, CarbonImmutable|string $at): ?array
    {
        $fumDate = CarbonImmutable::parse(substr($fum, 0, 10))->startOfDay();
        $atDate = (is_string($at) ? CarbonImmutable::parse(substr($at, 0, 10)) : $at)->startOfDay();
        $totalDays = (int) $fumDate->diffInDays($atDate, false);

        if ($totalDays < 0) {
            return null;
        }

        $weeks = intdiv($totalDays, 7);
        $days = $totalDays % 7;

        return [
            'fum' => $fumDate->toDateString(),
            'fpp' => $fumDate->addDays(self::NAEGELE_DAYS)->toDateString(),
            'semanas' => $weeks,
            'dias' => $days,
            'texto' => "{$weeks} semanas y {$days} días",
            'trimestre' => $weeks <= 13 ? 1 : ($weeks <= 27 ? 2 : ($weeks <= 42 ? 3 : null)),
        ];
    }

    /** FUM de la consulta obstétrica más reciente de la paciente (cualquier forma de datos). */
    public function lastFum(Patient $patient, int $organizationId): ?string
    {
        return $this->latestObstetric($patient, $organizationId)['fum'] ?? null;
    }

    /**
     * Embarazo en curso: última consulta obstétrica con FUM dentro de la ventana de embarazo.
     *
     * @return array<string, mixed>|null
     */
    public function currentPregnancy(Patient $patient, int $organizationId, ?CarbonImmutable $at = null): ?array
    {
        $at ??= CarbonImmutable::now();
        $latest = $this->latestObstetric($patient, $organizationId);
        if (! $latest) {
            return null;
        }

        $dating = self::dating($latest['fum'], $at);
        if (! $dating || ($dating['semanas'] * 7 + $dating['dias']) > self::PREGNANCY_WINDOW_DAYS) {
            return null;
        }

        return $dating + [
            'consulta_id' => $latest['consultation_id'],
            'fecha_ultima_consulta_obstetrica' => $latest['consulted_at'],
        ];
    }

    /**
     * El selector Ginecológica / Obstétrica es una personalización por médico
     * (user_customizations.ux_overrides.consultation_type_selector; hoy solo una médica usuaria)
     * y además requiere ambas especialidades activas.
     */
    public static function usesTypeSelector(User $user): bool
    {
        return (bool) ($user->customization?->ux_overrides['consultation_type_selector'] ?? false)
            && $user->hasSpecialty('gyn')
            && $user->hasSpecialty('ob');
    }

    /**
     * Tipo de consulta sugerido para quien usa el selector: Obstétrica si la paciente tiene un
     * embarazo en curso, Ginecológica en otro caso. Null si el médico no usa el selector.
     */
    public function suggestConsultationType(User $user, ?Patient $patient, int $organizationId): ?string
    {
        if (! self::usesTypeSelector($user)) {
            return null;
        }

        return $patient && $this->currentPregnancy($patient, $organizationId) ? 'ob' : 'gyn';
    }

    /** @return array{fum: string, consultation_id: int, consulted_at: string|null}|null */
    private function latestObstetric(Patient $patient, int $organizationId): ?array
    {
        $rows = Consultation::query()
            ->where('patient_id', $patient->id)
            ->where('organization_id', $organizationId)
            ->whereNotNull('specialty_data')
            ->where(fn ($q) => $q->whereIn('specialty_code', self::OBSTETRIC_CODES)
                ->orWhereRaw("JSON_EXTRACT(specialty_data, '$.ago.fum') IS NOT NULL"))
            ->latest('consulted_at')
            ->limit(10)
            ->get(['id', 'consulted_at', 'specialty_data']);

        foreach ($rows as $row) {
            $fum = self::fumFrom($row->specialty_data);
            if ($fum) {
                return [
                    'fum' => $fum,
                    'consultation_id' => (int) $row->id,
                    'consulted_at' => $row->consulted_at?->toDateString(),
                ];
            }
        }

        return null;
    }
}
