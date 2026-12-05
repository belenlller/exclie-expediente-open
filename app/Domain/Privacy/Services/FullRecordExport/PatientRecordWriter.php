<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use App\Domain\Signing\Services\DocumentTypes;
use App\Domain\Signing\Services\IssuedDocumentRenderer;
use App\Models\IssuedDocument;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Escribe la carpeta de cada paciente: `pacientes/<carpeta>/expediente.json` (+ `.js` para el visor) y sus archivos.
 *
 * Lee con el constructor de consultas y no con modelos de Eloquent a propósito: la copia es un volcado fiel de cada
 * tabla (sin accesores, sin atributos ocultos que cambien con el tiempo y sin el scope global, que en la cola no
 * filtra). El alcance lo pone ExportScope: los pacientes ya vienen filtrados y cada fila de aquí se acota por
 * `patient_id` de ese paciente o por las consultas suyas que este usuario ve. Las filas ligadas a una consulta que el
 * usuario no ve (dictados, archivos de consulta, multimedia…) no entran; lo que la pantalla muestra a nivel paciente
 * (resultados, alergias, antecedentes, bioseñales, imagenología) entra completo, igual que en el expediente.
 *
 * Rendimiento (H4, 2026-11-29): antes eran ~93 consultas SQL por paciente. Ahora se trabaja por bloques de pacientes:
 *  - lo que cuelga del paciente se precarga con UNA consulta por tabla para todo el bloque;
 *  - las consultas se cargan por páginas de CONSULTATION_PAGE con todos sus hijos (~17 consultas SQL por página);
 *  - los nombres de usuarios y médicos del establecimiento se cargan una vez;
 *  - solo lo que puede ser muy largo (lecturas y escrituras de la bitácora, mediciones que reporta el paciente) se lee
 *    por paciente y en flujo, y solo de los pacientes que tienen algo ahí (una consulta por tabla y bloque lo dice).
 * La memoria queda acotada por el bloque y por la página, no por el tamaño del expediente.
 */
final class PatientRecordWriter
{
    private const CONSULTATION_PAGE = 100;

    /** Tablas que cuelgan del paciente y se precargan por bloque: tabla => ¿borrado lógico? */
    private const PATIENT_TABLES = [
        'patient_antecedents' => true, 'patient_allergies' => true, 'patient_medications' => false, 'patient_vaccines' => false,
        'patient_procedures' => true, 'patient_anthropometrics' => true, 'patient_insurances' => true, 'tax_profiles' => false,
        'psych_crisis_flags' => false, 'clinical_results' => true, 'clinical_observations' => false, 'consultation_files' => false,
        'clinical_media' => false, 'visual_artifacts' => false, 'biosignal_studies' => true, 'radiology_uploads' => false,
        'radiology_reports' => true, 'dermatome_assessments' => true, 'patient_consents' => false, 'patient_consent_events' => false,
        'patient_ai_consents' => false, 'legal_acceptances' => false, 'appointments' => true, 'receipts' => false, 'payments' => false,
        'questionnaire_applications' => true, 'nutrition_plans' => true, 'diet_plan_assignments' => false,
        'voice_dictation_sessions' => true, 'patient_resource_applications' => false, 'arco_requests' => false,
        'ai_provenance' => false, 'psychology_notes' => true, 'psychology_histories' => false, 'patient_access_logs' => false,
        'doctor_patient' => false, 'patient_consultation_access_requests' => false,
    ];

    /** Hijos de una consulta que se cargan por página: tabla => ¿borrado lógico? */
    private const CONSULTATION_TABLES = [
        'consultation_diagnoses' => true, 'consultation_diagnoses_cie11' => true, 'consultation_diagnoses_custom' => true,
        'consultation_medical_catalog' => false, 'consultation_prescriptions' => true, 'consultation_orders' => true,
        'consultation_study_orders' => true, 'consultation_vaccines' => true, 'consultation_surgical_notes' => true,
        'present_illnesses' => false, 'medical_reports' => false, 'consultation_insurance_reports' => false,
        'consultation_addendums' => false, 'consultation_versions' => false, 'consultation_images' => false,
    ];

    /** @var array<int, ?string> */
    private array $userNames = [];

    /** @var array<int, ?array> */
    private array $doctors = [];

    /** @var array<int, ?string> */
    private array $catalog = [];

    /** @var array<int, mixed> */
    private array $instruments = [];

    /** @var array<int, ?string> */
    private array $appointmentTypes = [];

    private ?int $namesLoadedFor = null;

    private ExportScope $scope;

    /** @var array<int, true> consultas del paciente en curso que entran */
    private array $visible = [];

    private int $records = 0;

    /** ¿Este usuario abre en pantalla los archivos del sistema anterior del paciente en curso? */
    private bool $legacyAllowed = false;

    /** @var array<int, object> pacientes del bloque */
    private array $patients = [];

    /** @var array<int, object> fila de doctor_patient del usuario, por paciente (vigente o no) */
    private array $pivots = [];

    /** @var array<string, array<int, list<object>>> tabla => patient_id => filas */
    private array $pre = [];

    /** @var array<string, array<int, list<object>>> tabla hija => id del padre => filas */
    private array $kids = [];

    /** @var array<int, object> */
    private array $storedFiles = [];

    /** @var array<int, object> */
    private array $resources = [];

    /** @var array<int, list<IssuedDocument>> */
    private array $issued = [];

    /** @var array<int, list<int>> consultas visibles por paciente, en orden */
    private array $visibleByPatient = [];

    /** @var list<int> */
    private array $pageIds = [];

    /** @var array<int, int> consulta => posición en pageIds */
    private array $pagePos = [];

    private int $loadedPage = -1;

    /** @var array<int, object> */
    private array $pageRows = [];

