<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Identity\Services\CurpValidator;
use DateTimeInterface;

/**
 * Aplana una Consultation (con sus relaciones ya cargadas) al contrato de
 * entrada NORMALIZADO que consume {@see BuildSinbaConsultaExternaRowAction}.
 *
 * Exportación de Consulta Externa (GIIS-B015) — cierra el hueco que el análisis de brechas marcaba
 * como "Falta": el mapper
 * y el exporter son PUROS y esperan un array ya resuelto; faltaba el adaptador
 * que RESUELVE ese array desde el expediente real. Este es ese adaptador; el
 * comando {@see \App\Console\Commands\ExportSinbaConsultaExternaCommand} lo usa
 * para volver operable el export TXT/CIF (criterio de M-005 "export operable").
 *
 * DISEÑO (PROD/PHI):
 *  - PURO: no toca BD ni facades. Lee por acceso a propiedad con null-safe (`??`),
 *    así tolera tanto un modelo Eloquent hidratado como un stub liviano — es
 *    testeable SIN migraciones ni conexión (misma filosofía que el mapper/exporter).
 *  - Solo lee; nunca muta. El comando llamador hace la query (SELECT) y persiste
 *    únicamente el archivo TXT.
 *  - NO inventa catálogos abiertos (derechohabiencia var 23, servicio var 25,
 *    confirmación dx var 44/47/50): esos van passthrough `null` → el exporter
 *    emite el centinela correspondiente. El gap-analysis los mantiene ⚠️.
 *
 * Campos EXCLIE verificados 2026-08-21 contra los modelos de la rama:
 *  - Consultation: consulted_at, visit_kind, service_id, vitales directos
 *    (pulse, bp_systolic, bp_diastolic, respiratory_rate, temperature_c,
 *    oxygen_saturation, glucose_mg_dl, weight_kg, height_m — TALLA en metros).
 *  - Patient: curp, first_name, paternal_last_name, maternal_last_name, sex, birth_date.
 *  - Doctor (prestador): first_name, paternal_last_name, maternal_last_name (DESGLOSADO
 *    → NOMBREPRESTADOR/PRIMERAPELLIDOPRESTADOR sin split); curp no garantizado → null.
 *  - ConsultationDiagnosis: code, is_primary, code_system (icd10).
 */
final class FlattenConsultationForSinbaAction
{
    /**
     * @param  object  $consultation  Consultation con patient/doctor/organization/diagnoses cargados
     *                                 (o un stub equivalente en tests).
     * @return array<string, mixed>  contrato de {@see BuildSinbaConsultaExternaRowAction::execute()}
     */
    public function execute(object $consultation): array
    {
        $patient = $consultation->patient ?? null;
        $doctor  = $consultation->doctor ?? null;
        $org     = $consultation->organization ?? null;

        return [
            'establecimiento' => [
                // CLUES vive en `organizations.clues` (M-005, migración 2026-10-08).
                // Null (org sin capturar) → el exporter emite el centinela y el comando
                // acepta --clues como respaldo.
                'clues' => $org->clues ?? null,
            ],
            'prestador' => [
                // Doctor no garantiza CURP hoy; fallback a la del usuario ligado si existe. Un borrador «por
                // confirmar» no es la CURP de nadie: va como dato faltante (centinela -1 en CURPPRESTADOR).
                'curp'             => self::sinBorrador($doctor->curp ?? null) ?? self::sinBorrador($doctor->user->curp ?? null),
                'nombre'           => $doctor->first_name ?? null,
                'primer_apellido'  => $doctor->paternal_last_name ?? null,
                'segundo_apellido' => $doctor->maternal_last_name ?? null,
            ],
            'paciente' => [
                // Borrador «por confirmar» = sin CURP: como hoy con el campo vacío, la fila no sale (CURPPACIENTE es
                // requerido y el comando la omite con aviso) en vez de mandar una CURP fabricada.
                'curp'             => self::sinBorrador($patient->curp ?? null),
                'nombre'           => $patient->first_name ?? null,
                'primer_apellido'  => $patient->paternal_last_name ?? null,
                'segundo_apellido' => $patient->maternal_last_name ?? null,
                'fecha_nacimiento' => $this->toDateString($patient->birth_date ?? null),
                'sexo_biologico'   => $patient->sex ?? null,
            ],
            'consulta' => [
                'fecha'      => $this->toDateString($consultation->consulted_at ?? null),
                'visit_kind' => $consultation->visit_kind ?? null,
                // Catálogo SERVICIOATENCION (var 25) aún ⚠️ → passthrough null.
                'servicio_atencion' => null,
            ],
            'somatometria' => [
                'peso'        => $consultation->weight_kg ?? null,
                // Consultation guarda TALLA en metros (height_m); SINBA la pide en cm.
                'talla_cm'    => $this->metersToCm($consultation->height_m ?? null),
                // waist_cm no es columna directa hoy → null → centinela.
                'cintura_cm'  => $consultation->waist_cm ?? null,
                'sistolica'   => $consultation->bp_systolic ?? null,
                'diastolica'  => $consultation->bp_diastolic ?? null,
                'fc'          => $consultation->pulse ?? null,
                'fr'          => $consultation->respiratory_rate ?? null,
                'temperatura' => $consultation->temperature_c ?? null,
                'saturacion'  => $consultation->oxygen_saturation ?? null,
                'glucemia'    => $consultation->glucose_mg_dl ?? null,
            ],
            'diagnosticos' => $this->flattenDiagnoses($consultation->diagnoses ?? []),
        ];
    }

