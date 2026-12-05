<?php

namespace App\Http\Controllers\PatientPortal;

use App\Domain\Clinical\Services\ControlledSubstances;
use App\Domain\Clinical\Services\PrescriptionVigencyService;
use App\Domain\Clinical\Services\VitalSignsService;
use App\Domain\Scheduling\Actions\ScheduleTelemedicineAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientPortal\ScheduleTelemedicineRequest;
use App\Http\Requests\PatientPortal\UploadPatientDocumentRequest;
use App\Http\Resources\ConsultationResource;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\Patient;
use App\Models\PatientResourceApplication;
use App\Models\PatientVaccine;
use App\Models\Payment;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use App\Models\VaccineScheduleItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PatientPortalController - Portal del Paciente
 *
 * Controlador para las vistas del portal.
 * - Pacientes: Ven su propio expediente
 * - Médicos: Pueden buscar y ver el resumen de cualquier paciente
 * - Utiliza ConsultationResource que automáticamente filtra los datos sensibles (SOAP) para pacientes
 */
class PatientPortalController extends Controller
{
    /**
     * Dashboard del portal
     * - Para pacientes: Muestra su propio resumen
     * - Para médicos: Muestra buscador de pacientes con pacientes recientes
     */
    public function index(): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $isDoctor = $this->isDoctorUser($user);
        $isPatient = $user->hasRole('Paciente');

        // Si es médico, mostrar vista de búsqueda con pacientes recientes
        if ($isDoctor) {
            // Obtener pacientes con consultas recientes (últimos 7 días)
            $recentPatientsQuery = Patient::visibleTo($user);

            $recentPatients = $recentPatientsQuery
                ->whereHas('consultations', function ($query) {
                    $query->where('consulted_at', '>=', now()->subDays(7));
                })
                ->withCount('consultations')
                ->orderByDesc('updated_at')
                ->limit(10)
                ->get()
                ->map(fn ($patient) => [
                    'id' => $patient->id,
                    'public_id' => $patient->public_id,
                    'full_name' => $patient->full_name,
                    'age' => $patient->age,
                    'sex' => $patient->sex,
                    'photo_url' => $patient->photo_url,
                    'consultations_count' => $patient->consultations_count,
                    'last_visit' => $patient->consultations()->latest('consulted_at')->first()?->consulted_at?->format('Y-m-d'),
                ]);

            return Inertia::render('V2/PatientPortal/Index', [
                'isDoctor' => true,
                'recentPatients' => $recentPatients,
                'selectedPatient' => null,
                'stats' => null,
                'recent_consultations' => [],
                'vital_signs_chart' => [],
                'reference_ranges' => [],
            ]);
        }

        // Para pacientes: Mostrar su propio expediente
        if (! $isPatient) {
            abort(403, 'Acceso no autorizado');
        }

        $patient = $this->getPatientForUser($user);

        if (! $patient) {
            return Inertia::render('V2/PatientPortal/Index', [
                'isDoctor' => false,
                'selectedPatient' => null,
                // Sin expediente todavía: el portal invita a llenar "Mi historia clínica".
                'intake' => app(\App\Domain\Clinical\Services\PatientIntakeService::class)->summary(null),
                'stats' => [
                    'total_consultations' => 0,
                    'last_visit' => null,
                    'pending_lab_results' => 0,
                ],
                'recent_consultations' => [],
                'vital_signs_chart' => [],
                'reference_ranges' => [],
            ]);
        }

