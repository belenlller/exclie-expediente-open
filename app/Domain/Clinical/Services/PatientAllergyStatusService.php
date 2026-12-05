<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use App\Models\User;

/**
 * Estado de alergias del paciente con procedencia (auditoría calidad 2026-10-02: solo 0.6 % de los
 * pacientes tenía alergias registradas).
 *
 * Fuentes, en orden de prioridad:
 *  1. patient_allergies activas (registro estructurado) → "present".
 *  2. Antecedentes en texto libre importados de v1 ("Alergias: penicilina, sulfas") → "present".
 *  3. patients.allergy_status = 'denied' (registrado en una consulta, con médico y fecha) → "denied".
 *  4. patients.no_known_allergies = true (el paciente lo declaró en su cuestionario de entrada) → "denied".
 *  5. Antecedente negado ("Niega Alergias" / "Alergias: negadas") → "denied".
 *  6. Nada → "unknown" (no interrogado).
 * Las alergias que capturó el propio paciente (patient_allergies.source = 'patient_intake') salen con
 * origen "paciente": el médico debe confirmarlas.
 *
 * Nunca se sobrescriben alergias existentes: si hay alguna, el estado es "present" aunque alguien
 * haya marcado "niega" después.
 */
final class PatientAllergyStatusService
{
    /** Valores que significan "niega alergias" en el texto libre de v1. */
    private const NEGATIONS = '/^(no|niega|negad[oa]s?|negativ[oa]s?|ningun[oa]s?|nada|n\/?a|sin alergias|ninguna conocida|desconoce|-+|0)\b/u';

    /** Etiquetas de otros antecedentes que en v1 quedaron pegadas tras "Alergias:". */
    private const NEXT_LABEL = '/\b(?:tabaquismo|alcoholismo|toxicoman[ií]as?|quir[uú]rgicos?|traum[aá]ticos?|transfusion(?:ales|es)?|hospitalizaciones|cr[oó]nico|inmunizaciones|grupo sangu[ií]neo|hemotipo)\b/iu';

    /**
     * Familias farmacológicas: una alergia a la familia alerta con cualquiera de sus miembros
     * (y viceversa). Términos en minúsculas sin acentos.
     */
    private const FAMILIES = [
        'penicilina' => ['penicilina', 'amoxicilina', 'ampicilina', 'dicloxacilina', 'bencilpenicilina', 'benzatina', 'piperacilina', 'oxacilina', 'clavulanico', 'betalactam'],
        'cefalosporina' => ['cefalosporina', 'cefalexina', 'cefuroxima', 'ceftriaxona', 'cefotaxima', 'cefixima', 'cefadroxilo', 'cefepima', 'cefazolina', 'cefaclor'],
        'sulfa' => ['sulfa', 'sulfas', 'sulfonamida', 'sulfametoxazol', 'trimetoprima', 'sulfadiazina', 'sulfasalazina'],
        'aine' => ['aine', 'aines', 'antiinflamatorio', 'ibuprofeno', 'diclofenaco', 'naproxeno', 'ketorolaco', 'aspirina', 'acido acetilsalicilico', 'acetilsalicilico', 'indometacina', 'meloxicam', 'piroxicam', 'ketoprofeno', 'celecoxib', 'nimesulida'],
        'metamizol' => ['metamizol', 'dipirona', 'neomelubrina'],
        'quinolona' => ['quinolona', 'ciprofloxacino', 'levofloxacino', 'moxifloxacino', 'norfloxacino', 'ofloxacino'],
        'macrolido' => ['macrolido', 'eritromicina', 'claritromicina', 'azitromicina'],
        'tetraciclina' => ['tetraciclina', 'doxiciclina', 'minociclina'],
        'opioide' => ['opioide', 'morfina', 'codeina', 'tramadol', 'oxicodona', 'buprenorfina', 'fentanilo', 'nalbufina'],
        'yodo' => ['yodo', 'yodado', 'medio de contraste', 'iopamidol', 'iohexol', 'povidona'],
        'latex' => ['latex'],
    ];