    /**
     * Normaliza una fecha (Carbon/DateTime o string) a 'Y-m-d' para que el
     * mapper la convierta a dd/mm/aaaa. String ya normalizado pasa tal cual;
     * ausente → null (el mapper caerá al fallback por CURP donde aplique).
     */
    private function toDateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }

    /**
     * Metros → centímetros (TALLA, rango SINBA 30-220 cm). Ausente/no numérico → null.
     */
    private function metersToCm(mixed $meters): ?int
    {
        if ($meters === null || $meters === '' || ! is_numeric($meters)) {
            return null;
        }

        return (int) round(((float) $meters) * 100);
    }

    /**
     * Aplana los diagnósticos a la lista {cie10, code_system, confirmacion, es_infantil,
     * es_cronico} que espera el mapper. Solo los que tienen `code`; el primario primero
     * (el mapper hace el fan-out a CODIGOCIEDIAGNOSTICO1..3). Confirmación y marcas por-CIE
     * del catálogo DGIS quedan null (pendientes en el gap-analysis).
     *
     * **`code_system` se PROPAGA intacto (fix de consolidación 2026-08-27, iter #15).**
     * El mapper (iter #14) trae el guard CIE-11 `diagnosisCie10ForSinba`, que exige
     * `code_system` para decidir si un dx guardado en CIE-11 debe caer al centinela en vez
     * de filtrarse a `CODIGOCIEDIAGNOSTICO1..3` (SINBA exige CIE-10 — Anillo 6). La versión
     * previa de este aplanador DESCARTABA `code_system`, lo que dejaba el guard **inerte en
     * el path real** (todo dx se trataba como CIE-10). Sin `code_system` en el expediente
     * (contrato histórico) → el mapper asume CIE-10, comportamiento previo intacto.
     *
     * @param  iterable<object>  $diagnoses
     * @return list<array<string, mixed>>
     */
    private function flattenDiagnoses(iterable $diagnoses): array
    {
        $out = [];

        foreach ($diagnoses as $d) {
            $code = $d->code ?? null;
            if ($code === null || $code === '') {
                continue;
            }
            $out[] = [
                'cie10'        => $code,
                'code_system'  => $d->code_system ?? null,
                'is_primary'   => (bool) ($d->is_primary ?? false),
                'confirmacion' => null,
                'es_infantil'  => null,
                'es_cronico'   => null,
            ];
        }

        // Primario primero (true > false); orden estable para el resto.
        usort($out, static fn (array $a, array $b): int => ($b['is_primary'] <=> $a['is_primary']));

        return array_map(static fn (array $d): array => [
            'cie10'        => $d['cie10'],
            'code_system'  => $d['code_system'],
            'confirmacion' => $d['confirmacion'],
            'es_infantil'  => $d['es_infantil'],
            'es_cronico'   => $d['es_cronico'],
        ], $out);
    }

    /** La CURP tal cual, o null si es un borrador «por confirmar» (CurpValidator::isDraft). */
    private static function sinBorrador(mixed $curp): ?string
    {
        if (! is_string($curp) || trim($curp) === '') {
            return null;
        }

        return CurpValidator::isDraft(CurpValidator::normalize($curp)) ? null : $curp;
    }
}
