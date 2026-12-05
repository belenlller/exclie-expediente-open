<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services\ClinicalMap;

use App\Domain\Clinical\Services\VitalSeriesMerger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Datos del mapa clínico del expediente (clave `mapa` de `graph-data`): visitas, carriles y relaciones.
 *
 * Por qué existe (2026-11-28): el mapa de antes acomodaba los eventos por orden y no por fecha, y repetía cada
 * medicamento bajo cada consulta. Esta clase arma lo que necesitan los dos modos nuevos (línea de tiempo a escala
 * real y mapa de relaciones) sin dibujar nada que el sistema no sepa:
 *
 *  - Diagnóstico: el sistema no guarda inicio, estado ni resolución. Su barra va de la primera a la última consulta
 *    visible en que se anotó (`end_kind = last_noted`). Se agrupa por sistema y código; sin código (o `custom` /
 *    `PERSONAL`), por la descripción normalizada.
 *  - Receta: no tiene fecha de fin ni marca de suspensión, y la duración es texto libre. Se agrupa por el nombre
 *    normalizado (MedicationNameNormalizer). Si la duración se lee con seguridad (PrescriptionDurationParser) es un
 *    tramo; si no, una marca en la fecha de la consulta. Tramos seguidos se unen. Nunca hay «suspendido».
 *  - Fechas: siempre la de la consulta (`consulted_at`, hora de pared). Los renglones hijos se borran y se crean de
 *    nuevo al editar, así que su `created_at` no sirve.
 *  - Fuera de rango: solo con valor numérico y rango que se puede leer (ReferenceRangeFlag).
 *  - Relaciones: no hay liga anotada entre diagnóstico y tratamiento o estudios. Se deduce de la misma consulta. Es
 *    firme solo si se anotaron juntos con ese diagnóstico como único en al menos MIN_FIRM_VISITS consultas y en más de
 *    la mitad de las consultas en que aparecen juntos; si no, dudosa (revisión del 28-nov: una consulta aislada con un
 *    solo diagnóstico no puede pesar más que la historia). Signos: no se ligan (se toman en cada visita).
 *  - Qué cambió en la receta: se compara por día y contra el último día anterior en que la misma línea de atención
 *    (mismo médico y misma especialidad) dejó receta. Una consulta de otro médico o de otra especialidad no hace que
 *    algo «ya no aparezca».
 *
 * Visibilidad: recibe las consultas ya filtradas (misma regla que `getGraphData`); un resultado ligado a una consulta
 * que el usuario no ve queda sin visita. Clase pura: no consulta la base.
 */
final class ClinicalMapBuilder
{
    public const VERSION = 1;

    /**
     * Dos tramos CON DURACIÓN LEÍDA del mismo medicamento separados por hasta estos días sin cobertura se dibujan como
     * uno (resurtido tardío); el segmento lo dice con `visits`. Una receta sin duración legible nunca se une: es su marca.
     */
    public const JOIN_GAP_DAYS = 7;

    /** Mínimo de consultas con un solo diagnóstico para llamar «firme» a una relación. */
    public const MIN_FIRM_VISITS = 2;

    private const SERIES_LIMIT = 400;

    public function __construct(
        private readonly MedicationNameNormalizer $names = new MedicationNameNormalizer,
        private readonly PrescriptionDurationParser $durations = new PrescriptionDurationParser,
        private readonly ReferenceRangeFlag $ranges = new ReferenceRangeFlag,
        private readonly VitalSeriesMerger $vitals = new VitalSeriesMerger,
    ) {}

