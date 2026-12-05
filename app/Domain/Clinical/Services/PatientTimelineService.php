<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Clinical\Services\ClinicalMap\ClinicalMapBuilder;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use Illuminate\Support\Collection;

class PatientTimelineService
{
    /**
     * Build a unified timeline for the patient's clinical history.
     *
     * Returns a structure ready for Inertia serialization:
     * [
     *   'groups' => [ ['month_key' => '2026-03', 'month_label' => 'Marzo 2026', 'events' => [...]] ],
     *   'counts' => ['consultation' => 5, 'result' => 3, ...],
     *   'total'  => 12,
     * ]
     */
    public function getTimeline(Patient $patient, bool $canViewAllConsultations = true, ?int $currentUserId = null): array
    {
        $events = collect();

        // 1. Consultations — primary clinical events
        $consultationsQuery = $patient->consultations()
            ->with(['diagnoses', 'prescriptions', 'surgicalNote', 'studyOrders', 'doctor']);

        if (! $canViewAllConsultations && $currentUserId) {
            $consultationsQuery->where('created_by_user_id', $currentUserId);
        }

        $consultations = $consultationsQuery->orderByDesc('consulted_at')->get();

        foreach ($consultations as $c) {
            $events->push($this->formatConsultation($c));
        }

        // 2. Clinical results (lab/documents)
        $results = $patient->clinicalResults()
            ->with('file')
            ->orderByDesc('observed_at')
            ->get();

        foreach ($results as $r) {
            $events->push($this->formatResult($r));
        }

        // 3. Biosignal studies
        $biosignals = $patient->biosignalStudies()
            ->whereIn('status', ['ready', 'processing', 'pending'])
            ->orderByDesc('created_at')
            ->get();

        foreach ($biosignals as $b) {
            $events->push($this->formatBiosignal($b));
        }

        // 4. Radiology uploads
        $radiology = $patient->radiologyUploads()
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->get();

        foreach ($radiology as $r) {
            $events->push($this->formatRadiology($r));
        }

        // Sort all events by date descending
        $sorted = $events->sortByDesc('date')->values();

        // Count by type
        $counts = $sorted->groupBy('type')->map->count()->all();

        // Group by month
        $groups = $sorted->groupBy('month_key')
            ->map(function (Collection $monthEvents, string $key) {
                return [
                    'month_key' => $key,
                    'month_label' => $monthEvents->first()['month_label'],
                    'events' => $monthEvents->values()->all(),
                ];
            })
            ->sortByDesc('month_key')
            ->values()
            ->all();

        return [
            'groups' => $groups,
            'counts' => $counts,
            'total' => $sorted->count(),
        ];
    }

    /**
     * Build graph data for ECharts force-directed visualization.
     *
     * Each node carries the full event payload (same structure as getTimeline)
     * so the frontend detail panel can render without extra requests.
     * Children (prescriptions, study orders, surgical notes) become their own
     * nodes linked to the parent consultation via edges.
     */
    public function getGraphData(Patient $patient, bool $canViewAllConsultations = true, ?int $currentUserId = null): array
    {
        $timeline = $this->getTimeline($patient, $canViewAllConsultations, $currentUserId);
        $allEvents = collect($timeline['groups'])->pluck('events')->flatten(1);

        $categories = $this->graphCategories();
        $consultationIds = $allEvents->where('type', 'consultation')->pluck('id')->all();

        $nodes = [];
        $edges = [];

        foreach ($allEvents as $event) {
            $isOrphan = $event['parent_consultation_id'] !== null
                && ! in_array($event['parent_consultation_id'], $consultationIds, true);

            $symbolSize = match ($event['hierarchy_level']) {
                1 => 50,
                2 => 35,
                3 => 22,
                default => 14,
            };

            $node = [
                'id' => $event['type'] . '_' . $event['id'],
                'name' => $event['title'],
                'symbolSize' => $symbolSize,
                'category' => $this->categoryIndex($event['type'], $event['hierarchy_level']),
                'value' => $event,
                'itemStyle' => [],
            ];

            if ($isOrphan || $event['parent_consultation_id'] === null && $event['type'] !== 'consultation') {
                $node['itemStyle']['borderType'] = 'dashed';
                $node['itemStyle']['borderWidth'] = 2;
                $node['value']['is_orphan'] = true;
            }

            $nodes[] = $node;

            // Edge to parent consultation
            if ($event['parent_consultation_id'] !== null && ! $isOrphan) {
                $edges[] = [
                    'source' => 'consultation_' . $event['parent_consultation_id'],
                    'target' => $event['type'] . '_' . $event['id'],
                ];
            }

            // Expand children as their own small nodes
            if (! empty($event['children'])) {
                foreach ($event['children'] as $idx => $child) {
                    $childId = $event['type'] . '_' . $event['id'] . '_child_' . $idx;

                    $nodes[] = [
                        'id' => $childId,
                        'name' => $child['label'],
                        'symbolSize' => 14,
                        'category' => $this->categoryIndex($child['type'], 4),
                        'value' => [
                            'type' => $child['type'],
                            'label' => $child['label'],
                            'detail' => $child['detail'] ?? null,
                            'icon' => $child['icon'],
                            'color' => $child['color'],
                            'is_child' => true,
                            'parent_type' => $event['type'],
                            'parent_id' => $event['id'],
                        ],
                        'itemStyle' => [],
                    ];

                    $edges[] = [
                        'source' => $event['type'] . '_' . $event['id'],
                        'target' => $childId,
                    ];
                }
            }
        }

        return [
            'nodes' => $nodes,
            'edges' => $edges,
            'categories' => $categories,
            'counts' => $timeline['counts'],
            'total' => $timeline['total'],
            // Mapa clínico (2026-11-28): carriles a escala de tiempo y relaciones deducidas. Clave nueva; las de
            // arriba no cambian.
            'mapa' => $this->getClinicalMap($patient, $canViewAllConsultations, $currentUserId),
        ];
    }