        return $this->renderPatientDashboard($patient, false);
    }

    /**
     * El paciente sube/cambia su foto de perfil (tomada con la cámara o del
     * carrete). Se guarda en el disco público; getPhotoUrlAttribute la sirve
     * en /storage/. Solo el propio paciente edita su foto.
     */
    public function uploadPhoto(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();
        abort_unless($user->hasRole('Paciente'), 403);
        $patient = $this->getPatientForUser($user);
        abort_if(! $patient, 404, 'Tu cuenta aún no está ligada a un expediente.');

        $request->validate([
            'photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:8192',
        ]);

        if ($patient->profile_photo_path
            && \Illuminate\Support\Facades\Storage::disk('public')->exists($patient->profile_photo_path)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($patient->profile_photo_path);
        }

        $path = $request->file('photo')->store('patient-photos', 'public');
        $patient->update(['profile_photo_path' => $path]);

        return back(); // Inertia recarga props → foto nueva en el avatar
    }

    /**
     * Ver resumen de un paciente específico (para médicos)
     */
    public function showPatientSummary(Patient $patient): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $isDoctor = $this->isDoctorUser($user);

        if (! $isDoctor) {
            abort(403, 'Solo los médicos pueden acceder a esta vista');
        }

        $this->ensureDoctorCanAccessPatient($user, $patient);

        return $this->renderPatientDashboard($patient, true);
    }

    /**
     * Renderizar el dashboard de un paciente
     */
    private function renderPatientDashboard(Patient $patient, bool $isDoctor): Response
    {
        $vitalSignsService = app(VitalSignsService::class);

        $lastConsultation = $patient->consultations()->latest('consulted_at')->first();

        $nextAppointment = \App\Models\Appointment::query()
            ->where('patient_id', $patient->id)
            ->where('start', '>=', now())
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->orderBy('start')
            // Appointment::doctor() apunta a `users` (no a `doctors`): sus
            // columnas son last_name_paternal/last_name_maternal, no
            // paternal_last_name (500 en PROD, oct-2026).
            ->with('doctor:id,name,first_name,last_name_paternal,last_name_maternal')
            ->first();

        $pendingLabResults = ConsultationFile::forPatient($patient->id)
            ->where('uploaded_by_patient', true)
            ->count();

        // Vista previa del médico (/portal/patient/{id}): recibe exactamente lo que recibe el paciente. Sin esto
        // ConsultationResource le mandaba el registro completo (con SOAP) y las pestañas del paciente no cuadraban.
        $consultationsForViewer = fn ($consultations) => $isDoctor
            ? $consultations->map(fn (Consultation $c) => (new ConsultationResource($c))->asPatient()->resolve(request()))->values()
            : ConsultationResource::collection($consultations);

        $recentConsultations = $consultationsForViewer(
            $patient->consultations()
                ->with(['prescriptions', 'studyOrders', 'diagnoses'])
                ->latest('consulted_at')
                ->limit(5)
                ->get()
        );

        $sharedResources = PatientResourceApplication::query()
            ->where('patient_id', $patient->id)
            ->with([
                'doctorResource:id,organization_id,user_id,name,description,category,content,file_id,is_active',
                'doctorResource.file:id,original_name,mime_type,path,disk,size_bytes,created_at',
                'appliedByUser:id,name',
            ])
            ->orderByDesc('applied_at')
            ->get()
            ->filter(fn (PatientResourceApplication $app) => (int) ($app->doctorResource?->organization_id ?? 0) === (int) $patient->organization_id)
            ->map(fn (PatientResourceApplication $app) => [
                'id' => $app->id,
                'applied_at' => $app->applied_at?->toIso8601String(),
                'custom_notes' => $app->custom_notes,
                'applied_by' => ['name' => $app->appliedByUser?->name],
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

        // Planes de alimentación del paciente (módulo Nutrición). El PDF se
        // sirve vía v2.portal.diet-plan.pdf con verificación de dueño.
        $dietPlans = \App\Models\NutritionPlan::query()
            ->where('patient_id', $patient->id)
            ->where('organization_id', $patient->organization_id)
            ->orderByDesc('starts_on')
            ->get(['id', 'title', 'starts_on', 'ends_on', 'target_kcal_daily', 'pdf_path'])
            ->map(fn ($plan) => [
                'id' => $plan->id,
                'title' => $plan->title ?: 'Plan de alimentación',
                'starts_on' => $plan->starts_on?->toDateString(),
                'ends_on' => $plan->ends_on?->toDateString(),
                'target_kcal_daily' => $plan->target_kcal_daily,
                'has_pdf' => (bool) $plan->pdf_path,
            ])
            ->all();

        // Cartilla de vacunación (FASE 0 multi-país): esquema oficial del país
        // del paciente + COVID transversal (INTL) y lo que el paciente ha
        // registrado. Mismo patrón que $sharedResources/$dietPlans arriba:
        // query + map a props planos para Inertia. País: región explícita >
        // idioma > MX, resuelto sobre el DUEÑO del expediente (ver
        // vaccineCountryForPatient()) — no sobre el viewer, que puede ser un
        // médico. Réplica del criterio de PatientVaccineController (API móvil).
        $vaccineCountry = $this->vaccineCountryForPatient($patient);

        $vaccineSchedule = VaccineScheduleItem::whereIn('country', [$vaccineCountry, 'INTL'])
            ->orderBy('is_covid')
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'disease' => $s->disease,
                'recommended_age' => $s->recommended_age,
                'doses' => $s->doses,
                'is_covid' => $s->is_covid,
            ])
            ->values()
            ->all();

        $patientVaccines = PatientVaccine::where('patient_id', $patient->id)
            ->orderByDesc('applied_on')
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'schedule_item_id' => $v->schedule_item_id,
                'vaccine_name' => $v->vaccine_name,
                'dose_label' => $v->dose_label,
                'applied_on' => $v->applied_on?->toDateString(),
                'manufacturer' => $v->manufacturer,
                'lot_number' => $v->lot_number,
                'is_covid' => $v->is_covid,
                'validated' => $v->validated_at !== null,
                'can_delete' => ! $isDoctor && $v->isDeletableBy(Auth::user()),
            ])
            ->values()
            ->all();

        // === Expediente completo (todos los datos accesibles al paciente) ===
        // Directriz 2026-05-14: traer absolutamente todo. El filtrado fino lo
        // decide el responsable del producto después de ver el contenido renderizado.

        $allConsultations = $consultationsForViewer(
            $patient->consultations()
                ->with(['prescriptions', 'studyOrders', 'diagnoses', 'doctor.user', 'service', 'files'])
                ->orderByDesc('consulted_at')
                ->get()
        );

        $vigencyService = app(PrescriptionVigencyService::class);

        $allPrescriptions = \App\Models\ConsultationPrescription::query()
            ->whereHas('consultation', fn ($q) => $q->where('patient_id', $patient->id))
            ->with('consultation:id,consulted_at,patient_id')
            ->orderByDesc('id')
            ->get()
            ->map(function ($p) use ($vigencyService) {
                $c = $p->consultation;
                $status = $c ? $vigencyService->statusKey($c, $p) : 'expired';
                $label = $c ? $vigencyService->vigencyLabel($c, $p) : 'Sin fecha de consulta';

                return [
                    'id' => $p->id,
                    // La columna es `medication`; `medication_name` no existe y dejaba la receta sin nombre en el portal.
                    'medication_name' => $p->medication ?: $p->medicationCatalog?->name,
                    'dosage' => $p->dosage,
                    'frequency' => $p->frequency,
                    'duration' => $p->duration,
                    // La columna de las indicaciones es `notes`; `instructions` no existe y nunca se mostraban.
                    'instructions' => $p->notes,
                    'route' => $p->route ?? null,
                    'controlled_group' => $p->controlled_group ?? null,
                    'consultation_date' => $c?->consulted_at?->format('Y-m-d'),
                    'consultation_id' => $c?->id,
                    'is_active' => $status === 'active' || $status === 'expiring_soon',
                    'is_expired' => $status === 'expired',
                    'status' => $status,
                    'vigency_label' => $label,
                    'print_url' => $c
                        ? route('v2.portal.consultation.print-prescription', $c->id)
                        : null,
                ];
            });

        $activePrescriptions = $allPrescriptions->filter(fn ($p) => $p['is_active'])->values();
        $expiredPrescriptions = $allPrescriptions->filter(fn ($p) => $p['is_expired'])->values();

        $allLabResults = $patient->clinicalResults()
            ->with('file:id,path,disk')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name ?? $r->title ?? null,
                'description' => $r->description ?? null,
                'result_text' => $r->result_text ?? null,
                'observed_at' => $r->observed_at ?? $r->created_at,
                'category' => $r->category ?? null,
                'uploaded_by_patient' => (bool) ($r->uploaded_by_patient ?? false),
                // Enlace propio del portal: el accesor `url` del modelo apunta a rutas del médico (403 al paciente)
                // o a /storage, que solo sirve el disco público. Esta ruta verifica al dueño y sirve ambos casos.
                'file_url' => ($r->file?->path || ! empty($r->legacy_filename))
                    ? route('v2.portal.results.file', $r->id)
                    : null,
            ]);

        // Imagen y bioseñales. Las columnas se leen del esquema real (radiology_uploads.studies_json,
        // radiology_reports.findings_text/impression_text/signed_at, biosignal_studies.file_type/specialty):
        // antes se pedían columnas inexistentes y todo llegaba vacío.
        $allRadiologyUploads = $patient->radiologyUploads()
            // Cargas a medias, fallidas o de prueba no son estudios del paciente.
            ->whereNotIn('status', [
                \App\Models\RadiologyUpload::STATUS_INITIATED,
                \App\Models\RadiologyUpload::STATUS_UPLOADING,
                \App\Models\RadiologyUpload::STATUS_FAILED,
                \App\Models\RadiologyUpload::STATUS_TEST_DATA_CLEANED,
            ])
            ->orderByDesc('created_at')
            ->get(['id', 'original_name', 'status', 'studies_json', 'created_at'])
            ->map(function ($u) {
                $study = collect(is_array($u->studies_json) ? $u->studies_json : [])->first(fn ($s) => is_array($s)) ?? [];
                $modalities = array_filter((array) ($study['modalities'] ?? []), 'is_string');

                // Solo texto descriptivo: nunca el enlace PACS (pacs_url/pacs_url_enc) ni rutas de archivo.
                return [
                    'id' => $u->id,
                    'study_description' => ($study['description'] ?? null) ?: $u->original_name,
                    'modality' => $modalities ? implode('/', $modalities) : null,
                    'study_date' => $study['study_date'] ?? null,
                    'created_at' => $u->created_at?->format('Y-m-d H:i'),
                    'status' => $u->status,
                ];
            });

        // Informes de radiología: SOLO los firmados por un médico (signed/amended con signed_at). Un borrador,
        // un informe en revisión o un borrador generado por IA no es parte del expediente que ve el paciente.
        $allRadiologyReports = $patient->radiologyReports()
            ->whereIn('status', ['signed', 'amended'])
            ->whereNotNull('signed_at')
            ->orderByDesc('signed_at')
            ->get(['id', 'modality', 'body_part', 'findings_text', 'impression_text', 'signed_at'])
            ->map(fn ($r) => [
                'id' => $r->id,
                'title' => trim(implode(' · ', array_filter([$r->modality, $r->body_part]))) ?: null,
                'findings' => $r->findings_text,
                'impression' => $r->impression_text,
                'reported_at' => $r->signed_at,
            ]);

        $biosignalLabels = ['ecg' => 'Electrocardiograma', 'neurologia' => 'Electroencefalograma', 'cardiologia' => 'Electrocardiograma'];
        $allBiosignals = $patient->biosignalStudies()
            ->where('status', '!=', 'failed')
            ->orderByDesc('created_at')
            // Sin processed_data (señal completa) ni ai_evaluation (borrador de IA sin validar).
            ->get(['id', 'file_type', 'specialty', 'processed_at', 'created_at'])
            ->map(fn ($s) => [
                'id' => $s->id,
                'study_type' => $biosignalLabels[$s->file_type] ?? $biosignalLabels[$s->specialty] ?? strtoupper((string) $s->file_type),
                'recorded_at' => $s->processed_at ?? $s->created_at,
            ]);

        $allAntecedents = $patient->antecedents()
            ->orderBy('antecedent_type')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'antecedent_type' => $a->antecedent_type,
                'description' => $a->description,
                'is_denied' => (bool) ($a->is_denied ?? false),
                'created_at' => $a->created_at?->format('Y-m-d'),
            ]);

        $allAllergies = $patient->allergies()
            ->orderBy('allergen')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'allergen' => $a->allergen,
                'allergy_type' => $a->allergy_type,
                'severity' => $a->severity,
                'reaction_description' => $a->reaction_description,
                'is_active' => (bool) ($a->is_active ?? true),
            ]);

        $allInsurances = $patient->insurances()
            ->orderByDesc('id')
            ->get()
            ->map(fn ($i) => [
                'id' => $i->id,
                'insurance_company' => $i->insurance_company ?? null,
                'policy_number' => $i->policy_number ?? null,
                // Columnas reales: plan_type, effective_date, expiration_date (las claves del envío no cambian).
                'plan_name' => $i->plan_type,
                'valid_from' => $i->effective_date?->toDateString(),
                'valid_until' => $i->expiration_date?->toDateString(),
                'is_active' => (bool) ($i->is_active ?? false),
            ]);

        $allDiagnoses = $patient->allDiagnoses();

        $sharedFiles = \App\Models\ConsultationFile::query()
            ->whereHas('consultation', fn ($q) => $q->where('patient_id', $patient->id))
            ->where('uploaded_by_patient', false)
            // Solo los adjuntos que el médico marcó como visibles. También para el médico: esta página es su vista
            // previa de lo que ve el paciente, y un adjunto interno listado aquí le haría creer que el paciente lo ve
            // (todos sus adjuntos siguen en la consulta y en «Documentos» del paciente).
            ->where('patient_visible', true)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'original_name' => $f->original_name ?? $f->file_name ?? null,
                'description' => $f->description ?? null,
                'category' => $f->category ?? null,
                'document_date' => $f->document_date ?? null,
                'created_at' => $f->created_at?->format('Y-m-d H:i'),
            ]);

        // KPIs accionables para el dashboard del paciente.
        $lastVitals = $patient->consultations()
            ->whereNotNull('consulted_at')
            ->orderByDesc('consulted_at')
            ->limit(5)
            ->get(['id', 'consulted_at', 'bp_systolic', 'bp_diastolic', 'glucose_mg_dl', 'oxygen_saturation', 'pulse', 'weight_kg', 'bmi', 'temperature_c']);

        $latestNonNull = function (string $field) use ($lastVitals) {
            foreach ($lastVitals as $c) {
                if ($c->{$field} !== null && $c->{$field} !== '') {
                    return ['value' => (float) $c->{$field}, 'date' => $c->consulted_at?->format('Y-m-d')];
                }
            }
            return null;
        };

        // Series de signos: consultas + patient_anthropometrics (VitalSeriesMerger). Peso e IMC del resumen salen de
        // aquí para tomar la medición más reciente aunque se haya capturado fuera de la consulta (Dietas, Nutrición).
        $vitalSignsChart = $vitalSignsService->getChartData($patient);
        $latestOfSeries = function (string $key) use ($vitalSignsChart): ?array {
            $p = \App\Domain\Clinical\Services\VitalSeriesMerger::latest($vitalSignsChart[$key] ?? []);

            return $p ? ['value' => (float) $p['value'], 'date' => $p['date']] : null;
        };

        $healthSnapshot = [
            'bp_systolic' => $latestNonNull('bp_systolic'),
            'bp_diastolic' => $latestNonNull('bp_diastolic'),
            'glucose' => $latestNonNull('glucose_mg_dl'),
            'oxygen' => $latestNonNull('oxygen_saturation'),
            'pulse' => $latestNonNull('pulse'),
            'weight' => $latestOfSeries('weight'),
            'bmi' => $latestOfSeries('bmi'),
            'temperature' => $latestNonNull('temperature_c'),
        ];

        $daysSinceLastVisit = $lastConsultation?->consulted_at
            ? (int) floor($lastConsultation->consulted_at->diffInDays(now(), false))
            : null;

        $nextAppointmentPayload = $nextAppointment ? [
            'id' => $nextAppointment->id,
            'start' => $nextAppointment->start?->toIso8601String(),
            'doctor_name' => $nextAppointment->doctor
                ? (trim(($nextAppointment->doctor->first_name ?? '').' '.($nextAppointment->doctor->last_name_paternal ?? ''))
                    ?: $nextAppointment->doctor->name)
                : null,
            'days_until' => $nextAppointment->start
                ? (int) ceil(now()->diffInHours($nextAppointment->start, false) / 24)
                : null,
        ] : null;

        return Inertia::render('V2/PatientPortal/Index', [
            'isDoctor' => $isDoctor,
            // Avance del cuestionario de entrada (solo vista del paciente).
            'intake' => $isDoctor ? null : app(\App\Domain\Clinical\Services\PatientIntakeService::class)->summary($patient),
            'selectedPatient' => [
                'id' => $patient->id,
                'public_id' => $patient->public_id,
                'full_name' => $patient->full_name,
                'first_name' => $patient->first_name,
                'paternal_last_name' => $patient->paternal_last_name,
                'maternal_last_name' => $patient->maternal_last_name,
                'age' => $patient->age,
                'sex' => $patient->sex,
                'blood_type' => $patient->blood_type,
                'photo_url' => $patient->photo_url,
                'email' => $patient->email,
                'mobile_phone' => $patient->mobile_phone,
                'curp' => $patient->curp,
                'birth_date' => $patient->birth_date?->format('Y-m-d'),
                'allergies' => $patient->activeAllergies()->get(['allergen', 'allergy_type', 'severity']),
            ],
            'recentPatients' => [],
            'shared_resources' => $sharedResources,
            'diet_plans' => $dietPlans,
            'vaccine_country' => $vaccineCountry,
            'vaccine_schedule' => $vaccineSchedule,
            'patient_vaccines' => $patientVaccines,
            'kpis' => [
                'next_appointment' => $nextAppointmentPayload,
                'last_visit' => $lastConsultation ? [
                    'date' => $lastConsultation->consulted_at?->format('Y-m-d'),
                    'days_ago' => $daysSinceLastVisit,
                    'doctor_name' => $lastConsultation->doctor
                        ? trim(($lastConsultation->doctor->first_name ?? '').' '.($lastConsultation->doctor->paternal_last_name ?? ''))
                        : null,
                ] : null,
                'active_prescriptions_count' => $activePrescriptions->count(),
                'expiring_soon_count' => $activePrescriptions->where('status', 'expiring_soon')->count(),
                'health_snapshot' => $healthSnapshot,
            ],
            'stats' => [
                'total_consultations' => $patient->consultations()->count(),
                'last_visit' => $lastConsultation?->consulted_at?->format('Y-m-d'),
                'pending_lab_results' => $pendingLabResults,
            ],
            'recent_consultations' => $recentConsultations,
            'vital_signs_chart' => $vitalSignsChart,
            'reference_ranges' => $vitalSignsService->getReferenceRanges($patient),
            'expediente' => [
                'consultations' => $allConsultations,
                'prescriptions' => $allPrescriptions,
                'active_prescriptions' => $activePrescriptions,
                'expired_prescriptions' => $expiredPrescriptions,
                'lab_results' => $allLabResults,
                'radiology_uploads' => $allRadiologyUploads,
                'radiology_reports' => $allRadiologyReports,
                'biosignals' => $allBiosignals,
                'antecedents' => $allAntecedents,
                'allergies' => $allAllergies,
                'insurances' => $allInsurances,
                'diagnoses' => $allDiagnoses,
                'shared_files' => $sharedFiles,
            ],
        ]);
    }

    /**
     * Buscar pacientes (API para médicos)
     */
    public function searchPatients(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $isDoctor = $this->isDoctorUser($user);

        if (! $isDoctor) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        $query = trim((string) $request->get('query', ''));

        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $orgId = (int) ($user->current_organization_id ?? 0);

        // Meilisearch primero, fallback a searchTokens (LIKE) si Meilisearch falla.
        try {
            $candidateIds = Patient::search($query)
                ->where('organization_id', $orgId)
                ->take(45)
                ->keys()
                ->all();

            $rawPatients = Patient::query()
                ->whereIn('id', $candidateIds)
                ->visibleTo($user)
                ->limit(15)
                ->get()
                ->sortBy(fn ($p) => array_search($p->id, $candidateIds))
                ->values();

            // Mismo complemento que DashboardController::searchPatients: el top-N
            // de Meili puede no traer pacientes de este médico (filtro de
            // visibilidad va después) o el índice puede ir atrasado. Si quedó
            // corto, completar con LIKE + visibleTo.
            if ($rawPatients->count() < 15) {
                $extra = Patient::visibleTo($user)
                    ->searchTokens($query)
                    ->whereNotIn('patients.id', $rawPatients->pluck('id'))
                    ->limit(15 - $rawPatients->count())
                    ->get();
                $rawPatients = $rawPatients->concat($extra)->values();
            }
        } catch (\Throwable $e) {
            \Log::warning('Meilisearch fallback to LIKE (PatientPortal)', ['error' => $e->getMessage()]);
            $rawPatients = Patient::visibleTo($user)
                ->searchTokens($query)
                ->limit(15)
                ->get();
        }

        $patients = $rawPatients->map(fn ($patient) => [
            'id' => $patient->id,
            'public_id' => $patient->public_id,
            'full_name' => $patient->full_name,
            'age' => $patient->age,
            'sex' => $patient->sex,
            'photo_url' => $patient->photo_url,
            'curp' => $patient->curp,
        ]);

        return response()->json($patients);
    }

    /**
     * Historial médico del paciente
     */
    public function history(Request $request): Response
    {
        $user = Auth::user();
        $isPatient = $user->hasRole('Paciente');

        if (! $isPatient) {
            abort(403, 'Acceso solo para pacientes');
        }

        $patient = $this->getPatientForUser($user);

        if (! $patient) {
            return Inertia::render('V2/PatientPortal/History', [
                'consultations' => [],
                'pagination' => [],
            ]);
        }

        return $this->renderHistoryForPatient($patient, false);
    }

    /**
     * Historial de un paciente específico (para médicos)
     */
    public function patientHistory(Patient $patient): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $isDoctor = $this->isDoctorUser($user);

        if (! $isDoctor) {
            abort(403, 'Solo los médicos pueden acceder a esta vista');
        }

        $this->ensureDoctorCanAccessPatient($user, $patient);

        return $this->renderHistoryForPatient($patient, true);
    }

    /**
     * Renderizar historial de un paciente
     */
    private function renderHistoryForPatient(Patient $patient, bool $isDoctor): Response
    {
        $consultations = $patient->consultations()
            ->with(['prescriptions', 'studyOrders', 'diagnoses', 'files'])
            ->latest('consulted_at')
            ->paginate(10);

        $consultations->getCollection()->transform(function ($consultation) use ($isDoctor) {
            return (new ConsultationResource($consultation))->asPatient(! $isDoctor)->toArray(request());
        });

        return Inertia::render('V2/PatientPortal/History', [
            'patient' => ['id' => $patient->id, 'full_name' => $patient->full_name],
            'isDoctor' => $isDoctor,
            'consultations' => $consultations->items(),
            'pagination' => [
                'current_page' => $consultations->currentPage(),
                'last_page' => $consultations->lastPage(),
                'per_page' => $consultations->perPage(),
                'total' => $consultations->total(),
            ],
        ]);
    }

    /**
     * Ver detalle de una consulta específica.
     *
     * Directriz 2026-05-14 (superseded): se mostraba al paciente el modelo
     * crudo "hasta que se decidiera el filtrado".
     * Decisión 2026-07-04 (M-006, opción a): cuando el viewer es paciente el
     * payload se filtra server-side con ConsultationResource — el paciente NO
     * recibe subjective/objective/assessment/plan, patient.medical_notes ni
     * nota quirúrgica. Mismo patrón que renderHistoryForPatient().
     */
    public function showConsultation(Consultation $consultation): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $isDoctor = $this->isDoctorUser($user);
        $isPatient = $user->hasRole('Paciente');

        if ($isPatient) {
            $patient = $this->getPatientForUser($user);
            if (! $patient || $consultation->patient_id !== $patient->id) {
                abort(403, 'No tienes acceso a esta consulta');
            }
        } elseif ($isDoctor) {
            $consultationPatient = $consultation->patient()->first();
            if (! $consultationPatient || ! $this->doctorCanAccessPatient($user, $consultationPatient)) {
                abort(403, 'No tienes acceso a esta consulta');
            }
        } else {
            abort(403, 'No tienes acceso a esta consulta');
        }

        // Cargar las mismas relaciones que carga la vista del médico
        // (ConsultationController::show) para que V2/Consultations/Show.vue
        // tenga el bundle completo.
        $consultation->load([
            'patient:id,public_id,first_name,paternal_last_name,maternal_last_name,sex,birth_date,blood_type,mobile_phone,email,medical_notes,profile_photo_path',
            'patient.antecedents',
            // user_id + doctor.user: ConsultationResource arma el nombre del médico con doctor->user->name.
            'doctor:id,user_id,first_name,paternal_last_name,maternal_last_name',
            'doctor.user:id,name',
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
        ]);

        $allPatientImages = $consultation->patient ? $consultation->patient->clinicalImages : collect([]);
        $historicalDiagnoses = $consultation->patient ? $consultation->patient->allDiagnoses() : [];

        // El filtrado de DATOS para paciente es server-side vía
        // ConsultationResource (nunca viaja SOAP/medical_notes/surgicalNote).
        $consultationPayload = $isPatient
            ? (new ConsultationResource($consultation))->asPatient()->toArray(request())
            : $consultation;

        // PACIENTE: vista propia en tema A, sin el detalle clínico del médico
        // (decisión de producto 2026-07-24 "quita los detalles de la consulta").
        // Muestra lo que le sirve: médico, diagnósticos, signos vitales de la
        // consulta, medicamentos indicados y estudios solicitados.
        // MÉDICO: conserva V2/Consultations/Show (vista clínica completa).
        if ($isPatient) {
            return Inertia::render('V2/PatientPortal/ConsultationDetail', [
                'consultation' => $consultationPayload,
            ]);
        }

        return Inertia::render('V2/Consultations/Show', [
            'consultation' => $consultationPayload,
            'historicalDiagnoses' => $historicalDiagnoses,
            'insuranceReportTemplates' => [],
            'prescriptionTemplates' => [],
            'studyOrderTemplates' => [],
            'allPatientImages' => $allPatientImages,
            'diets_enabled' => false,
            'dermatomes_enabled' => false,
            'viewerRole' => $isPatient ? 'patient' : 'doctor',
        ]);
    }

    /**
     * Idioma/región del PACIENTE — los pacientes no tienen acceso a la
     * Configuración del consultorio (revisión de producto 2026-07-13): el globo
     * del header usa este endpoint. Solo toca SU usuario, jamás la org.
     */
    public function updateLocale(\Illuminate\Http\Request $request)
    {
        $user = Auth::user();
        abort_unless($user->hasRole('Paciente'), 403);

        $validated = $request->validate([
            'preferred_language' => 'required|string|in:es,en,fr,ja,ko',
            'preferred_region' => 'nullable|string|in:MX,US,CA,JP,KR',
        ]);

        $user->update(array_filter([
            'preferred_language' => $validated['preferred_language'],
            'preferred_region' => $validated['preferred_region'] ?? null,
        ]));

        return back();
    }

    /**
     * PDF del plan de alimentación — versión PACIENTE: solo su propio plan,
     * y solo el PDF ya generado (URL firmada de GCS). La generación pesada
     * (Browsershot) es exclusiva del lado médico.
     */
    public function dietPlanPdf(\App\Models\NutritionPlan $plan)
    {
        $user = Auth::user();
        abort_unless($user->hasRole('Paciente'), 403);

        $patient = $this->getPatientForUser($user);
        abort_if(! $patient || (int) $plan->patient_id !== (int) $patient->id, 403);

        if ($plan->pdf_path && \Storage::disk('gcs')->exists($plan->pdf_path)) {
            try {
                return redirect(\Storage::disk('gcs')->temporaryUrl($plan->pdf_path, now()->addMinutes(30)));
            } catch (\Throwable $e) {
                \Log::error('Portal: firma de PDF de plan falló', ['plan_id' => $plan->id, 'error' => $e->getMessage()]);
            }
        }

        abort(404, 'El PDF de tu plan aún no está disponible. Pídelo en tu próxima consulta.');
    }

    /**
     * Citas del paciente actual
     */
    public function appointments(): Response
    {
        $user = Auth::user();

        if (! $user->hasRole('Paciente')) {
            abort(403, 'Acceso solo para pacientes');
        }

        $patient = $this->getPatientForUser($user);
        if (! $patient) {
            return Inertia::render('V2/PatientPortal/Appointments', [
                'appointments' => [],
                'isDoctor' => false,
            ]);
        }

        return $this->renderAppointmentsForPatient($patient, false);
    }

    /**
     * Citas de un paciente específico (para médicos)
     */
    public function patientAppointments(Patient $patient): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $isDoctor = $this->isDoctorUser($user);

        if (! $isDoctor) {
            abort(403, 'Solo los médicos pueden acceder a esta vista');
        }

        $this->ensureDoctorCanAccessPatient($user, $patient);

        return $this->renderAppointmentsForPatient($patient, true);
    }

    /**
     * Renderizar citas de un paciente
     */
    private function renderAppointmentsForPatient(Patient $patient, bool $isDoctor): Response
    {
        $appointments = $patient->appointments()
            // Appointment::doctor() ya devuelve el User (alias de user()); 'doctor.user' tronaba con 500.
            ->with(['doctor'])
            ->where('start', '>=', now()->subMonths(3))
            ->orderBy('start', 'asc')
            ->get()
            ->map(function ($apt) {
                return [
                    'id' => $apt->id,
                    'title' => $apt->title ?? 'Cita Médica',
                    'start' => $apt->start,
                    'end' => $apt->end,
                    'status' => $apt->status,
                    'doctor_name' => $apt->doctor?->name ?? 'Médico',
                    'location' => $apt->location ?? 'Consultorio',
                    'meet_link' => $apt->meet_link,
                    'telemedicine_status' => $apt->telemedicine_status,
                ];
            });

        return Inertia::render('V2/PatientPortal/Appointments', [
            'patient' => ['id' => $patient->id, 'full_name' => $patient->full_name],
            'appointments' => $appointments,
            'isDoctor' => $isDoctor,
        ]);
    }

    /**
     * Mis documentos (Recetas, resultados, etc.)
     */
    public function documents(): Response
    {
        $user = Auth::user();

        if (! $user->hasRole('Paciente')) {
            abort(403, 'Acceso solo para pacientes');
        }

        $patient = $this->getPatientForUser($user);

        if (! $patient) {
            return Inertia::render('V2/PatientPortal/Documents', [
                'documents' => [],
                'isDoctor' => false,
            ]);
        }

        return $this->renderDocumentsForPatient($patient, false);
    }

    /**
     * Documentos de un paciente específico (para médicos)
     */
    public function patientDocuments(Patient $patient): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $isDoctor = $this->isDoctorUser($user);

        if (! $isDoctor) {
            abort(403, 'Solo los médicos pueden acceder a esta vista');
        }

        $this->ensureDoctorCanAccessPatient($user, $patient);

        return $this->renderDocumentsForPatient($patient, true);
    }

    /**
     * Renderizar documentos de un paciente
     */
    private function renderDocumentsForPatient(Patient $patient, bool $isDoctor): Response
    {
        $documents = ConsultationFile::forPatient($patient->id)
            // Paciente: solo lo que él subió y los adjuntos que el médico marcó como visibles. La misma regla la
            // aplica /storage (ProtectedStorageController), así que la URL de un adjunto interno tampoco abre.
            ->when(! $isDoctor, fn ($q) => $q->visibleToPatient())
            ->with('consultation')
            ->latest()
            ->get()
            ->map(function ($file) {
                return [
                    'id' => $file->id,
                    'file_name' => $file->file_name,
                    'file_type' => $file->file_type,
                    'category' => $file->category,
                    'url' => $file->url,
                    'uploaded_by_patient' => $file->uploaded_by_patient,
                    'consultation_date' => $file->consultation?->consulted_at?->format('Y-m-d'),
                    'description' => $file->description,
                    'created_at' => $file->created_at?->format('Y-m-d H:i:s'),
                ];
            });

        return Inertia::render('V2/PatientPortal/Documents', [
            'patient' => ['id' => $patient->id, 'full_name' => $patient->full_name],
            'documents' => $documents,
            'isDoctor' => $isDoctor,
        ]);
    }

    /**
     * Subir resultado de laboratorio/estudio
     */
    public function uploadDocument(UploadPatientDocumentRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $patient = $this->getPatientForUser(auth()->user());
        abort_unless($patient, 404, 'Tu cuenta aún no está ligada a un expediente.');

        // La consulta es opcional (antes era obligatoria y el formulario no la pedía: la subida fallaba siempre).
        // Sin consulta, el archivo queda ligado al expediente por patient_id.
        $consultation = null;
        if (! empty($validated['consultation_id'])) {
            $consultation = Consultation::findOrFail($validated['consultation_id']);
            abort_unless((int) $consultation->patient_id === (int) $patient->id, 403, 'No puedes subir archivos a esta consulta');
        }
        abort_unless(ConsultationFile::isValidPatientCategory($validated['category']), 403, 'Categoría no válida');

        $file = $request->file('file');
        $path = $file->store('patient-uploads/'.$patient->id, 'public');

        ConsultationFile::create([
            'consultation_id' => $consultation?->id,
            'patient_id' => $patient->id,
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'file_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'uploaded_by_user_id' => auth()->id(),
            'category' => $validated['category'],
            'uploaded_by_patient' => true,
            'description' => $validated['description'] ?? null,
            'document_date' => $validated['document_date'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Archivo subido correctamente');
    }

    /**
     * El paciente registra una vacuna aplicada desde el portal WEB (capa
     * reportada; el médico la valida). Mismo modelo que consume la app vía
     * PatientVaccineController::store (routes/api.php) — paridad web/app,
     * FASE 0 vacunas multi-país.
     */
    public function vaccineStore(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->hasRole('Paciente'), 403, 'Acceso solo para pacientes');

        $patient = $this->getPatientForUser($user);
        abort_if(! $patient, 404, 'Tu cuenta aún no está ligada a un expediente.');

        $validated = $request->validate([
            'schedule_item_id' => 'nullable|integer|exists:vaccine_schedule_items,id',
            'vaccine_name' => 'required|string|max:120',
            'dose_label' => 'nullable|string|max:60',
            'applied_on' => 'nullable|date',
            'manufacturer' => 'nullable|string|max:80',
            'lot_number' => 'nullable|string|max:60',
            'is_covid' => 'boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $vacuna = PatientVaccine::create(array_merge($validated, [
            'patient_id' => $patient->id,
            'user_id' => $user->id,
            'country' => $this->vaccineCountryForPatient($patient),
        ]));
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('patient_vaccine.created', $vacuna, $request, ['paciente_id' => (int) $patient->id, 'via' => 'portal']);

        return redirect()->back()->with('success', 'Vacuna registrada correctamente');
    }

    /**
     * Borra una vacuna auto-reportada por el paciente: solo las que él mismo registró y que el médico aún no
     * valida. Una vacuna validada ya es parte del expediente y el paciente no la puede quitar.
     */
    public function vaccineDestroy(Request $request, int $vaccine): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->hasRole('Paciente'), 403, 'Acceso solo para pacientes');

        $patient = $this->getPatientForUser($user);
        abort_if(! $patient, 404);

        // 404 si no es de su expediente (no se revela que existe); 403 si no la registró él o ya la validó el médico.
        $record = PatientVaccine::where('patient_id', $patient->id)->where('id', $vaccine)->firstOrFail();
        abort_unless($record->isDeletableBy($user), 403, 'Esta vacuna ya fue validada por tu médico o no la registraste tú; no se puede borrar desde el portal.');

        $record->delete();
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('patient_vaccine.deleted', $record, $request, ['paciente_id' => (int) $patient->id, 'via' => 'portal']);

        return redirect()->back()->with('success', 'Vacuna eliminada');
    }

    /**
     * Generar enlace temporal para compartir expediente
     */
    public function generateSignedUrl(): JsonResponse
    {
        $user = Auth::user();
        if (! $user->hasRole('Paciente')) {
            abort(403, 'Acceso solo para pacientes');
        }

        $patient = $this->getPatientForUser($user);
        if (! $patient) {
            abort(404, 'Paciente no encontrado');
        }

        // URL firmada válida por 24 horas + token propio del enlace (revocable y con contador de vistas, P1-2)
        $token = \Illuminate\Support\Str::random(48);
        $expiresAt = now()->addHours(\App\Models\PatientSummaryLink::HOURS);
        $link = \App\Models\PatientSummaryLink::create([
            'patient_id' => $patient->id,
            'created_by_user_id' => $user->id,
            'token_hash' => \App\Models\PatientSummaryLink::hashToken($token),
            'expires_at' => $expiresAt,
        ]);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'portal.shared.summary',
            $expiresAt,
            ['patient' => $patient->public_id, 'k' => $token]
        );

        return response()->json([
            'url' => $url,
            'expires_at' => $expiresAt->toIso8601String(),
            'link_id' => $link->id,
        ]);
    }

    /**
     * El paciente revoca un enlace de resumen (o todos los vigentes si no indica cuál).
     */
    public function revokeSummaryLinks(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->hasRole('Paciente')) {
            abort(403, 'Acceso solo para pacientes');
        }
        $patient = $this->getPatientForUser($user);
        if (! $patient) {
            abort(404, 'Paciente no encontrado');
        }

        $query = \App\Models\PatientSummaryLink::where('patient_id', $patient->id)->whereNull('revoked_at');
        if ($request->filled('link_id')) {
            $query->whereKey((int) $request->input('link_id'));
        }
        $revoked = $query->update(['revoked_at' => now()]);

        return response()->json(['revoked' => $revoked]);
    }

    /**
     * Vista compartida (Sólo lectura, SIN Auth, pero con firma válida)
     */
    public function sharedSummary(Request $request, string $publicId): Response
    {
        $patient = Patient::where('public_id', $publicId)->firstOrFail();

        // P1-2: el enlace tiene que existir, no estar revocado ni vencido; cada apertura queda contada.
        $link = \App\Models\PatientSummaryLink::where('patient_id', $patient->id)
            ->where('token_hash', \App\Models\PatientSummaryLink::hashToken((string) $request->query('k', '')))
            ->first();
        if (! $link || ! $link->isUsable()) {
            abort(410, 'Este enlace ya no es válido. Pide al paciente que genere uno nuevo.');
        }
        $link->forceFill([
            'view_count' => $link->view_count + 1,
            'last_viewed_at' => now(),
            'last_viewed_ip' => $request->ip(),
        ])->save();
        \Illuminate\Support\Facades\Log::info('Resumen compartido abierto', ['patient_id' => $patient->id, 'link_id' => $link->id]);

        $patientData = [
            'full_name' => $patient->full_name,
            'age' => $patient->age,
            'sex' => $patient->sex,
            'blood_type' => $patient->blood_type,
            'allergies' => $patient->activeAllergies()->get(['allergen', 'allergy_type', 'severity']),
        ];

        // Historial de diagnósticos
        $diagnoses = $patient->allDiagnoses();

        // Últimos signos vitales
        $lastConsultation = $patient->consultations()
            ->whereNotNull('consulted_at')
            ->latest('consulted_at')
            ->first();

        $vitalSigns = $lastConsultation ? [
            'date' => $lastConsultation->consulted_at->format('Y-m-d'),
            'weight_kg' => $lastConsultation->weight_kg,
            'height_m' => $lastConsultation->height_m,
            'bmi' => $lastConsultation->bmi,
            'glucose_mg_dl' => $lastConsultation->glucose_mg_dl,
            'bp' => $lastConsultation->bp_systolic.'/'.$lastConsultation->bp_diastolic,
            'temperature_c' => $lastConsultation->temperature_c,
            'pulse' => $lastConsultation->pulse,
        ] : null;

        // Tratamientos activos recientes
        $activeMedications = \App\Models\ConsultationPrescription::whereHas('consultation', function ($q) use ($patient) {
            $q->where('patient_id', $patient->id)
                ->where('consulted_at', '>=', now()->subMonths(3));
        })
            ->latest()
            ->get(['medication as medication_name', 'dosage', 'frequency', 'duration', 'notes as instructions'])
            ->unique('medication_name')
            ->take(10)
            ->values();

        return Inertia::render('V2/PatientPortal/SharedSummary', [
            'patient' => $patientData,
            'diagnoses' => $diagnoses,
            'vital_signs' => $vitalSigns,
            'medications' => $activeMedications,
        ]);
    }

    /**
     * País del paciente para la cartilla de vacunación: región explícita >
     * idioma > MX. Resuelto sobre las preferencias del USUARIO dueño del
     * expediente (patient.user) — no sobre request()->user(), que en la
     * vista de médico es el médico, no el paciente. Réplica del criterio de
     * PatientVaccineController::countryFor() (API móvil, FASE 0 vacunas).
     */
    private function vaccineCountryForPatient(Patient $patient): string
    {
        $owner = $patient->user;
        $region = strtoupper((string) ($owner?->preferred_region ?? ''));
        if (in_array($region, ['MX', 'US', 'CA', 'JP', 'KR'], true)) {
            return $region;
        }

        return match ((string) ($owner?->preferred_language ?? 'es')) {
            'ko' => 'KR', 'ja' => 'JP', 'en' => 'US', default => 'MX',
        };
    }

    /**
     * Obtener el paciente asociado al usuario.
     *
     * Estrategia:
     * 1) FK directa patients.user_id (vía primaryPatientRecord, prioriza org actual).
     * 2) Fallback histórico por email exacto.
     * 3) Fallback por CURP cuando el email es técnico @patient.exclie.invalid.
     *
     * El fallback queda hasta que portal:backfill-patient-user-id haya
     * poblado todos los registros legacy.
     */
    private function getPatientForUser($user): ?Patient
    {
        $orgId = $user->current_organization_id ?? null;
        $patient = $user->primaryPatientRecord($orgId);

        if ($patient) {
            return $patient;
        }

        // Cuenta self-service: su expediente es solo el ligado por user_id. Nunca
        // adivinar por correo (el correo de un alta con contraseña no está
        // verificado y podría coincidir con el expediente de otra persona).
        if ($user->account_type === User::ACCOUNT_PATIENT) {
            return $user->primaryPatientRecord();
        }

        $patient = Patient::where('email', $user->email)->first();

        if (! $patient && str_contains($user->email, '@patient.exclie.invalid')) {
            $curp = strtoupper(explode('@', $user->email)[0]);
            $patient = Patient::where('curp', $curp)->first();
        }

        return $patient;
    }

    /**
     * Agendar cita de telemedicina para un paciente (solo médicos)
     */
    public function scheduleTelemedicine(ScheduleTelemedicineRequest $request, ScheduleTelemedicineAction $action): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $patient = Patient::findOrFail($request->validated('patient_id'));
        $this->ensureDoctorCanAccessPatient($user, $patient);

        $result = $action->execute(
            $patient,
            $user,
            $request->validated('date'),
            $request->validated('time'),
            $request->validated('notes')
        );

        $appointment = $result['appointment'];

        return response()->json([
            'success' => true,
            'appointment_id' => $appointment->id,
            'meet_link' => $result['meet_link'],
            'message' => 'Cita de telemedicina agendada correctamente',
            'appointment' => [
                'id' => $appointment->id,
                'start' => $appointment->start->toIso8601String(),
                'end' => $appointment->end->toIso8601String(),
                'patient_name' => $appointment->patient_name,
            ],
        ]);
    }

    private function isDoctorUser(User $user): bool
    {
        // Paciente es exclusivo para fines del portal: aunque el user tenga
        // rol Médico (caso médico que se atiende a sí mismo o legacy del
        // cleanup 2026-04-29), si tiene rol Paciente debe ver vista de
        // paciente. El usuario puede acceder a su UI de médico desde
        // /v2/dashboard.
        if ($user->hasRole('Paciente')) {
            return false;
        }

        return $user->hasRole(['Médico', 'Medico', 'admin', 'Administrador', 'Super Admin']);
    }

    private function canViewAllPatients(User $user): bool
    {
        return $user->hasRole(['admin', 'Administrador', 'Super Admin']);
    }

    private function currentOrganizationId(User $user): int
    {
        return (int) ($user->current_organization_id ?? 0);
    }

    private function applyDoctorPatientVisibilityScope(Builder $query, User $user): void
    {
        $orgId = $this->currentOrganizationId($user);
        if ($orgId > 0) {
            $query->where('organization_id', $orgId);
        }

        if ($this->canViewAllPatients($user)) {
            return;
        }

        $userId = (int) $user->id;
        $query->where(function (Builder $innerQuery) use ($userId) {
            $innerQuery->where('created_by_user_id', $userId)
                ->orWhereHas('doctors', function (Builder $doctorQuery) use ($userId) {
                    $doctorQuery->where('users.id', $userId);
                });
        });
    }

    private function doctorCanAccessPatient(User $user, Patient $patient): bool
    {
        $orgId = $this->currentOrganizationId($user);
        if ($orgId > 0 && (int) $patient->organization_id !== $orgId) {
            return false;
        }

        if ($this->canViewAllPatients($user)) {
            return true;
        }

        if ((int) ($patient->created_by_user_id ?? 0) === (int) $user->id) {
            return true;
        }

        return $patient->doctors()
            ->where('users.id', $user->id)
            ->exists();
    }

    private function ensureDoctorCanAccessPatient(User $user, Patient $patient): void
    {
        if (! $this->doctorCanAccessPatient($user, $patient)) {
            abort(403, 'No tienes acceso a este paciente');
        }
    }

    /**
     * Imprimir receta de una consulta para el paciente.
     *
     * Vigentes: PDF normal (válido en farmacia).
     * Vencidas: PDF con marca de agua "VENCIDA — SOLO REFERENCIA" para que el
     *           paciente la use como guía personal de medicamentos (caso geriátrico).
     */
    public function printPrescription(Consultation $consultation, Request $request, PrescriptionVigencyService $vigency)
    {
        /** @var User $user */
        $user = Auth::user();

        // Verificación de propiedad
        if ($user->hasRole('Paciente')) {
            $patient = $this->getPatientForUser($user);
            if (! $patient || (int) $consultation->patient_id !== (int) $patient->id) {
                abort(403, 'No tienes acceso a esta receta');
            }
        } else {
            abort(403, 'Endpoint solo para pacientes');
        }

        $consultation->load([
            'patient:id,first_name,paternal_last_name,maternal_last_name,sex,birth_date',
            'doctor:id,user_id,first_name,paternal_last_name,maternal_last_name,professional_license,specialty,logo_path,signature_path,institution',
            'doctor.user',
            'diagnoses',
            'prescriptions',
        ]);

        if (! $consultation->prescriptions || $consultation->prescriptions->isEmpty()) {
            abort(404, 'Esta consulta no tiene receta');
        }

        // El doctor "auth" para el PDF es el médico ORIGINAL de la consulta
        // (no el paciente autenticado). Usamos doctor.user para template y firma.
        $doctorUserId = $consultation->doctor?->user_id;
        $authDoctor = $doctorUserId ? User::find($doctorUserId) : null;

        // Template activa del médico original
        $template = $doctorUserId
            ? PrescriptionTemplate::getActiveForUser($doctorUserId, 'prescription')
            : null;

        // Agrupar por grupo COFEPRIS (replica lógica del médico)
        $prescriptionGroups = $this->groupPrescriptionsByCofeprisGroup($consultation->prescriptions, $authDoctor?->professional_license);

        // ¿Hay alguna receta vencida en esta consulta?
        $hasExpired = $consultation->prescriptions->contains(
            fn ($p) => $vigency->isPrescriptionExpired($consultation, $p)
        );

        $watermark = $hasExpired
            ? 'VENCIDA — SOLO REFERENCIA, NO VÁLIDA EN FARMACIA'
            : null;

        $age = $consultation->patient?->age;

        if ($template && $authDoctor) {
            $pdf = Pdf::loadView('clinical.pdf.prescription_template', [
                'consultation' => $consultation,
                'patient' => $consultation->patient,
                'doctor' => $authDoctor,
                'age' => $age,
                'template' => $template,
                'withBackground' => true,
                'prescriptionGroups' => $prescriptionGroups,
                'watermark' => $watermark,
            ]);
        } else {
            $pdf = Pdf::loadView('clinical.pdf.prescription', [
                'consultation' => $consultation,
                'patient' => $consultation->patient,
                'doctor' => $authDoctor,
                'consultationDoctor' => $consultation->doctor,
                'age' => $age,
                'prescriptionGroups' => $prescriptionGroups,
                'watermark' => $watermark,
            ]);
        }

        return $pdf->stream('receta-'.$consultation->id.'.pdf');
    }

    /**
     * Group prescriptions by COFEPRIS controlled_group.
     * (Replica de ConsultationController para uso del portal.)
     */
    private function groupPrescriptionsByCofeprisGroup($prescriptions, ?string $professionalLicense = null): array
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
                    // Mismo aviso que imprime el médico (tramadol y demás sustancias del DOF 15-ene-2026).
                    'aviso_control' => ControlledSubstances::printNotice($g, $items, $professionalLicense),
                ];
            }
        }

        return $buckets;
    }
}