    /**
     * @param  iterable<\App\Models\Consultation>  $consultations  visibles para el usuario, con diagnoses, prescriptions,
     *                                                           studyOrders, orders y doctor cargados
     * @param  iterable<\App\Models\ClinicalResult>  $results
     * @param  iterable<\App\Models\BiosignalStudy>  $biosignals
     * @param  iterable<\App\Models\RadiologyUpload>  $radiology
     * @param  iterable<\App\Models\PatientAnthropometric>  $anthropometrics
     */
    public function build(
        iterable $consultations,
        iterable $results,
        iterable $biosignals,
        iterable $radiology,
        iterable $anthropometrics,
        string $today,
        string $timezone,
        bool $restricted,
    ): array {
        $consults = $this->chronological($consultations, $timezone);
        $visibleIds = array_fill_keys(array_map(fn ($c) => (int) $c->id, $consults), true);

        $studies = $this->studies($results, $biosignals, $radiology, $visibleIds, $timezone);
        $studiesByVisit = [];
        foreach ($studies as $s) {
            if ($s['visit_id'] !== null) {
                $studiesByVisit[$s['visit_id']][] = $s;
            }
        }

        $series = $this->vitals->merge($consults, $anthropometrics, self::SERIES_LIMIT);
        $weightByDate = array_column($series['weight'], null, 'date');
        $bpByDate = array_column($series['bp'], null, 'date');

        $dx = [];
        $tx = [];
        $visits = [];
        $links = [];
        $seenDx = [];
        $seenTx = [];
        // Recetas por línea de atención (médico + especialidad): el último día anterior y el día en curso.
        $rxPrevDay = [];
        $rxCurDay = [];

        foreach ($consults as $c) {
            $id = (int) $c->id;
            $date = $this->consultationDate($c, $timezone);

            $dxKeys = [];
            $primary = null;
            foreach ($c->diagnoses ?? [] as $d) {
                $info = $this->diagnosisKey($d);
                if ($info === null) {
                    continue;
                }
                $key = $info['key'];
                $dx[$key] ??= ['key' => $key, 'label' => '', 'code' => null, 'code_system' => null, 'dates' => [], 'visits' => [], 'variants' => [], 'primary_visits' => []];
                $dx[$key]['label'] = $info['label'];          // la más reciente gana (vienen en orden)
                $dx[$key]['code'] = $info['code'] ?? $dx[$key]['code'];
                $dx[$key]['code_system'] = $info['code_system'] ?? $dx[$key]['code_system'];
                $dx[$key]['variants'][$info['label']] = true;
                if (! isset($dxKeys[$key])) {
                    $dx[$key]['dates'][] = $date;
                    $dx[$key]['visits'][] = $id;
                }
                if ($d->is_primary && $primary === null) {
                    $primary = $key;
                    $dx[$key]['primary_visits'][] = $id;
                }
                $dxKeys[$key] = true;
            }

            $txKeys = [];
            $txSig = []; // clave => dosis y frecuencia de esta consulta (para «cambia la dosis»)
            foreach ($c->prescriptions ?? [] as $rx) {
                $norm = $this->names->key($rx->medication);
                if ($norm === '') {
                    continue;
                }
                $key = 'tx:'.$norm;
                $label = $this->names->label($rx->medication);
                $parsed = $this->durations->parse($rx->duration);
                $tx[$key] ??= ['key' => $key, 'label' => '', 'variants' => [], 'prescriptions' => []];
                $tx[$key]['label'] = $label;
                $tx[$key]['variants'][$label] = true;
                $tx[$key]['prescriptions'][] = [
                    'visit_id' => $id,
                    'date' => $date,
                    'medication' => $label,
                    'dosage' => $this->clean($rx->dosage),
                    'frequency' => $this->clean($rx->frequency),
                    'duration' => $this->clean($rx->duration),
                    'route' => $this->clean($rx->route),
                    'duration_days' => $parsed['days'] ?? null,
                    'end' => $parsed ? $this->durations->endDate($date, $parsed) : null,
                ];
                $txKeys[$key] = true;
                $txSig[$key][] = $this->doseSignature($rx->dosage, $rx->frequency);
            }

            // Qué cambió respecto de lo anterior (solo consultas visibles).
            $changes = [
                'dx_new' => array_values(array_diff(array_keys($dxKeys), array_keys($seenDx))),
                'rx_new' => [],      // nunca recetado antes (en lo visible)
                'rx_seen' => [],     // ya recetado antes, pero esta línea de atención no tiene receta anterior
                'rx_back' => [],     // no estaba en la receta anterior de esta línea y ya se había recetado
                'rx_same' => [],     // igual que en la receta anterior de esta línea
                'rx_changed' => [],  // está en las dos, con otra dosis o frecuencia en sus campos
                'rx_gone' => [],     // estaba en la receta anterior de esta línea y no en esta
                'previous_rx_visit_id' => null,
                'previous_rx_date' => null,
                'no_prescription' => $txKeys === [],
                'weight' => $this->weightChange($date, $series['weight'], $weightByDate),
            ];
            if ($txKeys !== []) {
                $line = $this->careLine($c);
                if (isset($rxCurDay[$line]) && $rxCurDay[$line]['date'] < $date) {
                    $rxPrevDay[$line] = $rxCurDay[$line];
                    unset($rxCurDay[$line]);
                }
                $ref = $rxPrevDay[$line] ?? null; // nunca otra consulta del mismo día
                foreach (array_keys($txKeys) as $k) {
                    if ($ref !== null && isset($ref['sig'][$k])) {
                        $antes = $ref['sig'][$k];
                        $ahora = array_values(array_unique($txSig[$k]));
                        sort($antes);
                        sort($ahora);
                        if ($antes !== $ahora && ! in_array('', $antes, true) && ! in_array('', $ahora, true)) {
                            $changes['rx_changed'][] = ['key' => $k, 'before' => implode(' + ', $antes), 'after' => implode(' + ', $ahora)];
                        } else {
                            $changes['rx_same'][] = $k;
                        }
                    } elseif (! isset($seenTx[$k])) {
                        $changes['rx_new'][] = $k;
                    } elseif ($ref === null) {
                        $changes['rx_seen'][] = $k;
                    } else {
                        $changes['rx_back'][] = $k;
                    }
                }
                if ($ref !== null) {
                    $changes['rx_gone'] = array_values(array_diff(array_keys($ref['sig']), array_keys($txKeys)));
                    $changes['previous_rx_visit_id'] = $ref['visit_id'];
                    $changes['previous_rx_date'] = $ref['date'];
                }
                $rxCurDay[$line] ??= ['date' => $date, 'visit_id' => $id, 'sig' => []];
                $rxCurDay[$line]['visit_id'] = $id;
                foreach ($txSig as $k => $sigs) {
                    $rxCurDay[$line]['sig'][$k] = array_values(array_unique(array_merge($rxCurDay[$line]['sig'][$k] ?? [], $sigs)));
                }
            }

            $visitStudies = $studiesByVisit[$id] ?? [];
            $orders = [];
            foreach ($c->studyOrders ?? [] as $o) {
                $name = $this->clean($o->study_name);
                if ($name !== null) {
                    $orders[] = $name;
                }
            }
            foreach ($c->orders ?? [] as $o) {
                $type = $this->clean($o->type);
                // El tipo «Otro» (o vacío) no nombra nada: «Orden de otro» no se entiende; es una orden médica.
                $orders[] = $type === null || mb_strtolower($type) === 'otro' ? 'Orden médica' : 'Orden de '.mb_strtolower($type);
            }

            $firstTime = ($c->visit_kind ?? '') === 'PRIMERA_VEZ';
            $suffix = $this->specialtySuffix($c);
            $note = $c->relationLoaded('surgicalNote') ? $c->surgicalNote : null;

            $visits[] = [
                'id' => $id,
                'date' => $date,
                'time' => $c->consulted_at instanceof CarbonInterface ? $c->consulted_at->format('H:i') : null,
                'first_time' => $firstTime,
                // Mismo título que la línea de tiempo de antes, con el sufijo de especialidad.
                'title' => ($firstTime ? 'Consulta de primera vez' : 'Consulta subsecuente').$suffix,
                'primary_diagnosis' => $primary,
                'surgical_note' => $note ? [
                    'procedure' => $this->excerpt($note->procedure_description, 160),
                    'diagnosis' => $this->excerpt($note->diagnosis_post_op ?: $note->diagnosis_pre_op, 120),
                ] : null,
                'doctor' => $c->doctor?->name ? Str::squish($c->doctor->name) : null,
                'reason' => $this->reason($c),
                'diagnoses' => array_keys($dxKeys),
                'medications' => array_keys($txKeys),
                'studies' => array_map(fn ($s) => $s['ref'], $visitStudies),
                'orders' => array_values(array_unique($orders)),
                'weight' => isset($weightByDate[$date]) ? $weightByDate[$date]['value'] : null,
                'bp' => isset($bpByDate[$date]) ? [$bpByDate[$date]['value'], $bpByDate[$date]['value2']] : null,
                'changes' => $changes,
            ];

            // Relaciones deducidas de esta consulta.
            $targets = array_keys($txKeys);
            foreach ($visitStudies as $s) {
                $targets[] = 'study:'.$s['lane'];
            }
            $targets = array_values(array_unique($targets));
            $strength = count($dxKeys) === 1 ? 'firm' : 'doubtful';
            foreach (array_keys($dxKeys) as $from) {
                foreach ($targets as $to) {
                    $lk = $from.'|'.$to;
                    $links[$lk] ??= ['from' => $from, 'to' => $to, 'visits' => [], 'firm_visits' => 0, 'doubtful_visits' => 0];
                    $links[$lk]['visits'][] = $id;
                    $links[$lk][$strength.'_visits']++;
                }
            }

            $seenDx += $dxKeys;
            $seenTx += $txKeys;
        }

        return [
            'version' => self::VERSION,
            'today' => $today,
            'timezone' => $timezone,
            'restricted_to_own_consultations' => $restricted,
            'visits' => $visits,
            'diagnoses' => $this->diagnosisRows($dx),
            'treatment' => $this->treatmentRows($tx),
            'studies' => $studies,
            'vitals' => ['weight' => $series['weight'], 'bp' => $series['bp']],
            'links' => array_values(array_map(function (array $l) {
                $l['strength'] = self::strength($l['firm_visits'], $l['doubtful_visits']);

                return $l;
            }, $links)),
        ];
    }