    /**
     * Datos del mapa clínico (ClinicalMapBuilder). Diagnósticos, tratamiento y signos salen SOLO de las consultas que
     * el usuario puede ver, con la misma regla que getTimeline: sin `view_all_consultations`, solo las que él creó.
     * La antropometría (que no es consulta) sigue esa misma regla con `recorded_by_user_id`. Resultados, bioseñales e
     * imagen se leen igual que en getTimeline (sin filtro por autor): esa regla no se cambia aquí.
     */
    public function getClinicalMap(Patient $patient, bool $canViewAllConsultations = true, ?int $currentUserId = null): array
    {
        $restricted = ! $canViewAllConsultations && $currentUserId;

        $consultations = $patient->consultations()
            ->with(['diagnoses', 'prescriptions', 'studyOrders', 'orders', 'doctor', 'surgicalNote'])
            ->when($restricted, fn ($q) => $q->where('created_by_user_id', $currentUserId))
            ->orderBy('consulted_at')
            ->orderBy('id')
            ->get();

        $results = $patient->clinicalResults()->orderBy('observed_at')->get();
        $biosignals = $patient->biosignalStudies()->whereIn('status', ['ready', 'processing', 'pending'])->get();
        $radiology = $patient->radiologyUploads()->where('status', 'completed')->get();

        $anthropometrics = PatientAnthropometric::query()
            ->where('patient_id', $patient->id)
            ->when($restricted, fn ($q) => $q->where('recorded_by_user_id', $currentUserId))
            ->orderBy('recorded_at')
            ->get();

        return (new ClinicalMapBuilder)->build(
            $consultations,
            $results,
            $biosignals,
            $radiology,
            $anthropometrics,
            orgNow()->format('Y-m-d'),
            orgTimezone(),
            (bool) $restricted,
        );
    }

    /**
     * Map event type + hierarchy level to a category index for ECharts legend.
     */
    private function categoryIndex(string $type, int $level): int
    {
        return match (true) {
            $type === 'consultation' && $level === 1 => 0,
            $type === 'consultation' => 1,
            $type === 'result' => 2,
            $type === 'biosignal' => 3,
            $type === 'radiology' => 4,
            $type === 'prescription' => 5,
            $type === 'study_order' => 6,
            $type === 'surgical_note' => 7,
            default => 2,
        };
    }

    /**
     * Category definitions for ECharts legend and automatic coloring.
     */
    private function graphCategories(): array
    {
        return [
            ['name' => 'Primera Vez',  'itemStyle' => ['color' => '#2E7D32']],  // verde
            ['name' => 'Subsecuente',  'itemStyle' => ['color' => '#1565C0']],  // azul
            ['name' => 'Laboratorio',  'itemStyle' => ['color' => '#F57F17']],  // ámbar
            ['name' => 'Bioseñal',     'itemStyle' => ['color' => '#6A1B9A']],  // morado
            ['name' => 'Radiología',   'itemStyle' => ['color' => '#D84315']],  // naranja
            ['name' => 'Receta',       'itemStyle' => ['color' => '#00897B']],  // teal
            ['name' => 'Orden',        'itemStyle' => ['color' => '#5C6BC0']],  // índigo
            ['name' => 'Cirugía',      'itemStyle' => ['color' => '#C62828']],  // rojo
        ];
    }

