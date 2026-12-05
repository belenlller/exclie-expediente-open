<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\Actions\CreateConsultationAddendumAction;
use App\Domain\Clinical\Actions\DeleteConsultationAction;
use App\Domain\Clinical\Actions\DuplicatePrescriptionAction;
use App\Domain\Clinical\Actions\UpdateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Domain\Clinical\Services\ControlledSubstances;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Http\Requests\Clinical\ConsultationStoreRequest;
use App\Http\Requests\Clinical\ConsultationUpdateRequest;
use App\Http\Requests\Clinical\DestroyConsultationRequest;
use App\Http\Requests\Clinical\StoreConsultationAddendumRequest;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\MedicalTemplate;
use App\Domain\Clinical\Services\ConsultationListSearch;
use App\Domain\Clinical\Services\ConsultationListSort;
use App\Domain\Clinical\Services\Printing\OverlayFieldValues;
use App\Domain\Clinical\Services\Printing\OverlayPrintLayout;
use App\Models\PrescriptionTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConsultationController extends ClinicalBaseController
{
    public function index(?Request $request = null): Response
    {
        $request ??= request();
        $orgId = $this->currentOrganizationId();

        $query = Consultation::query()
            ->where('organization_id', $orgId);

        // Médico solo ve sus propias consultas en el listado general
        $userId = $this->getPatientFilterUserId();
        if ($userId !== null) {
            $query->where('created_by_user_id', $userId);
        }

        // Búsqueda en el servidor, dentro del mismo alcance (antes filtraba solo la página cargada).
        $search = ConsultationListSearch::normalizeTerm($request->query('search'));
        if ($search !== '') {
            app(ConsultationListSearch::class)->apply($query, $search, $orgId, [
                ConsultationListSearch::FIELD_PATIENT,
                ConsultationListSearch::FIELD_DOCTOR,
                ConsultationListSearch::FIELD_CREATED_BY_USER,
                ConsultationListSearch::FIELD_DIAGNOSIS,
                ConsultationListSearch::FIELD_REASON,
            ], $request->user() ?? auth()->user());
        }

        // Orden por columna en el servidor (lista blanca); se conserva al paginar y al buscar.
        ['sort' => $sort, 'direction' => $direction] = ConsultationListSort::normalize($request->query('sort'), $request->query('direction'));
        app(ConsultationListSort::class)->apply($query, $sort, $direction);

        $consultations = $query
            ->with([
                'patient:id,first_name,paternal_last_name,maternal_last_name,sex',
                'doctor:id,user_id,first_name,paternal_last_name,maternal_last_name',
                'createdByUser:id,name',
                'diagnoses',
            ])
            ->paginate(15)
            ->withQueryString();

        // "Editar" solo donde el usuario puede editar (antes la lista lo ofrecía y la edición respondía 403).
        $authUser = auth()->user();
        $consultations->through(fn (Consultation $c) => $c->setAttribute('can_edit', (bool) $authUser?->can('update', $c)));

        return Inertia::render('Clinical/Consultations/Index', [
            'consultations' => $consultations,
            'filters' => ['search' => $search, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    public function create(Request $request): Response
    {
        $orgId = $this->currentOrganizationId();

        // El selector de pacientes ahora es autocomplete async vía /api/patients/search
        // (Meilisearch). Solo precargamos el paciente seleccionado si viene en la URL.
        $patients = [];

        $doctors = Doctor::query()
            ->where('organization_id', $orgId)
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'specialty']);

        $patient = null;
        $isFirstTime = true;
        $patientId = $request->input('patient_id') ?? $request->input('patient');

        // Importar respuestas de un magic link enviado: prefilar el cuestionario.
        // Captura-y-firma: la consulta nace aquí, firmada por el médico.
        $invitationToken = null;
        $initialSpecialtyCode = null;
        $initialSpecialtyData = null;
        if ($request->filled('invitation')) {
            $invitation = \App\Models\QuestionnaireInvitation::with('instrument:id,code')
                ->where('token', $request->input('invitation'))
                ->where('organization_id', $orgId)
                ->where('status', \App\Models\QuestionnaireInvitation::STATUS_SUBMITTED)
                ->whereNull('consultation_id')
                ->first();

            if ($invitation) {
                $patientId = $invitation->patient_id; // el paciente lo fija la invitación
                $invitationToken = $invitation->token;
                $initialSpecialtyCode = 'questionnaires';
                $initialSpecialtyData = [
                    'instrument_code' => $invitation->instrument?->code,
                    'subject_age_years' => $invitation->subject_age_years !== null ? (float) $invitation->subject_age_years : null,
                    'start_items' => $invitation->start_items ?? [],
                    'responses' => $invitation->responses ?? [],
                    'informant_name' => $invitation->informant_name,
                    'informant_relationship' => $invitation->informant_relationship,
                ];
            }
        }

        // Especialidad por defecto del médico (Configuración → Especialidades).
        // Hace que la consulta abra directo con su formulario de especialidad
        // (ej. nutrición y bariatría de una nutrióloga usuaria) sin tener que seleccionarla.
        if (! $initialSpecialtyCode && $request->user()?->default_specialty_code) {
            $initialSpecialtyCode = $request->user()->default_specialty_code;
        }

        if ($patientId) {
            $patient = Patient::with([
                'antecedents' => fn ($query) => $query->orderByDesc('created_at'),
                // Histórico de recetas para el tab "Histórico Recetas" del SOAP form.
                // Solo cargamos consultas con al menos una receta para evitar
                // pegar todo el historial al payload Inertia.
                'consultations' => fn ($query) => $query
                    ->whereHas('prescriptions')
                    ->with([
                        'prescriptions',
                        'doctor:id,first_name,paternal_last_name,maternal_last_name',
                    ])
                    ->orderByDesc('consulted_at'),
            ])->where('organization_id', $orgId)->find($patientId);

            if ($patient) {
                $doctorId = auth()->user()?->doctor?->id;
                $isFirstTime = ! Consultation::where('patient_id', $patientId)
                    ->where('organization_id', $orgId)
                    ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
                    ->exists();
            }
        }

        $historicalDiagnoses = $patient ? $patient->allDiagnoses() : [];

        // Auto-seed default services
        $defaultServices = [
            ['name' => 'Consulta de Primera Vez', 'code' => 'CONS-001'],
            ['name' => 'Consulta Subsecuente', 'code' => 'CONS-002'],
        ];
        foreach ($defaultServices as $svc) {
            \App\Models\MedicalService::firstOrCreate(
                ['user_id' => auth()->id(), 'name' => $svc['name'], 'type' => 'service'],
                ['price' => 100.00, 'code' => $svc['code']],
            );
        }

        $services = \App\Models\MedicalService::query()
            ->where('user_id', auth()->id())
            ->where('type', 'service')
            ->orderBy('name')
            ->get();

        // FUM de la última consulta obstétrica (tolera las formas ob / FileMaker / gyn_ob) y,
        // para quien usa Ginecología y Obstetricia, el tipo de consulta sugerido: Obstétrica si
        // la paciente tiene un embarazo en curso, Ginecológica en otro caso.
        $obstetric = app(\App\Domain\Clinical\Services\Specialty\ObstetricContextService::class);
        $lastFum = $patient ? $obstetric->lastFum($patient, (int) $orgId) : null;
        if (! $invitationToken && $request->user()) {
            $suggestedType = $obstetric->suggestConsultationType($request->user(), $patient, (int) $orgId);
            if ($suggestedType && (! $initialSpecialtyCode || in_array($initialSpecialtyCode, ['gyn', 'ob'], true))) {
                $initialSpecialtyCode = $suggestedType;
            }
        }

        $consultationCount = $patient
            ? Consultation::where('patient_id', $patient->id)
                ->where('specialty_code', 'nutrition_bariatric')
                ->count()
            : 0;

        return Inertia::render('Clinical/Consultations/Create', [
            'patients' => $patients,
            'doctors' => $doctors,
            'patient' => $patient,
            'preselected_patient_id' => $patientId,
            'is_first_time_prop' => $isFirstTime,
            'historicalDiagnoses' => $historicalDiagnoses,
            'services' => $services,
            'diets_enabled' => (bool) (auth()->user()?->currentOrganization?->diets_enabled ?? false),
            'lastObstetricFum' => $lastFum,
            // Antecedentes gineco-obstétricos con los que abre la consulta Ginecológica (antecedente + última consulta).
            'gynObPrefill' => app(\App\Domain\Clinical\Services\Specialty\GynObHistoryPrefillService::class)->forPatient($patient, (int) $orgId),
            'consultation_count' => $consultationCount,
            'invitationToken' => $invitationToken,
            'initialSpecialtyCode' => $initialSpecialtyCode,
            'initialSpecialtyData' => $initialSpecialtyData,
            // Alergias con procedencia; si no hay, el formulario propone "Niega alergias".
            'allergyState' => app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->forConsultationForm($patient),
        ]);
    }

    public function store(ConsultationStoreRequest $request, CreateConsultationAction $action): RedirectResponse
    {
        $dto = ConsultationDTO::fromRequest($request, $this->currentOrganizationId(), $request->integer('patient_id'));
        $consultation = $action->execute($dto);

        ClinicalAuditLogger::log('consultation.created', $consultation, $request);

        if ($request->filled('virtual_doctor_notes')) {
            $consultation->forceFill(['virtual_doctor_notes' => $request->input('virtual_doctor_notes')])->save();
        }

        // Si la consulta proviene de un magic link, ligar la invitación (la consume).
        if ($request->filled('invitation_token')) {
            app(\App\Domain\Clinical\Actions\LinkInvitationToConsultationAction::class)
                ->execute($request->input('invitation_token'), $consultation);
        }

        $showRoute = $this->isV2() ? 'v2.consultations.show' : 'clinical.consultations.show';

        return redirect()->route($showRoute, $consultation)
            ->with('success', 'Consulta guardada exitosamente.');
    }

    public function createDraft(Request $request): \Illuminate\Http\JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        $guard = app(ConsultationAccessGuard::class);

        // Paciente y médico del establecimiento actual (H1 y H13, 2026-11-28).
        $validated = $request->validate([
            'patient_id' => ['required', 'integer'],
            'doctor_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($guard, $orgId): void {
                if (! $guard->doctorBelongsTo((int) $value, $orgId)) {
                    $fail(ConsultationAccessGuard::DOCTOR_OTHER_ORG);
                }
            }],
            'visit_kind' => ['nullable', 'in:PRIMERA_VEZ,SUBSECUENTE'],
        ], ['patient_id.required' => ConsultationAccessGuard::PATIENT_REQUIRED]);

        // Visible para quien dicta (Patient::visibleTo); 404 sin decir si existe en otro establecimiento.
        abort_unless($guard->patientIsVisible($request->user(), (int) $validated['patient_id'], $orgId), 404);

        $visitKind = $validated['visit_kind'] ?? (
            Consultation::where('patient_id', $validated['patient_id'])
                ->where('organization_id', $orgId)
                ->exists() ? 'SUBSECUENTE' : 'PRIMERA_VEZ'
        );

        $consultation = Consultation::create([
            'organization_id' => $orgId,
            'patient_id' => $validated['patient_id'],
            'doctor_id' => $validated['doctor_id'] ?? null,
            'consulted_at' => orgNow(), // hora de pared del consultorio, como el formulario
            'visit_kind' => $visitKind,
            'created_by_user_id' => auth()->id(),
        ]);

        return response()->json([
            'consultation_id' => $consultation->id,
            'voice_dictation_url' => route('voice-dictation.start', ['consultation' => $consultation->id]),
            'edit_url' => route('v2.consultations.edit', ['consultation' => $consultation->id]),
        ]);
    }

    public function show(Consultation $consultation): Response
    {
        $this->authorize('view', $consultation);

        // Bitácora de lecturas de expediente (NOM-004)
        \App\Domain\Clinical\Services\PatientAccessLogger::log((int) $consultation->patient_id, 'view_consultation', request());

        $consultation->load([
            'patient:id,public_id,first_name,paternal_last_name,maternal_last_name,sex,birth_date,blood_type,mobile_phone,home_phone,email,occupation,referred_by,medical_notes,profile_photo_path',
            'patient.antecedents',
            'doctor:id,first_name,paternal_last_name,maternal_last_name',
            'createdByUser:id,name,email',
            'presentIllnesses',
            'clinicalResults',
            'diagnoses',
            'prescriptions',
            'vaccines',
            'surgicalNote',
            'files',
            'orders',
            'studyOrders',
            'images',
            'service',
            'questionnaireApplication.instrument:id,code,name,short_name,version',
            'addendums.createdBy:id,name',
        ]);

        $allPatientImages = $consultation->patient ? $consultation->patient->clinicalImages : collect([]);
        $historicalDiagnoses = $consultation->patient ? $consultation->patient->allDiagnoses() : [];

        $insuranceReportTemplates = PrescriptionTemplate::where('user_id', auth()->id())
            ->where('type', 'insurance_report')
            ->orderBy('is_active', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $prescriptionTemplates = PrescriptionTemplate::where('user_id', auth()->id())
            ->where('type', 'prescription')
            ->orderBy('is_active', 'desc')
            ->orderBy('created_at', 'desc')
            ->get(['id', 'name', 'is_active', 'background_image_path', 'paper_preset', 'paper_width_pt', 'paper_height_pt'])
            ->map(fn (PrescriptionTemplate $t) => $t->only(['id', 'name', 'is_active', 'background_image_path']) + ['paper_label' => $t->paperLabel()]);

        $studyOrderTemplates = PrescriptionTemplate::where('user_id', auth()->id())
            ->where('type', 'study_order')
            ->orderBy('is_active', 'desc')
            ->orderBy('created_at', 'desc')
            ->get(['id', 'name', 'is_active', 'background_image_path', 'paper_preset', 'paper_width_pt', 'paper_height_pt'])
            ->map(fn (PrescriptionTemplate $t) => $t->only(['id', 'name', 'is_active', 'background_image_path']) + ['paper_label' => $t->paperLabel()]);

        $authUser = auth()->user();
        // Criterio ÚNICO: la especialidad activa. Antes aquí se usaba el permiso
        // Spatie `dermatomas` y en el expediente la especialidad, así que el tab
        // aparecía en un sitio y no en el otro para el mismo médico.
        $dermatomesEnabled = (bool) ($authUser?->canUseDermatomes() ?? false);

        // Ventana de edición NOM + historial de versiones (sin snapshots: pesan)
        $versionsMeta = $consultation->versions()
            ->with('editedBy:id,name')
            ->orderByDesc('version')
            ->get(['id', 'consultation_id', 'version', 'edited_by_user_id', 'edit_reason', 'created_at']);

        $editWindow = [
            'is_open' => $consultation->isWithinEditWindow(),
            'editable_until' => $consultation->editableUntil()?->toIso8601String(),
            'can_edit' => (bool) $authUser?->can('update', $consultation),
            'can_addendum' => (bool) $authUser?->can('addendum', $consultation),
            'requires_edit_reason' => $consultation->requiresEditReason(),
        ];

        return Inertia::render('Clinical/Consultations/Show', [
            'consultation' => $consultation,
            'historicalDiagnoses' => $historicalDiagnoses,
            'insuranceReportTemplates' => $insuranceReportTemplates,
            'prescriptionTemplates' => $prescriptionTemplates,
            'studyOrderTemplates' => $studyOrderTemplates,
            'allPatientImages' => $allPatientImages,
            'diets_enabled' => (bool) ($authUser?->currentOrganization?->diets_enabled ?? false),
            'dermatomes_enabled' => $dermatomesEnabled,
            'editWindow' => $editWindow,
            'consultationVersions' => $versionsMeta,
            'aiProvenance' => \App\Domain\Clinical\Services\AiProvenanceRecorder::legendForConsultation($consultation),
        ]);
    }

    public function edit(Consultation $consultation): Response
    {
        $this->authorize('update', $consultation);
        $orgId = $this->currentOrganizationId();

        // Selector de pacientes ahora es autocomplete async (ver create()).
        $patients = [];

        $doctors = Doctor::query()
            ->where('organization_id', $orgId)
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'specialty']);

        $consultation->load([
            'patient',
            'patient.antecedents' => fn ($query) => $query->orderByDesc('created_at'),
            'doctor:id,first_name,paternal_last_name,maternal_last_name',
            'diagnoses.medicalCatalog:id,mapped_cie10_code,mapped_cie11_code',
            'prescriptions',
            'orders',
            'vaccines',
            'surgicalNote',
        ]);

        $historicalDiagnoses = $consultation->patient ? $consultation->patient->allDiagnoses() : [];

        $consultationCount = $consultation->patient_id
            ? Consultation::where('patient_id', $consultation->patient_id)
                ->where('specialty_code', 'nutrition_bariatric')
                ->count()
            : 0;

        return Inertia::render('Clinical/Consultations/Edit', [
            'patients' => $patients,
            'doctors' => $doctors,
            'consultation' => $consultation,
            'patient' => $consultation->patient,
            'historicalDiagnoses' => $historicalDiagnoses,
            'consultation_count' => $consultationCount,
            'requires_edit_reason' => $consultation->requiresEditReason(),
            'allergyState' => app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->forConsultationForm($consultation->patient),
        ]);
    }

    public function update(ConsultationUpdateRequest $request, Consultation $consultation, UpdateConsultationAction $action): RedirectResponse
    {
        $this->authorize('update', $consultation);

        $orgId = $this->currentOrganizationId();
        $dto = ConsultationDTO::fromRequest($request, $orgId, (int) $consultation->patient_id);
        $action->execute($consultation, $dto, $request->validated('edit_reason'));

        ClinicalAuditLogger::log('consultation.updated', $consultation, $request, [
            'version' => (int) $consultation->versions()->max('version'),
            'edit_reason' => $request->validated('edit_reason'),
        ]);

        $showRoute = $this->isV2() ? 'v2.consultations.show' : 'clinical.consultations.show';

        return redirect()->route($showRoute, $consultation)
            ->with('success', 'Consulta actualizada exitosamente.');
    }

    public function storeAddendum(StoreConsultationAddendumRequest $request, Consultation $consultation, CreateConsultationAddendumAction $action): RedirectResponse
    {
        $this->authorize('addendum', $consultation);

        $addendum = $action->execute($consultation, $request->validated('content'));

        ClinicalAuditLogger::log('consultation.addendum', $consultation, $request, [
            'addendum_id' => $addendum->id,
        ]);

        return back()->with('success', 'Addendum agregado a la consulta.');
    }

    public function destroy(DestroyConsultationRequest $request, Consultation $consultation, DeleteConsultationAction $action): RedirectResponse
    {
        abort_unless((int) $consultation->organization_id === $this->currentOrganizationId(), 404);

        // NOM-004: motivo obligatorio + autor; SoftDelete (el registro permanece)
        $action->execute($consultation, $request->user(), $request->validated('deleted_reason'));
        ClinicalAuditLogger::log('consultation.deleted', $consultation, $request, ['deleted_reason' => $request->validated('deleted_reason')]);

        $indexRoute = $this->isV2() ? 'v2.consultations.index' : 'clinical.consultations.index';

        return redirect()->route($indexRoute)
            ->with('success', 'Consulta eliminada exitosamente.');
    }

    /**
     * Render legacy v1 plantillasimpresion HTML (TIPO=2 orden) for the current doctor.
     * Reuses the same placeholders used by v1 órdenes.
     */
    /**
     * Limpia HTML de orden legacy: conserva tags de formato seguros,
     * descarta scripts/iframes/estilos. Pensado para contenido RTF de v1.
     */
    private function sanitizeLegacyOrderHtml(string $html): string
    {
        // Mismas etiquetas que antes; strip_tags solo no bastaba: conserva atributos y DomPDF lee archivos locales
        // desde un style con url() (verificación «HTML sin sanear», 2026-11-28).
        return \App\Domain\Clinical\Services\Printing\OrderHtmlForPdf::clean($html, ['br', 'p', 'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'u', 'span', 'div']);
    }

    private function renderLegacyStudyOrderHtml(Consultation $consultation): ?string
    {
        $template = MedicalTemplate::where('user_id', auth()->id())
            ->where('legacy_tipo', 2)
            ->whereNotNull('content')
            ->orderByDesc('id')
            ->first();

        if (! $template || trim((string) $template->content) === '') {
            return null;
        }

        $patient = $consultation->patient;
        $patientName = $patient
            ? trim($patient->first_name.' '.$patient->paternal_last_name.' '.$patient->maternal_last_name)
            : '';

        \Carbon\Carbon::setLocale('es');
        $fecha = optional($consultation->consulted_at)->timezone(config('app.timezone'));
        $fechaOrden = $fecha ? mb_strtoupper($fecha->translatedFormat('j \d\e F \d\e Y')) : '';

        $studyItems = $consultation->studyOrders
            ->map(function ($s) {
                $body = '<strong>'.e($s->study_name).'</strong>';
                if ($s->instructions) {
                    $body .= '<br>'.e($s->instructions);
                }
                return '<div style="margin-bottom:8px;">'.$body.'</div>';
            })->implode('');

        $orderItems = $consultation->orders
            ->map(function ($o) {
                // Las órdenes legacy v1 vienen con HTML del editor RTF
                // (<p>, <br>, <ul>, <li>, <strong>, etc.). e() las escaparía y
                // mostraría tags literales en el PDF; strip_tags conservativo
                // mantiene el formato visible y elimina scripts/iframes.
                $body = $this->sanitizeLegacyOrderHtml((string) ($o->content ?? ''));
                if ($o->notes) {
                    $body .= '<br>'.e($o->notes);
                }
                return '<div style="margin-bottom:8px;">'.$body.'</div>';
            })->implode('');

        $indicaciones = $studyItems.$orderItems;

        $birth = optional($patient?->birth_date)->format('d/m/Y') ?? '';
        $age = $patient?->age !== null ? $patient->age.' años' : '';
        $domicilio = trim(implode(' ', array_filter([
            $patient?->address_street ?? null,
            $patient?->address_number ?? null,
            $patient?->address_neighborhood ?? null,
        ])));

        $html = $template->content;
        $replacements = [
            'NOMBRE DEL PACIENTE' => e($patientName),
            'FECHA DE LA ORDEN' => e($fechaOrden),
            'INDICACIONES' => $indicaciones,
            'EDADPACIENTE' => e($age),
            'FECHA DE NACIMIENTO' => e($birth),
            'DOMICILIO' => e($domicilio),
        ];
        foreach ($replacements as $needle => $value) {
            $html = str_replace($needle, $value, $html);
        }

        return $html;
    }

    /**
     * Render legacy v1 plantillasimpresion HTML (TIPO=1) for the current doctor.
     * Returns the HTML with v1 placeholders replaced, or null if no legacy template exists.
     */
    private function renderLegacyPrescriptionHtml(Consultation $consultation, $authDoctor): ?string
    {
        $template = MedicalTemplate::where('user_id', auth()->id())
            ->where('legacy_tipo', 1)
            ->whereNotNull('content')
            ->orderByDesc('id')
            ->first();

        if (! $template || trim((string) $template->content) === '') {
            return null;
        }

        $patient = $consultation->patient;
        $patientName = $patient
            ? trim($patient->first_name.' '.$patient->paternal_last_name.' '.$patient->maternal_last_name)
            : '';

        \Carbon\Carbon::setLocale('es');
        $fecha = optional($consultation->consulted_at)->timezone(config('app.timezone'));
        $fechaReceta = $fecha ? mb_strtoupper($fecha->translatedFormat('j \d\e F \d\e Y')) : '';

        $birth = optional($patient?->birth_date)->format('d/m/Y') ?? '';
        $age = $patient?->age !== null ? $patient->age.' años' : '';
        $domicilio = trim(implode(' ', array_filter([
            $patient?->address_street ?? null,
            $patient?->address_number ?? null,
            $patient?->address_neighborhood ?? null,
        ])));

        // COFEPRIS: agrupar para emitir N hojas membretadas (una por grupo).
        $groups = $this->groupPrescriptionsByCofeprisGroup($consultation->prescriptions);

        // Si no hay nada, mantenemos el comportamiento previo: una sola hoja con
        // los placeholders vacíos (la plantilla membretada se imprime tal cual).
        if (empty($groups)) {
            $groups = [[
                'group' => null,
                'label' => 'Receta médica',
                'is_controlled' => false,
                'items' => collect(),
            ]];
        }

        $renderItems = static function ($items): string {
            if ($items->isEmpty()) {
                return '';
            }

            return $items->map(function ($p) {
                $bits = array_filter([
                    $p->dosage ? 'Dosis: '.e($p->dosage) : null,
                    $p->frequency ? 'Frecuencia: '.e($p->frequency) : null,
                    $p->duration ? 'Duración: '.e($p->duration) : null,
                    $p->route ? 'Vía: '.e($p->route) : null,
                ]);
                $details = $bits ? '<br>'.implode(' | ', $bits) : '';
                $notes = $p->notes ? '<br>'.e($p->notes) : '';
                return '<div style="margin-bottom:8px;"><strong>'.e($p->medication).'</strong>'.$details.$notes.'</div>';
            })->implode('');
        };

        $pages = [];
        foreach ($groups as $g) {
            $indicaciones = $renderItems($g['items']).$this->controlNoticeHtml($g['aviso_control'] ?? null);

            $page = $template->content;
            $replacements = [
                'NOMBRE DEL PACIENTE' => e($patientName),
                'FECHA DE LA RECETA' => e($fechaReceta),
                'INDICACIONES Y MEDICAMENTOS' => $indicaciones,
                'MEDICAMENTOS' => $indicaciones,
                'EDADPACIENTE' => e($age),
                'FECHA DE NACIMIENTO' => e($birth),
                'DOMICILIO' => e($domicilio),
            ];
            foreach ($replacements as $needle => $value) {
                $page = str_replace($needle, $value, $page);
            }
            $pages[] = $page;
        }

        // page-break-after entre páginas para que DomPDF emita hojas separadas.
        return implode('<div style="page-break-after: always;"></div>', $pages);
    }

    public function duplicatePrescription(Consultation $consultation, DuplicatePrescriptionAction $action): \Illuminate\Http\JsonResponse
    {
        $this->authorize('view', $consultation);
        abort_unless((int) $consultation->organization_id === $this->currentOrganizationId(), 404);
        abort_if($consultation->prescriptions()->count() === 0, 422, 'La consulta no tiene recetas para duplicar.');

        $consultation->load('prescriptions');
        $new = $action->execute($consultation, auth()->user());

        $printRoute = $this->isV2() ? 'v2.consultations.print-prescription' : 'consultations.print-prescription';

        return response()->json([
            'consultation_id' => $new->id,
            'print_url' => route($printRoute, $new),
        ]);
    }

    // ── PDF Generation ──────────────────────────────────

    public function printPrescription(Consultation $consultation, Request $request)
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        // H8 (2026-11-28): además del establecimiento, el paciente tiene que ser visible para quien imprime.
        abort_unless($request->user()->can('readRecord', $consultation), 404);
        PatientAccessLogger::log((int) $consultation->patient_id, 'print_prescription', $request);

        $consultation->load([
            'patient:id,first_name,paternal_last_name,maternal_last_name,sex,birth_date',
            'doctor:id,first_name,paternal_last_name,maternal_last_name,professional_license,specialty,logo_path,signature_path,institution',
            'diagnoses',
            'prescriptions',
        ]);

        $age = $consultation->patient?->age;
        $authDoctor = auth()->user();
        $withBackground = $request->boolean('with_background', true);

        // Usar template específica si se pasa por parámetro, sino la activa del usuario
        $templateId = $request->input('template_id');
        $template = $templateId
            ? PrescriptionTemplate::where('id', $templateId)->where('user_id', auth()->id())->first()
            : PrescriptionTemplate::getActiveForUser(auth()->id(), 'prescription');

        // Médicos migrados de v1 con plantilla legacy TIPO=1 imprimen con su layout original
        // (hojas membretadas). Solo una hoja pre-impresa (plantilla con tamaño de papel) elegida
        // a propósito lo sustituye. Una plantilla v2 normal NO: esos médicos traen las del seeder y
        // el selector manda template_id aun con una sola, lo que apagó el membrete (2026-10-02).
        $legacyHtml = auth()->user()?->legacy_id && ! ($templateId && $template?->isOverlay())
            ? $this->renderLegacyPrescriptionHtml($consultation, $authDoctor)
            : null;

        // COFEPRIS: prescriptions are grouped by controlled_group so each group
        // prints on its own sheet. Non-controlled meds share a single sheet.
        $prescriptionGroups = $this->groupPrescriptionsByCofeprisGroup($consultation->prescriptions);

        if ($template?->isOverlay() && ! $legacyHtml) {
            return $this->deliverPdf($this->renderOverlayPdf($consultation, $template, $authDoctor, $request->boolean('calibration'), $prescriptionGroups),
                'receta-'.$consultation->id.'.pdf', $request);
        }

        if ($legacyHtml) {
            $pdf = Pdf::loadView('clinical.pdf.prescription_legacy', [
                'html' => $legacyHtml,
            ])->setPaper('letter', 'portrait');
        } elseif ($template) {
            $pdf = Pdf::loadView('clinical.pdf.prescription_template', [
                'consultation' => $consultation,
                'patient' => $consultation->patient,
                'doctor' => $authDoctor,
                'age' => $age,
                'template' => $template,
                'withBackground' => $withBackground,
                'prescriptionGroups' => $prescriptionGroups,
            ])->setPaper('letter', 'portrait');
        } else {
            $pdf = Pdf::loadView('clinical.pdf.prescription', [
                'consultation' => $consultation,
                'patient' => $consultation->patient,
                'doctor' => $authDoctor,
                'consultationDoctor' => $consultation->doctor,
                'age' => $age,
                'prescriptionGroups' => $prescriptionGroups,
            ])->setPaper('letter', 'portrait');
        }

        return $this->deliverPdf($pdf, 'receta-'.$consultation->id.'.pdf', $request);
    }

    /**
     * Group prescriptions by COFEPRIS controlled_group.
     * Returns ordered array of ['group' => 'I'|'II'|...|null, 'label' => string, 'items' => [...]].
     * Order: I, II, III, IV, V, then non-controlled (null).
     */
    /** Aviso de medicamento controlado para la receta con membrete heredado (HTML de la plantilla v1). */
    private function controlNoticeHtml(?array $aviso): string
    {
        if (! $aviso) {
            return '';
        }
        $lines = array_merge(
            ['<strong>'.e($aviso['titulo']).'</strong>'],
            array_map(fn (string $l) => e($l), $aviso['leyendas']),
            $aviso['falta_cedula'] ? ['<strong>Falta la cédula profesional del médico: la ley la exige en esta receta.</strong>'] : [],
        );

        return '<div style="margin-top:10px;padding:6px 8px;border:1px solid #64748b;font-size:10px;line-height:1.35;">'
            .implode('<br>', $lines).'</div>';
    }

    private function groupPrescriptionsByCofeprisGroup($prescriptions): array
    {
        if (! $prescriptions || $prescriptions->isEmpty()) {
            return [];
        }

        $labels = [
            'I' => 'Grupo I — Estupefacientes',
            'II' => 'Grupo II — Psicotrópicos',
            'III' => 'Grupo III — Benzodiacepinas / opioides menores',
            'IV' => 'Grupo IV — Antibióticos / hormonales',
            'V' => 'Grupo V — Venta libre con prescripción',
            null => 'Receta médica',
        ];

        $buckets = [];
        foreach (['I', 'II', 'III', 'IV', 'V', null] as $g) {
            $items = $prescriptions->filter(fn ($p) => ($p->controlled_group ?: null) === $g)->values();
            if ($items->isNotEmpty()) {
                $buckets[] = [
                    'group' => $g,
                    'label' => $labels[$g],
                    'is_controlled' => $g !== null,
                    'items' => $items,
                    // Rótulo del grupo y leyenda de tramadol y demás sustancias del DOF 15-ene-2026 (grupos I a III).
                    'aviso_control' => ControlledSubstances::printNotice($g, $items, auth()->user()?->professional_license),
                ];
            }
        }

        return $buckets;
    }

    public function printInsuranceReport(Consultation $consultation, Request $request)
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        abort_unless($request->user()->can('readRecord', $consultation), 404); // H8

        $templateId = $request->input('template_id');

        $consultation->load([
            'patient:id,first_name,paternal_last_name,maternal_last_name,sex,birth_date',
            'doctor:id,first_name,paternal_last_name,maternal_last_name,professional_license,specialty,logo_path,signature_path,institution',
            'diagnoses',
            'prescriptions',
        ]);

        $age = $consultation->patient?->age;
        $authDoctor = auth()->user();

        if ($templateId) {
            $template = PrescriptionTemplate::where('id', $templateId)
                ->where('user_id', auth()->id())
                ->where('type', 'insurance_report')
                ->firstOrFail();
        } else {
            $template = PrescriptionTemplate::getActiveForUser(auth()->id(), 'insurance_report');
        }

        if (! $template) {
            return back()->with('error', 'No se encontró una plantilla de informe activa. Por favor, configure una plantilla de tipo "Informe Aseguradora" primero.');
        }

        // Solo se registra cuando de verdad sale un PDF (sin plantilla no se imprime nada).
        PatientAccessLogger::log((int) $consultation->patient_id, 'print_insurance_report', $request);

        $withBackground = $request->boolean('with_background', true);

        if ($template->isOverlay()) {
            return $this->renderOverlayPdf($consultation, $template, $authDoctor, $request->boolean('calibration'))
                ->stream('informe-medico-'.$consultation->id.'.pdf');
        }

        $pdf = Pdf::loadView('clinical.pdf.prescription_template', [
            'consultation' => $consultation,
            'patient' => $consultation->patient,
            'doctor' => $authDoctor,
            'age' => $age,
            'template' => $template,
            'withBackground' => $withBackground,
        ])->setPaper('letter', 'portrait');

        return $pdf->stream('informe-medico-'.$consultation->id.'.pdf');
    }

    public function printStudyOrder(Consultation $consultation, Request $request)
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
        abort_unless($request->user()->can('readRecord', $consultation), 404); // H8
        PatientAccessLogger::log((int) $consultation->patient_id, 'print_study_order', $request);

        $consultation->load([
            'patient:id,first_name,paternal_last_name,maternal_last_name,sex,birth_date',
            'doctor:id,first_name,paternal_last_name,maternal_last_name,professional_license,specialty',
            'diagnoses',
            'orders',
            'studyOrders',
        ]);

        $age = $consultation->patient?->age;

        // Fallback: si la consulta no tiene doctor asignado, usar el usuario autenticado
        $doctor = $consultation->doctor;
        if (! $doctor) {
            $authUser = auth()->user();
            $doctor = (object) [
                'first_name' => $authUser->first_name ?? $authUser->name,
                'paternal_last_name' => $authUser->last_name_paternal ?? '',
                'maternal_last_name' => $authUser->last_name_maternal ?? '',
                'professional_license' => $authUser->professional_license ?? null,
                'specialty' => $authUser->specialty ?? null,
            ];
        }

        // Usar template específica si se pasa, sino la activa del usuario
        $templateId = $request->input('template_id');
        $template = $templateId
            ? PrescriptionTemplate::where('id', $templateId)->where('user_id', auth()->id())->first()
            : PrescriptionTemplate::getActiveForUser(auth()->id(), 'study_order');

        $withBackground = $request->boolean('with_background', true);

        // Médicos legacy v1 con plantilla TIPO=2 imprimen sobre su hoja membretada original.
        // Solo una hoja pre-impresa (formato de laboratorio) elegida a propósito lo sustituye;
        // una plantilla v2 normal no (misma regresión que la receta, 2026-10-02).
        $legacyHtml = auth()->user()?->legacy_id && ! ($templateId && $template?->isOverlay())
            ? $this->renderLegacyStudyOrderHtml($consultation)
            : null;

        if ($template?->isOverlay() && ! $legacyHtml) {
            return $this->deliverPdf($this->renderOverlayPdf($consultation, $template, auth()->user(), $request->boolean('calibration')),
                'orden-medica-'.$consultation->id.'.pdf', $request);
        }

        if ($legacyHtml) {
            $pdf = Pdf::loadView('clinical.pdf.prescription_legacy', [
                'html' => $legacyHtml,
            ])->setPaper('letter', 'portrait');
        } elseif ($template) {
            $pdf = Pdf::loadView('clinical.pdf.prescription_template', [
                'consultation' => $consultation,
                'patient' => $consultation->patient,
                'doctor' => auth()->user(),
                'age' => $age,
                'template' => $template,
                'withBackground' => $withBackground,
            ])->setPaper('letter', 'portrait');
        } else {
            $pdf = Pdf::loadView('clinical.pdf.study-order', [
                'consultation' => $consultation,
                'patient' => $consultation->patient,
                'doctor' => $doctor,
                'age' => $age,
                'issuer' => auth()->user(),
            ])->setPaper('letter', 'portrait');
        }

        return $this->deliverPdf($pdf, 'orden-medica-'.$consultation->id.'.pdf', $request);
    }

    /**
     * Hoja pre-impresa (membretada o formato de laboratorio): solo texto, tamaño exacto.
     * Con $prescriptionGroups, cada grupo COFEPRIS sale en hojas propias.
     */
    /**
     * ?download=1 descarga el PDF en vez de abrirlo en el visor del navegador. Imprimir la hoja
     * media carta horizontal desde el visor de Chrome/Safari la giraba en la impresora; desde el
     * archivo descargado (Vista Previa) sale bien (una médica usuaria, 2026-10-20).
     */
    private function deliverPdf($pdf, string $filename, Request $request)
    {
        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    private function renderOverlayPdf(Consultation $consultation, PrescriptionTemplate $template, $doctor, bool $calibration, ?array $prescriptionGroups = null)
    {
        $values = app(OverlayFieldValues::class)->for($consultation, $doctor);
        $layout = app(OverlayPrintLayout::class);

        if ($prescriptionGroups) {
            $pages = [];
            foreach ($prescriptionGroups as $group) {
                $groupConsultation = (clone $consultation)->setRelation('prescriptions', $group['items']);
                // La hoja preimpresa solo lleva los campos de su diseño: el recuadro de controlados no entra como
                // renglón de la lista (mandaba la receta a una segunda hoja). Revisión del 28-nov-2026, punto 5.
                $groupValues = ['prescriptions' => app(OverlayFieldValues::class)->for($groupConsultation, $doctor)['prescriptions']] + $values;
                $pages = array_merge($pages, $layout->pages($template, $groupValues));
            }
        } else {
            $pages = $layout->pages($template, $values);
        }

        return Pdf::loadView('clinical.pdf.overlay', [
            'pages' => $pages,
            'template' => $template,
            'calibration' => $calibration,
            'title' => $template->name.' - '.$consultation->id,
        ])->setPaper($template->paperBox());
    }

    // ── Nurse Approval ──────────────────────────────────

    public function pendingApproval(?Request $request = null): Response
    {
        $request ??= request();
        $user = auth()->user();
        // H14 (2026-11-28): misma regla que approve (H11): cada médico ve las consultas de las que es titular, en su
        // establecimiento. Sin registro Doctor no le toca aprobar ninguna, salvo Super Admin, que ve las del establecimiento.
        $doctorIds = Doctor::query()->where('user_id', $user->id)->pluck('id');

        $query = Consultation::query()
            ->where('consultations.organization_id', $this->currentOrganizationId())
            ->where('is_approved', false)
            ->whereNotNull('created_by')
            ->whereColumn('created_by', '!=', 'doctor_id')
            ->with([
                'patient:id,first_name,paternal_last_name,maternal_last_name',
                'creator:id,name',
                'doctor:id,first_name,paternal_last_name,maternal_last_name',
            ])
            ->orderBy('created_at', 'desc');

        if ($doctorIds->isNotEmpty()) {
            $query->whereIn('doctor_id', $doctorIds);
        } elseif (! $user->hasRole('Super Admin')) {
            $query->whereRaw('1 = 0');
        }

        // Búsqueda en el servidor por paciente, médico o creador (antes solo sobre la página cargada).
        $search = ConsultationListSearch::normalizeTerm($request->query('search'));
        if ($search !== '') {
            $orgId = (int) (auth()->user()?->current_organization_id ?? 0);
            app(ConsultationListSearch::class)->apply($query, $search, $orgId, [
                ConsultationListSearch::FIELD_PATIENT,
                ConsultationListSearch::FIELD_DOCTOR,
                ConsultationListSearch::FIELD_CREATOR,
            ], $request->user() ?? auth()->user());
        }

        $pendingConsultations = $query->paginate(15)->withQueryString();

        return Inertia::render('Clinical/Consultations/PendingApproval', [
            'pendingConsultations' => $pendingConsultations,
            'filters' => ['search' => $search],
        ]);
    }

    public function approve(Request $request, Consultation $consultation): RedirectResponse
    {
        if (! auth()->user()->hasPermissionTo('aprobar consulta enfermeria')) {
            abort(403, 'No tienes permiso para aprobar consultas.');
        }
        // H11 (2026-11-28): solo el médico titular de la consulta (o Super Admin), en su establecimiento.
        abort_unless($request->user()->can('approve', $consultation), 403, 'Solo el médico titular de la consulta puede aprobarla.');

        if ($consultation->is_approved) {
            return back()->with('error', 'Esta consulta ya ha sido aprobada.');
        }

        $validated = $request->validate([
            'approval_notes' => 'nullable|string|max:500',
        ]);

        $consultation->approve(auth()->id(), $validated['approval_notes'] ?? null);

        $showRoute = $this->isV2() ? 'v2.consultations.show' : 'clinical.consultations.show';

        return redirect()->route($showRoute, $consultation)
            ->with('success', 'Consulta aprobada exitosamente.');
    }

    public function reject(Consultation $consultation): RedirectResponse
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403, 'Solo Super Admin puede eliminar consultas.');

        if ($consultation->is_approved) {
            return back()->with('error', 'No puedes rechazar una consulta ya aprobada.');
        }

        // NOM-004: soft delete with audit trail
        $consultation->update([
            'deleted_reason' => 'Rechazada por: '.auth()->user()->name,
            'deleted_by_user_id' => auth()->id(),
        ]);
        $consultation->delete();

        $pendingRoute = $this->isV2() ? 'v2.consultations.pending-approval' : 'clinical.consultations.pending-approval';

        return redirect()->route($pendingRoute)
            ->with('success', 'Consulta rechazada y eliminada.');
    }

}