    /**
     * Resumen en palabras para el asistente (Regla 12), del mismo cálculo que ve el médico.
     */
    public function summarize(array $map): array
    {
        $labels = [];
        foreach ($map['treatment'] as $t) {
            $labels[$t['key']] = $t['label'];
        }
        foreach ($map['diagnoses'] as $d) {
            $labels[$d['key']] = $d['label'];
        }
        $lanes = ['study:results' => 'resultados', 'study:imaging' => 'imagen', 'study:biosignals' => 'bioseñales'];

        return [
            'aviso' => 'Barras y relaciones deducidas de las consultas visibles: el sistema no registra inicio ni resolución de diagnósticos, ni suspensión de medicamentos.',
            'solo_consultas_propias' => $map['restricted_to_own_consultations'],
            'diagnosticos' => array_map(fn ($d) => [
                'diagnostico' => trim(($d['code'] ? $d['code'].' ' : '').$d['label']),
                'primera_anotacion' => $d['start'],
                'ultima_anotacion' => $d['end'],
                'consultas' => count($d['visits']),
            ], $map['diagnoses']),
            'medicamentos' => array_map(fn ($t) => [
                'medicamento' => $t['label'],
                'escrituras' => count($t['variants']),
                'primera_receta' => $t['start'],
                'ultima_receta' => $t['last_prescribed'],
                'tramos' => array_map(fn ($s) => $s['kind'] === 'duration'
                    ? "{$s['start']} a {$s['end']} (duración escrita".(count($s['visits']) > 1 ? ' de '.count($s['visits']).' recetas unidas' : '').')'
                    : "{$s['start']} (duración sin leer)", $t['segments']),
            ], $map['treatment']),
            'relaciones_deducidas' => array_map(fn ($l) => [
                'diagnostico' => $labels[$l['from']] ?? $l['from'],
                'con' => $labels[$l['to']] ?? ($lanes[$l['to']] ?? $l['to']),
                'firmeza' => ($l['strength'] === 'firm' ? 'firme' : 'dudosa').": único diagnóstico en {$l['firm_visits']} de ".count($l['visits']).' consultas en que se anotaron juntos',
                'consultas' => count($l['visits']),
            ], $map['links']),
        ];
    }