    /**
     * @return array{
     *   status: 'present'|'denied'|'unknown',
     *   allergies: list<array{allergen: string, type: ?string, severity: ?string, source: string, recorded_at: ?string}>,
     *   provenance: ?array{source: string, recorded_by: ?string, consultation_id: ?int, recorded_at: ?string},
     *   match_terms: list<string>,
     *   legacy_text: list<string>
     * }
     */
    public function resolve(Patient $patient): array
    {
        $allergies = [];

        PatientAllergy::withoutGlobalScopes()
            ->where('patient_id', $patient->id)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('created_at')
            ->get(['allergen', 'allergy_type', 'severity', 'source', 'created_at'])
            ->each(function (PatientAllergy $a) use (&$allergies) {
                $allergies[] = [
                    'allergen' => (string) $a->allergen,
                    'type' => $a->allergy_type,
                    'severity' => $a->severity,
                    'source' => $a->source === 'patient_intake' ? 'paciente' : 'registro',
                    'recorded_at' => $a->created_at?->toIso8601String(),
                ];
            });

        [$legacyPresent, $legacyDenied, $legacyText] = $this->parseAntecedents($patient);
        foreach ($legacyPresent as $allergen) {
            $allergies[] = ['allergen' => $allergen, 'type' => null, 'severity' => null, 'source' => 'antecedente', 'recorded_at' => null];
        }

        $status = 'unknown';
        $provenance = null;

        if ($allergies !== []) {
            $status = 'present';
            $provenance = $patient->allergy_status === 'present' ? $this->recordedProvenance($patient) : ['source' => $allergies[0]['source'], 'recorded_by' => null, 'consultation_id' => null, 'recorded_at' => $allergies[0]['recorded_at']];
        } elseif ($patient->allergy_status === 'denied') {
            $status = 'denied';
            $provenance = $this->recordedProvenance($patient);
        } elseif ($patient->no_known_allergies === true) {
            $status = 'denied';
            $provenance = ['source' => 'paciente', 'recorded_by' => null, 'consultation_id' => null, 'recorded_at' => $patient->intake_updated_at?->toIso8601String()];
        } elseif ($legacyDenied) {
            $status = 'denied';
            $provenance = ['source' => 'antecedente', 'recorded_by' => null, 'consultation_id' => null, 'recorded_at' => null];
        }

        return [
            'status' => $status,
            'allergies' => $allergies,
            'provenance' => $provenance,
            'match_terms' => $this->matchTerms(array_column($allergies, 'allergen')),
            'legacy_text' => $legacyText,
        ];
    }

    /**
     * Estado para el formulario de consulta: resolve() + familias farmacológicas (el front las usa
     * para expandir las alergias que el médico escribe en la misma consulta).
     */
    public function forConsultationForm(?Patient $patient): ?array
    {
        if (! $patient) {
            return null;
        }

        return $this->resolve($patient) + ['families' => array_values(self::FAMILIES)];
    }

    /**
     * Alergias del paciente que coinciden con un medicamento (nombre comercial y/o principio activo).
     *
     * @return list<string> alérgenos que coinciden
     */
    public function medicationConflicts(Patient $patient, string ...$medicationNames): array
    {
        $state = $this->resolve($patient);
        if ($state['status'] !== 'present') {
            return [];
        }

        $haystack = self::normalize(implode(' ', $medicationNames));
        if ($haystack === '') {
            return [];
        }

        $hits = [];
        foreach ($state['allergies'] as $a) {
            foreach ($this->matchTerms([$a['allergen']]) as $term) {
                if ($term !== '' && preg_match('/\b'.preg_quote($term, '/').'/u', $haystack)) {
                    $hits[] = $a['allergen'];
                    break;
                }
            }
        }

        return array_values(array_unique($hits));
    }

    /**
     * Texto de aviso para el Residente cuando un borrador de receta choca con alergias del paciente
     * (o cuando nunca se interrogaron). Cadena vacía si no hay nada que advertir.
     *
     * @param  iterable<array{medication?: string}>  $prescriptions
     */
    public function warningForPrescriptions(Patient $patient, iterable $prescriptions): string
    {
        $state = $this->resolve($patient);
        $lines = [];
        foreach ($prescriptions as $rx) {
            $name = trim((string) ($rx['medication'] ?? ''));
            if ($name === '') {
                continue;
            }
            $hits = $this->medicationConflicts($patient, $name);
            if ($hits) {
                $lines[] = "- {$name}: coincide con la alergia registrada a ".implode(', ', $hits).'.';
            }
        }

        if ($lines) {
            return "AVISO DE ALERGIA (muéstralo al médico de forma destacada antes del borrador; él decide):\n".implode("\n", $lines)."\n\n";
        }
        if ($state['status'] === 'unknown') {
            return "Nota: el expediente no tiene registro de alergias (no interrogado). Sugiere al médico confirmarlas antes de recetar.\n\n";
        }

        return '';
    }

    /**
     * Términos normalizados para comparar contra el nombre del medicamento: cada alérgeno, sus
     * palabras significativas y, si pertenece a una familia, todos los miembros de la familia.
     *
     * @param  list<string>  $allergens
     * @return list<string>
     */
    public function matchTerms(array $allergens): array
    {
        $terms = [];
        foreach ($allergens as $allergen) {
            $norm = self::normalize($allergen);
            if ($norm === '') {
                continue;
            }
            $terms[] = $norm;
            foreach (preg_split('/[\s,;\/\-]+/u', $norm) as $word) {
                if (mb_strlen($word) >= 5) {
                    $terms[] = $word;
                }
            }
            foreach (self::FAMILIES as $members) {
                foreach ($members as $member) {
                    if (str_contains($norm, $member) || ($member !== '' && mb_strlen($norm) >= 5 && str_contains($member, $norm))) {
                        array_push($terms, ...$members);
                        break;
                    }
                }
            }
        }

        // Palabras genéricas que darían falsos positivos
        $stop = ['alergia', 'alergias', 'medicamento', 'medicamentos', 'tabletas', 'acido'];

        return array_values(array_unique(array_filter($terms, fn ($t) => ! in_array($t, $stop, true) && mb_strlen($t) >= 4)));
    }