    /** @var array<string, array<int, list<object>>> */
    private array $pageKids = [];

    /** @var list<int>|null */
    private ?array $myDoctorIds = null;

    /** @var array<string, array<int, true>> tabla larga => pacientes (o consultas) del bloque que tienen filas ahí */
    private array $present = [];

    public function __construct(
        private readonly RowSanitizer $clean,
        private readonly AttachmentCollector $files,
        private readonly IssuedDocumentRenderer $renderer,
    ) {}

    /**
     * Escribe un bloque de pacientes en orden.
     *
     * @param  array<int, string>  $folders  patient_id => carpeta
     * @param  callable(int, ?array): (bool|void)  $after  se llama al terminar cada paciente con su resumen (null si ya
     *                                                      no existe); si devuelve false, el bloque se detiene ahí (plazo)
     */
    public function writeChunk(ExportScope $scope, array $folders, string $stagingDir, callable $after): void
    {
        $this->scope = $scope;
        $ids = array_map('intval', array_keys($folders));
        $this->prefetch($ids);
        try {
            foreach ($folders as $patientId => $folder) {
                if ($after((int) $patientId, $this->writeOne((int) $patientId, (string) $folder, $stagingDir)) === false) {
                    break;
                }
            }
        } finally {
            $this->release();
        }
    }

    /** Un solo paciente (mismo camino que el bloque). */
    public function write(ExportScope $scope, int $patientId, string $folder, string $stagingDir): ?array
    {
        $summary = null;
        $this->writeChunk($scope, [$patientId => $folder], $stagingDir, function (int $id, ?array $s) use (&$summary) {
            $summary = $s;
        });

        return $summary;
    }

    // ── Precarga del bloque ──────────────────────────────────────────────────────────────────────────────────────

    /** @param list<int> $ids */
    private function prefetch(array $ids): void
    {
        $this->release();
        $userId = (int) $this->scope->user->id;
        $org = $this->scope->organizationId;
        $this->loadNames();

        $this->patients = DB::table('patients')->whereIn('id', $ids)->whereNull('deleted_at')->get()->keyBy('id')->all();
        $this->pivots = DB::table('doctor_patient')->whereIn('patient_id', $ids)->where('user_id', $userId)->get()->keyBy('patient_id')->all();

        // Consultas visibles (solo ids): misma regla que ExportScope::consultationsForPatient.
        foreach (DB::table('consultations')->whereIn('patient_id', $ids)->where('organization_id', $org)->whereNull('deleted_at')
            ->orderBy('id')->get(['id', 'patient_id', 'created_by_user_id']) as $c) {
            $pid = (int) $c->patient_id;
            if (isset($this->patients[$pid]) && ($this->seesAll($pid) || (int) $c->created_by_user_id === $userId)) {
                $this->visibleByPatient[$pid][] = (int) $c->id;
            }
        }
        foreach ($ids as $pid) {
            foreach ($this->visibleByPatient[$pid] ?? [] as $cid) {
                $this->pagePos[$cid] = count($this->pageIds);
                $this->pageIds[] = $cid;
            }
        }

        foreach (self::PATIENT_TABLES as $table => $soft) {
            if ($table === 'psychology_histories' && ! $this->scope->user->can('view psychology_notes')) {
                continue;
            }
            $query = DB::table($table)->whereIn("{$table}.patient_id", $ids)->when($soft, fn ($q) => $q->whereNull("{$table}.deleted_at"));
            $this->narrow($table, $query);
            $this->pre[$table] = $this->groupBy($query->orderBy("{$table}.id")->get(), 'patient_id');
        }
        $this->pre['archivos_medicos'] = $this->groupBy(DB::table('archivos_medicos')->whereIn('paciente_id', $ids)->orderBy('id')->get(), 'paciente_id');

        // Segundo nivel: lo que cuelga de las filas precargadas, una consulta por tabla.
        $this->kids['dermatome_assessment_marks'] = $this->childrenOf('dermatome_assessment_marks', 'dermatome_assessment_id', $this->idsOf('dermatome_assessments'));
        $this->kids['receipt_items'] = $this->childrenOf('receipt_items', 'receipt_id', $this->idsOf('receipts'));
        $this->kids['arco_request_events'] = $this->childrenOf('arco_request_events', 'arco_request_id', $this->idsOf('arco_requests'));
        $this->kids['voice_generated_documents'] = $this->childrenOf('voice_generated_documents', 'voice_session_id', $this->idsOf('voice_dictation_sessions'));
        $this->kids['radiology_report_amendments'] = $this->childrenOf('radiology_report_amendments', 'radiology_report_id', $this->idsOf('radiology_reports'));
        $this->kids['radiology_ai_reports'] = $this->childrenOf('radiology_ai_reports', 'radiology_upload_id', $this->idsOf('radiology_uploads'), soft: true);

        $resourceIds = $this->columnOf('patient_resource_applications', 'doctor_resource_id');
        $this->resources = $resourceIds === [] ? [] : DB::table('doctor_resources')->whereIn('id', $resourceIds)->get()->keyBy('id')->all();
        $fileIds = array_merge(
            $this->columnOf('clinical_results', 'file_id'),
            $this->columnOf('clinical_results', 'ai_summary_file_id'),
            $this->columnOf('radiology_reports', 'stored_file_id'),
            array_values(array_filter(array_map(fn ($r) => $r->file_id, $this->resources))),
        );
        $this->storedFiles = $fileIds === [] ? [] : DB::table('stored_files')->whereIn('id', array_unique($fileIds))->get()->keyBy('id')->all();

        $docs = IssuedDocument::query()->whereIn('patient_id', $ids)->where('organization_id', $org)->orderBy('id')->get();
        foreach ($docs as $doc) {
            $this->issued[(int) $doc->patient_id][] = $doc;
        }
        $this->kids['signing_events'] = $this->childrenOf('signing_events', 'issued_document_id', $docs->pluck('id')->all());

        // Tablas largas que se leen en flujo por paciente: antes, quién del bloque tiene filas (la mayoría no tiene).
        $this->present['patient_measurements'] = $this->presentIn(DB::table('patient_measurements')->whereIn('patient_id', $ids), 'patient_id');
        $this->present['patient_record_views'] = $this->presentIn(DB::table('patient_record_views')->whereIn('patient_id', $ids), 'patient_id');
        $this->present['audit_patient'] = $this->presentIn(DB::table('audit_logs')->where('entity_type', 'Patient')->whereIn('entity_id', $ids), 'entity_id');
        $this->present['audit_consultation'] = [];
        foreach (array_chunk($this->pageIds, 1000) as $chunk) {
            $this->present['audit_consultation'] += $this->presentIn(DB::table('audit_logs')->where('entity_type', 'Consultation')->whereIn('entity_id', $chunk), 'entity_id');
        }
    }