    // -------------------------------------------------------------------
    // Filas
    // -------------------------------------------------------------------

    private function diagnosisRows(array $dx): array
    {
        $rows = array_map(fn (array $d) => [
            'key' => $d['key'],
            'label' => $d['label'],
            'code' => $d['code'],
            'code_system' => $d['code_system'],
            'start' => $d['dates'][0],
            'end' => $d['dates'][count($d['dates']) - 1],
            'end_kind' => 'last_noted',
            'dates' => $d['dates'],
            'visits' => $d['visits'],
            'variants' => array_keys($d['variants']),
            'primary_visits' => $d['primary_visits'],
            'deduced' => true,
        ], array_values($dx));

        usort($rows, fn ($a, $b) => [$b['end'], $a['start'], $a['label']] <=> [$a['end'], $b['start'], $b['label']]);

        return $rows;
    }

    private function treatmentRows(array $tx): array
    {
        $rows = [];
        foreach ($tx as $t) {
            $segments = $this->segments($t['prescriptions']);
            $dates = array_column($t['prescriptions'], 'date');
            $rows[] = [
                'key' => $t['key'],
                'label' => $t['label'],
                'variants' => array_keys($t['variants']),
                'start' => $segments[0]['start'],
                'end' => max(array_column($segments, 'end')),
                'last_prescribed' => max($dates),
                'segments' => $segments,
                'prescriptions' => $t['prescriptions'],
                'deduced' => true,
            ];
        }

        usort($rows, fn ($a, $b) => [$b['last_prescribed'], $a['start'], $a['label']] <=> [$a['last_prescribed'], $b['start'], $b['label']]);

        return $rows;
    }