    // -------------------------------------------------------
    // Transformers
    // -------------------------------------------------------

    private function formatConsultation($c): array
    {
        $date = $c->consulted_at ?? $c->created_at;
        $isFirstVisit = ($c->visit_kind ?? $c->type ?? '') === 'PRIMERA_VEZ';

        // Build children: prescriptions, study orders, surgical note
        $children = [];

        foreach ($c->prescriptions ?? [] as $rx) {
            $children[] = [
                'type' => 'prescription',
                'icon' => 'mdi-pill',
                'color' => 'green',
                'label' => $rx->medication ?? 'Receta',
                'detail' => trim(implode(' · ', array_filter([
                    $rx->dosage,
                    $rx->frequency,
                    $rx->duration,
                ]))),
            ];
        }

        foreach ($c->studyOrders ?? [] as $order) {
            $children[] = [
                'type' => 'study_order',
                'icon' => 'mdi-clipboard-list',
                'color' => 'blue',
                'label' => $order->study_name ?? 'Orden de estudio',
            ];
        }

        if ($c->surgicalNote) {
            $children[] = [
                'type' => 'surgical_note',
                'icon' => 'mdi-hospital-box',
                'color' => 'red',
                'label' => 'Nota quirúrgica',
                'detail' => $c->surgicalNote->procedure_description
                    ? mb_substr($c->surgicalNote->procedure_description, 0, 60)
                    : null,
            ];
        }

        // Build badges: CIE diagnoses
        $badges = [];
        foreach ($c->diagnoses ?? [] as $dx) {
            $badges[] = [
                'code' => $dx->code,
                'description' => $dx->description,
                'code_system' => $dx->code_system,
                'is_primary' => (bool) $dx->is_primary,
            ];
        }

        // Reason / motivo
        $reason = $this->extractReason($c);

        return [
            'id' => $c->id,
            'type' => 'consultation',
            'date' => $date->format('Y-m-d\TH:i:s'), // hora de pared (ver Consultation::casts)
            'month_key' => $date->format('Y-m'),
            'month_label' => $this->monthLabel($date),
            'hierarchy_level' => $isFirstVisit ? 1 : 2,
            'parent_consultation_id' => null,
            'title' => ($isFirstVisit ? 'Consulta de Primera Vez' : 'Consulta Subsecuente').$this->importedSpecialtySuffix($c),
            'subtitle' => $c->doctor?->name ?? null,
            'reason' => $reason,
            'icon' => 'mdi-stethoscope',
            'color' => 'primary',
            'visit_kind' => $isFirstVisit ? 'PRIMERA_VEZ' : 'SUBSECUENTE',
            'badges' => $badges,
            'children' => $children,
            'actions' => ['view'],
            'has_ai_summary' => false,
            'raw' => [
                'id' => $c->id,
                'consulted_at' => $date->format('Y-m-d\TH:i:s'),
                'visit_kind' => $c->visit_kind ?? $c->type ?? 'SUBSECUENTE',
                'is_approved' => (bool) $c->is_approved,
                'created_by_user_id' => $c->created_by_user_id,
            ],
        ];
    }

    private function formatResult($r): array
    {
        $date = $r->observed_at ?? $r->created_at;

        $actions = [];
        if ($r->file || $r->link) {
            $actions[] = 'download';
        }
        $actions[] = 'ai_summary';

        return [
            'id' => $r->id,
            'type' => 'result',
            'date' => $date->toIso8601String(),
            'month_key' => $date->format('Y-m'),
            'month_label' => $this->monthLabel($date),
            'hierarchy_level' => 3,
            'parent_consultation_id' => $r->consultation_id,
            'title' => $r->title ?? 'Resultado',
            'subtitle' => $r->result_text ? mb_substr($r->result_text, 0, 80) : null,
            'icon' => 'mdi-flask',
            'color' => 'info',
            'badges' => [],
            'children' => [],
            'actions' => $actions,
            'has_ai_summary' => ! empty($r->ai_summary_text),
            'raw' => [
                'id' => $r->id,
                'title' => $r->title,
                'result_text' => $r->result_text,
                'observed_at' => $date->toIso8601String(),
                'file_id' => $r->file_id,
                'file' => $r->file ? [
                    'id' => $r->file->id,
                    'path' => $r->file->path,
                    'original_name' => $r->file->original_name ?? null,
                    'mime_type' => $r->file->mime_type ?? null,
                ] : null,
                'link' => $r->link,
                'consultation_id' => $r->consultation_id,
                'ai_summary_text' => $r->ai_summary_text,
            ],
        ];
    }