    /** @return array<int, true> valores distintos de la columna */
    private function presentIn(Builder $query, string $column): array
    {
        return array_fill_keys($query->distinct()->pluck($column)->map(fn ($id) => (int) $id)->all(), true);
    }

    /** Filtros por tabla que dependen de quién pide (mismos de la versión por paciente). */
    private function narrow(string $table, Builder $query): void
    {
        $org = $this->scope->organizationId;
        $userId = (int) $this->scope->user->id;
        $medico = $this->scope->kind === ExportScope::MEDICO;

        match ($table) {
            'psych_crisis_flags', 'radiology_uploads', 'radiology_reports', 'dermatome_assessments', 'patient_consents',
            'patient_ai_consents', 'diet_plan_assignments', 'ai_provenance' => $query->where("{$table}.organization_id", $org),
            'nutrition_plans' => $query->where(fn ($q) => $q->where('nutrition_plans.organization_id', $org)->orWhereNull('nutrition_plans.organization_id')),
            'receipts' => $medico ? $query->where('receipts.user_id', $userId) : null,
            'payments' => $medico ? $query->where(fn ($q) => $q->whereIn('payments.doctor_id', $this->myDoctorIds() ?: [0])->orWhereNull('payments.doctor_id')) : null,
            'arco_requests' => $medico ? $query->where('arco_requests.responsible_user_id', $userId) : $query->where('arco_requests.organization_id', $org),
            'psychology_notes' => $this->scope->user->can('view all psychology_notes') ? null : $query->where('psychology_notes.user_id', $userId),
            default => null,
        };
    }

    private function release(): void
    {
        $this->patients = $this->pivots = $this->pre = $this->kids = $this->storedFiles = $this->resources = $this->issued = [];
        $this->visibleByPatient = $this->pageIds = $this->pagePos = $this->pageRows = $this->pageKids = $this->present = [];
        $this->loadedPage = -1;
    }