    /**
     * Tramos de un medicamento.
     *  - Receta con duración leída: tramo de la fecha de la consulta a su último día (inclusivo).
     *  - Receta sin duración legible: marca en la fecha de la consulta. Nunca se une a un tramo, nunca lo alarga ni lo
     *    cierra y nunca desaparece (revisión del 28-nov, B-2); dos marcas del mismo día son una.
     *  - Dos tramos se unen si el segundo empieza a más tardar JOIN_GAP_DAYS días después del último día del primero;
     *    `visits` dice cuántas recetas se unieron.
     */
    public function segments(array $prescriptions): array
    {
        $durations = [];
        $marks = [];
        foreach ($prescriptions as $p) {
            if ($p['end'] !== null) {
                $durations[] = ['start' => $p['date'], 'end' => $p['end'], 'kind' => 'duration', 'visits' => [$p['visit_id']]];
            } else {
                $marks[$p['date']] ??= ['start' => $p['date'], 'end' => $p['date'], 'kind' => 'mark', 'visits' => []];
                $marks[$p['date']]['visits'] = array_values(array_unique(array_merge($marks[$p['date']]['visits'], [$p['visit_id']])));
            }
        }

        usort($durations, fn ($a, $b) => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);
        $joined = [];
        foreach ($durations as $it) {
            $n = count($joined);
            if ($n && $it['start'] <= $this->plusDays($joined[$n - 1]['end'], 1 + self::JOIN_GAP_DAYS)) {
                $joined[$n - 1]['end'] = max($joined[$n - 1]['end'], $it['end']);
                $joined[$n - 1]['visits'] = array_values(array_unique(array_merge($joined[$n - 1]['visits'], $it['visits'])));

                continue;
            }
            $joined[] = $it;
        }

        $out = array_merge($joined, array_values($marks));
        usort($out, fn ($a, $b) => [$a['start'], $a['kind'] === 'duration' ? 0 : 1] <=> [$b['start'], $b['kind'] === 'duration' ? 0 : 1]);

        return $out;
    }