    /**
     * Registra en el expediente lo declarado en una consulta. "denied" solo se guarda si el paciente
     * no tiene alergias (nunca sobrescribe); "present" crea los registros estructurados nuevos.
     *
     * @param  list<array{allergen?: string, allergy_type?: ?string, severity?: ?string, reaction_description?: ?string}>  $newAllergies
     */
    public function recordFromConsultation(Patient $patient, int $consultationId, User|int|null $user, ?string $declared, array $newAllergies = []): ?string
    {
        if (! in_array($declared, ['denied', 'present'], true)) {
            return null;
        }

        $userId = $user instanceof User ? $user->id : $user;
        $current = $this->resolve($patient);

        if ($declared === 'denied') {
            if ($current['status'] === 'present') {
                return 'present'; // ya tiene alergias registradas: no se sobrescribe
            }
        } else {
            foreach ($newAllergies as $item) {
                $allergen = trim((string) ($item['allergen'] ?? ''));
                if ($allergen === '') {
                    continue;
                }
                PatientAllergy::withoutGlobalScopes()->create([
                    'organization_id' => $patient->organization_id,
                    'patient_id' => $patient->id,
                    'allergy_type' => in_array($item['allergy_type'] ?? null, ['MEDICAMENTO', 'ALIMENTO', 'AMBIENTAL', 'LATEX', 'OTRO'], true) ? $item['allergy_type'] : 'MEDICAMENTO',
                    'allergen' => mb_substr($allergen, 0, 100),
                    'severity' => in_array($item['severity'] ?? null, ['LEVE', 'MODERADA', 'GRAVE', 'ANAFILAXIA'], true) ? $item['severity'] : 'LEVE',
                    'reaction_description' => $item['reaction_description'] ?? null,
                    'is_active' => true,
                    'created_by_user_id' => $userId,
                    'consultation_id' => $consultationId,
                ]);
            }

            // "Tiene alergias" sin escribir cuáles y sin registro previo: no se inventa nada.
            if ($this->resolve($patient)['status'] !== 'present') {
                return null;
            }
        }

        $patient->forceFill([
            'allergy_status' => $declared,
            'allergy_status_recorded_by_user_id' => $userId,
            'allergy_status_consultation_id' => $consultationId,
            'allergy_status_recorded_at' => now(),
        ])->saveQuietly();

        return $declared;
    }

    private function recordedProvenance(Patient $patient): array
    {
        $by = $patient->allergy_status_recorded_by_user_id
            ? User::query()->whereKey($patient->allergy_status_recorded_by_user_id)->value('name')
            : null;

        return [
            'source' => 'consulta',
            'recorded_by' => $by,
            'consultation_id' => $patient->allergy_status_consultation_id ? (int) $patient->allergy_status_consultation_id : null,
            'recorded_at' => $patient->allergy_status_recorded_at ? \Illuminate\Support\Carbon::parse($patient->allergy_status_recorded_at)->toIso8601String() : null,
        ];
    }

    /**
     * Lee los antecedentes de texto libre: líneas "Alergia(s): ..." y antecedentes negados.
     *
     * @return array{0: list<string>, 1: bool, 2: list<string>}  [alérgenos, ¿negadas?, líneas originales]
     */
    private function parseAntecedents(Patient $patient): array
    {
        $present = [];
        $denied = false;
        $lines = [];

        $rows = PatientAntecedent::withoutGlobalScopes()
            ->where('patient_id', $patient->id)
            ->whereNull('deleted_at')
            ->where('description', 'like', '%alerg%')
            ->get(['description', 'is_denied']);

        foreach ($rows as $row) {
            $text = (string) $row->description;
            if ($row->is_denied) {
                $denied = true;
                $lines[] = $text;

                continue;
            }
            if (! preg_match_all('/alergi(?:a|as|co|cos)?\s*[:=\-]\s*([^\n\r]*)/iu', $text, $m)) {
                continue;
            }
            foreach ($m[1] as $value) {
                // Texto v1 concatenado: "Alergias: tabaquismo (+)" = campo de alergias vacío seguido de
                // la etiqueta del siguiente antecedente. Se corta en la primera etiqueta conocida.
                $value = preg_split(self::NEXT_LABEL, $value)[0];
                $value = trim($value, " .\t");
                $lines[] = trim($m[0][0]);
                $norm = self::normalize($value);
                if ($norm === '') {
                    continue; // campo vacío en v1 = no interrogado, no "niega"
                }
                if (preg_match(self::NEGATIONS, $norm)) {
                    $denied = true;

                    continue;
                }
                foreach (preg_split('/\s*(?:,|;|\/|\by\b|\be\b)\s*/u', $value) as $part) {
                    $part = trim($part, " .\t()");
                    if ($part !== '' && ! preg_match(self::NEGATIONS, self::normalize($part))) {
                        $present[] = mb_substr($part, 0, 100);
                    }
                }
            }
        }

        return [array_values(array_unique($present)), $denied, array_values(array_unique($lines))];
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