    /** Nombres de los usuarios y médicos del establecimiento, una vez por copia. */
    private function loadNames(): void
    {
        $org = $this->scope->organizationId;
        if ($this->namesLoadedFor === $org) {
            return;
        }
        $this->namesLoadedFor = $org;
        $this->userNames += DB::table('users')
            ->whereIn('id', DB::table('organization_user')->where('organization_id', $org)->select('user_id'))
            ->pluck('name', 'id')->all();
        foreach (DB::table('doctors')->where('organization_id', $org)->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'professional_license', 'specialty']) as $d) {
            $this->doctors[(int) $d->id] = self::doctorRow($d);
        }
    }

    // ── Un paciente ──────────────────────────────────────────────────────────────────────────────────────────────

    private function writeOne(int $patientId, string $folder, string $stagingDir): ?array
    {
        $patient = $this->patients[$patientId] ?? null;
        if ($patient === null) {
            return null;
        }

        $scope = $this->scope;
        $this->visible = array_fill_keys($this->visibleByPatient[$patientId] ?? [], true);
        $this->records = 0;
        $this->legacyAllowed = $this->legacyAccess($patientId);

        $dir = $stagingDir.'/pacientes/'.$folder;
        $this->files->begin($stagingDir, $folder);
        $w = new JsonStreamWriter($dir.'/expediente.json', $dir.'/expediente.js', 'ExclieCopia.cargar('.json_encode($folder).', ', ");\n");

        $w->beginObject();
        $w->field('formato', 'exclie-copia-completa');
        $w->field('version_formato', (string) config('copia-completa.format_version'));
        $w->field('carpeta', $folder);

        // ── Paciente ────────────────────────────────────────────────────────────────────────────────────────
        $row = $this->clean->row($patient);
        $row['foto'] = $patient->profile_photo_path
            ? $this->files->add('foto', [['disk' => 'public', 'path' => $patient->profile_photo_path]], null, null, "patients:{$patient->id}")
            : null;
        $w->field('paciente', $row);
        $this->records++;

        // ── Historia clínica ────────────────────────────────────────────────────────────────────────────────
        $w->key('historia_clinica');
        $w->beginObject();
        $this->section($w, 'antecedentes', $this->rows('patient_antecedents', $patientId));
        $this->section($w, 'alergias', $this->rows('patient_allergies', $patientId));
        $this->section($w, 'medicamentos', $this->rows('patient_medications', $patientId));
        $this->section($w, 'vacunas', $this->rows('patient_vaccines', $patientId));
        $this->section($w, 'procedimientos', $this->rows('patient_procedures', $patientId));
        // Lo que reporta el paciente desde su app puede ser muy largo: en flujo.
        $this->section($w, 'mediciones_reportadas', isset($this->present['patient_measurements'][$patientId])
            ? DB::table('patient_measurements')->where('patient_id', $patientId) : []);
        $this->section($w, 'antropometria', $this->rows('patient_anthropometrics', $patientId));
        $this->section($w, 'seguros', $this->rows('patient_insurances', $patientId));
        $this->section($w, 'datos_fiscales', $this->rows('tax_profiles', $patientId));
        $this->section($w, 'alertas_de_crisis', $this->rows('psych_crisis_flags', $patientId));
        $w->endObject();

        // ── Consultas (con todos sus hijos, por páginas) ────────────────────────────────────────────────────
        $w->key('consultas');
        $w->beginArray();
        $last = null;
        foreach ($this->visibleByPatient[$patientId] ?? [] as $consultationId) {
            $c = $this->pageRow($consultationId);
            if ($c === null) {
                continue;
            }
            if ($c->consulted_at !== null && ($last === null || $c->consulted_at > $last)) {
                $last = $c->consulted_at;
            }
            $w->value($this->consultation($c));
            $this->records++;
        }
        $w->endArray();
        $seesAll = $this->seesAll($patientId);

        // ── Resultados y estudios ───────────────────────────────────────────────────────────────────────────
        $this->section($w, 'resultados', $this->rows('clinical_results', $patientId), function ($r) use ($patient) {
            $row = $this->clean->row($r);
            $row['archivo'] = $r->file_id ? $this->storedFile('resultados', (int) $r->file_id, "clinical_results:{$r->id}") : null;
            $row['archivo_resumen_ia'] = $r->ai_summary_file_id ? $this->storedFile('resultados', (int) $r->ai_summary_file_id, "clinical_results:{$r->id}:resumen_ia") : null;
            // Mismo camino y misma comprobación que LegacyAssetController::clinicalResultFile: resultado del
            // establecimiento, acceso al paciente y archivos/{legacy_id}/{legacy_filename}. Nunca la carpeta completa:
            // legacy_id no es único entre personas.
            if ($this->legacyAllowed && $r->legacy_filename && (int) $patient->legacy_id > 0
                && (int) $r->organization_id === $this->scope->organizationId) {
                $row['archivo_sistema_anterior'] = $this->files->add('sistema-anterior',
                    [['disk' => 'legacy_v1', 'path' => 'archivos/'.(int) $patient->legacy_id.'/'.basename((string) $r->legacy_filename)]],
                    $r->title ?: basename((string) $r->legacy_filename), null, "clinical_results:{$r->id}:legacy");
            }

            return $row;
        });
        $this->section($w, 'observaciones_clinicas', $this->rows('clinical_observations', $patientId), null, $this->linked(...));

        $this->section($w, 'archivos_de_consulta', $this->rows('consultation_files', $patientId), fn ($f) => $this->clean->row($f) + [
            'archivo' => $this->files->add('archivos-de-consulta', [['disk' => 'public', 'path' => $f->file_path]], $f->file_name, $f->file_type, "consultation_files:{$f->id}"),
        ], $this->linked(...));

        $this->section($w, 'multimedia', $this->rows('clinical_media', $patientId), fn ($m) => $this->clean->row($m) + [
            'archivo' => $this->files->add('multimedia', [['disk' => (string) $m->disk, 'path' => $m->path]], basename((string) $m->path), $m->mime_type, "clinical_media:{$m->id}"),
        ], $this->linked(...));
        $this->section($w, 'artefactos_visuales', $this->rows('visual_artifacts', $patientId), null, $this->linked(...));

        $this->section($w, 'biosenales', $this->rows('biosignal_studies', $patientId), fn ($b) => $this->clean->row($b) + [
            'archivo' => $this->files->add('biosenales', [['disk' => (string) $b->disk, 'path' => $b->storage_path]], $b->original_filename, null, "biosignal_studies:{$b->id}"),
        ]);

        $this->imaging($w, $patientId);

        $this->section($w, 'dermatomas', $this->rows('dermatome_assessments', $patientId), function ($d) {
            $row = $this->clean->row($d);
            $row['marcas'] = array_map(fn ($m) => $this->clean->row($m), $this->kids['dermatome_assessment_marks'][(int) $d->id] ?? []);
            $snapshot = (string) $d->snapshot_url;
            $row['imagen'] = $snapshot !== '' && AttachmentCollector::safeRelative($snapshot) && ! str_starts_with($snapshot, 'data:')
                ? $this->files->add('dermatomas', [['disk' => 'public', 'path' => $snapshot], ['disk' => 'gcs', 'path' => $snapshot]], basename($snapshot), 'image/png', "dermatome_assessments:{$d->id}")
                : null;

            return $row;
        });

        // ── Documentos emitidos y firmados ──────────────────────────────────────────────────────────────────
        $this->issuedDocuments($w, $patientId, $seesAll);

        // ── Consentimientos ─────────────────────────────────────────────────────────────────────────────────
        $w->key('consentimientos');
        $w->beginObject();
        $this->section($w, 'privacidad', $this->rows('patient_consents', $patientId));
        $this->section($w, 'eventos', $this->rows('patient_consent_events', $patientId));
        $this->section($w, 'inteligencia_artificial', $this->rows('patient_ai_consents', $patientId));
        $this->section($w, 'avisos_aceptados', $this->rows('legal_acceptances', $patientId));
        $w->endObject();

        // ── Agenda, cobro y otros módulos ───────────────────────────────────────────────────────────────────
        $this->section($w, 'citas', $this->rows('appointments', $patientId), fn ($a) => $this->clean->row($a) + [
            'tipo_de_cita' => $this->appointmentType($a->appointment_type_id),
            'medico' => $this->doctor($a->doctor_id),
        ], $this->linked(...));

        $this->section($w, 'recibos', $this->rows('receipts', $patientId), fn ($r) => $this->clean->row($r) + [
            'conceptos' => array_map(fn ($i) => $this->clean->row($i), $this->kids['receipt_items'][(int) $r->id] ?? []),
        ]);
        $this->section($w, 'pagos', $this->rows('payments', $patientId), null, $this->linked(...));

        $this->section($w, 'cuestionarios', $this->rows('questionnaire_applications', $patientId), fn ($q) => $this->clean->row($q) + [
            'instrumento' => $this->instrument($q->questionnaire_instrument_id),
        ], $this->linked(...));

        $w->key('nutricion');
        $w->beginObject();
        $this->section($w, 'planes', $this->rows('nutrition_plans', $patientId), fn ($n) => $this->clean->row($n) + [
            'pdf' => $n->pdf_path ? $this->files->add('nutricion', [['disk' => 'gcs', 'path' => $n->pdf_path]], 'plan.pdf', 'application/pdf', "nutrition_plans:{$n->id}") : null,
        ]);
        $this->section($w, 'asignaciones', $this->rows('diet_plan_assignments', $patientId), null, $this->linked(...));
        $w->endObject();

        $this->section($w, 'dictados', $this->rows('voice_dictation_sessions', $patientId), fn ($v) => $this->clean->row($v) + [
            'documentos_generados' => array_map(fn ($d) => $this->clean->row($d), $this->kids['voice_generated_documents'][(int) $v->id] ?? []),
            'audio' => ['disponible' => false, 'motivo' => 'el audio vive en otro sistema (servicio de voz); aquí va su referencia en audio_gcs_uri'],
        ], fn ($v) => $v->consultation_id !== null
            ? isset($this->visible[(int) $v->consultation_id])
            : ($scope->kind === ExportScope::ESTABLECIMIENTO || (int) $v->doctor_user_id === (int) $scope->user->id));

        $this->section($w, 'archivos_medicos', $this->rows('archivos_medicos', $patientId), fn ($a) => $this->clean->row($a) + [
            'archivo' => $this->files->add('archivos-medicos', [['disk' => 'gcs', 'path' => $a->ruta_archivo]], $a->nombre_original, $a->mime_type, "archivos_medicos:{$a->id}"),
        ], fn ($a) => $a->consulta_id === null || isset($this->visible[(int) $a->consulta_id]));

        $this->section($w, 'recursos_compartidos', $this->rows('patient_resource_applications', $patientId), function ($app) {
            $row = $this->clean->row($app);
            $resource = $this->resources[(int) $app->doctor_resource_id] ?? null;
            $row['recurso'] = $resource ? $this->clean->row($resource) : null;
            $row['archivo'] = $resource?->file_id ? $this->storedFile('recursos', (int) $resource->file_id, "doctor_resources:{$resource->id}") : null;

            return $row;
        }, $this->linked(...));

        $this->section($w, 'derechos_arco', $this->rows('arco_requests', $patientId), fn ($r) => $this->clean->row($r) + [
            'eventos' => array_map(fn ($e) => $this->clean->row($e), $this->kids['arco_request_events'][(int) $r->id] ?? []),
        ]);

        $this->section($w, 'procedencia_ia', $this->rows('ai_provenance', $patientId));

        $this->section($w, 'psicologia', $this->rows('psychology_notes', $patientId));
        if (isset($this->pre['psychology_histories'])) {
            $this->section($w, 'psicologia_historia', $this->rows('psychology_histories', $patientId));
        }

        // ── Bitácora de accesos ─────────────────────────────────────────────────────────────────────────────
        $this->accessLog($w, $patientId);

        // ── Todos los archivos del paciente ─────────────────────────────────────────────────────────────────
        $stats = $this->files->finish();
        $w->key('archivos');
        $w->beginArray();
        $list = fopen($this->files->refListPath(), 'rb');
        if ($list === false) {
            throw new RuntimeException('No se pudo leer la lista de archivos del paciente.');
        }
        while (($line = fgets($list)) !== false) {
            $w->value(json_decode($line, true));
        }
        fclose($list);
        @unlink($this->files->refListPath());
        $w->endArray();

        $w->field('resumen', ['registros' => $this->records, 'archivos' => $stats['archivos'], 'archivos_faltantes' => $stats['faltantes'], 'bytes_de_archivos' => $stats['bytes']]);
        $w->endObject();
        $json = $w->finish();

        return [
            'carpeta' => $folder,
            'nombre' => trim(implode(' ', array_filter([$patient->first_name, $patient->paternal_last_name, $patient->maternal_last_name]))),
            'nacimiento' => $patient->birth_date,
            'sexo' => $patient->sex,
            'curp' => $patient->curp,
            'consultas' => count($this->visible),
            'ultima_consulta' => $last,
            'registros' => $this->records,
            'archivos' => $stats['archivos'],
            'archivos_faltantes' => $stats['faltantes'],
            'bytes_archivos' => $stats['bytes'],
            'bytes_json' => $json['bytes'],
        ];
    }

    // ── Consultas por páginas ────────────────────────────────────────────────────────────────────────────────────

    private function pageRow(int $consultationId): ?object
    {
        $position = $this->pagePos[$consultationId] ?? null;
        if ($position === null) {
            return null;
        }
        $page = intdiv($position, self::CONSULTATION_PAGE);
        if ($page !== $this->loadedPage) {
            $this->loadPage($page);
        }

        return $this->pageRows[$consultationId] ?? null;
    }

    private function loadPage(int $page): void
    {
        $ids = array_slice($this->pageIds, $page * self::CONSULTATION_PAGE, self::CONSULTATION_PAGE);
        $this->pageRows = DB::table('consultations')->whereIn('id', $ids)->get()->keyBy('id')->all();
        $this->pageKids = [];
        foreach (self::CONSULTATION_TABLES as $table => $soft) {
            $query = DB::table($table)->whereIn('consultation_id', $ids)->when($soft, fn ($q) => $q->whereNull('deleted_at'));
            $query = $table === 'consultation_versions' ? $query->orderBy('version')->orderBy('id') : $query->orderBy('id');
            $this->pageKids[$table] = $this->groupBy($query->get(), 'consultation_id');
        }
        $illnessIds = [];
        foreach ($this->pageKids['present_illnesses'] as $rows) {
            foreach ($rows as $r) {
                $illnessIds[] = (int) $r->id;
            }
        }
        $this->pageKids['present_illness_extras'] = $this->childrenOf('present_illness_extras', 'present_illness_id', $illnessIds);
        $catalogIds = [];
        foreach ($this->pageKids['consultation_medical_catalog'] as $rows) {
            foreach ($rows as $r) {
                if ($r->medical_catalog_id !== null && ! array_key_exists((int) $r->medical_catalog_id, $this->catalog)) {
                    $catalogIds[] = (int) $r->medical_catalog_id;
                }
            }
        }
        if ($catalogIds !== []) {
            foreach (DB::table('medical_catalogs')->whereIn('id', array_unique($catalogIds))->get(['id', 'code', 'description']) as $c) {
                $this->catalog[(int) $c->id] = trim($c->code.' '.$c->description);
            }
        }
        $this->loadedPage = $page;
    }

    /** Una consulta con todos sus hijos (ya cargados con su página). */
    private function consultation(object $c): array
    {
        $id = (int) $c->id;
        $row = $this->clean->row($c);
        $row['medico'] = $this->doctor($c->doctor_id);
        $row['elaboro'] = $this->userName($c->created_by_user_id);

        $children = fn (string $table) => array_map(fn ($r) => $this->clean->row($r), $this->pageKids[$table][$id] ?? []);

        $row['diagnosticos'] = [
            'cie10' => $children('consultation_diagnoses'),
            'cie11' => $children('consultation_diagnoses_cie11'),
            'personalizados' => $children('consultation_diagnoses_custom'),
            'catalogo' => array_map(fn ($d) => $this->clean->row($d) + ['catalogo' => $d->medical_catalog_id !== null ? ($this->catalog[(int) $d->medical_catalog_id] ?? null) : null],
                $this->pageKids['consultation_medical_catalog'][$id] ?? []),
        ];
        $row['recetas'] = $children('consultation_prescriptions');
        $row['ordenes'] = $children('consultation_orders');
        $row['ordenes_de_estudio'] = $children('consultation_study_orders');
        $row['vacunas'] = $children('consultation_vaccines');
        $row['nota_quirurgica'] = $children('consultation_surgical_notes');
        $row['padecimiento_actual'] = array_map(fn ($p) => $this->clean->row($p) + [
            'detalles' => array_map(fn ($e) => $this->clean->row($e), $this->pageKids['present_illness_extras'][(int) $p->id] ?? []),
        ], $this->pageKids['present_illnesses'][$id] ?? []);
        $row['informes_medicos'] = $children('medical_reports');
        $row['informes_aseguradora'] = array_map(fn ($r) => $this->clean->row($r) + [
            'pdf' => $r->pdf_path ? $this->files->add('aseguradoras', [['abs' => storage_path('app/'.$r->pdf_path)]], $r->pdf_filename, 'application/pdf', "consultation_insurance_reports:{$r->id}") : null,
        ], $this->pageKids['consultation_insurance_reports'][$id] ?? []);
        $row['notas_aclaratorias'] = $children('consultation_addendums');
        $row['versiones'] = array_map(fn ($v) => $this->clean->row($v) + ['edito' => $this->userName($v->edited_by_user_id)],
            $this->pageKids['consultation_versions'][$id] ?? []);
        $row['imagenes'] = array_map(function ($img) {
            $path = (string) $img->path;
            $legacy = str_starts_with($path, 'legacy/');
            if ($legacy && ! $this->legacyAllowed) {
                return $this->clean->row($img) + ['archivo' => null];
            }
            // Como LegacyAssetController::consultationImage: driveg/{nombre}, con el mismo nombre que arma la URL.
            $candidates = $legacy
                ? [['disk' => 'legacy_v1', 'path' => 'driveg/'.basename((string) ($img->legacy_drive_filename ?: $path))]]
                : [['disk' => 'public', 'path' => $path]];

            return $this->clean->row($img) + [
                'archivo' => $this->files->add('imagenes-de-consulta', $candidates, basename((string) ($img->legacy_drive_filename ?: $path)), null, "consultation_images:{$img->id}"),
            ];
        }, $this->pageKids['consultation_images'][$id] ?? []);

        $this->records += count($row['recetas']) + count($row['ordenes']) + count($row['ordenes_de_estudio'])
            + count($row['diagnosticos']['cie10']) + count($row['diagnosticos']['cie11']) + count($row['diagnosticos']['personalizados'])
            + count($row['vacunas']) + count($row['notas_aclaratorias']) + count($row['versiones']) + count($row['imagenes']);

        return $row;
    }

    // ── Secciones con hijos propios ──────────────────────────────────────────────────────────────────────────────

    private function imaging(JsonStreamWriter $w, int $patientId): void
    {
        $w->key('imagenologia');
        $w->beginObject();

        $uploadIds = [];
        $this->section($w, 'cargas', $this->rows('radiology_uploads', $patientId), function ($u) use (&$uploadIds) {
            $uploadIds[] = (int) $u->id;

            return $this->clean->row($u, ['file_path', 'file_disk']) + [
                'archivo' => $u->file_path
                    ? $this->files->add('imagenologia', [['disk' => (string) ($u->file_disk ?: 'gcs'), 'path' => $u->file_path]], $u->original_name, $u->mime_type, "radiology_uploads:{$u->id}")
                    : $this->files->missingRef('imagenologia', $u->original_name, $u->mime_type, "radiology_uploads:{$u->id}",
                        'las imágenes viven en el PACS; la referencia (UID del estudio y servidor) va en studies_json'),
            ];
        }, $this->linked(...));

        $this->section($w, 'informes', $this->rows('radiology_reports', $patientId), fn ($r) => $this->clean->row($r) + [
            'archivo' => $r->stored_file_id ? $this->storedFile('imagenologia', (int) $r->stored_file_id, "radiology_reports:{$r->id}") : null,
            'enmiendas' => array_map(fn ($a) => $this->clean->row($a), $this->kids['radiology_report_amendments'][(int) $r->id] ?? []),
        ]);

        $w->key('informes_ia');
        $w->beginArray();
        foreach ($uploadIds as $uploadId) {
            foreach ($this->kids['radiology_ai_reports'][$uploadId] ?? [] as $r) {
                $w->value($this->clean->row($r));
                $this->records++;
            }
        }
        $w->endArray();
        $w->endObject();
    }

    private function issuedDocuments(JsonStreamWriter $w, int $patientId, bool $seesAll): void
    {
        $w->key('documentos_emitidos');
        $w->beginArray();
        foreach ($this->issued[$patientId] ?? [] as $doc) {
            if (! $seesAll && (int) $doc->issuer_user_id !== (int) $this->scope->user->id) {
                continue;
            }
            $row = $this->clean->row($doc->getAttributes(), ['pdf_path']);
            $row['tipo_legible'] = DocumentTypes::label((string) $doc->type);
            $row['emisor'] = $this->userName($doc->issuer_user_id);
            $row['eventos_de_firma'] = array_map(fn ($e) => $this->clean->row($e, ['unlock_id']) + ['usuario' => $this->userName($e->user_id)],
                $this->kids['signing_events'][(int) $doc->id] ?? []);
            try {
                $name = preg_replace('/[^A-Za-z0-9-]/', '-', (string) ($doc->folio_display ?: $doc->uuid)).($doc->isCancelled() ? '-CANCELADO' : '').'.pdf';
                $row['pdf'] = $this->files->addGenerated('documentos-emitidos', $this->renderer->pdf($doc)->output(), 'pdf', $name, "issued_documents:{$doc->id}");
            } catch (\Throwable) {
                $row['pdf'] = $this->files->missingRef('documentos-emitidos', null, 'application/pdf', "issued_documents:{$doc->id}",
                    'no se pudo generar el PDF; el contenido firmado completo va en snapshot y canonical_string');
            }
            $w->value($row);
            $this->records++;
        }
        $w->endArray();
    }

    /** Quién leyó, quién tuvo acceso y quién escribió. Sin IP ni dispositivo de nadie. */
    private function accessLog(JsonStreamWriter $w, int $patientId): void
    {
        $w->key('bitacora');
        $w->beginObject();

        // Las lecturas pueden ser miles por paciente: en flujo.
        $this->section($w, 'lecturas', isset($this->present['patient_record_views'][$patientId])
            ? DB::table('patient_record_views')->where('patient_id', $patientId)->select(['id', 'user_id', 'action', 'route', 'created_at']) : [],
            fn ($v) => (array) $v + ['usuario' => $this->userName($v->user_id)]);

        $this->section($w, 'cambios_de_acceso', $this->rows('patient_access_logs', $patientId),
            fn ($l) => $this->clean->row($l) + ['medico' => $this->userName($l->doctor_user_id), 'realizo' => $this->userName($l->action_by_user_id)]);

        $this->section($w, 'acceso_actual', $this->rows('doctor_patient', $patientId),
            fn ($a) => $this->clean->row($a) + ['usuario' => $this->userName($a->user_id)]);

        $this->section($w, 'solicitudes_de_acceso', $this->rows('patient_consultation_access_requests', $patientId),
            fn ($r) => $this->clean->row($r) + ['solicito' => $this->userName($r->requester_id), 'aprobo' => $this->userName($r->approver_id)]);

        $w->key('escrituras');
        $w->beginArray();
        $writeLog = fn (Builder $q) => $q->select(['id', 'actor_user_id', 'action', 'entity_type', 'entity_id', 'created_at']);
        if (isset($this->present['audit_patient'][$patientId])) {
            foreach ($writeLog(DB::table('audit_logs')->where('entity_type', 'Patient')->where('entity_id', $patientId))->lazyById(500) as $log) {
                $w->value((array) $log + ['usuario' => $this->userName($log->actor_user_id)]);
                $this->records++;
            }
        }
        $logged = array_values(array_filter(array_keys($this->visible), fn (int $id) => isset($this->present['audit_consultation'][$id])));
        foreach (array_chunk($logged, 500) as $chunk) {
            foreach ($writeLog(DB::table('audit_logs')->where('entity_type', 'Consultation')->whereIn('entity_id', $chunk))->lazyById(500) as $log) {
                $w->value((array) $log + ['usuario' => $this->userName($log->actor_user_id)]);
                $this->records++;
            }
        }
        $w->endArray();
        $w->endObject();
    }

    // ── ayudantes ────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Misma comprobación que LegacyAssetController (clinicalResultFile, consultationImage): Super Admin y Administrador
     * pasan; los demás necesitan una fila vigente en doctor_patient (User::hasAccessToPatient).
     */
    private function legacyAccess(int $patientId): bool
    {
        if ($this->scope->user->hasAnyRole(['Super Admin', 'Administrador'])) {
            return true;
        }

        return $this->activePivot($patientId) !== null;
    }

    private function seesAll(int $patientId): bool
    {
        if ($this->scope->kind === ExportScope::ESTABLECIMIENTO) {
            return true;
        }
        if ((int) ($this->patients[$patientId]->created_by_user_id ?? 0) === (int) $this->scope->user->id) {
            return true;
        }
        $pivot = $this->activePivot($patientId);

        return $pivot !== null && ExportScope::pivotSeesAll($pivot->role, $pivot->permissions);
    }

    private function activePivot(int $patientId): ?object
    {
        $pivot = $this->pivots[$patientId] ?? null;
        if ($pivot === null) {
            return null;
        }

        return $pivot->access_expires_at === null || strtotime((string) $pivot->access_expires_at) > now()->getTimestamp() ? $pivot : null;
    }

    /**
     * Escribe una lista: desde filas ya precargadas o desde una consulta que se lee en flujo.
     *
     * @param  iterable<object>|Builder  $rows
     * @param  callable(object):array|null  $map
     * @param  callable(object):bool|null  $filter
     */
    private function section(JsonStreamWriter $w, string $key, iterable|Builder $rows, ?callable $map = null, ?callable $filter = null): void
    {
        $w->key($key);
        $w->beginArray();
        foreach ($rows instanceof Builder ? $rows->lazyById(500) : $rows as $row) {
            if ($filter !== null && ! $filter($row)) {
                continue;
            }
            $w->value($map !== null ? $map($row) : $this->clean->row($row));
            $this->records++;
        }
        $w->endArray();
    }

    /** @return list<object> */
    private function rows(string $table, int $patientId): array
    {
        return $this->pre[$table][$patientId] ?? [];
    }

    /** Fila ligada (o no) a una consulta: entra si no tiene consulta o si la consulta es de las que el usuario ve. */
    private function linked(object $row): bool
    {
        return ! isset($row->consultation_id) || $row->consultation_id === null || isset($this->visible[(int) $row->consultation_id]);
    }

    /**
     * @param  iterable<object>  $rows
     * @return array<int, list<object>>
     */
    private function groupBy(iterable $rows, string $column): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row->{$column}][] = $row;
        }

        return $grouped;
    }

    /**
     * @param  list<int>  $parentIds
     * @return array<int, list<object>>
     */
    private function childrenOf(string $table, string $column, array $parentIds, bool $soft = false): array
    {
        if ($parentIds === []) {
            return [];
        }
        $grouped = [];
        foreach (array_chunk(array_values(array_unique($parentIds)), 1000) as $chunk) {
            $query = DB::table($table)->whereIn($column, $chunk)->when($soft, fn ($q) => $q->whereNull('deleted_at'))->orderBy('id');
            foreach ($query->get() as $row) {
                $grouped[(int) $row->{$column}][] = $row;
            }
        }

        return $grouped;
    }

    /** @return list<int> ids de las filas precargadas de una tabla */
    private function idsOf(string $table): array
    {
        return $this->columnOf($table, 'id');
    }

    /** @return list<int> */
    private function columnOf(string $table, string $column): array
    {
        $values = [];
        foreach ($this->pre[$table] ?? [] as $rows) {
            foreach ($rows as $row) {
                if ($row->{$column} !== null) {
                    $values[] = (int) $row->{$column};
                }
            }
        }

        return $values;
    }

    private function storedFile(string $category, int $fileId, string $origin): array
    {
        $file = $this->storedFiles[$fileId] ?? null;
        if ($file === null) {
            return $this->files->missingRef($category, null, null, $origin, 'el registro del archivo ya no existe');
        }

        return $this->files->add($category, [['disk' => (string) $file->disk, 'path' => $file->path]], $file->original_name, $file->mime_type, $origin);
    }

    private function userName(mixed $userId): ?string
    {
        if ($userId === null) {
            return null;
        }
        $id = (int) $userId;
        if (! array_key_exists($id, $this->userNames)) {
            $this->userNames[$id] = DB::table('users')->where('id', $id)->value('name');
        }

        return $this->userNames[$id];
    }

    private function doctor(mixed $doctorId): ?array
    {
        if ($doctorId === null) {
            return null;
        }
        $id = (int) $doctorId;
        if (! array_key_exists($id, $this->doctors)) {
            $d = DB::table('doctors')->where('id', $id)->first(['first_name', 'paternal_last_name', 'maternal_last_name', 'professional_license', 'specialty']);
            $this->doctors[$id] = $d === null ? null : self::doctorRow($d);
        }

        return $this->doctors[$id];
    }

    private static function doctorRow(object $d): array
    {
        return [
            'nombre' => trim(implode(' ', array_filter([$d->first_name, $d->paternal_last_name, $d->maternal_last_name]))),
            'cedula' => $d->professional_license,
            'especialidad' => $d->specialty,
        ];
    }

    private function appointmentType(mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }
        if (! array_key_exists((int) $id, $this->appointmentTypes)) {
            $this->appointmentTypes[(int) $id] = DB::table('appointment_types')->where('id', (int) $id)->value('name');
        }

        return $this->appointmentTypes[(int) $id];
    }

    private function instrument(mixed $id): mixed
    {
        if ($id === null) {
            return null;
        }
        if (! array_key_exists((int) $id, $this->instruments)) {
            $this->instruments[(int) $id] = DB::table('questionnaire_instruments')->where('id', (int) $id)->first(['code', 'name', 'version']);
        }

        return $this->instruments[(int) $id];
    }

    /** @return list<int> */
    private function myDoctorIds(): array
    {
        return $this->myDoctorIds ??= DB::table('doctors')->where('user_id', (int) $this->scope->user->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