    // -------------------------------------------------------------------
    // Estudios
    // -------------------------------------------------------------------

    private function studies(iterable $results, iterable $biosignals, iterable $radiology, array $visibleIds, string $tz): array
    {
        $out = [];
        $visit = fn ($cid) => $cid !== null && isset($visibleIds[(int) $cid]) ? (int) $cid : null;

        foreach ($results as $r) {
            $date = $r->observed_at instanceof CarbonInterface
                ? $r->observed_at->format('Y-m-d')
                : $this->localDate($r->created_at, $tz);
            if ($date === null) {
                continue;
            }
            $value = $r->numeric_value !== null && is_numeric($r->numeric_value) ? round((float) $r->numeric_value, 2) : null;
            $out[] = [
                'ref' => 'result_'.$r->id,
                'type' => 'result',
                'lane' => 'results',
                'date' => $date,
                'title' => $this->clean($r->title) ?? 'Resultado',
                'visit_id' => $visit($r->consultation_id),
                'value' => $value,
                'unit' => $this->clean($r->unit),
                'reference_range' => $this->clean($r->reference_range),
                'out_of_range' => $value !== null ? $this->ranges->flag($value, $r->reference_range) : null,
            ];
        }

        foreach ($biosignals as $b) {
            $date = $this->localDate($b->created_at, $tz);
            if ($date === null) {
                continue;
            }
            $out[] = [
                'ref' => 'biosignal_'.$b->id,
                'type' => 'biosignal',
                'lane' => 'biosignals',
                'date' => $date,
                'title' => $this->clean($b->original_filename) ?? 'Estudio de bioseñales',
                'visit_id' => $visit($b->consultation_id),
                'status' => $b->status,
                'value' => null, 'unit' => null, 'reference_range' => null, 'out_of_range' => null,
            ];
        }

        foreach ($radiology as $u) {
            $date = $this->localDate($u->created_at, $tz);
            if ($date === null) {
                continue;
            }
            $out[] = [
                'ref' => 'radiology_'.$u->id,
                'type' => 'radiology',
                'lane' => 'imaging',
                'date' => $date,
                'title' => $this->clean($u->original_name) ?? 'Estudio de imagen',
                'visit_id' => $visit($u->consultation_id),
                'value' => null, 'unit' => null, 'reference_range' => null, 'out_of_range' => null,
            ];
        }

        usort($out, fn ($a, $b) => [$a['date'], $a['ref']] <=> [$b['date'], $b['ref']]);

        return $out;
    }

    // -------------------------------------------------------------------
    // Ayudantes
    // -------------------------------------------------------------------

    /** @return list<object> consultas con fecha, de la más vieja a la más nueva (empates por id). */
    private function chronological(iterable $consultations, string $tz): array
    {
        $list = [];
        foreach ($consultations as $c) {
            if ($this->consultationDate($c, $tz) !== null) {
                $list[] = $c;
            }
        }
        usort($list, fn ($a, $b) => [$this->sortStamp($a, $tz), (int) $a->id] <=> [$this->sortStamp($b, $tz), (int) $b->id]);

        return $list;
    }

    private function sortStamp($c, string $tz): string
    {
        return $c->consulted_at instanceof CarbonInterface
            ? $c->consulted_at->format('Y-m-d H:i:s')
            : CarbonImmutable::parse($c->created_at)->setTimezone($tz)->format('Y-m-d H:i:s');
    }

    /** consulted_at es hora de pared del consultorio: su fecha se toma tal cual, sin convertir. */
    private function consultationDate($c, string $tz): ?string
    {
        if ($c->consulted_at instanceof CarbonInterface) {
            return $c->consulted_at->format('Y-m-d');
        }

        return $this->localDate($c->created_at, $tz);
    }

