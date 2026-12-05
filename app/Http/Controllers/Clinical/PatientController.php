<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\PatientRecordOverviewService;
use App\Domain\Clinical\Services\PatientTimelineService;
use App\Domain\Identity\Actions\CreatePatientAction;
use App\Domain\Identity\Actions\ListPatientsAction;
use App\Domain\Identity\Actions\UpdatePatientAction;
use App\Domain\Identity\DTOs\PatientDTO;
use App\Domain\Identity\DTOs\PatientListFiltersDTO;
use App\Http\Requests\Clinical\PatientIndexRequest;
use App\Http\Requests\Clinical\PatientStoreRequest;
use App\Http\Requests\Clinical\PatientUpdateRequest;
use App\Models\Consultation;
use App\Models\DoctorResource;
use App\Models\MxState;
use App\Models\Patient;
use App\Models\PatientConsultationAccessRequest;
use App\Models\PatientResourceApplication;
use App\Models\User;
use App\Notifications\ConsultationAccessApprovedNotification;
use App\Notifications\ConsultationAccessRequestedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends ClinicalBaseController
{
    /**
     * Lista de pacientes. El término llega por la URL (`search`) desde la barra superior; la lista no tiene buscador
     * propio. Reglas de búsqueda y modos: `ListPatientsAction` y `PatientSearchService`.
     *
     * La ruta V2 llama a este método sin argumentos (closure en `routes/web.php`), por eso la petición se resuelve
     * aquí del contenedor; al resolverse, el FormRequest autoriza y valida igual que inyectado.
     */
    public function index(): Response
    {
        $request = app(PatientIndexRequest::class);
        $filters = PatientListFiltersDTO::fromRequest($request);

        $result = app(ListPatientsAction::class)->execute($request->user(), $filters);

        return Inertia::render('Clinical/Patients/Index', [
            'patients' => $result['patients'],
            'prospects' => $result['prospects'],
            'search_truncated' => $result['search_truncated'],
            'search_limit' => ListPatientsAction::SEARCH_LIMIT,
            // Catálogo de estados para el diálogo de alta y edición.
            'states' => MxState::orderBy('name')->get(['id', 'name', 'curp_code']),
            'filters' => [
                'search' => $filters->search,
                'sex' => $filters->sex,
                'age_group' => $filters->ageGroup,
            ],
            'create' => $request->boolean('create', false),
        ]);
    }

    public function indexOptimized(): Response
    {
        $search = request('search', '');
        $orgId = (int) auth()->user()->current_organization_id;

        $query = Patient::visibleTo(auth()->user());

        if (empty($search)) {
            // Case A: No search - show only patients with appointments TODAY (timezone-aware)
            $todayRange = orgTodayRangeUtc();
            $query->whereHas('appointments', function ($q) use ($todayRange) {
                $q->whereBetween('start', $todayRange);
            });
        } else {
            $query->searchTokens($search);
        }

        $patients = $query
            ->addSelect([
                'first_consultation_at' => Consultation::select('consulted_at')
                    ->whereColumn('patient_id', 'patients.id')
                    ->orderBy('consulted_at', 'asc')
                    ->limit(1),
                'last_consultation_at' => Consultation::select('consulted_at')
                    ->whereColumn('patient_id', 'patients.id')
                    ->orderBy('consulted_at', 'desc')
                    ->limit(1),
            ])
            ->orderBy('first_name', 'asc')
            ->orderBy('paternal_last_name', 'asc')
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($patient) => [
                'id' => $patient->id,
                'public_id' => $patient->public_id,
                'first_name' => $patient->first_name,
                'paternal_last_name' => $patient->paternal_last_name,
                'maternal_last_name' => $patient->maternal_last_name,
                'sex' => $patient->sex,
                'birth_date' => $patient->birth_date?->format('Y-m-d'),
                'curp' => $patient->curp,
                'email' => $patient->email,
                'mobile_phone' => $patient->mobile_phone,
                'profile_photo_path' => $patient->profile_photo_path,
                'first_consultation_at' => $patient->first_consultation_at,
                'last_consultation_at' => $patient->last_consultation_at,
            ]);

        return Inertia::render('Clinical/Patients/IndexOptimized', [
            'patients' => $patients,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function show(Patient $patient): Response
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        /** @var User $currentUser */
        $currentUser = auth()->user();

        $this->attachPatientToDoctor($patient, $currentUser);

        // Bitácora de lecturas de expediente (NOM-004). Una visita es un registro: las recargas parciales de
        // Inertia (después de guardar algo en el expediente) no suman si este usuario ya tiene una lectura de
        // este paciente en los últimos 30 minutos. Una petición parcial sin esa lectura previa se registra igual,
        // para que nadie lea el expediente sin dejar rastro mandando el encabezado a mano.
        $recargaParcial = request()->hasHeader('X-Inertia-Partial-Data');
        $lecturaReciente = $recargaParcial && \App\Models\PatientRecordView::query()
            ->where('patient_id', $patient->id)
            ->where('user_id', $currentUser->id)
            ->where('action', 'view_expediente')
            ->where('created_at', '>=', now()->subMinutes(30))
            ->exists();
        if (! $lecturaReciente) {
            \App\Domain\Clinical\Services\PatientAccessLogger::log($patient, 'view_expediente', request());
        }

        $canViewAllConsultations = $this->canViewAllConsultations($patient, $currentUser);

        // Load all relationships with eager loading
        $patient->load([
            'antecedents' => function ($query) {
                $query->orderByDesc('created_at');
            },
            'consultations' => function ($query) use ($canViewAllConsultations, $currentUser) {
                if (! $canViewAllConsultations) {
                    // Consultations are owned by the creating user in this app.
                    // `consultations.doctor_id` points to the `doctors` table (not `users`), and may be null.
                    $query->where('created_by_user_id', $currentUser->id);
                }

                $query->with([
                    'doctor',
                    'diagnoses',
                    'prescriptions',
                    'surgicalNote',
                    'studyOrders',
                ])->orderByDesc('consulted_at');
            },
            'clinicalResults' => function ($query) {
                // numeric_value/unit/reference_range: marcar en rojo un valor fuera de rango (expediente 28-nov).
                $query->with('file')
                    ->select('id', 'patient_id', 'title', 'result_text', 'observed_at', 'file_id', 'link', 'legacy_id', 'legacy_filename', 'numeric_value', 'unit', 'reference_range', 'created_at', 'updated_at')
                    ->orderByDesc('observed_at');
            },
            'insurances' => function ($query) {
                $query->orderByDesc('is_active')->orderByDesc('created_at');
            },
        ]);

        // Load clinical images using hasManyThrough relationship
        $clinicalImages = $patient->clinicalImages()
            ->with('consultation:id,consulted_at')
            ->get()
            ->map(function ($image) {
                return [
                    'id' => $image->id,
                    'url' => $image->url,
                    'thumbnail_url' => $image->thumbnail_url,
                    'notes' => $image->notes,
                    'created_at' => $image->created_at,
                    'consultation' => $image->consultation ? [
                        'id' => $image->consultation->id,
                        'consulted_at' => $image->consultation->consulted_at,
                    ] : null,
                ];
            });

        $overview = app(PatientRecordOverviewService::class);

        // Diagnósticos de las consultas que este usuario puede ver (antes Patient::allDiagnoses() leía
        // también las de otros médicos aunque el usuario solo pudiera ver las suyas).
        $historicalDiagnoses = $overview->historicalDiagnoses($patient->consultations);

        $pendingRequest = PatientConsultationAccessRequest::where('patient_id', $patient->id)
            ->where('requester_id', $currentUser->id)
            ->where('status', 'pending')
            ->first();

        $canApproveRequests = $this->canApproveConsultationRequests($patient, $currentUser);

        $pendingRequests = $canApproveRequests
            ? PatientConsultationAccessRequest::with('requester')
                ->where('patient_id', $patient->id)
                ->where('status', 'pending')
                ->get()
                ->map(fn ($request) => [
                    'id' => $request->id,
                    'requester' => [
                        'id' => $request->requester_id,
                        'name' => $request->requester?->name,
                        'email' => $request->requester?->email,
                    ],
                    'created_at' => $request->created_at?->toIso8601String(),
                ])
                ->values()
                ->all()
            : [];

        // Doctor private library (resources) for the current user, used to share with the patient.
        $doctorResources = DoctorResource::query()
            ->where('organization_id', $orgId)
            ->where('user_id', $currentUser->id)
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'category', 'content', 'file_id'])
            ->map(fn (DoctorResource $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'description' => $r->description,
                'category' => $r->category,
                'has_file' => (bool) $r->file_id,
            ])
            ->values()
            ->all();

        // Resources already shared to this patient (by any doctor in the org).
        $sharedDoctorResources = PatientResourceApplication::query()
            ->where('patient_id', $patient->id)
            ->with([
                'doctorResource:id,organization_id,user_id,name,description,category,content,file_id,is_active',
                'doctorResource.file:id,original_name,mime_type,path,disk,size_bytes,created_at',
                'appliedByUser:id,name,email',
            ])
            ->orderByDesc('applied_at')
            ->get()
            ->filter(fn (PatientResourceApplication $app) => (int) ($app->doctorResource?->organization_id ?? 0) === (int) $orgId)
            ->map(fn (PatientResourceApplication $app) => [
                'id' => $app->id,
                'applied_at' => $app->applied_at?->toIso8601String(),
                'custom_notes' => $app->custom_notes,
                'applied_by' => [
                    'id' => $app->applied_by_user_id,
                    'name' => $app->appliedByUser?->name,
                    'email' => $app->appliedByUser?->email,
                ],
                'resource' => [
                    'id' => $app->doctorResource?->id,
                    'name' => $app->doctorResource?->name,
                    'description' => $app->doctorResource?->description,
                    'category' => $app->doctorResource?->category,
                    'content' => $app->doctorResource?->content,
                    'file' => $app->doctorResource?->file ? $app->doctorResource->file->toArrayForUi() : null,
                ],
            ])
            ->values()
            ->all();

        // Una subida que se cortó deja el registro en "uploading" sin archivo: pasadas dos horas ya no se lista.
        $biosignalStudies = $patient->biosignalStudies()
            ->where(fn ($q) => $q->where('status', '!=', 'uploading')->orWhere('created_at', '>', now()->subHours(2)))
            ->orderByDesc('created_at')
            ->get(['id', 'patient_id', 'file_type', 'specialty', 'original_filename', 'status', 'size_bytes', 'error_message', 'processed_at', 'created_at']);

        // Cargas de radiología: las completadas son los estudios; las que siguen en proceso o fallaron también
        // son contenido (la pestaña las muestra en StudyList, como PacsController::studies). Una sola lectura.
        // file_path solo sirve para contar los estudios; no viaja al navegador.
        $cargasRadiologia = $patient->radiologyUploads()
            ->where('organization_id', (int) $patient->organization_id)
            ->whereIn('status', ['completed', 'initiated', 'uploading', 'processing', 'failed'])
            ->orderByDesc('created_at')
            ->get(['id', 'original_name', 'status', 'size_bytes', 'studies_json', 'file_path', 'processed_at', 'created_at']);
        $radiologyUploads = $cargasRadiologia->where('status', 'completed')->values();
        $radiologyStudyCount = $overview->radiologyStudyCount($patient, $radiologyUploads);
        $radiologyUploads->each->makeHidden('file_path');

        // Dermatomas: historial completo del paciente (una evaluación por
        // evolución/hallazgo), con la consulta a la que se ancló si la hay.
        $dermatomeAssessments = \App\Models\DermatomeAssessment::query()
            ->where('patient_id', $patient->id)
            // Defensa en profundidad: aunque la policy ya aísla por consultorio,
            // la query nunca debe poder traer expediente de otra organización.
            ->where('organization_id', $currentUser->current_organization_id)
            ->with([
                'marks:id,dermatome_assessment_id,dermatome_id,side,pain_level,pain_type',
                'marks.dermatome:id,code,description',
                'doctor:id,name',
                'consultation:id,consulted_at,reason',
            ])
            ->orderByDesc('created_at')
            ->get([
                'id', 'patient_id', 'consultation_id', 'doctor_id', 'figure', 'event_label',
                'snapshot_url', 'immutable', 'signed_at', 'notes', 'ai_summary', 'created_at',
            ]);

        $timeline = app(PatientTimelineService::class)
            ->getTimeline($patient, $canViewAllConsultations, $currentUser->id);

        // Insurance reports generated for this patient's consultations
        // (solo de las consultas que el usuario puede ver, igual que el historial).
        $insuranceReports = \Illuminate\Support\Facades\DB::table('consultation_insurance_reports')
            ->join('consultations', 'consultations.id', '=', 'consultation_insurance_reports.consultation_id')
            ->where('consultations.patient_id', $patient->id)
            ->where('consultations.organization_id', $orgId)
            ->when(! $canViewAllConsultations, fn ($q) => $q->where('consultations.created_by_user_id', $currentUser->id))
            ->select(
                'consultation_insurance_reports.id',
                'consultation_insurance_reports.consultation_id',
                'consultation_insurance_reports.aseguradora_key',
                'consultation_insurance_reports.aseguradora_name',
                'consultation_insurance_reports.pdf_filename',
                'consultation_insurance_reports.fields_filled',
                'consultation_insurance_reports.fields_total',
                'consultation_insurance_reports.ai_model',
                'consultation_insurance_reports.created_at',
                'consultations.consulted_at',
                'consultations.reason',
            )
            ->orderByDesc('consultation_insurance_reports.created_at')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'consultation_id' => $r->consultation_id,
                'aseguradora_key' => $r->aseguradora_key,
                'aseguradora_name' => $r->aseguradora_name,
                'pdf_filename' => $r->pdf_filename,
                'fields_filled' => (int) $r->fields_filled,
                'fields_total' => (int) $r->fields_total,
                'ai_model' => $r->ai_model,
                'reason' => $r->reason,
                'consulted_at' => $r->consulted_at ? \Illuminate\Support\Carbon::parse($r->consulted_at)->format('Y-m-d\TH:i:s') : null,
                'created_at' => $r->created_at ? \Illuminate\Support\Carbon::parse($r->created_at)->timezone(config('app.timezone'))->toIso8601String() : null,
                'status' => 'generated',
            ]);

        // Lista de aseguradoras disponibles para generar informes
        $availableAseguradoras = collect(\App\Domain\Clinical\Services\InformesAseguradoraService::AVAILABLE)
            ->map(function ($config, $key) {
                $fieldsPath = \App\Domain\Clinical\Services\InformesAseguradoraService::rutaFormato($config['fields_file']);
                $fieldsCount = 0;
                if (file_exists($fieldsPath)) {
                    $json = json_decode(file_get_contents($fieldsPath), true);
                    $fieldsCount = is_array($json) ? count($json) : 0;
                }

                return [
                    'key' => $key,
                    'name' => $config['name'],
                    'fields_count' => $fieldsCount,
                    'status' => \App\Domain\Clinical\Services\InformesAseguradoraService::statusOf($key),
                ];
            })
            ->values()
            ->all();

        // Consultas del paciente para el modal de generación de informes. Salen de las consultas ya
        // cargadas (las que el usuario puede ver): antes se volvían a leer todas las de la organización,
        // y un médico con acceso solo a sus consultas recibía en el navegador motivo y diagnósticos ajenos.
        $patientConsultations = $patient->consultations
            ->filter(fn ($c) => (int) $c->organization_id === (int) $orgId)
            ->take(50)
            ->map(function ($c) {
                $forCompleteness = (clone $c)->setAttribute('prescriptions_count', $c->prescriptions->count());

                return [
                    'id' => $c->id,
                    'consulted_at' => $c->consulted_at?->format('Y-m-d\TH:i:s'),
                    'reason' => $c->reason,
                    'visit_kind' => $c->visit_kind,
                    'diagnoses' => $c->diagnoses->sortByDesc('is_primary')->take(3)->map(fn ($d) => [
                        'system' => $d->code_system,
                        'code' => $d->code,
                        'description' => $d->description,
                    ])->values(),
                    'dx_text' => $c->diagnoses->isEmpty() ? \Illuminate\Support\Str::limit((string) $c->assessment, 70) : null,
                    'completeness' => \App\Domain\Clinical\Services\InformesAseguradoraService::completeness($forCompleteness),
                ];
            })
            ->values();

        // Cuestionarios: enlaces (magic link) enviados a este paciente + instrumentos disponibles.
        $questionnaireInvitations = \App\Models\QuestionnaireInvitation::with('instrument:id,code,name,short_name')
            ->where('patient_id', $patient->id)
            ->where('organization_id', $orgId)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (\App\Models\QuestionnaireInvitation $inv) => [
                'id' => $inv->id,
                'token' => $inv->token,
                'url' => route('public.questionnaire.show', ['token' => $inv->token]),
                'instrument' => [
                    'code' => $inv->instrument?->code,
                    'name' => $inv->instrument?->short_name ?? $inv->instrument?->name,
                ],
                'status' => $inv->computedStatus(),
                'opens_count' => $inv->opens_count,
                'max_opens' => $inv->max_opens,
                'remaining_opens' => $inv->remainingOpens(),
                'expires_at' => $inv->expires_at?->toIso8601String(),
                'submitted_at' => $inv->submitted_at?->toIso8601String(),
                'consultation_id' => $inv->consultation_id,
                'created_at' => $inv->created_at?->toIso8601String(),
            ]);

        $questionnaireInstruments = \App\Models\QuestionnaireInstrument::where('is_active', true)
            ->orderBy('name')
            ->get(['code', 'name', 'short_name'])
            ->map(fn ($i) => ['code' => $i->code, 'name' => $i->short_name ?? $i->name]);

        $referenceRanges = $this->getReferenceRanges($patient);
        $allergyState = app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->resolve($patient);

        return Inertia::render('Clinical/Patients/Show', [
            'patient' => $patient,
            'timeline' => $timeline,
            'questionnaireInvitations' => $questionnaireInvitations,
            'questionnaireInstruments' => $questionnaireInstruments,
            'historicalDiagnoses' => $historicalDiagnoses,
            'clinicalImages' => $clinicalImages,
            // Mismo contenido que getVitalSignsChartData, armado con las consultas visibles ya cargadas.
            'vitalSignsChart' => $overview->vitalSignsChart($patient->consultations),
            'referenceRanges' => $referenceRanges,
            // Expediente rediseñado (28-nov-2026): pestañas solo con contenido, resumen clínico y avisos.
            'tabCounts' => $overview->tabCounts(
                consultations: $patient->consultations,
                results: $patient->clinicalResults,
                sharedResources: $sharedDoctorResources,
                insuranceReports: $insuranceReports,
                images: $clinicalImages,
                biosignals: $biosignalStudies,
                radiologyStudies: $radiologyStudyCount,
                dermatomes: $dermatomeAssessments,
                questionnaires: $questionnaireInvitations,
            ) + [
                'radiologia_en_proceso' => $cargasRadiologia->whereIn('status', ['initiated', 'uploading', 'processing'])->count(),
                'radiologia_con_falla' => $cargasRadiologia->where('status', 'failed')->count(),
            ],
            'clinicalSummary' => $overview->clinicalSummary($patient->consultations, $referenceRanges, $patient->antecedents->count()),
            'resultFlags' => $overview->resultFlags($patient->clinicalResults),
            'allergyState' => [
                'status' => $allergyState['status'],
                'allergies' => array_map(fn ($a) => [
                    'allergen' => $a['allergen'],
                    'severity' => $a['severity'],
                    'source' => $a['source'],
                ], $allergyState['allergies']),
            ],
            // Herramientas que el establecimiento tiene encendidas (para «Agregar al expediente»).
            'dermatomesToolEnabled' => $currentUser->canUseDermatomes(),
            'doctorResources' => $doctorResources,
            'sharedDoctorResources' => $sharedDoctorResources,
            'biosignalStudies' => $biosignalStudies,
            'dermatomeAssessments' => $dermatomeAssessments,
            // Server-computed: el frontend deja de decidir leyendo active_specialties.
            // Se muestra el tab también si el paciente ya tiene evaluaciones, para que
            // desactivar la especialidad no esconda expediente existente.
            'dermatomesEnabled' => $currentUser->canUseDermatomes() || $dermatomeAssessments->isNotEmpty(),
            'radiologyUploads' => $radiologyUploads,
            'insuranceReports' => $insuranceReports,
            'availableAseguradoras' => $availableAseguradoras,
            'patientConsultations' => $patientConsultations,
            'permissions' => [
                'can_view_all_consultations' => $canViewAllConsultations,
                'has_pending_request' => (bool) $pendingRequest,
                'can_request_access' => ! $canViewAllConsultations && ! $pendingRequest,
                'can_approve_requests' => $canApproveRequests,
                'pending_requests' => $pendingRequests,
                'auth_user_id' => $currentUser->id,
                // "Fusionar duplicado": solo el médico titular (o Super Admin).
                'can_merge' => app(\App\Domain\Identity\Actions\MergePatientsAction::class)->canMerge($currentUser, $patient),
            ],
        ]);
    }

    public function store(PatientStoreRequest $request, CreatePatientAction $action): RedirectResponse
    {
        $dto = PatientDTO::fromRequest($request);
        $patient = $action->execute($dto, $this->currentOrganizationId(), auth()->user(), $request->file('profile_photo'));
        $this->attachPatientToDoctor($patient, auth()->user());
        // Bitácora (NOM-024 6.6.1): alta nueva o expediente existente (misma CURP) ligado a este médico.
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log($patient->wasRecentlyCreated ? 'patient.created' : 'patient.linked', $patient, $request);

        $showRoute = $this->isV2() ? 'v2.patients.show' : 'clinical.patients.show';

        if ($patient->wasRecentlyCreated) {
            return redirect()->route($showRoute, $patient)
                ->with('success', 'Paciente registrado exitosamente.');
        }

        return redirect()->route($showRoute, $patient)
            ->with('success', 'Paciente importado. Se vinculó el expediente existente a tu cuenta.');
    }

    public function update(PatientUpdateRequest $request, Patient $patient, UpdatePatientAction $action): RedirectResponse
    {
        abort_unless((int) $patient->organization_id === $this->currentOrganizationId(), 404);
        $action->execute($patient, PatientDTO::fromRequest($request), $request->file('profile_photo'));
        // Bitácora: qué campos cambiaron, sin sus valores.
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('patient.updated', $patient, $request, [
            'campos' => array_values(array_diff(array_keys($patient->getChanges()), ['updated_at'])),
        ]);

        return redirect()->back()->with('success', 'Paciente actualizado exitosamente.');
    }

    public function create(): Response
    {
        Log::info('🔵 [PatientController] Accediendo al formulario de creación de pacientes.');

        // Get Mexican states for dropdowns
        $states = MxState::orderBy('name')->get(['id', 'name', 'curp_code']);

        return Inertia::render('Clinical/Patients/Create', [
            'states' => $states,
        ]);
    }

    public function edit(Patient $patient): Response
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        $states = MxState::orderBy('name')->get(['id', 'name', 'curp_code']);

        return Inertia::render('Clinical/Patients/Edit', [
            'patient' => $patient,
            'states' => $states,
        ]);
    }

    public function panel(Patient $patient): Response
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        /** @var User $user */
        $user = auth()->user();
        \App\Domain\Clinical\Services\PatientAccessLogger::log($patient, 'view_panel', request());

        // Panel clínico: vitales de consulta + antropometría + labs + estudios + tratamiento (2026-11-09).
        // Antes solo leía las columnas vitales de la consulta y la página ni pintaba peso/IMC.
        return Inertia::render('Clinical/Patients/Panel', [
            'patient' => $patient,
            'panel' => app(\App\Domain\Clinical\Services\PatientPanelService::class)
                ->build($patient, $this->canViewAllConsultations($patient, $user), (int) $user->id),
            'referenceRanges' => $this->getReferenceRanges($patient),
        ]);
    }

    public function destroy(Patient $patient): RedirectResponse
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403, 'Solo Super Admin puede eliminar pacientes.');

        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        $patient->delete();
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('patient.deleted', $patient, request());

        $indexRoute = $this->isV2() ? 'v2.patients.index' : 'clinical.patients.index';

        return redirect()->route($indexRoute);
    }

    public function requestConsultationAccess(Request $request, Patient $patient): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        /** @var User $currentUser */
        $currentUser = auth()->user();

        if ($this->canViewAllConsultations($patient, $currentUser)) {
            return redirect()->back()->with('info', 'Ya tienes acceso completo al historial.');
        }

        $existingRequest = PatientConsultationAccessRequest::where('patient_id', $patient->id)
            ->where('requester_id', $currentUser->id)
            ->where('status', 'pending')
            ->first();

        if ($existingRequest) {
            return redirect()->back()->with('info', 'Ya existe una solicitud pendiente para este paciente.');
        }

        $accessRequest = PatientConsultationAccessRequest::create([
            'patient_id' => $patient->id,
            'requester_id' => $currentUser->id,
            'status' => 'pending',
        ]);

        $permissions = $this->getDoctorPivotPermissions($patient, $currentUser);
        $permissions['pending_view_all_consultations'] = true;
        $this->setDoctorPermissions($patient, $currentUser, $permissions);

        $owners = $patient->doctors()
            ->wherePivot('role', 'owner')
            ->where('users.id', '<>', $currentUser->id)
            ->get();

        foreach ($owners as $owner) {
            $owner->notify(new ConsultationAccessRequestedNotification($patient, $currentUser, $accessRequest));
        }

        return redirect()->back()->with('success', 'Solicitud enviada al médico responsable.');
    }

    public function approveConsultationAccess(Request $request, Patient $patient): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        /** @var User $currentUser */
        $currentUser = auth()->user();

        abort_unless($this->canApproveConsultationRequests($patient, $currentUser), 403);

        $requestId = (int) $request->input('request_id');

        $accessRequest = PatientConsultationAccessRequest::where('patient_id', $patient->id)
            ->where('id', $requestId)
            ->where('status', 'pending')
            ->firstOrFail();

        $accessRequest->update([
            'status' => 'approved',
            'approver_id' => $currentUser->id,
            'approved_at' => now(),
        ]);

        $this->grantConsultationAccess($patient, $accessRequest->requester);

        if ($accessRequest->requester) {
            $accessRequest->requester->notify(new ConsultationAccessApprovedNotification($patient, $currentUser));
        }

        return redirect()->back()->with('success', 'Se autorizó el acceso a las consultas previas.');
    }

    /**
     * Assign a user account to the patient and return WhatsApp link.
     */
    public function assignAccount(Patient $patient): \Illuminate\Http\JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        if (! $patient->mobile_phone) {
            return response()->json([
                'message' => 'El paciente debe tener un número de celular registrado para asignarle cuenta.',
            ], 422);
        }

        // Check if patient has email, if not, generate a technical one (for pediatric/geriatric)
        if (empty($patient->email)) {
            if (! $patient->curp) {
                return response()->json([
                    'message' => 'El paciente requiere tener CURP o Email registrado para asignarle cuenta.',
                ], 422);
            }
            // Generate unique technical email based on CURP
            $patient->email = strtolower($patient->curp).'@patient.exclie.invalid';
            $patient->save();
        }

        // Sin contraseña temporal (viajaba en claro por WhatsApp, 2026-10-19): contraseña aleatoria que nadie conoce
        // y enlace de activación de un solo uso donde el paciente crea la suya.
        $temporaryPassword = \Illuminate\Support\Str::random(64);

        // Buscar incluyendo soft-deleted: el UNIQUE de MySQL no ignora trashed,
        // así que un email reutilizado por un user borrado falla el INSERT.
        $user = \App\Models\User::withTrashed()->where('email', $patient->email)->first();
        $isNewUser = false;

        if ($user && ($conflict = $this->portalAccountConflict($user, $patient))) {
            return response()->json(['message' => $conflict], 422);
        }

        if (! $user) {
            $isNewUser = true;
            $user = \App\Models\User::create([
                'name' => $patient->first_name.' '.$patient->paternal_last_name,
                'email' => $patient->email,
                'password' => \Illuminate\Support\Facades\Hash::make($temporaryPassword),
                // null = el paciente debe cambiar la temporal en su primer login
                'password_changed_at' => null,
                // El portal nace en el idioma del expediente del paciente
                'preferred_language' => $patient->preferred_language ?: 'es',
            ]);

            $user->assignRole('Paciente');
            app(\App\Domain\Billing\Services\AiCreditService::class)->grantPatientInitialCredits($user);
        } else {
            if ($user->trashed()) {
                $user->restore();
                $isNewUser = true;
            }

            // Reactivar si quedó desactivado (legacy cleanup o admin manual);
            // de lo contrario el login mostraría "cuenta desactivada".
            // Reset de password_changed_at: el paciente debe cambiar la nueva temporal.
            $user->update([
                'name' => $patient->first_name.' '.$patient->paternal_last_name,
                'password' => \Illuminate\Support\Facades\Hash::make($temporaryPassword),
                'is_active' => true,
                'password_changed_at' => null,
            ]);

            if (! $user->hasRole('Paciente')) {
                $user->assignRole('Paciente');
            }
            app(\App\Domain\Billing\Services\AiCreditService::class)->grantPatientInitialCredits($user);
        }

        // FK explícita patients.user_id (refactor #1, 2026-05-13). Sin esto el
        // DoctorPatientScope corta las queries del paciente y el portal queda
        // vacío. Solo escribir si no estaba seteado o cambió.
        if ((int) $patient->user_id !== (int) $user->id) {
            $patient->user_id = $user->id;
            $patient->save();
        }

        $token = \Illuminate\Support\Facades\Password::broker(\App\Http\Controllers\PatientPortal\PortalActivationController::BROKER)->createToken($user);
        $activationUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'portal.activate', now()->addHours(72), ['user' => $user->id, 'token' => $token]
        );

        /** @var User $doctor */
        $doctor = auth()->user();
        $doctorName = $doctor->name ?? 'Tu médico';

        $message = "Hola {$patient->first_name}, soy {$doctorName}.\n\n";
        $message .= "Te di acceso a tu expediente médico digital en *Exclie*.\n\n";
        $message .= "Abre este enlace para crear tu contraseña (es personal, de un solo uso y vence en 72 horas):\n{$activationUrl}\n\n";
        $message .= "Después entras en ".route('login')." con tu usuario: {$patient->email}";

        // Celular capturado con o sin lada (+52, 52, 521, 044, espacios, guiones): antes se anteponía 521 al texto
        // crudo y un "+52 614…" daba wa.me/521+52614… (2026-11-09). Si no es un celular de México válido, WhatsApp
        // se abre sin destinatario y el enlace de activación sigue en el diálogo para copiarlo.
        $mxPhone = \App\Domain\Scheduling\Services\AppointmentReminderService::normalizeMxPhone($patient->mobile_phone);
        $whatsappUrl = ($mxPhone ? 'https://wa.me/521'.substr($mxPhone, 2) : 'https://wa.me/').'?text='.urlencode($message);

        return response()->json([
            'message' => $isNewUser ? 'Cuenta creada correctamente.' : 'Credenciales actualizadas correctamente.',
            'whatsapp_url' => $whatsappUrl,
            'credentials' => [
                'email' => $patient->email,
                'activation_url' => $activationUrl,
            ],
        ]);
    }

    /**
     * assignAccount reutiliza la cuenta que ya tenga el correo del expediente: le cambia la contraseña y devuelve el
     * enlace de activación a quien pulsó el botón. Solo se permite con cuentas de portal cuyos expedientes ve quien
     * asigna (caso familia: un tutor con varios hijos). Antes bastaba capturar en un expediente el correo de un
     * médico, de un administrador o del paciente de otro médico para quedarse con esa cuenta (2026-11-09).
     */
    private function portalAccountConflict(User $user, Patient $patient): ?string
    {
        $roles = $user->getRoleNames();
        $isPortalAccount = $roles->every(fn ($role) => $role === 'Paciente')
            && ($roles->isNotEmpty() || $user->account_type === User::ACCOUNT_PATIENT);

        if (! $isPortalAccount) {
            return 'Ese correo ya pertenece a una cuenta del personal de Exclie. Captura en el expediente otro correo para el portal del paciente.';
        }

        $linkedIds = Patient::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->whereKeyNot($patient->id)
            ->pluck('id');

        if ($linkedIds->isNotEmpty()) {
            /** @var User $assigner */
            $assigner = auth()->user();
            $visible = Patient::withoutGlobalScopes()->visibleTo($assigner)->whereIn('id', $linkedIds)->count();

            if ($visible < $linkedIds->count()) {
                return 'Ese correo ya es la cuenta de portal de otro paciente. Captura en el expediente otro correo para este paciente.';
            }
        }

        return null;
    }

    private function attachPatientToDoctor(Patient $patient, User $user): void
    {
        if (! $user) {
            return;
        }

        // 1. Adjuntar siempre al usuario actual (médico, asistente, recepción,
        // enfermería, admin). Si fue el creador → owner; si no → guest. Esto
        // garantiza que el creador SIEMPRE aparezca en su propio pivot, lo
        // cual evita pantallas vacías cuando se accede desde flujos que
        // bypassan el scope global por team principals.
        $this->writePatientDoctorPivot(
            $patient,
            $user,
            (int) $patient->created_by_user_id === (int) $user->id ? 'owner' : 'guest'
        );

        // 2. Si el usuario tiene principales en doctor_team_members
        // (recepción/asistente/admin que asiste a un médico), adjuntar
        // también a esos médicos como owners.
        // Solo dentro del establecimiento del paciente (H2, 2026-11-28): un vínculo de equipo con alguien de otro
        // establecimiento no escribe nada aquí.
        $patientOrgId = (int) $patient->organization_id;
        if (! $user->belongsToOrganization($patientOrgId)) {
            return;
        }

        $teamPrincipalIds = \DB::table('doctor_team_members')
            ->where('member_user_id', $user->id)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id')
            ->all();

        foreach ($teamPrincipalIds as $principalId) {
            if ((int) $principalId === (int) $user->id) {
                continue;
            }
            $principal = User::find($principalId);
            if (! $principal || ! $principal->belongsToOrganization($patientOrgId)) {
                continue;
            }
            $this->writePatientDoctorPivot($patient, $principal, 'owner');

            // 3. Compartir también con los demás miembros del team del
            // principal (otros asistentes del mismo médico) como guests.
            // Replica el comportamiento del listener SharePatientWithTeamMembers
            // cuando un médico crea, pero ahora también funciona cuando
            // crea cualquier asistente del equipo.
            $teammateIds = \DB::table('doctor_team_members')
                ->where('principal_user_id', $principalId)
                ->where('status', 'active')
                ->whereNull('removed_at')
                ->pluck('member_user_id')
                ->all();

            foreach ($teammateIds as $teammateId) {
                if ((int) $teammateId === (int) $user->id) {
                    continue;
                }
                $teammate = User::find($teammateId);
                if (! $teammate || ! $teammate->belongsToOrganization($patientOrgId)) {
                    continue;
                }
                $this->writePatientDoctorPivot($patient, $teammate, 'guest');
            }
        }
    }

    /**
     * Sincroniza una fila en doctor_patient sin desadjuntar el resto.
     * Preserva permissions previos y eleva view_all_consultations cuando
     * el rol es owner.
     */
    private function writePatientDoctorPivot(Patient $patient, User $user, string $defaultRole): void
    {
        $existingPivot = $patient->doctors()
            ->where('users.id', $user->id)
            ->first();

        $permissions = $this->decodePivotPermissions($existingPivot?->pivot?->permissions ?? null);
        $role = $existingPivot?->pivot?->role ?? $defaultRole;

        if ($role === 'owner') {
            $permissions['view_all_consultations'] = true;
        } elseif (! array_key_exists('view_all_consultations', $permissions)) {
            $permissions['view_all_consultations'] = false;
        }

        $patient->doctors()->syncWithoutDetaching([$user->id => []]);

        $patient->doctors()->updateExistingPivot($user->id, [
            'role' => $role,
            'permissions' => json_encode($permissions),
            'granted_by_user_id' => auth()->id() ?? $user->id,
            'access_granted_at' => now(),
        ]);
    }

    private function grantConsultationAccess(Patient $patient, ?User $doctor): void
    {
        if (! $doctor) {
            return;
        }

        $this->attachPatientToDoctor($patient, $doctor);

        $permissions = $this->getDoctorPivotPermissions($patient, $doctor);
        $permissions['view_all_consultations'] = true;
        unset($permissions['pending_view_all_consultations']);

        $this->setDoctorPermissions($patient, $doctor, $permissions);
    }

    private function getDoctorPivotPermissions(Patient $patient, User $doctor): array
    {
        $existingPivot = $patient->doctors()
            ->where('users.id', $doctor->id)
            ->first();

        return $this->decodePivotPermissions($existingPivot?->pivot?->permissions ?? null);
    }

    private function setDoctorPermissions(Patient $patient, User $doctor, array $permissions): void
    {
        $patient->doctors()->syncWithoutDetaching([$doctor->id => []]);

        $patient->doctors()->updateExistingPivot($doctor->id, [
            'permissions' => json_encode($permissions),
        ]);
    }

    private function decodePivotPermissions(?string $json): array
    {
        if (empty($json)) {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function canViewAllConsultations(Patient $patient, User $user): bool
    {
        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return true;
        }

        if ((int) $patient->created_by_user_id === (int) $user->id) {
            return true;
        }

        $existingPivot = $patient->doctors()
            ->where('users.id', $user->id)
            ->first();

        if (! $existingPivot) {
            return false;
        }

        $permissions = $this->decodePivotPermissions($existingPivot->pivot->permissions ?? null);

        return ! empty($permissions['view_all_consultations']);
    }

    private function canApproveConsultationRequests(Patient $patient, User $user): bool
    {
        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return true;
        }

        if ((int) $patient->created_by_user_id === (int) $user->id) {
            return true;
        }

        $pivot = $patient->doctors()
            ->where('users.id', $user->id)
            ->first();

        return (bool) ($pivot?->pivot?->role === 'owner');
    }

    /**
     * Obtener rangos de referencia para el paciente actual
     */
    private function getReferenceRanges(Patient $patient): array
    {
        $ageMonths = $patient->age_in_months ?? 0;
        $sex = $patient->sex ?? '*'; // 'M', 'F'

        // Buscar rangos que coincidan con edad y sexo (o wildcard)
        $ranges = \App\Models\ReferenceRange::where('age_min_months', '<=', $ageMonths)
            ->where('age_max_months', '>=', $ageMonths)
            ->whereIn('sex', [$sex, '*'])
            ->get();

        $result = [];
        foreach ($ranges as $r) {
            if (! isset($result[$r->vital_key]) || $r->sex !== '*') {
                $result[$r->vital_key] = [
                    'vital' => $r->vital_key,
                    'unit' => $r->unit,
                    'normal' => [(float) $r->normal_min, (float) $r->normal_max],
                    'warn' => [(float) $r->warn_min, (float) $r->warn_max],
                    'critical' => [(float) $r->critical_min, (float) $r->critical_max],
                    'notes' => $r->notes,
                ];
            }
        }

        return $result;
    }

    /**
     * Obtener datos para gráficas de signos vitales
     */
    private function getVitalSignsChartData(Patient $patient): array
    {
        $consultations = $patient->consultations()
            ->whereNotNull('consulted_at')
            ->orderBy('consulted_at', 'asc')
            ->limit(20)
            ->get();

        return [
            'weight' => $consultations->map(fn ($c) => [
                'date' => $c->consulted_at->format('Y-m-d'),
                'value' => $c->weight_kg,
            ])->filter(fn ($item) => $item['value'] !== null)->values(),

            'bmi' => $consultations->map(fn ($c) => [
                'date' => $c->consulted_at->format('Y-m-d'),
                'value' => $c->bmi,
            ])->filter(fn ($item) => $item['value'] !== null)->values(),

            'glucose' => $consultations->map(fn ($c) => [
                'date' => $c->consulted_at->format('Y-m-d'),
                'value' => $c->glucose_mg_dl,
            ])->filter(fn ($item) => $item['value'] !== null)->values(),

            'blood_pressure' => $consultations->map(fn ($c) => [
                'date' => $c->consulted_at->format('Y-m-d'),
                'systolic' => $c->bp_systolic,
                'diastolic' => $c->bp_diastolic,
            ])->filter(fn ($item) => $item['systolic'] !== null && $item['diastolic'] !== null)->values(),

            'oxygen' => $consultations->map(fn ($c) => [
                'date' => $c->consulted_at->format('Y-m-d'),
                'value' => $c->oxygen_saturation,
            ])->filter(fn ($item) => $item['value'] !== null)->values(),

            'pulse' => $consultations->map(fn ($c) => [
                'date' => $c->consulted_at->format('Y-m-d'),
                'value' => $c->pulse,
            ])->filter(fn ($item) => $item['value'] !== null)->values(),
        ];
    }
}