    private function formatBiosignal($b): array
    {
        $date = $b->created_at;

        $specialtyLabels = [
            'neurologia' => 'Neurología',
            'cardiologia' => 'Cardiología',
            'ginecologia' => 'Ginecología',
            'general' => 'General',
        ];

        $actions = [];
        if ($b->status === 'ready') {
            $actions[] = 'view_study';
            if ($b->realAiEvaluation()) {
                $actions[] = 'ai_evaluation';
            }
        }

        return [
            'id' => $b->id,
            'type' => 'biosignal',
            'date' => $date->toIso8601String(),
            'month_key' => $date->format('Y-m'),
            'month_label' => $this->monthLabel($date),
            'hierarchy_level' => 3,
            'parent_consultation_id' => $b->consultation_id,
            'title' => 'Bioseñal: ' . ($b->original_filename ?? 'Estudio'),
            'subtitle' => implode(' · ', array_filter([
                strtoupper($b->file_type ?? ''),
                $specialtyLabels[$b->specialty] ?? $b->specialty,
                $b->size_bytes ? $this->formatBytes($b->size_bytes) : null,
            ])),
            'icon' => 'mdi-pulse',
            'color' => 'teal',
            'badges' => [],
            'children' => [],
            'actions' => $actions,
            'has_ai_summary' => $b->realAiEvaluation() !== null,
            'raw' => [
                'id' => $b->id,
                'patient_id' => $b->patient_id,
                'file_type' => $b->file_type,
                'specialty' => $b->specialty,
                'original_filename' => $b->original_filename,
                'status' => $b->status,
                'size_bytes' => $b->size_bytes,
                'has_ai_evaluation' => $b->realAiEvaluation() !== null,
                'consultation_id' => $b->consultation_id,
                'created_at' => $date->toIso8601String(),
            ],
        ];
    }

    private function formatRadiology($r): array
    {
        $date = $r->created_at;
        $studies = is_string($r->studies_json) ? json_decode($r->studies_json, true) : ($r->studies_json ?? []);
        $studyCount = count($studies);

        return [
            'id' => $r->id,
            'type' => 'radiology',
            'date' => $date->toIso8601String(),
            'month_key' => $date->format('Y-m'),
            'month_label' => $this->monthLabel($date),
            'hierarchy_level' => 3,
            'parent_consultation_id' => $r->consultation_id,
            'title' => 'Radiología: ' . ($r->original_name ?? 'Estudio DICOM'),
            'subtitle' => $studyCount . ' estudio(s)',
            'icon' => 'mdi-radiology-box',
            'color' => 'orange',
            'badges' => [],
            'children' => [],
            'actions' => ['view_dicom'],
            'has_ai_summary' => false,
            'raw' => [
                'id' => $r->id,
                'original_name' => $r->original_name,
                'studies_json' => $studies,
                'study_count' => $studyCount,
                'consultation_id' => $r->consultation_id,
                'created_at' => $date->toIso8601String(),
            ],
        ];
    }

    // -------------------------------------------------------
    // Helpers
    // -------------------------------------------------------

    private function extractReason($consultation): ?string
    {
        $raw = $consultation->reason ?? $consultation->subjective ?? '';
        $text = trim($raw);

        if (! $text || in_array(strtolower($text), ['x', '-', '.', ''], true)) {
            return null;
        }

        return mb_strlen($text) > 100 ? mb_substr($text, 0, 100) . '…' : $text;
    }

    private function monthLabel($date): string
    {
        $months = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];

        return ($months[(int) $date->format('n')] ?? $date->format('F')) . ' ' . $date->format('Y');
    }

    private function importedSpecialtySuffix($consultation): string
    {
        return match ($consultation->specialty_code ?? null) {
            'GINECO_IMPORTADA', 'gyn' => ' (Ginecológica)',
            'OBSTET_IMPORTADA', 'ob' => ' (Obstétrica)',
            default => '',
        };
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes === 0) {
            return '0 B';
        }

        $k = 1024;
        $sizes = ['B', 'KB', 'MB', 'GB'];
        $i = (int) floor(log($bytes) / log($k));

        return round($bytes / pow($k, $i), 1) . ' ' . $sizes[$i];
    }
}