    /** created_at se guarda en UTC: la fecha que se ve es la de la zona del establecimiento. */
    private function localDate($value, string $tz): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->setTimezone($tz)->format('Y-m-d');
    }

    /** @return array{key: string, label: string, code: ?string, code_system: ?string}|null */
    private function diagnosisKey($d): ?array
    {
        $system = mb_strtolower(trim((string) $d->code_system));
        $code = mb_strtoupper(trim((string) $d->code));
        $label = Str::squish((string) $d->description);

        if ($system !== 'custom' && $code !== '' && $code !== 'PERSONAL') {
            return [
                'key' => 'dx:'.($system !== '' ? $system : 'cie').':'.$code,
                'label' => $label !== '' ? $label : $code,
                'code' => $code,
                'code_system' => $system !== '' ? $system : null,
            ];
        }

        $norm = Str::of($label)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->squish()->toString();
        if ($norm === '') {
            return null;
        }

        return ['key' => 'dx:txt:'.$norm, 'label' => $label, 'code' => null, 'code_system' => $system !== '' ? $system : null];
    }

    private function weightChange(string $date, array $weights, array $byDate): ?array
    {
        if (! isset($byDate[$date])) {
            return null;
        }
        $previous = null;
        foreach ($weights as $p) {
            if ($p['date'] >= $date) {
                break;
            }
            $previous = $p;
        }

        return [
            'value' => $byDate[$date]['value'],
            'previous' => $previous['value'] ?? null,
            'previous_date' => $previous['date'] ?? null,
            'delta' => $previous ? round($byDate[$date]['value'] - $previous['value'], 1) : null,
        ];
    }

    private function reason($c): ?string
    {
        $text = trim((string) ($c->reason ?? $c->subjective ?? ''));
        if ($text === '' || in_array(mb_strtolower($text), ['x', '-', '.'], true)) {
            return null;
        }
        $text = Str::squish(strip_tags($text));

        return mb_strlen($text) > 140 ? mb_substr($text, 0, 140).'…' : $text;
    }

    private function clean($value): ?string
    {
        $t = Str::squish((string) $value);

        return $t === '' ? null : $t;
    }

    /**
     * Firmeza de una relación deducida. Firme solo con al menos MIN_FIRM_VISITS consultas en que ese diagnóstico fue el
     * único y, además, más de la mitad de las consultas en que aparecen juntos; si no, dudosa.
     */
    public static function strength(int $aloneVisits, int $withOthersVisits): string
    {
        return $aloneVisits >= self::MIN_FIRM_VISITS && $aloneVisits > $withOthersVisits ? 'firm' : 'doubtful';
    }

    /** Línea de atención: mismo médico (o quien capturó) y misma especialidad. */
    private function careLine($c): string
    {
        $who = $c->doctor_id ? 'd'.$c->doctor_id : ($c->created_by_user_id ? 'u'.$c->created_by_user_id : 'x');

        return $who.'|'.mb_strtolower((string) ($c->specialty_code ?? ''));
    }

    /** Dosis y frecuencia escritas en sus campos, normalizadas para comparar («50 mg · c/24 h»). */
    private function doseSignature($dosage, $frequency): string
    {
        $parts = array_filter([$this->clean($dosage), $this->clean($frequency)]);

        return mb_strtolower(implode(' · ', $parts));
    }

    /** Mismo sufijo que PatientTimelineService::importedSpecialtySuffix (privado allá). */
    private function specialtySuffix($c): string
    {
        return match ($c->specialty_code ?? null) {
            'GINECO_IMPORTADA', 'gyn' => ' (Ginecológica)',
            'OBSTET_IMPORTADA', 'ob' => ' (Obstétrica)',
            default => '',
        };
    }

    private function excerpt($value, int $max): ?string
    {
        $t = $this->clean(strip_tags((string) $value));
        if ($t === null) {
            return null;
        }

        return mb_strlen($t) > $max ? mb_substr($t, 0, $max).'…' : $t;
    }

    private function plusDays(string $date, int $days): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date)->addDays($days)->format('Y-m-d');
    }
}
