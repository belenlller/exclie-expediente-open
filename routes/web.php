<?php

use App\Http\Controllers\Admin\ReceiptController;
use App\Http\Controllers\Admin\ReportsController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Api\FieldHistoryController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\OnboardingController;
use App\Http\Controllers\Catalog\MxPostalCodeController;
use App\Http\Controllers\Catalog\MxStateController;
use App\Http\Controllers\Clinical\AppointmentController;
use App\Http\Controllers\Clinical\AppointmentTypeController;
use App\Http\Controllers\Clinical\ClinicalPhotoController;
use App\Http\Controllers\Clinical\ClinicalResultController;
use App\Http\Controllers\Clinical\ConsultationController;
use App\Http\Controllers\Clinical\DoctorController;
use App\Http\Controllers\Clinical\DoctorResourceController;
use App\Http\Controllers\Clinical\InsuranceFormController;
use App\Http\Controllers\Clinical\MedicalCatalogController;
use App\Http\Controllers\Clinical\MedicalTemplateController;
use App\Http\Controllers\Clinical\VaccineCatalogController;
use App\Http\Controllers\Clinical\PatientAntecedentController;
use App\Http\Controllers\Clinical\PatientConsultationController;
use App\Http\Controllers\Clinical\PatientController;
use App\Http\Controllers\Clinical\PatientInsuranceController;
use App\Http\Controllers\Clinical\TaxProfileController;
use App\Http\Controllers\Clinical\VirtualDoctorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PrescriptionTemplateController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StoredFileController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Onboarding Routes (Profile Setup)
|--------------------------------------------------------------------------
*/
// Archivos de storage/app/public con sesión y autorización por paciente. Sustituye al enlace
// simbólico public/storage, que los servía sin sesión (P0 2026-11-02). auth:sanctum acepta la sesión
// web del EMR/portal y el token de la app del paciente.
Route::get('/storage/{path}', [\App\Http\Controllers\ProtectedStorageController::class, 'show'])
    ->where('path', '.+')->middleware('auth:sanctum')->name('storage.protected');

Route::middleware(['auth'])->group(function () {
    // Novedades: el diálogo de LayoutV2 marca la publicación como vista.
    Route::post('/v2/novedades/{clave}/vista', [\App\Http\Controllers\V2\NovedadesController::class, 'marcarVista'])
        ->where('clave', '[a-z0-9-]{1,64}')
        ->middleware('throttle:30,1,novedades-vista')
        ->name('v2.novedades.vista');

    // Demo efímero: cambiar entre la vista del médico y la del paciente del
    // MISMO escenario, y dejar contacto para llevarse la prueba a una cuenta real.
    Route::post('/demo/switch-view', [\App\Http\Controllers\DemoSessionController::class, 'switchView'])
        ->middleware('throttle:20,1,demo-cambiar-vista')
        ->name('demo.switch-view');
    Route::post('/demo/lead', [\App\Http\Controllers\DemoSessionController::class, 'captureLead'])
        ->middleware('throttle:10,1,demo-contacto')
        ->name('demo.lead');
    // V1 onboarding redirige a V2 (Auth/Onboarding.vue solo existe en V2)
    Route::redirect('/setup-profile', '/v2/onboarding')->name('onboarding.index');
    Route::post('/setup-profile', [OnboardingController::class, 'store'])->name('onboarding.store');
});

/*
|--------------------------------------------------------------------------
| Google Auth Routes
|--------------------------------------------------------------------------
*/
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])
    ->name('auth.google')
    ->middleware('guest');

// Sin middleware 'guest': la misma URL de callback (la registrada en la consola
// de Google) atiende el login y la conexión de la agenda del médico ya
// autenticado; el controller distingue por la intención guardada en sesión.
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
    ->name('auth.google.callback');

// Agenda de Google: solo personal clínico, autorización incremental (Calendar).
Route::get('/auth/google/connect', [GoogleAuthController::class, 'connect'])
    ->name('auth.google.connect')
    ->middleware(['auth', 'can:access-clinical']);

// Pantallas intermedias del login con Google (registro separado médico/paciente).
Route::middleware('guest')->group(function () {
    Route::get('/auth/google/registro', [\App\Http\Controllers\Auth\GoogleRegistrationController::class, 'showRegister'])
        ->name('auth.google.register');
    Route::post('/auth/google/registro', [\App\Http\Controllers\Auth\GoogleRegistrationController::class, 'storeRegister'])
        ->middleware('throttle:10,1,google-registro')
        ->name('auth.google.register.store');
    Route::get('/auth/google/vincular', [\App\Http\Controllers\Auth\GoogleRegistrationController::class, 'showLink'])
        ->name('auth.google.link');
    Route::post('/auth/google/vincular', [\App\Http\Controllers\Auth\GoogleRegistrationController::class, 'storeLink'])
        ->middleware('throttle:6,1,google-vincular')
        ->name('auth.google.link.store');
    Route::post('/auth/google/vincular/correo', [\App\Http\Controllers\Auth\GoogleRegistrationController::class, 'sendLinkEmail'])
        ->middleware('throttle:3,10,google-vincular-correo')
        ->name('auth.google.link.email');
});

// Enlace firmado del correo de vinculación (puede abrirse en otro dispositivo).
Route::get('/auth/google/vincular/{token}', [\App\Http\Controllers\Auth\GoogleRegistrationController::class, 'confirmLinkFromEmail'])
    ->middleware(['signed', 'throttle:10,1,google-vincular-enlace'])
    ->name('auth.google.link.confirm');

Route::post('/auth/google/revoke', [GoogleAuthController::class, 'revoke'])
    ->name('auth.google.revoke')
    ->middleware('auth');

/*
|--------------------------------------------------------------------------
| Invitations Routes (Public - for invited users)
|--------------------------------------------------------------------------
*/
Route::get('/invitation/{token}', [\App\Http\Controllers\InvitationController::class, 'showRegistration'])
    ->name('invitations.register')
    ->middleware('guest');

Route::post('/invitation/{token}', [\App\Http\Controllers\InvitationController::class, 'processRegistration'])
    ->name('invitations.register.process')
    ->middleware('guest');

Route::middleware('public.locale')->group(function () {
    Route::get('/', function () {
        if (auth()->check()) {
            return redirect()->route('v2.dashboard');
        }

        // El visitante anónimo va al inicio de sesión; el sitio comercial no forma parte de este repositorio.
        return redirect()->route('login');
    })->name('home');

    Route::get('/politica-de-privacidad', function () {
        return response(view('legal.privacy'))
            ->header('Cache-Control', 'private, max-age=0, no-cache')
            ->header('X-Robots-Tag', 'index, follow')
            ->header('Vary', 'Accept-Language, Cookie');
    })->name('privacy.policy');

    Route::get('/condiciones-del-servicio', function () {
        return response(view('legal.terms'))
            ->header('Cache-Control', 'private, max-age=0, no-cache')
            ->header('X-Robots-Tag', 'index, follow')
            ->header('Vary', 'Accept-Language, Cookie');
    })->name('terms.service');

});

// Documentos firmados con e.firma (Cumplimiento 2026, Fase 2). Emitir/ver/cancelar con sesión; verificación del QR
// pública, sin datos clínicos del paciente.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/documentos/consultas/{consultation}/receta', [\App\Http\Controllers\Signing\IssuedDocumentController::class, 'issuePrescription'])
        ->middleware('throttle:30,1,firmar-receta')->name('issued-documents.prescription');
    Route::get('/documentos/{issuedDocument:uuid}/pdf', [\App\Http\Controllers\Signing\IssuedDocumentController::class, 'pdf'])->name('issued-documents.pdf');
    Route::post('/documentos/{issuedDocument:uuid}/cancelar', [\App\Http\Controllers\Signing\IssuedDocumentController::class, 'cancel'])->name('issued-documents.cancel');
});
Route::middleware('throttle:30,1,verificar-documento')->group(function () {
    Route::get('/v/{token}', [\App\Http\Controllers\Signing\PublicDocumentVerificationController::class, 'show'])->name('verify.document');
    Route::get('/v/{token}/sello.txt', [\App\Http\Controllers\Signing\PublicDocumentVerificationController::class, 'seal'])->name('verify.document.seal');
    Route::get('/v/{token}/certificado.cer', [\App\Http\Controllers\Signing\PublicDocumentVerificationController::class, 'certificate'])->name('verify.document.cert');
    Route::get('/v/{token}/constancia-nom151.tsr', [\App\Http\Controllers\Signing\PublicDocumentVerificationController::class, 'nom151'])->name('verify.document.nom151');
});

// Activación del portal del paciente: enlace firmado de un solo uso que manda el médico (sustituye la contraseña
// temporal por WhatsApp, 2026-10-19). Público: el paciente aún no tiene contraseña.
Route::middleware(['signed', 'throttle:10,1,portal-activar'])->group(function () {
    Route::get('/portal/activar/{user}/{token}', [\App\Http\Controllers\PatientPortal\PortalActivationController::class, 'show'])
        ->name('portal.activate');
    Route::post('/portal/activar/{user}/{token}', [\App\Http\Controllers\PatientPortal\PortalActivationController::class, 'store'])
        ->name('portal.activate.store');
});

Route::redirect('/privacy', '/politica-de-privacidad', 301);
Route::redirect('/terms', '/condiciones-del-servicio', 301);

// Magic link público de cuestionarios clínicos (SIN auth — el token es el secreto).
// Fuera de cualquier grupo auth a propósito. Throttle contra brute-force del token.
Route::prefix('q')->name('public.questionnaire.')->group(function () {
    Route::get('/{token}', [\App\Http\Controllers\Public\PublicQuestionnaireController::class, 'show'])
        ->middleware('throttle:30,1,cuestionario-abrir')->name('show');
    Route::post('/{token}/draft', [\App\Http\Controllers\Public\PublicQuestionnaireController::class, 'draft'])
        ->middleware('throttle:60,1,cuestionario-borrador')->name('draft');
    Route::post('/{token}/submit', [\App\Http\Controllers\Public\PublicQuestionnaireController::class, 'submit'])
        ->middleware('throttle:10,1,cuestionario-enviar')->name('submit');
});



// Public short-link redirector — no auth (patients open it from WhatsApp).
Route::get('/s/{slug}', [\App\Http\Controllers\ShortLinkController::class, 'redirect'])
    ->name('shortlink');

Route::get('/dashboard', fn () => redirect()->route('v2.dashboard'))
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::post('/dashboard/pin/{patient}', [DashboardController::class, 'pinPatient'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard.pin');

Route::delete('/dashboard/unpin/{pinnedPatient}', [DashboardController::class, 'unpinPatient'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard.unpin');

Route::patch('/dashboard/pinned/{pinnedPatient}', [DashboardController::class, 'updatePinnedPatient'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard.pinned.update');

// Acceso rápido global a pacientes fijados (icono de pin en la barra superior,
// presente en todas las páginas). JSON bajo demanda al abrir el menú.
Route::get('/v2/pinned-patients', [DashboardController::class, 'pinnedPatientsJson'])
    ->middleware(['auth', 'verified'])
    ->name('v2.pinned-patients');

Route::get('/api/patients/search', [DashboardController::class, 'searchPatients'])
    ->middleware(['auth', 'verified'])
    ->name('api.patients.search');

Route::get('/api/patients/{patient}', [DashboardController::class, 'getPatient'])
    ->middleware(['auth', 'verified'])
    ->name('api.patients.get');

// API Cuestionarios clínicos (catálogo data-driven)
Route::get('/api/questionnaires', [\App\Http\Controllers\Clinical\QuestionnaireCatalogController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('api.questionnaires.index');

Route::get('/api/questionnaires/{code}', [\App\Http\Controllers\Clinical\QuestionnaireCatalogController::class, 'show'])
    ->middleware(['auth', 'verified'])
    ->name('api.questionnaires.show');

// API Routes for Postal Codes (Address Autocomplete)
use App\Http\Controllers\Catalog\PostalCodeController;

Route::get('/api/postal-codes/search', [PostalCodeController::class, 'search'])
    ->middleware(['auth', 'verified'])
    ->name('api.postal-codes.search');

Route::get('/api/postal-codes/{postalCode}', [PostalCodeController::class, 'getByPostalCode'])
    ->middleware(['auth', 'verified'])
    ->name('api.postal-codes.get');

Route::get('/dashboard/widgets', function () {
    return Inertia::render('Dashboard/Widgets/Index');
})->middleware(['auth', 'verified', 'can:manage-widgets'])->name('dashboard.widgets');

/*
|--------------------------------------------------------------------------
| Clinical (patients + SOAP + diagnoses)
|--------------------------------------------------------------------------
|
| Access: any authenticated user who belongs to `users.current_organization_id`
| (or admin). Full RBAC is deferred.
|
*/

Route::middleware(['auth', 'verified', 'can:access-clinical'])
    ->prefix('clinical')
    ->name('clinical.')
    ->group(function () {
        // Route::resource('doctors', DoctorController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('patients', PatientController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::get('/patients-optimized', [PatientController::class, 'indexOptimized'])
            ->name('patients-optimized.index');

        // Clinical Results - Keep store/update/destroy for patient-specific results
        Route::post('/results', [ClinicalResultController::class, 'store'])->name('results.store');
        Route::get('/results/{result}/file', [ClinicalResultController::class, 'download'])->name('results.download');
        Route::put('/results/{result}', [ClinicalResultController::class, 'update'])->name('results.update');
        Route::delete('/results/{result}', [ClinicalResultController::class, 'destroy'])->name('results.destroy');
        // IA clínica: rol clínico (gate ia-clinica, ClinicalAiAccess; revisión de acceso a la IA del 2026-11-28).
        Route::post('/results/{result}/ai-summary', [ClinicalResultController::class, 'summarize'])
            ->middleware('ia.rol:clinica')->name('results.ai-summary');

        // --- Patient sub-resources: require doctor_patient access ---
        Route::middleware('ensure.patient.access')->group(function () {

        // Assign Account to Patient
        Route::post('/patients/{patient}/assign-account', [PatientController::class, 'assignAccount'])
            ->name('patients.assign-account');

        // Virtual Doctor (Gemini chat-lite)
        Route::post('/patients/{patient}/virtual-doctor', [VirtualDoctorController::class, 'ask'])
            ->middleware(['ia.rol:clinica', 'throttle:20,1,doctor-virtual'])
            ->name('patients.virtual-doctor');

        Route::post('/consultations/{consultation}/virtual-doctor', [VirtualDoctorController::class, 'askForConsultation'])
            ->middleware(['ia.rol:clinica', 'throttle:20,1,doctor-virtual'])
            ->name('consultations.virtual-doctor');

        // --- Legacy v1 assets (lectura desde GCS bucket bucket-de-la-instalacion/legacy-v1/) ---
        Route::get('/patients/{patient}/legacy/profile-photo', [\App\Http\Controllers\Clinical\LegacyAssetController::class, 'profilePhoto'])
            ->name('patients.legacy.profile-photo');
        Route::get('/patients/{patient}/legacy/files/{filename}', [\App\Http\Controllers\Clinical\LegacyAssetController::class, 'file'])
            ->where('filename', '[A-Za-z0-9._\-\s\^,()áéíóúÁÉÍÓÚñÑüÜ]+')
            ->name('patients.legacy.file');
        Route::get('/consultations/{consultation}/legacy-image/{filename}', [\App\Http\Controllers\Clinical\LegacyAssetController::class, 'consultationImage'])
            ->where('filename', '[A-Za-z0-9._\-\s\^,()áéíóúÁÉÍÓÚñÑüÜ]+')
            ->name('consultations.legacy-image');
        Route::get('/results/{result}/legacy-file', [\App\Http\Controllers\Clinical\LegacyAssetController::class, 'clinicalResultFile'])
            ->name('results.legacy-file');

        Route::get('/patients/{patient}/antecedents', [PatientAntecedentController::class, 'index'])
            ->name('patients.antecedents.index');
        Route::post('/patients/{patient}/antecedents', [PatientAntecedentController::class, 'store'])
            ->name('patients.antecedents.store');
        Route::put('/patients/{patient}/antecedents/{antecedent}', [PatientAntecedentController::class, 'update'])
            ->name('patients.antecedents.update');
        Route::delete('/patients/{patient}/antecedents/{antecedent}', [PatientAntecedentController::class, 'destroy'])
            ->name('patients.antecedents.destroy');

        Route::get('/patients/{patient}/consultations', [PatientConsultationController::class, 'index'])
            ->name('patients.consultations.index');
        Route::get('/patients/{patient}/consultations/create', [PatientConsultationController::class, 'create'])
            ->name('patients.consultations.create');
        // Consultas anteriores sin salir de la consulta abierta (una médica usuaria, 2026-10-20)
        Route::get('/patients/{patient}/consultations/recent', [\App\Http\Controllers\Clinical\ConsultationQuickViewController::class, 'index'])
            ->name('patients.consultations.recent');
        Route::get('/patients/{patient}/consultations/{consultation}/quick-view', [\App\Http\Controllers\Clinical\ConsultationQuickViewController::class, 'show'])
            ->whereNumber('consultation')
            ->name('patients.consultations.quick-view');
        Route::post('/patients/{patient}/consultations', [PatientConsultationController::class, 'store'])
            ->name('patients.consultations.store');
        Route::put('/patients/{patient}/consultations/{consultation}', [PatientConsultationController::class, 'update'])
            ->name('patients.consultations.update');
        Route::delete('/patients/{patient}/consultations/{consultation}', [PatientConsultationController::class, 'destroy'])
            ->name('patients.consultations.destroy');

        // Cuestionarios — enlaces (magic link con caducidad) para que el paciente conteste sin login
        Route::post('/patients/{patient}/questionnaire-invitations', [\App\Http\Controllers\Clinical\QuestionnaireInvitationController::class, 'store'])
            ->name('patients.questionnaire-invitations.store');
        Route::post('/patients/{patient}/questionnaire-invitations/{invitation}/revoke', [\App\Http\Controllers\Clinical\QuestionnaireInvitationController::class, 'revoke'])
            ->name('patients.questionnaire-invitations.revoke');
        Route::post('/patients/{patient}/questionnaire-invitations/{invitation}/regenerate', [\App\Http\Controllers\Clinical\QuestionnaireInvitationController::class, 'regenerate'])
            ->name('patients.questionnaire-invitations.regenerate');

        // PACS / Radiology Import
        Route::post('/patients/{patient}/pacs/import', [\App\Http\Controllers\Clinical\PacsController::class, 'import'])
            ->name('patients.pacs.import');
        Route::post('/patients/{patient}/pacs/upload', [\App\Http\Controllers\Clinical\PacsController::class, 'upload'])->name('patients.pacs.upload'); // 🔥 Added
        Route::post('/patients/{patient}/pacs/upload/init', [\App\Http\Controllers\Clinical\PacsController::class, 'uploadInit'])
            ->name('patients.pacs.upload.init');
        Route::post('/patients/{patient}/pacs/upload/chunk', [\App\Http\Controllers\Clinical\PacsController::class, 'uploadChunk'])
            ->name('patients.pacs.upload.chunk');
        Route::post('/patients/{patient}/pacs/upload/complete', [\App\Http\Controllers\Clinical\PacsController::class, 'uploadComplete'])
            ->name('patients.pacs.upload.complete');
        Route::get('/patients/{patient}/pacs/upload/{uploadUuid}/status', [\App\Http\Controllers\Clinical\PacsController::class, 'uploadStatus'])
            ->name('patients.pacs.upload.status');
        Route::get('/patients/{patient}/pacs/studies', [\App\Http\Controllers\Clinical\PacsController::class, 'studies'])
            ->name('patients.pacs.studies');
        Route::get('/patients/{patient}/pacs/links/{upload}', [\App\Http\Controllers\Clinical\PacsController::class, 'openLink'])
            ->whereNumber('upload')
            ->name('patients.pacs.link');
        Route::get('/patients/{patient}/pacs/studies/{studyId}/file', [\App\Http\Controllers\Clinical\PacsController::class, 'studyFile'])
            ->name('patients.pacs.study-file');

        // Radiology Reports (AI-assisted)
        Route::get('/patients/{patient}/radiology-reports', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'index'])
            ->name('patients.radiology-reports.index');
        Route::post('/patients/{patient}/radiology-reports/generate', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'generate'])
            ->middleware('ia.rol:clinica')->name('patients.radiology-reports.generate');
        Route::post('/patients/{patient}/radiology-reports/combo', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'combo'])
            ->middleware('ia.rol:clinica')->name('patients.radiology-reports.combo');
        Route::get('/patients/{patient}/radiology-reports/{report}', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'show'])
            ->name('patients.radiology-reports.show');
        Route::put('/patients/{patient}/radiology-reports/{report}', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'update'])
            ->name('patients.radiology-reports.update');
        Route::post('/patients/{patient}/radiology-reports/{report}/sign', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'sign'])
            ->name('patients.radiology-reports.sign');
        Route::post('/patients/{patient}/radiology-reports/{report}/amend', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'amend'])
            ->name('patients.radiology-reports.amend');
        Route::post('/radiology-reports/warmup', [\App\Http\Controllers\Clinical\RadiologyReportController::class, 'warmup'])
            ->name('radiology-reports.warmup');

        // Biosignal Studies (chunked upload)
        Route::get('/patients/{patient}/biosignals', [\App\Http\Controllers\Clinical\BiosignalController::class, 'index'])
            ->name('patients.biosignals.index');
        Route::post('/patients/{patient}/biosignals/upload/init', [\App\Http\Controllers\Clinical\BiosignalController::class, 'uploadInit'])
            ->name('patients.biosignals.upload.init');
        Route::post('/patients/{patient}/biosignals/upload/chunk', [\App\Http\Controllers\Clinical\BiosignalController::class, 'uploadChunk'])
            ->name('patients.biosignals.upload.chunk');
        Route::post('/patients/{patient}/biosignals/upload/complete', [\App\Http\Controllers\Clinical\BiosignalController::class, 'uploadComplete'])
            ->name('patients.biosignals.upload.complete');
        Route::get('/patients/{patient}/biosignals/{biosignal}', [\App\Http\Controllers\Clinical\BiosignalController::class, 'show'])
            ->name('patients.biosignals.show');
        Route::post('/patients/{patient}/biosignals/{biosignal}/ai-evaluation', [\App\Http\Controllers\Clinical\BiosignalController::class, 'aiEvaluation'])
            ->name('patients.biosignals.ai-evaluation');

        // Biosignal channel templates (montajes reutilizables por médico/organización)
        Route::get('/biosignal-channel-templates', [\App\Http\Controllers\Clinical\BiosignalChannelTemplateController::class, 'index'])
            ->name('biosignals.templates.index');
        Route::post('/biosignal-channel-templates', [\App\Http\Controllers\Clinical\BiosignalChannelTemplateController::class, 'store'])
            ->name('biosignals.templates.store');
        Route::delete('/biosignal-channel-templates/{template}', [\App\Http\Controllers\Clinical\BiosignalChannelTemplateController::class, 'destroy'])
            ->name('biosignals.templates.destroy');

        // Consultation access controls
        Route::post('/patients/{patient}/consultations/request-access', [PatientController::class, 'requestConsultationAccess'])
            ->name('patients.consultations.request-access');
        Route::post('/patients/{patient}/consultations/approve-access', [PatientController::class, 'approveConsultationAccess'])
            ->name('patients.consultations.approve-access');

        // Tax Profiles (Billing Information)
        Route::get('/patients/{patient}/tax-profiles', [TaxProfileController::class, 'index'])
            ->name('patients.tax-profiles.index');
        Route::post('/patients/{patient}/tax-profiles', [TaxProfileController::class, 'store'])
            ->name('patients.tax-profiles.store');

        // Patient Insurance Management
        Route::get('/patients/{patient}/insurances', [PatientInsuranceController::class, 'index'])
            ->name('patients.insurances.index');
        Route::post('/patients/{patient}/insurances', [PatientInsuranceController::class, 'store'])
            ->name('patients.insurances.store');
        Route::put('/patients/{patient}/insurances/{insurance}', [PatientInsuranceController::class, 'update'])
            ->name('patients.insurances.update');
        Route::delete('/patients/{patient}/insurances/{insurance}', [PatientInsuranceController::class, 'destroy'])
            ->name('patients.insurances.destroy');

        }); // end ensure.patient.access group

        // Full resource routes for consultations
        Route::resource('consultations', ConsultationController::class);
        Route::get('/consultations/{consultation}/print-prescription', [ConsultationController::class, 'printPrescription'])
            ->name('consultations.print-prescription');
        Route::post('/consultations/{consultation}/duplicate-prescription', [ConsultationController::class, 'duplicatePrescription'])
            ->name('consultations.duplicate-prescription');
        Route::get('/consultations/{consultation}/print-insurance-report', [ConsultationController::class, 'printInsuranceReport'])
            ->name('consultations.print-insurance-report');
        Route::get('/consultations/{consultation}/print-study-order', [ConsultationController::class, 'printStudyOrder'])
            ->name('consultations.print-study-order');

        // Insurance Reports (Informes Médicos para Aseguradoras)
        Route::get('/consultations/{consultation}/informes', [\App\Http\Controllers\Clinical\InformesController::class, 'index'])
            ->name('consultations.informes.index');
        Route::post('/consultations/{consultation}/informes/generate', [\App\Http\Controllers\Clinical\InformesController::class, 'generate'])
            ->middleware('ia.rol:clinica')->name('consultations.informes.generate');
        Route::get('/informes/{report}/download', [\App\Http\Controllers\Clinical\InformesController::class, 'download'])
            ->name('consultations.informes.download');
        Route::delete('/informes/{report}', [\App\Http\Controllers\Clinical\InformesController::class, 'destroy'])
            ->name('consultations.informes.destroy');

        // Nurse Consultation Approval System
        Route::get('/consultations-pending-approval', [ConsultationController::class, 'pendingApproval'])
            ->name('consultations.pending-approval')
            ->middleware('permission:aprobar consulta enfermeria');
        Route::post('/consultations/{consultation}/approve', [ConsultationController::class, 'approve'])
            ->name('consultations.approve')
            ->middleware('permission:aprobar consulta enfermeria');
        Route::delete('/consultations/{consultation}/reject', [ConsultationController::class, 'reject'])
            ->name('consultations.reject')
            ->middleware('permission:aprobar consulta enfermeria');

        // Medical Reports (Insurance Reports with external data)
        Route::post('/consultations/{consultation}/medical-reports', [\App\Http\Controllers\Clinical\MedicalReportController::class, 'store'])
            ->name('consultations.medical-reports.store');
        Route::get('/consultations/{consultation}/medical-reports', [\App\Http\Controllers\Clinical\MedicalReportController::class, 'index'])
            ->name('consultations.medical-reports.index');
        Route::get('/medical-reports/{report}/regenerate', [\App\Http\Controllers\Clinical\MedicalReportController::class, 'regenerate'])
            ->name('medical-reports.regenerate');

        // Clinical Photos (Images for consultations)
        Route::get('/consultations/{consultation}/photos', [ClinicalPhotoController::class, 'index'])
            ->name('consultations.photos.index');
        Route::post('/consultations/{consultation}/photos', [ClinicalPhotoController::class, 'store'])
            ->name('consultations.photos.store');
        Route::delete('/consultations/{consultation}/photos/{image}', [ClinicalPhotoController::class, 'destroy'])
            ->name('consultations.photos.destroy');

        // Insurance Forms
        Route::get('/consultations/{consultation}/insurance/{insurer}', [InsuranceFormController::class, 'generate'])
            ->name('consultations.insurance-form');

        // Medical catalogs (CIE-10, CIE-11, Personal diagnoses)
        Route::get('/medical-catalogs/search', [MedicalCatalogController::class, 'search'])
            ->name('medical-catalogs.search');
        Route::get('/medical-catalogs/mine', [MedicalCatalogController::class, 'mine'])
            ->name('medical-catalogs.mine');
        Route::post('/medical-catalogs', [MedicalCatalogController::class, 'store'])
            ->name('medical-catalogs.store');
        // Calidad del dato (2026-10-02): equivalencia CIE de Dx personales y sugerencias CIE por IA
        Route::put('/medical-catalogs/{catalog}', [MedicalCatalogController::class, 'update'])
            ->whereNumber('catalog')
            ->name('medical-catalogs.update');
        Route::post('/medical-catalogs/suggest-codes', [MedicalCatalogController::class, 'suggestCodes'])
            ->middleware('throttle:30,1,catalogo-sugerir-cie')
            ->name('medical-catalogs.suggest-codes');

        // Vaccine catalog (official + custom vaccines)
        Route::get('/vaccine-catalogs/search', [VaccineCatalogController::class, 'search'])
            ->name('vaccine-catalogs.search');
        Route::post('/vaccine-catalogs', [VaccineCatalogController::class, 'store'])
            ->name('vaccine-catalogs.store');
        Route::put('/vaccine-catalogs/{vaccineCatalog}', [VaccineCatalogController::class, 'update'])
            ->name('vaccine-catalogs.update');
        Route::delete('/vaccine-catalogs/{vaccineCatalog}', [VaccineCatalogController::class, 'destroy'])
            ->name('vaccine-catalogs.destroy');

        // Field History (Autocomplete suggestions)
        Route::get('/field-history/suggestions', [FieldHistoryController::class, 'suggestions'])
            ->name('field-history.suggestions');

        // Medical templates
        Route::get('/medical-templates', [MedicalTemplateController::class, 'index'])
            ->name('medical-templates.index');
        Route::post('/medical-templates', [MedicalTemplateController::class, 'store'])
            ->name('medical-templates.store');
        Route::put('/medical-templates/{template}', [MedicalTemplateController::class, 'update'])
            ->name('medical-templates.update');
        Route::delete('/medical-templates/{template}', [MedicalTemplateController::class, 'destroy'])
            ->name('medical-templates.destroy');

        // Doctor Resources (Archivos Médico - Recursos del médico)
        Route::get('/doctor-resources', [DoctorResourceController::class, 'index'])
            ->name('doctor-resources.index');
        Route::get('/doctor-resources/create', [DoctorResourceController::class, 'create'])
            ->name('doctor-resources.create');
        Route::post('/doctor-resources', [DoctorResourceController::class, 'store'])
            ->name('doctor-resources.store');
        Route::get('/doctor-resources/{doctorResource}', [DoctorResourceController::class, 'show'])
            ->name('doctor-resources.show');
        Route::get('/doctor-resources/{doctorResource}/edit', [DoctorResourceController::class, 'edit'])
            ->name('doctor-resources.edit');
        Route::put('/doctor-resources/{doctorResource}', [DoctorResourceController::class, 'update'])
            ->name('doctor-resources.update');
        Route::delete('/doctor-resources/{doctorResource}', [DoctorResourceController::class, 'destroy'])
            ->name('doctor-resources.destroy');
        Route::post('/doctor-resources/{doctorResource}/apply', [DoctorResourceController::class, 'applyToPatient'])
            ->name('doctor-resources.apply');
        Route::get('/doctor-resources/category/{category}', [DoctorResourceController::class, 'byCategory'])
            ->name('doctor-resources.by-category');

        // Medications (for prescription autocomplete)
        Route::get('/medications/search', [\App\Http\Controllers\Api\MedicationController::class, 'autocomplete'])
            ->name('medications.search');

        // Appointment Types
        Route::get('/appointment-types', [AppointmentTypeController::class, 'index'])
            ->name('appointment-types.index');
        Route::post('/appointment-types', [AppointmentTypeController::class, 'store'])
            ->name('appointment-types.store');
        Route::put('/appointment-types/{appointmentType}', [AppointmentTypeController::class, 'update'])
            ->name('appointment-types.update');
        Route::delete('/appointment-types/{appointmentType}', [AppointmentTypeController::class, 'destroy'])
            ->name('appointment-types.destroy');
        Route::post('/appointment-types/reorder', [AppointmentTypeController::class, 'reorder'])
            ->name('appointment-types.reorder');

        // Appointments / Agenda
        Route::get('/agenda', [AppointmentController::class, 'index'])
            ->name('agenda.index');
        Route::get('/appointments/events', [AppointmentController::class, 'getEvents'])
            ->name('appointments.events');
        // ⚠️ Debe ir ANTES de /appointments/{appointment} o el binding se la come.
        Route::get('/appointments/search-upcoming', [AppointmentController::class, 'searchUpcoming'])
            ->name('appointments.search-upcoming');
        Route::post('/appointments', [AppointmentController::class, 'store'])
            ->name('appointments.store');
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])
            ->name('appointments.show');
        Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])
            ->name('appointments.update');
        Route::patch('/appointments/{appointment}/dates', [AppointmentController::class, 'updateDates'])
            ->name('appointments.update-dates');
        Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])
            ->name('appointments.update-status');
        Route::delete('/appointments/{appointment}', [AppointmentController::class, 'destroy'])
            ->name('appointments.destroy');
        Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
            ->name('appointments.cancel');
        // Recordatorios de cita (2026-10-02): panel de recepción + WhatsApp asistido (wa.me)
        Route::get('/appointment-reminders', [\App\Http\Controllers\Clinical\AppointmentReminderController::class, 'index'])
            ->name('appointment-reminders.index');
        Route::patch('/appointment-reminders/settings', [\App\Http\Controllers\Clinical\AppointmentReminderController::class, 'updateSettings'])
            ->name('appointment-reminders.settings');
        Route::post('/appointments/{appointment}/whatsapp-reminded', [\App\Http\Controllers\Clinical\AppointmentReminderController::class, 'markWhatsapp'])
            ->name('appointments.whatsapp-reminded');
        Route::patch('/appointments/{appointment}/reminder-opt-out', [\App\Http\Controllers\Clinical\AppointmentReminderController::class, 'updateOptOut'])
            ->name('appointments.reminder-opt-out');
    });

Route::middleware(['auth', 'verified', 'can:access-clinical'])
    ->prefix('catalogs')
    ->name('catalogs.')
    ->group(function () {
        Route::get('/mx-states', [MxStateController::class, 'index'])->name('mx-states.index');
        Route::get('/mx-postal-codes', [MxPostalCodeController::class, 'index'])->name('mx-postal-codes.index');
    });

/*
|--------------------------------------------------------------------------
| Módulo Administrativo (Servicios y Recibos)
|--------------------------------------------------------------------------
|
| Gestión de catálogo de servicios/productos y generación de recibos de
| honorarios con PDF.
|
*/

Route::middleware(['auth', 'verified', 'role:Super Admin|Administrador|Médico|Asistente|Enfermería'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Servicios
        Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
        Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
        Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');
        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');
        Route::get('/services/search', [ServiceController::class, 'search'])->name('services.search');

        // User Management (Super Admin)
        Route::get('/users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('users.index');
        Route::post('/users', [\App\Http\Controllers\Admin\UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}/toggle', [\App\Http\Controllers\Admin\UserController::class, 'toggleStatus'])->name('users.toggle');
        Route::put('/users/{user}/role', [\App\Http\Controllers\Admin\UserController::class, 'updateRole'])->name('users.role');

        // User detail drawer (Super Admin)
        Route::get('/users/{user}/details', [\App\Http\Controllers\Admin\UserController::class, 'details'])->name('users.details');
        Route::post('/users/{user}/impersonate', [\App\Http\Controllers\Admin\UserController::class, 'impersonate'])->name('users.impersonate');
        Route::post('/users/stop-impersonating', [\App\Http\Controllers\Admin\UserController::class, 'stopImpersonating'])->name('users.stop-impersonating');
        Route::post('/users/{user}/reset-password', [\App\Http\Controllers\Admin\UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::post('/users/{user}/force-logout', [\App\Http\Controllers\Admin\UserController::class, 'forceLogout'])->name('users.force-logout');
        Route::post('/users/{user}/adjust-credits', [\App\Http\Controllers\Admin\UserController::class, 'adjustCredits'])->name('users.adjust-credits');

        // Recibos
        Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('/receipts/create', [ReceiptController::class, 'create'])->name('receipts.create');
        Route::post('/receipts', [ReceiptController::class, 'store'])->name('receipts.store');
        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
        Route::get('/receipts/{receipt}/pdf', [ReceiptController::class, 'pdf'])->name('receipts.pdf');
        Route::delete('/receipts/{receipt}', [ReceiptController::class, 'destroy'])->name('receipts.destroy');

        // Reportes Financieros
        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/cash-cut', [ReportsController::class, 'cashCut'])->name('reports.cash-cut');

        // Prescription Templates
        Route::get('/templates', [PrescriptionTemplateController::class, 'index'])->name('templates.index');
        Route::get('/templates/designer/{template?}', [PrescriptionTemplateController::class, 'designer'])->name('templates.designer');
        Route::post('/templates', [PrescriptionTemplateController::class, 'store'])->name('templates.store');
        Route::put('/templates/{template}', [PrescriptionTemplateController::class, 'update'])->name('templates.update');
        Route::delete('/templates/{template}', [PrescriptionTemplateController::class, 'destroy'])->name('templates.destroy');
        Route::get('/templates/{template}/calibration', [PrescriptionTemplateController::class, 'calibration'])->name('templates.calibration');

        // Debug Panel (Super Admin Only)
        Route::get('/debug', [\App\Http\Controllers\Admin\DebugController::class, 'index'])->name('debug.index');
        Route::post('/debug/test-route', [\App\Http\Controllers\Admin\DebugController::class, 'testRouteAccess'])->name('debug.test-route');
        Route::get('/debug/views', [\App\Http\Controllers\Admin\DebugController::class, 'getViews'])->name('debug.views');
    });

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('demo.restricted')->name('profile.update');
    Route::post('/profile/logo', [ProfileController::class, 'uploadLogo'])->name('profile.logo.upload');
    Route::delete('/profile/logo', [ProfileController::class, 'deleteLogo'])->name('profile.logo.delete');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('demo.restricted')->name('profile.destroy');

    // Invitations Management (Médico and Super Admin)
    Route::get('/invitations', [\App\Http\Controllers\InvitationController::class, 'index'])->name('invitations.index');
    Route::post('/invitations', [\App\Http\Controllers\InvitationController::class, 'store'])->middleware('demo.restricted')->name('invitations.store');
    Route::delete('/invitations/{invitation}', [\App\Http\Controllers\InvitationController::class, 'cancel'])->middleware('demo.restricted')->name('invitations.cancel');
    Route::post('/invitations/{invitation}/resend', [\App\Http\Controllers\InvitationController::class, 'resend'])->middleware('demo.restricted')->name('invitations.resend');
    Route::get('/invitations/{invitation}/whatsapp', [\App\Http\Controllers\InvitationController::class, 'getWhatsAppUrl'])->name('invitations.whatsapp');

    // Respaldo del expediente (exportación por titular — decisiones 2026-08-19,
    // PORTABILIDAD-Y-RESPALDO-2026-08-19.md). demo.restricted NO aplica: la cuenta demo
    // es el vehículo de prueba acordado y sus datos son sintéticos.
    Route::post('/data-export', [\App\Http\Controllers\DataExportController::class, 'store'])->name('data-export.store');
    Route::get('/data-export/status', [\App\Http\Controllers\DataExportController::class, 'status'])->name('data-export.status');
    Route::get('/data-export/{uuid}/download', [\App\Http\Controllers\DataExportController::class, 'download'])->name('data-export.download');

    Route::get('/files', [StoredFileController::class, 'index'])->name('files.index');
    Route::get('/files/{storedFile}', [StoredFileController::class, 'show'])->name('files.show');
    Route::get('/files/{storedFile}/download', [StoredFileController::class, 'download'])->name('files.download');
    Route::post('/files', [StoredFileController::class, 'store'])->name('files.store');
    Route::delete('/files/{storedFile}', [StoredFileController::class, 'destroy'])->name('files.destroy');

    // Settings
    Route::get('/settings', [\App\Http\Controllers\SettingsController::class, 'index'])->name('settings.index');
    Route::get('/settings/ui', [\App\Http\Controllers\SettingsController::class, 'ui'])->name('settings.ui');
    Route::post('/settings/ui', [\App\Http\Controllers\SettingsController::class, 'updateUi'])->name('settings.ui.update');
    Route::get('/settings/locale', [\App\Http\Controllers\SettingsLocaleController::class, 'index'])->name('settings.locale.index');
    Route::patch('/settings/locale', [\App\Http\Controllers\SettingsLocaleController::class, 'update'])->name('settings.locale.update');
    Route::post('/settings/organization', [\App\Http\Controllers\SettingsController::class, 'updateOrganization'])->name('settings.organization.update');
    Route::patch('/settings/users/{user}/role', [\App\Http\Controllers\SettingsController::class, 'updateUserRole'])->name('settings.users.role.update');

    // Settings — Specialties
    Route::get('/settings/specialties', [\App\Http\Controllers\SettingsSpecialtyController::class, 'index'])->name('settings.specialties.index');
    Route::put('/settings/specialties', [\App\Http\Controllers\SettingsSpecialtyController::class, 'update'])->name('settings.specialties.update');

    // Settings — Dietas (activar módulo)
    Route::get('/settings/diets', [\App\Http\Controllers\SettingsDietController::class, 'index'])->name('settings.diets.index');
    Route::patch('/settings/diets', [\App\Http\Controllers\SettingsDietController::class, 'update'])->name('settings.diets.update');
    Route::post('/settings/diets/smae-premium/request', [\App\Http\Controllers\SettingsDietController::class, 'requestSmaePremium'])->name('settings.diets.smae-premium.request');

    Route::get('/settings/diets/ingredients', [\App\Http\Controllers\SettingsDietController::class, 'ingredients'])->name('settings.diets.ingredients');
    Route::get('/settings/diets/recipes', [\App\Http\Controllers\SettingsDietController::class, 'recipes'])->name('settings.diets.recipes');
    Route::get('/settings/diets/plans', [\App\Http\Controllers\SettingsDietController::class, 'plans'])->name('settings.diets.plans');

    // AI Jobs (background tasks shown in a dedicated tab)
    Route::get('/nutrition/jobs/{aiJob}/status', [\App\Http\Controllers\AiJobController::class, 'status'])->name('nutrition.jobs.status');

    // Patient anthropometrics + calorie calculator (Mifflin-St Jeor)
    Route::get('/patients/{patient}/anthropometrics', [\App\Http\Controllers\Clinical\PatientAnthropometricController::class, 'index'])->name('patients.anthropometrics.index');
    Route::post('/patients/{patient}/anthropometrics', [\App\Http\Controllers\Clinical\PatientAnthropometricController::class, 'store'])->name('patients.anthropometrics.store');
    Route::post('/nutrition/calculator', [\App\Http\Controllers\Clinical\PatientAnthropometricController::class, 'calculate'])->name('nutrition.calculator');

    Route::get('/v2/jobs/{aiJob}', function (\Illuminate\Http\Request $request, \App\Models\AiJob $aiJob) {
        $response = app(\App\Http\Controllers\AiJobController::class)->show($request, $aiJob);
        (fn () => $this->component = 'V2/Jobs/Show')->call($response);
        return $response;
    })->name('v2.jobs.show');

    // Settings — Consultas Avanzadas (Super Admin: toggle permiso por médico)
    Route::get('/settings/consultations-access', [\App\Http\Controllers\SettingsConsultationsAccessController::class, 'index'])->name('settings.consultations-access.index');
    Route::patch('/settings/consultations-access/{user}', [\App\Http\Controllers\SettingsConsultationsAccessController::class, 'update'])->name('settings.consultations-access.update');

    // Consultation Diagnoses (CIE-10/11 unified)
    Route::prefix('consultations/{consultation}/diagnoses')->name('consultations.diagnoses.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Clinical\ConsultationDiagnosisController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Clinical\ConsultationDiagnosisController::class, 'store'])->name('store');
        Route::put('/{diagnosis}', [\App\Http\Controllers\Clinical\ConsultationDiagnosisController::class, 'update'])->name('update');
        Route::delete('/{diagnosis}', [\App\Http\Controllers\Clinical\ConsultationDiagnosisController::class, 'destroy'])->name('destroy');
    });

    // Consultation Media (clinical photos, ECGs, documents)
    Route::get('/consultations/{consultation}/media', [\App\Http\Controllers\Clinical\ClinicalMediaController::class, 'index'])->name('consultations.media.index');
    Route::post('/consultations/{consultation}/media', [\App\Http\Controllers\Clinical\ClinicalMediaController::class, 'store'])->name('consultations.media.store');

    // Nutrition module
    Route::prefix('nutrition')->name('nutrition.')->group(function () {
        Route::post('foods/ai-import', [\App\Http\Controllers\Nutrition\NutritionFoodController::class, 'aiImport'])->name('foods.ai-import');
        Route::post('foods/bulk-deactivate', [\App\Http\Controllers\Nutrition\NutritionFoodController::class, 'bulkDeactivate'])->name('foods.bulk-deactivate');
        Route::apiResource('foods', \App\Http\Controllers\Nutrition\NutritionFoodController::class);
        Route::get('foods/{food}/portions', [\App\Http\Controllers\Nutrition\NutritionFoodPortionController::class, 'index'])->name('foods.portions.index');
        Route::post('foods/{food}/portions', [\App\Http\Controllers\Nutrition\NutritionFoodPortionController::class, 'store'])->name('foods.portions.store');
        Route::put('foods/{food}/portions/{portion}', [\App\Http\Controllers\Nutrition\NutritionFoodPortionController::class, 'update'])->name('foods.portions.update');
        Route::delete('foods/{food}/portions/{portion}', [\App\Http\Controllers\Nutrition\NutritionFoodPortionController::class, 'destroy'])->name('foods.portions.destroy');

        Route::post('recipes/ai-generate', [\App\Http\Controllers\Nutrition\AiRecipeController::class, 'generate'])->name('recipes.ai-generate');
        Route::post('recipes/ai-instructions', [\App\Http\Controllers\Nutrition\AiRecipeController::class, 'generateInstructions'])->name('recipes.ai-instructions');
        Route::post('plans/ai-generate', [\App\Http\Controllers\Nutrition\AiRecipeController::class, 'generateWeeklyPlan'])->name('plans.ai-generate');
        Route::post('plans/ai-generate-async', [\App\Http\Controllers\Nutrition\AiRecipeController::class, 'generateWeeklyPlanAsync'])->name('plans.ai-generate-async');
        Route::apiResource('recipes', \App\Http\Controllers\Nutrition\NutritionRecipeController::class);
        Route::apiResource('plans', \App\Http\Controllers\Nutrition\NutritionPlanController::class);
        Route::post('/plans/{plan}/recalculate', [\App\Http\Controllers\Nutrition\NutritionPlanController::class, 'recalculate'])->name('plans.recalculate');
        Route::post('/plans/{plan}/save-as-template', [\App\Http\Controllers\Nutrition\NutritionPlanController::class, 'saveAsTemplate'])->name('plans.save-as-template');
        Route::put('/plans/{plan}/meals/{meal}/swap-recipe', [\App\Http\Controllers\Nutrition\NutritionPlanController::class, 'swapMealRecipe'])->name('plans.meals.swap-recipe');
        Route::post('/plans/{plan}/whatsapp-link', [\App\Http\Controllers\Nutrition\NutritionPlanController::class, 'whatsappLink'])->name('plans.whatsapp-link');
        Route::post('/plans/{plan}/generate-pdf', [\App\Http\Controllers\Nutrition\NutritionPlanController::class, 'generatePdf'])->name('plans.generate-pdf');
        Route::get('/plans/{plan}/pdf', [\App\Http\Controllers\Nutrition\NutritionPlanController::class, 'printPlan'])->name('plans.pdf');

        // Templates (Universal Diet Hub)
        Route::get('/templates/popular', [\App\Http\Controllers\Nutrition\NutritionTemplateController::class, 'popular'])->name('templates.popular');
        Route::post('/templates/{template}/instantiate', [\App\Http\Controllers\Nutrition\NutritionTemplateController::class, 'instantiate'])->name('templates.instantiate');
        Route::apiResource('templates', \App\Http\Controllers\Nutrition\NutritionTemplateController::class);
    });

    // System Settings (Admin only)
    Route::middleware(['permission:configurar sistema'])->prefix('admin/settings')->name('admin.settings.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SystemSettingController::class, 'index'])->name('index');
        Route::get('/categories', [\App\Http\Controllers\SystemSettingController::class, 'getCategories'])->name('categories');
        Route::get('/public', [\App\Http\Controllers\SystemSettingController::class, 'getPublicSettings'])->name('public');
        Route::get('/{key}', [\App\Http\Controllers\SystemSettingController::class, 'show'])->name('show');
        Route::post('/', [\App\Http\Controllers\SystemSettingController::class, 'store'])->name('store');
        Route::put('/{key}', [\App\Http\Controllers\SystemSettingController::class, 'update'])->name('update');
        Route::delete('/{key}', [\App\Http\Controllers\SystemSettingController::class, 'destroy'])->name('destroy');
        Route::post('/bulk-update', [\App\Http\Controllers\SystemSettingController::class, 'bulkUpdate'])->name('bulk-update');
    });

    // User Integrations
    Route::prefix('integrations')->name('integrations.')->group(function () {
        Route::get('/', [\App\Http\Controllers\UserIntegrationController::class, 'index'])->name('index');
        Route::get('/google/status', [\App\Http\Controllers\UserIntegrationController::class, 'getGoogleStatus'])->name('google.status');
        Route::delete('/google/disconnect', [\App\Http\Controllers\UserIntegrationController::class, 'disconnectGoogle'])->name('google.disconnect');
        Route::post('/preferences', [\App\Http\Controllers\UserIntegrationController::class, 'updatePreferences'])->name('preferences.update');
        Route::get('/calendar/settings', [\App\Http\Controllers\UserIntegrationController::class, 'getCalendarSettings'])->name('calendar.settings');
        Route::post('/calendar/settings', [\App\Http\Controllers\UserIntegrationController::class, 'updateCalendarSettings'])->name('calendar.settings.update');
        Route::post('/calendar/sync', [\App\Http\Controllers\UserIntegrationController::class, 'syncCalendar'])->name('calendar.sync');
    });

    // Telemedicine (Google Meet)
    Route::prefix('telemedicine')->name('telemedicine.')->group(function () {
        Route::get('/connection-status', [\App\Http\Controllers\Api\TelemedicineController::class, 'checkConnection'])->name('connection-status');

        // Appointments
        Route::post('/appointments/{appointment}/create-meet', [\App\Http\Controllers\Api\TelemedicineController::class, 'createMeetForAppointment'])->name('appointments.create-meet');
        Route::delete('/appointments/{appointment}/delete-meet', [\App\Http\Controllers\Api\TelemedicineController::class, 'deleteMeetForAppointment'])->name('appointments.delete-meet');

        // Consultations
        Route::post('/consultations/{consultation}/create-meet', [\App\Http\Controllers\Api\TelemedicineController::class, 'createMeetForConsultation'])->name('consultations.create-meet');
        Route::delete('/consultations/{consultation}/delete-meet', [\App\Http\Controllers\Api\TelemedicineController::class, 'deleteMeetForConsultation'])->name('consultations.delete-meet');

        // Teleconsulta instantánea para un paciente (sin cita previa)
        Route::post('/instant/{patient}', [\App\Http\Controllers\Api\TelemedicineController::class, 'createInstantTeleconsultation'])->name('instant');
    });

    // MedGema - Asistente Clínico AI (SECURED)
    Route::middleware(['auth:sanctum', 'verified'])
        ->prefix('medgema')->name('medgema.')->group(function () {
            Route::get('/status', [\App\Http\Controllers\Api\MedGemaController::class, 'status'])->name('status');
            // Sin pantalla que la llame: se conserva, solo para médicos (gate ia-medico, ClinicalAiAccess).
            Route::post('/analyze', [\App\Http\Controllers\Api\MedGemaController::class, 'analyze'])
                ->middleware(['ia.rol:medico', 'throttle:10,1,medgema-analizar']) // 10 análisis por minuto
                ->name('analyze');
        });

    // Imaging - Google Cloud Healthcare API (SECURED)
    Route::middleware(['auth:sanctum', 'verified'])
        ->prefix('imaging')->name('imaging.')->group(function () {
            Route::get('/status', [\App\Http\Controllers\Api\ImagingController::class, 'status'])->name('status');
            Route::get('/patient/{patient}', [\App\Http\Controllers\Api\ImagingController::class, 'getStudies'])->name('patient');
            Route::get('/studies/{studyUid}/series', [\App\Http\Controllers\Api\ImagingController::class, 'getSeries'])->name('series');
            Route::get('/studies/{studyUid}/series/{seriesUid}/instances', [\App\Http\Controllers\Api\ImagingController::class, 'getInstances'])->name('instances');
            Route::get('/proxy-dicom', [\App\Http\Controllers\Api\ImagingController::class, 'proxyDicom'])->name('proxy-dicom'); // ✅ PROXY SEGURO
            Route::get('/token', [\App\Http\Controllers\Api\ImagingController::class, 'getViewerToken'])->name('token'); // ⚠️ DEPRECADO - Usar proxy-dicom
            Route::get('/wado-url', [\App\Http\Controllers\Api\ImagingController::class, 'getWadoUrl'])->name('wado-url');
            Route::post('/sync-patient/{patient}', [\App\Http\Controllers\Api\ImagingController::class, 'syncPatientToFhir'])->name('sync-patient');
            Route::post('/upload', [\App\Http\Controllers\Api\ImagingController::class, 'uploadDicom'])->name('upload');
        });

    // Payments (Stripe + Google Pay)
    Route::prefix('payments')->name('payments.')->group(function () {
        Route::post('/consultations/{consultation}/create-intent', [\App\Http\Controllers\Api\PaymentController::class, 'createPaymentIntent'])->name('create-intent');
        Route::post('/confirm', [\App\Http\Controllers\Api\PaymentController::class, 'confirmPayment'])->name('confirm');
        Route::get('/{payment}/status', [\App\Http\Controllers\Api\PaymentController::class, 'getPaymentStatus'])->name('status');
        Route::get('/consultations/{consultation}/list', [\App\Http\Controllers\Api\PaymentController::class, 'listPayments'])->name('list');
    });

    // Créditos Exclie (Fase 1 — médico compra paquetes con Stripe)
    // demo.restricted: la cuenta demo no puede comprar; sus créditos se resetean a las 8am
    Route::prefix('credits')->name('credits.')->middleware('demo.restricted')->group(function () {
        Route::get('/recharge', [\App\Http\Controllers\CreditsController::class, 'recharge'])->name('recharge');
        Route::post('/recharge/{package}/intent', [\App\Http\Controllers\CreditsController::class, 'createPaymentIntent'])->name('recharge.intent');
    });

    // Messaging System
    Route::prefix('messages')->name('messages.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\MessageController::class, 'index'])->name('index');
        Route::get('/inbox', [\App\Http\Controllers\Api\MessageController::class, 'inbox'])->name('inbox');
        Route::get('/recipients', [\App\Http\Controllers\Api\MessageController::class, 'recipients'])->name('recipients');
        Route::get('/notifications', [\App\Http\Controllers\Api\MessageController::class, 'notifications'])->name('notifications');
        Route::post('/mark-all-read', [\App\Http\Controllers\Api\MessageController::class, 'markAllRead'])->name('mark-all-read');
        Route::post('/', [\App\Http\Controllers\Api\MessageController::class, 'store'])->name('store');
        Route::get('/unread-count', [\App\Http\Controllers\Api\MessageController::class, 'unreadCount'])->name('unread-count');
        Route::get('/{message}', [\App\Http\Controllers\Api\MessageController::class, 'show'])->name('show');
    });
});

require __DIR__.'/auth.php';

/*
|--------------------------------------------------------------------------
| Stripe Webhook (Excluido de CSRF)
|--------------------------------------------------------------------------
| Esta ruta debe estar fuera del middleware web para evitar verificación CSRF
*/
Route::post('/stripe/webhook', [\App\Http\Controllers\Api\StripeWebhookController::class, 'handle'])
    ->name('stripe.webhook');

/*
|--------------------------------------------------------------------------
| Patient Portal Routes
|--------------------------------------------------------------------------
| Rutas para el portal del paciente
| - Pacientes: Acceso a su propio expediente
| - Médicos: Acceso con buscador de pacientes y enlace a expediente clínico
| - Otros roles: Acceso permitido según configuración
*/

Route::middleware(['auth', 'role:Paciente|Médico|Medico|admin|Administrador|Super Admin'])->prefix('portal')->name('portal.')->group(function () {
    // Portal principal - con búsqueda de pacientes para médicos
    Route::get('/', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'index'])->name('index');
    Route::get('/patient/{patient}', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'showPatientSummary'])->name('patient.summary');

    // Rutas de historial y documentos - accesibles según rol
    Route::get('/history', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'history'])->name('history');
    Route::get('/patient/{patient}/history', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'patientHistory'])->name('patient.history');
    Route::get('/consultation/{consultation}', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'showConsultation'])->name('consultation.show');
    Route::get('/documents', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'documents'])->name('documents');
    Route::get('/patient/{patient}/documents', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'patientDocuments'])->name('patient.documents');
    Route::get('/appointments', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'appointments'])->name('appointments');
    Route::get('/patient/{patient}/appointments', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'patientAppointments'])->name('patient.appointments');

    // Solo pacientes pueden subir documentos a su propio expediente
    Route::post('/documents/upload', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'uploadDocument'])->name('documents.upload');

    // Cartilla de vacunación: el paciente registra/borra sus propias vacunas (paridad con la app)
    Route::post('/vaccines', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'vaccineStore'])->name('vaccines.store');
    Route::delete('/vaccines/{vaccine}', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'vaccineDestroy'])->name('vaccines.destroy');

    // Foto de perfil del paciente (subir/tomar con cámara)
    Route::post('/photo', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'uploadPhoto'])->name('photo.upload');

    // Chequeos (PHQ-9/GAD-7/K6) — reusa el controller del API móvil, con auth de sesión.
    Route::get('/cuestionarios', [\App\Http\Controllers\Api\PatientQuestionnaireController::class, 'index'])->name('cuestionarios.index');
    Route::get('/cuestionarios/{code}', [\App\Http\Controllers\Api\PatientQuestionnaireController::class, 'show'])->name('cuestionarios.show');
    Route::post('/cuestionarios/{code}', [\App\Http\Controllers\Api\PatientQuestionnaireController::class, 'submit'])->name('cuestionarios.submit');

    // Generar link compartido
    Route::post('/share', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'generateSignedUrl'])->name('share.generate');
    Route::post('/share/revoke', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'revokeSummaryLinks'])->name('share.revoke');

    // API para búsqueda de pacientes (solo médicos)
    Route::get('/api/search-patients', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'searchPatients'])->name('api.search-patients');

    // Agendar cita de telemedicina (solo médicos)
    Route::post('/schedule-telemedicine', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'scheduleTelemedicine'])->name('schedule-telemedicine');
});

// Ruta pública firmada (No requiere auth, pero sí firma válida)
Route::get('/portal/shared/{patient}', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'sharedSummary'])
    ->name('portal.shared.summary')
    ->middleware('signed');

/*
|--------------------------------------------------------------------------
| Patient Share Routes - Sistema de Compartir Información
|--------------------------------------------------------------------------
| Permite a pacientes compartir información específica con médicos externos.
| Soporta invitaciones a médicos no registrados.
*/

// Rutas públicas para acceso mediante token (no requieren auth)
Route::get('/patient-share/{token}', [\App\Http\Controllers\PatientShareController::class, 'access'])
    ->name('patient-share.access');
Route::post('/patient-share/{token}/register', [\App\Http\Controllers\PatientShareController::class, 'processRegistration'])
    ->name('patient-share.register.process')
    ->middleware('guest');

// Rutas protegidas para gestión de shares del paciente
Route::middleware(['auth', 'role:Paciente|Médico|Medico|Administrador|Super Admin'])->prefix('portal')->name('portal.')->group(function () {
    // Gestión de shares del paciente
    Route::get('/patient/{patient}/shares', [\App\Http\Controllers\PatientShareController::class, 'index'])->name('patient-shares.index');
    Route::post('/patient/{patient}/shares', [\App\Http\Controllers\PatientShareController::class, 'store'])->name('patient-shares.store');
    Route::delete('/patient-shares/{share}', [\App\Http\Controllers\PatientShareController::class, 'revoke'])->name('patient-shares.revoke');
});

// Rutas para médicos - ver shares recibidos
Route::middleware(['auth', 'role:Médico|Administrador|Super Admin'])->group(function () {
    Route::get('/my-patient-shares', [\App\Http\Controllers\PatientShareController::class, 'doctorShares'])->name('patient-shares.doctor-index');
    Route::post('/patient-shares/{share}/accept', [\App\Http\Controllers\PatientShareController::class, 'acceptInvitation'])->name('patient-share.accept');
});

/*
|--------------------------------------------------------------------------
| V2 Layout — Same controllers, new layout (component swap)
|--------------------------------------------------------------------------
| Each closure calls the real controller method, receives the Inertia\Response
| object BEFORE Laravel converts it to HTTP, and swaps the component name
| from V1 → V2. Props are identical because they come from the same controller.
*/
Route::get('/v2/dashboard', function (\Illuminate\Http\Request $request) {

    $response = app(DashboardController::class)->index($request);
    if ($response instanceof \Inertia\Response) {
        (fn () => $this->component = 'V2/Dashboard')->call($response);
    }
    return $response;
})->middleware(['auth'])->name('v2.dashboard');

Route::middleware(['auth', 'verified', 'can:access-clinical'])
    ->prefix('v2/consultations')
    ->name('v2.consultations.')
    ->group(function () {

        Route::get('/', function () {
        
            $response = app(ConsultationController::class)->index();
            (fn () => $this->component = 'V2/Consultations/Index')->call($response);
            return $response;
        })->name('index');

        Route::get('/create', function (\Illuminate\Http\Request $request) {

            $response = app(ConsultationController::class)->create($request);
            (fn () => $this->component = 'V2/Consultations/Create')->call($response);
            return $response;
        })->name('create');

        // Pantalla nueva de captura («la nota como documento»), opcional: el médico la activa desde la de
        // hoy. Mismo grupo de middleware y el mismo create(): mismas propiedades, solo cambia el componente.
        // Guarda por v2.consultations.store, igual que la de hoy. Va antes de /{consultation}.
        // Apagador sin despliegue: config/consulta_documento.php ('activa'); apagada, manda a la pantalla de hoy.
        Route::get('/create-documento', function (\Illuminate\Http\Request $request) {

            if (! config('consulta_documento.activa', true)) {
                return redirect()->route('v2.consultations.create', $request->query());
            }
            $response = app(ConsultationController::class)->create($request);
            (fn () => $this->component = 'V2/Consultations/CreateDocumento')->call($response);
            return $response;
        })->name('create-documento');

        // Si el aviso para probarla se muestra (lo pregunta ProbarConsultaNueva al abrir la pantalla de hoy).
        Route::get('/create-documento/disponible', fn () => response()->json([
            'activa' => (bool) config('consulta_documento.activa', true),
        ]))->name('create-documento.disponible');

        Route::post('/draft', [ConsultationController::class, 'createDraft'])->name('draft');

        Route::get('/pending-approval', function () {
        
            $response = app(ConsultationController::class)->pendingApproval();
            (fn () => $this->component = 'V2/Consultations/PendingApproval')->call($response);
            return $response;
        })->middleware('permission:aprobar consulta enfermeria')->name('pending-approval');

        Route::get('/{consultation}', function (\App\Models\Consultation $consultation) {
        
            $response = app(ConsultationController::class)->show($consultation);
            (fn () => $this->component = 'V2/Consultations/Show')->call($response);
            return $response;
        })->name('show');

        Route::get('/{consultation}/edit', function (\App\Models\Consultation $consultation) {

            $response = app(ConsultationController::class)->edit($consultation);
            (fn () => $this->component = 'V2/Consultations/Edit')->call($response);
            return $response;
        })->name('edit');

        // V2 POST/PUT/DELETE — same controllers, V2 route names for correct redirect
        Route::post('/', [ConsultationController::class, 'store'])->name('store');
        Route::put('/{consultation}', [ConsultationController::class, 'update'])->name('update');
        Route::delete('/{consultation}', [ConsultationController::class, 'destroy'])->name('destroy');
        Route::post('/{consultation}/approve', [ConsultationController::class, 'approve'])->name('approve');
        Route::delete('/{consultation}/reject', [ConsultationController::class, 'reject'])->name('reject');
        Route::post('/{consultation}/addendums', [ConsultationController::class, 'storeAddendum'])->name('addendums.store');
        Route::post('/{consultation}/duplicate-prescription', [ConsultationController::class, 'duplicatePrescription'])->name('duplicate-prescription');
        Route::get('/{consultation}/print-prescription', [ConsultationController::class, 'printPrescription'])->name('print-prescription');
    });

Route::middleware(['auth', 'verified', 'can:access-clinical'])
    ->prefix('v2/patients')
    ->name('v2.patients.')
    ->group(function () {

        Route::get('/', function () {
        
            $response = app(PatientController::class)->index();
            (fn () => $this->component = 'V2/Patients/Index')->call($response);
            return $response;
        })->name('index');

        Route::get('/create', function () {
        
            $response = app(PatientController::class)->create();
            (fn () => $this->component = 'V2/Patients/Create')->call($response);
            return $response;
        })->name('create');

        Route::get('/{patient}', function (\App\Models\Patient $patient) {
        
            $response = app(PatientController::class)->show($patient);
            (fn () => $this->component = 'V2/Patients/Show')->call($response);
            return $response;
        })->name('show');

        Route::get('/{patient}/graph-data', function (\App\Models\Patient $patient) {
            $user = auth()->user();
            $orgId = $user->currentOrganization?->id ?? $user->organization_id;
            abort_unless((int) $patient->organization_id === (int) $orgId, 404);

            $canViewAll = $user->hasRole(['Super Admin', 'Administrador'])
                || (int) $patient->created_by_user_id === (int) $user->id
                || (function () use ($patient, $user) {
                    $pivot = $patient->doctors()->where('users.id', $user->id)->first();
                    if (! $pivot) return false;
                    $perms = is_string($pivot->pivot->permissions ?? null)
                        ? json_decode($pivot->pivot->permissions, true)
                        : ($pivot->pivot->permissions ?? []);
                    return ! empty($perms['view_all_consultations']);
                })();

            return response()->json(
                app(\App\Domain\Clinical\Services\PatientTimelineService::class)
                    ->getGraphData($patient, $canViewAll, $user->id)
            );
        })->name('graph-data');

        // Expediente: leer una consulta al lado de la línea de tiempo (solo lectura, ConsultationPolicy::view).
        Route::get('/{patient}/consultations/{consultation}/lectura', [\App\Http\Controllers\Clinical\ExpedienteLecturaController::class, 'show'])
            ->whereNumber('consultation')
            ->name('consultations.lectura');

        Route::get('/{patient}/panel', function (\App\Models\Patient $patient) {
        
            $response = app(PatientController::class)->panel($patient);
            (fn () => $this->component = 'V2/Patients/Panel')->call($response);
            return $response;
        })->name('panel');

        Route::get('/{patient}/edit', function (\App\Models\Patient $patient) {
        
            $response = app(PatientController::class)->edit($patient);
            (fn () => $this->component = 'V2/Patients/Edit')->call($response);
            return $response;
        })->name('edit');

        Route::get('/{patient}/antecedents', function (\App\Models\Patient $patient) {
        
            $response = app(PatientAntecedentController::class)->index($patient);
            (fn () => $this->component = 'V2/Patients/Antecedents/Index')->call($response);
            return $response;
        })->name('antecedents.index');

        Route::get('/{patient}/consultations', function (\App\Models\Patient $patient) {
        
            $response = app(PatientConsultationController::class)->index($patient);
            (fn () => $this->component = 'V2/Patients/Consultations/Index')->call($response);
            return $response;
        })->name('consultations.index');

        Route::get('/{patient}/consultations/create', function (\App\Models\Patient $patient, \Illuminate\Http\Request $request) {

            $response = app(PatientConsultationController::class)->create($patient, $request);
            (fn () => $this->component = 'V2/Patients/Consultations/Create')->call($response);
            return $response;
        })->name('consultations.create');

        // V2 POST/PUT/DELETE — same controllers, V2 route names for correct redirect
        Route::post('/', [PatientController::class, 'store'])->name('store');
        // Aviso de posible duplicado antes de guardar el alta (solo lectura).
        Route::post('/check-duplicates', [\App\Http\Controllers\V2\PatientDuplicateController::class, 'check'])
            ->middleware('throttle:60,1,pacientes-duplicados')->name('check-duplicates');
        Route::put('/{patient}', [PatientController::class, 'update'])->name('update');
        // Fusionar un expediente duplicado (una médica usuaria, 2026-10-28): vista previa y fusión con el comando de soporte.
        Route::get('/{patient}/merge/preview', [\App\Http\Controllers\V2\PatientMergeController::class, 'preview'])->whereNumber('patient')->name('merge.preview');
        Route::post('/{patient}/merge', [\App\Http\Controllers\V2\PatientMergeController::class, 'store'])->whereNumber('patient')->name('merge');
        Route::delete('/{patient}', [PatientController::class, 'destroy'])->name('destroy');

        Route::post('/{patient}/antecedents', [PatientAntecedentController::class, 'store'])->name('antecedents.store');
        Route::put('/{patient}/antecedents/{antecedent}', [PatientAntecedentController::class, 'update'])->name('antecedents.update');
        Route::delete('/{patient}/antecedents/{antecedent}', [PatientAntecedentController::class, 'destroy'])->name('antecedents.destroy');

        Route::post('/{patient}/consultations', [PatientConsultationController::class, 'store'])->name('consultations.store');
        Route::put('/{patient}/consultations/{consultation}', [PatientConsultationController::class, 'update'])->name('consultations.update');
        Route::delete('/{patient}/consultations/{consultation}', [PatientConsultationController::class, 'destroy'])->name('consultations.destroy');
    });

Route::middleware(['auth', 'verified'])
    ->group(function () {
        Route::get('/v2/profile', function () {

            $response = app(ProfileController::class)->edit(request());
            (fn () => $this->component = 'V2/Profile/Edit')->call($response);
            return $response;
        })->name('v2.profile.edit');

        Route::patch('/v2/profile', [ProfileController::class, 'updateV2'])->name('v2.profile.update');
        Route::patch('/v2/profile/patient-data', [ProfileController::class, 'updatePatientSelf'])->name('v2.profile.patient-update');
        Route::delete('/v2/profile', [ProfileController::class, 'destroy'])->name('v2.profile.destroy');

        Route::get('/v2/files', function (\Illuminate\Http\Request $request) {
        
            $response = app(StoredFileController::class)->index($request);
            (fn () => $this->component = 'V2/Files/Index')->call($response);
            return $response;
        })->name('v2.files.index');

        Route::get('/v2/dashboard/widgets', function () {
        
            return Inertia::render('V2/Dashboard/Widgets/Index');
        })->name('v2.dashboard.widgets');
    });

Route::middleware(['auth'])->group(function () {
    Route::get('/v2/onboarding', function (\Illuminate\Http\Request $request) {
        $response = app(\App\Http\Controllers\Auth\OnboardingController::class)->index();

        // Si el controller retorna un redirect (onboarding ya completo), respetarlo
        if ($response instanceof \Illuminate\Http\RedirectResponse) {
            return redirect()->route('v2.dashboard');
        }

        (fn () => $this->component = 'V2/Auth/Onboarding')->call($response);
        return $response;
    })->name('v2.onboarding.index');

    Route::post('/v2/onboarding', function (\Illuminate\Http\Request $request) {
        return app(\App\Http\Controllers\Auth\OnboardingController::class)->store($request);
    })->name('v2.onboarding.store');

    // Validación CURP vs RENAPO (Verificamex, cada consulta cobra). Sin estos candados bastaba la sesión para gastar
    // consultas y para reescribir la identidad de pacientes con valores del navegador. Ahora: acceso clínico, límite
    // por minuto en la consulta, y la Policy del paciente + la validación guardada en los FormRequest.
    Route::post('/v2/identity/validate-curp', [\App\Http\Controllers\V2\Identity\CurpValidationController::class, 'validateCurp'])
        ->middleware(['verified', 'can:access-clinical', 'throttle:10,1,renapo-curp'])
        ->name('v2.identity.validate-curp');
    Route::post('/v2/identity/apply-renapo', [\App\Http\Controllers\V2\Identity\CurpValidationController::class, 'applyRenapoData'])
        ->middleware(['verified', 'can:access-clinical'])
        ->name('v2.identity.apply-renapo');

    // IA: extracción de datos desde foto de INE para prellenar ficha de paciente
    Route::post('/v2/identity/ine/extract', [\App\Http\Controllers\V2\Identity\IneExtractionController::class, 'extract'])
        ->name('v2.identity.ine.extract');

    // Banderas de crisis del Acompañante — vista del médico (sin contenido)
    Route::get('/v2/crisis-flags', [\App\Http\Controllers\V2\CrisisFlagsController::class, 'index'])
        ->name('v2.crisis-flags.index');
    Route::patch('/v2/crisis-flags/{flag}/ack', [\App\Http\Controllers\V2\CrisisFlagsController::class, 'acknowledge'])
        ->name('v2.crisis-flags.ack');


    // Transcripciones IA del paciente (visor para especialistas; bitácora de lectura). Leerlas también es IA clínica:
    // rol clínico antes de resolver al paciente y mismo establecimiento en el controlador (A2, 2026-11-29).
    Route::get('/v2/patients/{patient}/transcripciones-ia', [\App\Http\Controllers\V2\AiTranscriptController::class, 'index'])
        ->middleware('ia.rol:clinica')->name('v2.ai-transcripts.index');
    Route::get('/v2/patients/{patient}/transcripciones-ia/{conversation}', [\App\Http\Controllers\V2\AiTranscriptController::class, 'show'])
        ->middleware('ia.rol:clinica')->name('v2.ai-transcripts.show');
    Route::post('/v2/patients/{patient}/transcripciones-ia/{conversation}/resumen', [\App\Http\Controllers\V2\AiTranscriptController::class, 'summarize'])
        ->middleware(['ia.rol:clinica', 'throttle:20,60,transcripcion-resumen'])
        ->name('v2.ai-transcripts.summarize');

    // El Residente — asistente IA contextual (chat SSE + confirmación de recibo)
    Route::post('/v2/residente/chat', [\App\Http\Controllers\V2\ResidenteController::class, 'chat'])
        ->name('v2.residente.chat');
    // Acompañante psicológico — consentimiento explícito (solo pacientes)
    Route::post('/v2/acompanante/consent', [\App\Http\Controllers\V2\ResidenteController::class, 'consentAcompanante'])
        ->name('v2.acompanante.consent');
    Route::post('/v2/acompanante/share', [\App\Http\Controllers\V2\ResidenteController::class, 'shareAcompanante'])
        ->middleware('throttle:10,60,acompanante-compartir') // máx 10 enlaces/hora por usuario
        ->name('v2.acompanante.share');
    Route::get('/v2/acompanante/history', [\App\Http\Controllers\V2\ResidenteController::class, 'historyAcompanante'])
        ->name('v2.acompanante.history');
    Route::get('/v2/acompanante/conversations', [\App\Http\Controllers\V2\ResidenteController::class, 'conversationsAcompanante'])
        ->name('v2.acompanante.conversations');
    Route::post('/v2/residente/receipt/confirm', [\App\Http\Controllers\V2\ResidenteController::class, 'confirmReceipt'])
        ->name('v2.residente.receipt.confirm');
    // Borradores del Residente del expediente: solo personal clínico (gate ia-clinica, ClinicalAiAccess). El chat
    // revisa el rol dentro del controlador porque el scope consultorio sigue abierto al personal no clínico.
    Route::post('/v2/residente/consultation/confirm', [\App\Http\Controllers\V2\ResidenteController::class, 'confirmConsultation'])
        ->middleware('ia.rol:clinica')->name('v2.residente.consultation.confirm');
    Route::post('/v2/residente/antecedent/confirm', [\App\Http\Controllers\V2\ResidenteController::class, 'confirmAntecedents'])
        ->middleware('ia.rol:clinica')->name('v2.residente.antecedent.confirm');
    Route::post('/v2/residente/prescription/confirm', [\App\Http\Controllers\V2\ResidenteController::class, 'confirmPrescriptions'])
        ->middleware('ia.rol:clinica')->name('v2.residente.prescription.confirm');
    Route::post('/v2/residente/study-order/confirm', [\App\Http\Controllers\V2\ResidenteController::class, 'confirmStudyOrders'])
        ->middleware('ia.rol:clinica')->name('v2.residente.study-order.confirm');
    Route::post('/v2/residente/attachment/upload', [\App\Http\Controllers\V2\ResidenteController::class, 'uploadAttachment'])
        ->name('v2.residente.attachment.upload');
    Route::post('/v2/residente/attachment/confirm', [\App\Http\Controllers\V2\ResidenteController::class, 'confirmAttachment'])
        ->name('v2.residente.attachment.confirm');
    Route::post('/v2/residente/result/interpret', [\App\Http\Controllers\V2\ResidenteController::class, 'interpretResult'])
        ->middleware('ia.rol:clinica')->name('v2.residente.result.interpret');
    Route::post('/v2/residente/transcribe', [\App\Http\Controllers\V2\ResidenteController::class, 'transcribe'])
        ->name('v2.residente.transcribe');

    // IA: Sugerencia de fenotipo de obesidad (nutrition_bariatric)
    Route::post('/v2/ai/phenotype-suggestion', [\App\Http\Controllers\V2\AiPhenotypeSuggestionController::class, 'suggest'])
        ->middleware('ia.rol:clinica')->name('v2.ai.phenotype-suggestion');
});

/*
|--------------------------------------------------------------------------
| V2 Test Route — Vuetify 3 Entry Point (uses app-v2.blade.php)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    Route::get('/v2/test', function () {
    
        return Inertia::render('Test');
    })->name('v2.test');
});

/*
|--------------------------------------------------------------------------
| V2 Admin Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Super Admin|Administrador|Médico|Asistente|Enfermería'])
    ->prefix('v2/admin')
    ->name('v2.admin.')
    ->group(function () {

        Route::get('/services', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\Admin\ServiceController::class)->index($request);
            (fn () => $this->component = 'V2/Admin/Services/Index')->call($response);
            return $response;
        })->name('services.index');
    });

/*
|--------------------------------------------------------------------------
| V2 Clinical Routes (Doctors)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'can:access-clinical'])
    ->prefix('v2/clinical')
    ->name('v2.clinical.')
    ->group(function () {

        Route::get('/doctors', function () {
        
            $response = app(\App\Http\Controllers\Clinical\DoctorController::class)->index();
            (fn () => $this->component = 'V2/Clinical/Doctors/Index')->call($response);
            return $response;
        })->name('doctors.index');

        Route::get('/agenda', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\Clinical\AppointmentController::class)->index($request);
            (fn () => $this->component = 'V2/Clinical/AgendaManager')->call($response);
            return $response;
        })->name('agenda.index');

        Route::get('/doctor-resources', function (\Illuminate\Http\Request $request) {
        
            $response = app(DoctorResourceController::class)->index($request);
            (fn () => $this->component = 'V2/DoctorResources/Index')->call($response);
            return $response;
        })->name('doctor-resources.index');

        Route::get('/doctor-resources/create', function () {
        
            $response = app(DoctorResourceController::class)->create();
            (fn () => $this->component = 'V2/DoctorResources/Create')->call($response);
            return $response;
        })->name('doctor-resources.create');

        Route::get('/doctor-resources/{doctorResource}/edit', function (\App\Models\DoctorResource $doctorResource) {
        
            $response = app(DoctorResourceController::class)->edit($doctorResource);
            (fn () => $this->component = 'V2/DoctorResources/Create')->call($response);
            return $response;
        })->name('doctor-resources.edit');

        Route::post('/doctor-resources', function () {
            $response = app()->call([app(DoctorResourceController::class), 'store']);
            if ($response instanceof \Illuminate\Http\RedirectResponse) {
                return redirect()->route('v2.clinical.doctor-resources.index')
                    ->with('success', 'Recurso creado exitosamente.');
            }
            return $response;
        })->name('doctor-resources.store');

        Route::put('/doctor-resources/{doctorResource}', function (\App\Models\DoctorResource $doctorResource) {
            $response = app()->call(
                [app(DoctorResourceController::class), 'update'],
                ['doctorResource' => $doctorResource]
            );
            if ($response instanceof \Illuminate\Http\RedirectResponse) {
                return redirect()->route('v2.clinical.doctor-resources.index')
                    ->with('success', 'Recurso actualizado exitosamente.');
            }
            return $response;
        })->name('doctor-resources.update');

        Route::get('/doctor-resources/{doctorResource}', function (\App\Models\DoctorResource $doctorResource) {
        
            $response = app(DoctorResourceController::class)->show($doctorResource);
            (fn () => $this->component = 'V2/DoctorResources/Show')->call($response);
            return $response;
        })->name('doctor-resources.show');

        Route::get('/diagnoses', function () {
        
            return Inertia::render('V2/Clinical/Diagnoses/Index');
        })->name('diagnoses.index');
    });

/*
|--------------------------------------------------------------------------
| V2 Catalogs Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'can:access-clinical'])
    ->prefix('v2/catalogs')
    ->name('v2.catalogs.')
    ->group(function () {

        Route::get('/mx-states', function () {
        
            $response = app(\App\Http\Controllers\Catalog\MxStateController::class)->index();
            (fn () => $this->component = 'V2/Catalogs/MxStates/Index')->call($response);
            return $response;
        })->name('mx-states.index');

        Route::get('/mx-postal-codes', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\Catalog\MxPostalCodeController::class)->index($request);
            (fn () => $this->component = 'V2/Catalogs/MxPostalCodes/Index')->call($response);
            return $response;
        })->name('mx-postal-codes.index');
    });

/*
|--------------------------------------------------------------------------
| V2 Admin Routes (Users, Receipts, Settings)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Super Admin|Administrador|Médico|Asistente|Enfermería'])
    ->prefix('v2/admin')
    ->name('v2.admin.')
    ->group(function () {

        Route::get('/users', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\Admin\UserController::class)
                ->index($request, app(\App\Domain\Identity\Services\UserActivityMetricsService::class));
            (fn () => $this->component = 'V2/Admin/Users/Index')->call($response);
            return $response;
        })->name('users.index');

        Route::get('/receipts', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\Admin\ReceiptController::class)->index($request);
            (fn () => $this->component = 'V2/Admin/Receipts/Index')->call($response);
            return $response;
        })->name('receipts.index');

        Route::get('/receipts/create', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\Admin\ReceiptController::class)->create($request);
            (fn () => $this->component = 'V2/Admin/Receipts/Create')->call($response);
            return $response;
        })->name('receipts.create');

        Route::post('/receipts', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\Admin\ReceiptController::class)->store($request);
            // Interceptar redirect V1 → V2
            if ($response instanceof \Illuminate\Http\RedirectResponse) {
                $url = $response->getTargetUrl();
                if (preg_match('#/admin/receipts/(\d+)#', $url, $m)) {
                    return redirect()->route('v2.admin.receipts.show', $m[1])
                        ->with('success', 'Recibo generado exitosamente');
                }
            }
            return $response;
        })->name('receipts.store');

        Route::get('/receipts/{receipt}', function (\App\Models\Receipt $receipt) {
        
            $response = app(\App\Http\Controllers\Admin\ReceiptController::class)->show($receipt);
            (fn () => $this->component = 'V2/Admin/Receipts/Show')->call($response);
            return $response;
        })->name('receipts.show');

        Route::get('/templates', function () {
        
            $response = app(\App\Http\Controllers\PrescriptionTemplateController::class)->index();
            (fn () => $this->component = 'V2/Admin/Templates/Index')->call($response);
            return $response;
        })->name('templates.index');

        Route::get('/templates/designer/{template?}', function (?string $template = null) {
        
            $templateModel = $template ? \App\Models\PrescriptionTemplate::findOrFail($template) : null;
            $response = app(\App\Http\Controllers\PrescriptionTemplateController::class)->designer($templateModel);
            (fn () => $this->component = 'V2/Admin/Templates/Designer')->call($response);
            return $response;
        })->name('templates.designer');

        Route::post('/templates', function () {
            $response = app()->call([app(\App\Http\Controllers\PrescriptionTemplateController::class), 'store']);
            if ($response instanceof \Illuminate\Http\RedirectResponse) {
                // Extract template ID from redirect URL
                $url = $response->getTargetUrl();
                if (preg_match('#/templates/designer/(\d+)#', $url, $m)) {
                    return redirect()->route('v2.admin.templates.designer', $m[1])
                        ->with('success', 'Plantilla creada exitosamente.');
                }
                return redirect()->route('v2.admin.templates.index')
                    ->with('success', 'Plantilla creada exitosamente.');
            }
            return $response;
        })->name('templates.store');

        Route::match(['put', 'post'], '/templates/{template}', function (\App\Models\PrescriptionTemplate $template) {
            $response = app()->call(
                [app(\App\Http\Controllers\PrescriptionTemplateController::class), 'update'],
                ['template' => $template]
            );
            if ($response instanceof \Illuminate\Http\RedirectResponse) {
                return redirect()->route('v2.admin.templates.designer', $template->id)
                    ->with('success', 'Plantilla actualizada exitosamente.');
            }
            return $response;
        })->name('templates.update');

        Route::delete('/templates/{template}', function (\App\Models\PrescriptionTemplate $template) {
            $response = app(\App\Http\Controllers\PrescriptionTemplateController::class)->destroy($template);
            if ($response instanceof \Illuminate\Http\RedirectResponse) {
                return redirect()->route('v2.admin.templates.index')
                    ->with('success', 'Plantilla eliminada exitosamente.');
            }
            return $response;
        })->name('templates.destroy');

        Route::get('/templates/{template}/calibration', [\App\Http\Controllers\PrescriptionTemplateController::class, 'calibration'])
            ->name('templates.calibration');
        Route::get('/templates/options/{type}', [\App\Http\Controllers\PrescriptionTemplateController::class, 'options'])
            ->name('templates.options');

        Route::get('/debug', function () {
        
            $response = app(\App\Http\Controllers\Admin\DebugController::class)->index();
            (fn () => $this->component = 'V2/Admin/Debug/Index')->call($response);
            return $response;
        })->name('debug.index');
    });

Route::middleware(['auth', 'verified', 'permission:configurar sistema'])
    ->prefix('v2/admin/settings')
    ->name('v2.admin.settings.')
    ->group(function () {

        Route::get('/', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\SystemSettingController::class)->index($request);
            (fn () => $this->component = 'V2/SystemSettings/Index')->call($response);
            return $response;
        })->name('index');
    });

/*
|--------------------------------------------------------------------------
| V2 Invitations Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])
    ->prefix('v2')
    ->name('v2.')
    ->group(function () {

        Route::get('/invitations', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\InvitationController::class)->index($request);
            (fn () => $this->component = 'V2/Invitations/Index')->call($response);
            return $response;
        })->name('invitations.index');

        Route::get('/messages', function () {
        
            $response = app(\App\Http\Controllers\Api\MessageController::class)->index(request());
            (fn () => $this->component = 'V2/Messages/Index')->call($response);
            return $response;
        })->name('messages.index');
    });

/*
|--------------------------------------------------------------------------
| V2 Admin Routes (Reports, Receipts Create)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Super Admin|Administrador|Médico|Asistente|Enfermería'])
    ->prefix('v2/admin')
    ->name('v2.admin.')
    ->group(function () {

        Route::get('/reports', function (\Illuminate\Http\Request $request) {

            $response = app(\App\Http\Controllers\Admin\ReportsController::class)->index($request);
            (fn () => $this->component = 'V2/Admin/Reports/Index')->call($response);
            return $response;
        })->name('reports.index');

        Route::get('/reports/cash-cut', function (\Illuminate\Http\Request $request) {

            $response = app(\App\Http\Controllers\Admin\ReportsController::class)->cashCut($request);
            (fn () => $this->component = 'V2/Admin/Reports/CashCut')->call($response);
            return $response;
        })->name('reports.cash-cut');
    });

/*
|--------------------------------------------------------------------------
| V2 Admin Routes — Medical Clients (Super Admin only)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Super Admin'])
    ->prefix('v2/admin/clients')
    ->name('v2.admin.clients.')
    ->group(function () {

        // GET /v2/admin/clients → Index
        Route::get('/', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\Admin\MedicalClientController::class)->index($request);
            (fn () => $this->component = 'V2/Admin/Clients/Index')->call($response);
            return $response;
        })->name('index');

        // GET /v2/admin/clients/{client} → Show
        Route::get('/{client}', function (\App\Models\MedicalClient $client) {
            $response = app(\App\Http\Controllers\Admin\MedicalClientController::class)->show($client);
            (fn () => $this->component = 'V2/Admin/Clients/Show')->call($response);
            return $response;
        })->name('show');

        // POST /v2/admin/clients → Store
        Route::post('/', function (\Illuminate\Http\Request $request) {
            return app()->call(
                [\App\Http\Controllers\Admin\MedicalClientController::class, 'store'],
                ['request' => $request]
            );
        })->name('store');

        // PUT /v2/admin/clients/{client} → Update
        Route::put('/{client}', function (\Illuminate\Http\Request $request, \App\Models\MedicalClient $client) {
            return app()->call(
                [\App\Http\Controllers\Admin\MedicalClientController::class, 'update'],
                ['request' => $request, 'client' => $client]
            );
        })->name('update');

        // POST /v2/admin/clients/{client}/offices → Store Office
        Route::post('/{client}/offices', function (\Illuminate\Http\Request $request, \App\Models\MedicalClient $client) {
            return app()->call(
                [\App\Http\Controllers\Admin\MedicalClientController::class, 'storeOffice'],
                ['request' => $request, 'client' => $client]
            );
        })->name('offices.store');

        // PUT /v2/admin/clients/{client}/offices/{office} → Update Office
        Route::put('/{client}/offices/{office}', function (\Illuminate\Http\Request $request, \App\Models\MedicalClient $client, \App\Models\ClientOffice $office) {
            return app()->call(
                [\App\Http\Controllers\Admin\MedicalClientController::class, 'updateOffice'],
                ['request' => $request, 'client' => $client, 'office' => $office]
            );
        })->name('offices.update');

        // DELETE /v2/admin/clients/{client}/offices/{office} → Destroy Office
        Route::delete('/{client}/offices/{office}', function (\App\Models\MedicalClient $client, \App\Models\ClientOffice $office) {
            return app(\App\Http\Controllers\Admin\MedicalClientController::class)->destroyOffice($client, $office);
        })->name('offices.destroy');

        // POST /v2/admin/clients/{client}/staff → Store Staff
        Route::post('/{client}/staff', function (\Illuminate\Http\Request $request, \App\Models\MedicalClient $client) {
            return app()->call(
                [\App\Http\Controllers\Admin\MedicalClientController::class, 'storeStaff'],
                ['request' => $request, 'client' => $client]
            );
        })->name('staff.store');

        // DELETE /v2/admin/clients/{client}/staff/{staff} → Destroy Staff
        Route::delete('/{client}/staff/{staff}', function (\App\Models\MedicalClient $client, \App\Models\ClientStaff $staff) {
            return app()->call(
                [\App\Http\Controllers\Admin\MedicalClientController::class, 'destroyStaff'],
                ['client' => $client, 'staff' => $staff]
            );
        })->name('staff.destroy');

        // POST /v2/admin/clients/{client}/payments → Store Payment
        Route::post('/{client}/payments', function (\Illuminate\Http\Request $request, \App\Models\MedicalClient $client) {
            return app()->call(
                [\App\Http\Controllers\Admin\MedicalClientController::class, 'storePayment'],
                ['request' => $request, 'client' => $client]
            );
        })->name('payments.store');
    });

/*
|--------------------------------------------------------------------------
| V2 Team Routes (Médicos — Mi Equipo)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Médico|Super Admin'])
    ->prefix('v2')
    ->name('v2.')
    ->group(function () {

        Route::get('/team', function () {
            $response = app(\App\Http\Controllers\V2\DoctorTeamController::class)->index();
            (fn () => $this->component = 'V2/Team/Index')->call($response);
            return $response;
        })->name('team.index');

        Route::post('/team', [\App\Http\Controllers\V2\DoctorTeamController::class, 'store'])
            ->name('team.store');

        // El invitado acepta o rechaza: el vínculo no da acceso hasta que acepta.
        Route::post('/team/invitations/{invitation}/accept', [\App\Http\Controllers\V2\DoctorTeamController::class, 'accept'])
            ->whereNumber('invitation')->name('team.accept');
        Route::post('/team/invitations/{invitation}/decline', [\App\Http\Controllers\V2\DoctorTeamController::class, 'decline'])
            ->whereNumber('invitation')->name('team.decline');

        Route::delete('/team/{member}', [\App\Http\Controllers\V2\DoctorTeamController::class, 'destroy'])
            ->name('team.destroy');
    });

/*
|--------------------------------------------------------------------------
| V2 Psychology Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'can:access-clinical'])
    ->prefix('v2/psychology')
    ->name('v2.psychology.')
    ->group(function () {

        Route::get('/{patient}/notes', function (\App\Models\Patient $patient) {
        
            $response = app(\App\Http\Controllers\PsychologyNoteController::class)->index($patient);
            (fn () => $this->component = 'V2/Psychology/Index')->call($response);
            return $response;
        })->name('notes.index');

        Route::get('/{patient}/notes/create', function (\App\Models\Patient $patient) {
        
            $response = app(\App\Http\Controllers\PsychologyNoteController::class)->create($patient);
            (fn () => $this->component = 'V2/Psychology/Create')->call($response);
            return $response;
        })->name('notes.create');

        Route::get('/{patient}/notes/{note}', function (\App\Models\Patient $patient, \App\Models\PsychologyNote $note) {

            $response = app(\App\Http\Controllers\PsychologyNoteController::class)->show($note);
            (fn () => $this->component = 'V2/Psychology/Show')->call($response);
            return $response;
        })->name('notes.show');

        Route::post('/{patient}/notes', [\App\Http\Controllers\PsychologyNoteController::class, 'store'])
            ->name('notes.store');

        Route::put('/{patient}/notes/{note}', [\App\Http\Controllers\PsychologyNoteController::class, 'update'])
            ->name('notes.update');

        Route::delete('/{patient}/notes/{note}', [\App\Http\Controllers\PsychologyNoteController::class, 'destroy'])
            ->name('notes.destroy');
    });

/*
|--------------------------------------------------------------------------
| V2 Settings Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])
    ->prefix('v2/settings')
    ->name('v2.settings.')
    ->group(function () {

        Route::get('/', function () {
        
            $response = app(\App\Http\Controllers\SettingsController::class)->index();
            (fn () => $this->component = 'V2/Settings/Index')->call($response);
            return $response;
        })->name('index');

        // e.firma (Cumplimiento 2026, Fase 2): subir una vez, desbloquear por jornada, bloquear.
        Route::get('/efirma', [\App\Http\Controllers\Signing\EfirmaController::class, 'show'])->name('efirma');
        Route::post('/efirma', [\App\Http\Controllers\Signing\EfirmaController::class, 'store'])->middleware('throttle:10,60,efirma-subir')->name('efirma.store');
        Route::post('/efirma/desbloquear', [\App\Http\Controllers\Signing\EfirmaController::class, 'unlock'])->middleware('throttle:10,1,efirma-desbloquear')->name('efirma.unlock');
        Route::post('/efirma/bloquear', [\App\Http\Controllers\Signing\EfirmaController::class, 'lock'])->name('efirma.lock');

        Route::get('/locale', function () {
        
            $response = app(\App\Http\Controllers\SettingsLocaleController::class)->index();
            (fn () => $this->component = 'V2/Settings/Locale')->call($response);
            return $response;
        })->name('locale');

        Route::get('/specialties', function () {
        
            $response = app(\App\Http\Controllers\SettingsSpecialtyController::class)->index();
            (fn () => $this->component = 'V2/Settings/Specialties')->call($response);
            return $response;
        })->name('specialties');

        Route::get('/ui', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\SettingsController::class)->ui($request);
            (fn () => $this->component = 'V2/Settings/Ui')->call($response);
            return $response;
        })->name('ui');

        Route::get('/diets', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\SettingsDietController::class)->index($request);
            (fn () => $this->component = 'V2/Settings/Diets')->call($response);
            return $response;
        })->name('diets');

        Route::get('/diets/ingredients', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\SettingsDietController::class)->ingredients($request);
            (fn () => $this->component = 'V2/Settings/Diets/Ingredients')->call($response);
            return $response;
        })->name('diets.ingredients');

        Route::get('/diets/recipes', function (\Illuminate\Http\Request $request) {

            $response = app(\App\Http\Controllers\SettingsDietController::class)->recipes($request);
            (fn () => $this->component = 'V2/Settings/Diets/Recipes')->call($response);
            return $response;
        })->name('diets.recipes');

        Route::get('/diets/plans', function (\Illuminate\Http\Request $request) {

            $response = app(\App\Http\Controllers\SettingsDietController::class)->plans($request);
            (fn () => $this->component = 'V2/Settings/Diets/Plans')->call($response);
            return $response;
        })->name('diets.plans');

        Route::get('/region-language', function () {

            return Inertia::render('V2/Settings/RegionLanguage');
        })->name('region-language');

        Route::get('/consultations-access', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\SettingsConsultationsAccessController::class)->index($request);
            (fn () => $this->component = 'V2/Settings/ConsultationsAccess')->call($response);
            return $response;
        })->name('consultations-access');
    });

/*
|--------------------------------------------------------------------------
| V2 Patient Share Routes
|--------------------------------------------------------------------------
*/

// Public: access via token (renders Invalid, Register, or View)
Route::get('/v2/patient-share/{token}', function (string $token) {

    $response = app(\App\Http\Controllers\PatientShareController::class)->access($token);
    if ($response instanceof \Inertia\Response) {
        $component = (fn () => $this->component)->call($response);
        $map = [
            'PatientShare/Invalid' => 'V2/PatientShare/Invalid',
            'PatientShare/Register' => 'V2/PatientShare/Register',
            'PatientShare/View' => 'V2/PatientShare/View',
        ];
        if (isset($map[$component])) {
            (fn () => $this->component = $map[$component])->call($response);
        }
    }
    return $response;
})->name('v2.patient-share.access');

// Doctor: received shares
Route::middleware(['auth', 'role:Médico|Administrador|Super Admin'])
    ->get('/v2/my-patient-shares', function () {
    
        $response = app(\App\Http\Controllers\PatientShareController::class)->doctorShares();
        (fn () => $this->component = 'V2/PatientShare/DoctorIndex')->call($response);
        return $response;
    })->name('v2.patient-shares.doctor-index');

// Portal: patient share management
Route::middleware(['auth', 'role:Paciente|Médico|Medico|Administrador|Super Admin'])
    ->get('/v2/portal/patient/{patient}/shares', function (\App\Models\Patient $patient) {
    
        $response = app(\App\Http\Controllers\PatientShareController::class)->index($patient);
        (fn () => $this->component = 'V2/Portal/Shares/Index')->call($response);
        return $response;
    })->name('v2.portal.patient-shares.index');

/*
|--------------------------------------------------------------------------
| V2 Patient Portal Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:Paciente|Médico|Medico|admin|Administrador|Super Admin'])
    ->prefix('v2/portal')
    ->name('v2.portal.')
    ->group(function () {

        Route::get('/', function () {
        
            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->index();
            (fn () => $this->component = 'V2/PatientPortal/Index')->call($response);
            return $response;
        })->name('index');

        Route::get('/history', function (\Illuminate\Http\Request $request) {
        
            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->history($request);
            (fn () => $this->component = 'V2/PatientPortal/History')->call($response);
            return $response;
        })->name('history');

        Route::get('/consultation/{consultation}', function (\App\Models\Consultation $consultation) {

            // NO se fuerza el componente: showConsultation elige según el rol
            // (paciente → V2/PatientPortal/ConsultationDetail tema A;
            //  médico → V2/Consultations/Show, vista clínica completa).
            return app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->showConsultation($consultation);
        })->name('consultation.show');

        // Impresión de receta para paciente: vigente sin marca, vencida con marca de agua.
        Route::get('/consultation/{consultation}/print-prescription', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'printPrescription'])
            ->name('consultation.print-prescription');

        // Idioma/región del paciente (el globo del header del portal)
        Route::patch('/locale', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'updateLocale'])
            ->name('locale');

        // Archivo de un resultado de laboratorio (dueño del expediente o personal con acceso a él)
        Route::get('/results/{result}/file', \App\Http\Controllers\PatientPortal\PortalLabResultFileController::class)
            ->whereNumber('result')
            ->name('results.file');

        // PDF del plan de alimentación (solo dueño; URL firmada GCS)
        Route::get('/diet-plan/{plan}/pdf', [\App\Http\Controllers\PatientPortal\PatientPortalController::class, 'dietPlanPdf'])
            ->name('diet-plan.pdf');

        Route::get('/documents', function () {
        
            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->documents();
            (fn () => $this->component = 'V2/PatientPortal/Documents')->call($response);
            return $response;
        })->name('documents');

        Route::get('/appointments', function () {

            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->appointments();
            (fn () => $this->component = 'V2/PatientPortal/Appointments')->call($response);
            return $response;
        })->name('appointments');

        // Resumen de paciente específico (para médicos)
        Route::get('/patient/{patient}', function (\App\Models\Patient $patient) {

            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->showPatientSummary($patient);
            (fn () => $this->component = 'V2/PatientPortal/Index')->call($response);
            return $response;
        })->name('patient.summary');

        // Historial de un paciente específico (para médicos)
        Route::get('/patient/{patient}/history', function (\App\Models\Patient $patient) {

            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->patientHistory($patient);
            (fn () => $this->component = 'V2/PatientPortal/History')->call($response);
            return $response;
        })->name('patient.history');

        // Documentos de un paciente específico (para médicos)
        Route::get('/patient/{patient}/documents', function (\App\Models\Patient $patient) {

            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->patientDocuments($patient);
            (fn () => $this->component = 'V2/PatientPortal/Documents')->call($response);
            return $response;
        })->name('patient.documents');

        // Citas de un paciente específico (para médicos)
        Route::get('/patient/{patient}/appointments', function (\App\Models\Patient $patient) {

            $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->patientAppointments($patient);
            (fn () => $this->component = 'V2/PatientPortal/Appointments')->call($response);
            return $response;
        })->name('patient.appointments');
    });

// Cuestionario de entrada del paciente ("Mi historia clínica"): solo pacientes.
Route::middleware(['auth', 'role:Paciente'])
    ->prefix('v2/portal/historia-clinica')
    ->name('v2.portal.intake')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\PatientPortal\PatientIntakeController::class, 'show']);
        Route::post('/{step}', [\App\Http\Controllers\PatientPortal\PatientIntakeController::class, 'save'])
            ->whereIn('step', \App\Domain\Clinical\Services\PatientIntakeService::STEPS)
            ->middleware('throttle:60,1,historia-clinica-paso')
            ->name('.save');
    });

// PDF de receta para la app móvil (firmado, sin sesión web, 15 min)
Route::get('/patient-rx/{consultation}/{patient}', function (\App\Models\Consultation $consultation, string $patient, \Illuminate\Http\Request $request, \App\Domain\Clinical\Services\PrescriptionVigencyService $vigency) {
    $p = \App\Models\Patient::where('public_id', $patient)->firstOrFail();
    abort_unless((int) $consultation->patient_id === (int) $p->id, 403);
    // Reutiliza el render del portal, autenticando al usuario dueño del expediente.
    if ($p->user_id) {
        \Illuminate\Support\Facades\Auth::onceUsingId($p->user_id);
    }

    return app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)
        ->printPrescription($consultation, $request, $vigency);
})->middleware('signed')->name('patient.prescription.pdf');

// Acompañante: transcripción compartida por el paciente (firmada, sin auth, solo lectura)
Route::get('/v2/acompanante/compartido/{patient}/{conversation}', [\App\Http\Controllers\V2\ResidenteController::class, 'sharedAcompanante'])
    ->middleware('signed')
    ->name('acompanante.shared');

// V2 Portal: shared summary (signed, no auth) — usa public_id, sin route model binding
Route::get('/v2/portal/shared/{patient}', function (string $publicId) {
    $request = request();
    $response = app(\App\Http\Controllers\PatientPortal\PatientPortalController::class)->sharedSummary($request, $publicId);
    (fn () => $this->component = 'V2/PatientPortal/SharedSummary')->call($response);
    return $response;
})->middleware('signed')->name('v2.portal.shared.summary');

/*
|--------------------------------------------------------------------------
| V2 Auth Routes (guest — POST sigue a rutas V1)
|--------------------------------------------------------------------------
*/
Route::middleware(['guest'])->group(function () {

    Route::get('/v2/login', function () {

        return Inertia::render('V2/Auth/Login', [
            'canDemoLogin' => (bool) config('demo.enabled'),
        ]);
    })->name('v2.login');

    Route::post('/v2/login', function (\Illuminate\Http\Request $request) {
        $request->session()->put('url.intended', route('v2.dashboard'));
        return app(\App\Http\Controllers\Auth\AuthenticatedSessionController::class)->store($request);
    })->name('v2.login.store');

    // Cuenta demo compartida — entra sin password (ver config/demo.php)
    Route::post('/v2/demo-login', \App\Http\Controllers\Auth\DemoLoginController::class)
        ->middleware('throttle:10,1,demo-login')
        ->name('demo.login');

    // Sandbox demo efímero (plan 2026-07-29): cada visitante recibe su propia
    // organización desechable como médico o como paciente. Usa todo el sistema
    // —incluida la IA— y al expirar se borra completa.
    Route::post('/demo/start/{role}', [\App\Http\Controllers\DemoSessionController::class, 'start'])
        ->whereIn('role', ['medico', 'paciente'])
        ->middleware('throttle:6,1,demo-iniciar')
        ->name('demo.start');

    Route::get('/v2/register', [\App\Http\Controllers\Auth\RegisteredUserController::class, 'create'])
        ->name('v2.register');

    Route::get('/v2/forgot-password', function () {
    
        return Inertia::render('V2/Auth/ForgotPassword');
    })->name('v2.forgot-password');

    Route::get('/v2/reset-password/{token}', function (\Illuminate\Http\Request $request) {
    
        $response = app(\App\Http\Controllers\Auth\NewPasswordController::class)->create($request);
        (fn () => $this->component = 'V2/Auth/ResetPassword')->call($response);
        return $response;
    })->name('v2.password.reset');

    Route::get('/v2/invitation/{token}', function (string $token) {
    
        $response = app(\App\Http\Controllers\InvitationController::class)->showRegistration($token);
        if ($response instanceof \Inertia\Response) {
            $component = (fn () => $this->component)->call($response);
            $map = [
                'Invitations/Invalid'  => 'V2/Invitations/Invalid',
                'Invitations/Register' => 'V2/Invitations/Register',
            ];
            if (isset($map[$component])) {
                (fn () => $this->component = $map[$component])->call($response);
            }
        }
        return $response;
    })->name('v2.invitations.register');
});

Route::middleware(['auth'])->group(function () {

    Route::get('/v2/confirm-password', function () {
    
        $response = app(\App\Http\Controllers\Auth\ConfirmablePasswordController::class)->show();
        (fn () => $this->component = 'V2/Auth/ConfirmPassword')->call($response);
        return $response;
    })->name('v2.password.confirm');

    Route::get('/v2/verify-email', function (\Illuminate\Http\Request $request) {
    
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }
        return Inertia::render('V2/Auth/VerifyEmail', ['status' => session('status')]);
    })->name('v2.verification.notice');
});

/*
|--------------------------------------------------------------------------
| API — Game Scores (Sala de Juegos)
|--------------------------------------------------------------------------
*/
Route::prefix('api/v2')
    ->middleware(['auth'])
    ->withoutMiddleware([
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\EnsureOnboardingIsComplete::class,
    ])
    ->group(function () {
        Route::get('game-scores', [\App\Http\Controllers\V2\GameScoreController::class, 'index']);
        Route::post('game-scores', [\App\Http\Controllers\V2\GameScoreController::class, 'store']);
    });

/*
|--------------------------------------------------------------------------
| Admin: AI Credits Panel (Super Admin)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Super Admin'])
    ->prefix('v2/admin/ai-credits')
    ->name('v2.admin.ai-credits.')
    ->group(function () {

        Route::get('/', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\V2\AiCreditsAdminController::class)->dashboard();
            (fn () => $this->component = 'V2/Admin/AiCredits/Dashboard')->call($response);
            return $response;
        })->name('dashboard');

        Route::get('/users', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\V2\AiCreditsAdminController::class)->users();
            (fn () => $this->component = 'V2/Admin/AiCredits/Users')->call($response);
            return $response;
        })->name('users');

        Route::get('/models', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\V2\AiCreditsAdminController::class)->models();
            (fn () => $this->component = 'V2/Admin/AiCredits/Models')->call($response);
            return $response;
        })->name('models');

        Route::get('/profitability', function (\Illuminate\Http\Request $request) {
            $response = app(\App\Http\Controllers\V2\AiCreditsAdminController::class)->profitability();
            (fn () => $this->component = 'V2/Admin/AiCredits/Profitability')->call($response);
            return $response;
        })->name('profitability');

        // Action routes (POST/PUT — no closure binding needed)
        Route::post('/recharge', [\App\Http\Controllers\V2\AiCreditsAdminController::class, 'rechargeUser'])->name('recharge');
        Route::post('/adjust', [\App\Http\Controllers\V2\AiCreditsAdminController::class, 'adjustCredits'])->name('adjust');
        Route::post('/adjust-grace', [\App\Http\Controllers\V2\AiCreditsAdminController::class, 'adjustGrace'])->name('adjust-grace');
        Route::put('/models/{aiModel}', [\App\Http\Controllers\V2\AiCreditsAdminController::class, 'updateModel'])->name('models.update');
        Route::post('/bulk-recharge', [\App\Http\Controllers\V2\AiCreditsAdminController::class, 'bulkRecharge'])->name('bulk-recharge');
    });

/*
|--------------------------------------------------------------------------
| Insurance Templates Admin — Gestión de mapeos de aseguradoras
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Super Admin'])
    ->prefix('v2/admin/insurance-templates')
    ->name('v2.admin.insurance-templates.')
    ->group(function () {
        Route::get('/', function () {
            $response = app(\App\Http\Controllers\V2\Admin\InsuranceTemplateController::class)->index();
            (fn () => $this->component = 'V2/Admin/InsuranceTemplates/Index')->call($response);
            return $response;
        })->name('index');

        Route::get('/{template}', function (\App\Models\InsuranceTemplate $template) {
            $response = app(\App\Http\Controllers\V2\Admin\InsuranceTemplateController::class)->show($template);
            (fn () => $this->component = 'V2/Admin/InsuranceTemplates/Show')->call($response);
            return $response;
        })->name('show');

        Route::put('/field-maps/{fieldMap}', [\App\Http\Controllers\V2\Admin\InsuranceTemplateController::class, 'updateFieldMap'])->name('update-field');
        Route::post('/{template}/auto-map', [\App\Http\Controllers\V2\Admin\InsuranceTemplateController::class, 'runAutoMap'])->name('auto-map');
        Route::post('/{template}/toggle-active', [\App\Http\Controllers\V2\Admin\InsuranceTemplateController::class, 'toggleActive'])->name('toggle-active');
        Route::get('/{template}/pdf', [\App\Http\Controllers\V2\Admin\InsuranceTemplateController::class, 'servePdf'])->name('pdf');
    });

/*
|--------------------------------------------------------------------------
| Créditos IA — Página Inertia
|--------------------------------------------------------------------------
*/
Route::get('/v2/ai-credits', [\App\Http\Controllers\V2\AiCreditsPageController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('v2.ai-credits.index');

/*
|--------------------------------------------------------------------------
| Exclie Studio — Diseña tu Consulta (builder de plantillas de especialidad)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:Médico|Super Admin', 'studio.access'])
    ->prefix('v2/studio')
    ->name('v2.studio.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\V2\StudioBuilderController::class, 'index'])
            ->name('index');
        Route::post('/start', [\App\Http\Controllers\V2\StudioBuilderController::class, 'start'])
            ->name('start');
        Route::post('/stream', [\App\Http\Controllers\V2\StudioBuilderController::class, 'stream'])
            ->name('stream');
        Route::post('/submit', [\App\Http\Controllers\V2\StudioBuilderController::class, 'submit'])
            ->name('submit');
    });

/*
|--------------------------------------------------------------------------
| API — AI Credits (Monedero IA)
|--------------------------------------------------------------------------
*/
Route::prefix('api/v2/ai-credits')
    ->middleware(['auth', 'verified'])
    ->withoutMiddleware([
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\EnsureOnboardingIsComplete::class,
    ])
    ->group(function () {
        Route::get('balance', [\App\Http\Controllers\V2\AiCreditController::class, 'balance']);
        Route::get('usage', [\App\Http\Controllers\V2\AiCreditController::class, 'usage']);
        Route::get('models', [\App\Http\Controllers\V2\AiCreditController::class, 'models']);
        Route::get('balance-quick', [\App\Http\Controllers\V2\AiCreditsPageController::class, 'balanceQuick'])
            ->name('api.v2.ai-credits.balance-quick');
    });

/*
|--------------------------------------------------------------------------
| API — AI Proxy (Servicios de IA via backend)
|--------------------------------------------------------------------------
*/
// La sugerencia diagnóstica no tiene pantalla que la llame: se conserva, solo para médicos (gate ia-medico,
// ClinicalAiAccess). El rol se revisa antes que el saldo.
Route::prefix('api/v2/ai')
    ->middleware(['auth', 'ia.rol:medico', 'ai.balance'])
    ->withoutMiddleware([
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\EnsureOnboardingIsComplete::class,
    ])
    ->group(function () {
        Route::post('diagnostico', [\App\Http\Controllers\V2\AiProxy\AiDiagnosticoController::class, 'generate']);
    });

/*
|--------------------------------------------------------------------------
| DICOMweb Proxy — OHIF Viewer v3 Compatible
|--------------------------------------------------------------------------
|
| Endpoints QIDO-RS / WADO-RS estándar para visor DICOM.
| Usan middleware 'web' + 'auth' (sesión) en lugar de 'auth:sanctum'
| para que OHIF pueda autenticarse con la cookie de sesión del mismo dominio
| sin necesitar el header X-XSRF-TOKEN.
|
| Se excluyen middlewares web que no aplican a respuestas JSON/DICOM:
| - HandleInertiaRequests (agrega headers Inertia innecesarios)
| - EnsureOnboardingIsComplete (podría redirigir)
|
*/
Route::prefix('api/dicomweb')
    ->middleware(['auth'])
    ->withoutMiddleware([
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\EnsureOnboardingIsComplete::class,
    ])
    ->group(function () {
        $ctrl = \App\Http\Controllers\Api\DicomWebController::class;

        // Launch: resuelve UID real para OHIF (extrae ZIP si necesario). Acepta LOCAL-{id}, LEGACY-{id}
        // o el id numérico de la forma vieja (= LOCAL). Autoriza contra el paciente dueño del estudio.
        Route::get('launch/{studyRef}', [$ctrl, 'launch'])
            ->where('studyRef', '(LOCAL-|LEGACY-)?[0-9]+')
            ->name('dicomweb.launch');

        // QIDO-RS: búsqueda de estudios
        Route::get('studies', [$ctrl, 'studies'])->name('dicomweb.studies');

        // QIDO-RS: series de un estudio
        Route::get('studies/{studyUID}/series', [$ctrl, 'series'])->name('dicomweb.series');

        // QIDO-RS: instancias de una serie
        Route::get('studies/{studyUID}/series/{seriesUID}/instances', [$ctrl, 'instances'])->name('dicomweb.instances');

        // WADO-RS: RetrieveFrames (OHIF pide /frames/1 para pixel data)
        Route::get('studies/{studyUID}/series/{seriesUID}/instances/{instanceUID}/frames/{frames}', [$ctrl, 'retrieveFrames'])
            ->where(['studyUID' => '[0-9.]+', 'seriesUID' => '[0-9.]+', 'instanceUID' => '[0-9.]+', 'frames' => '[0-9,]+'])
            ->name('dicomweb.frames');

        // WADO-RS: recuperar instancia DICOM (archivo .dcm)
        Route::get('studies/{studyUID}/series/{seriesUID}/instances/{instanceUID}', [$ctrl, 'retrieveInstance'])->name('dicomweb.retrieve');

        // Metadata endpoints
        Route::get('studies/{studyUID}/metadata', [$ctrl, 'studyMetadata'])->name('dicomweb.study-metadata');
        Route::get('studies/{studyUID}/series/{seriesUID}/metadata', [$ctrl, 'seriesMetadata'])->name('dicomweb.series-metadata');
    });

/*
|--------------------------------------------------------------------------
| Voice Dictation — Dictado Inteligente Exclie
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/voice-dictation/start/{consultation}', [\App\Http\Controllers\VoiceDictationController::class, 'start'])
        ->name('voice-dictation.start');
    Route::get('/voice-dictation/{session}', [\App\Http\Controllers\VoiceDictationController::class, 'show'])
        ->name('voice-dictation.show');

    Route::get('/api/voice/internal-token', [\App\Http\Controllers\VoiceTokenController::class, 'issue'])
        ->name('api.voice.internal-token');
});

/*
|--------------------------------------------------------------------------
| V2 Dermatomes Module
|--------------------------------------------------------------------------
| Fase B: catálogo + página demo. SVGs anatómicos servidos directo por
| nginx/Apache desde public/anatomy/dermatomes/.
*/
Route::middleware(['auth'])
    ->prefix('v2/dermatomes')
    ->name('v2.dermatomes.')
    ->group(function () {

        Route::get('/catalog', [\App\Http\Controllers\V2\DermatomeController::class, 'catalog'])
            ->name('catalog');

        // Verificación visual del encaje entre la figura y el overlay clickeable.
        Route::get('/alineacion', function (\Illuminate\Http\Request $request) {
            abort_unless($request->user()?->hasRole('Super Admin'), 403);

            $manifest = public_path('anatomy/MANIFEST.json');

            return inertia('V2/Dermatomes/Alineacion', [
                'manifest' => is_file($manifest)
                    ? json_decode(file_get_contents($manifest), true)
                    : null,
            ]);
        })->name('alineacion');
    });

/*
|--------------------------------------------------------------------------
| V2 Dermatome Assessments (Fase D — REST endpoints)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])
    ->prefix('v2')
    ->name('v2.')
    ->group(function () {

        // Scoped al PACIENTE (tab del expediente, junto a Bioseñales).
        // La consulta es opcional y viaja en el body como consultation_id.
        Route::get('/patients/{patient}/dermatome-assessments', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'indexByPatient'])
            ->name('patients.dermatome-assessments.index');
        Route::post('/patients/{patient}/dermatome-assessments', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'storeForPatient'])
            ->name('patients.dermatome-assessments.store');

        Route::post('/dermatome-assessments/{assessment}/ai-summary', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'aiSummary'])
            ->middleware('ia.rol:clinica')->name('dermatome-assessments.ai-summary');

        // Scoped a consulta (compatibilidad con el tab embebido en la consulta).
        Route::get('/consultations/{consultation}/dermatome-assessments', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'index'])
            ->name('dermatome-assessments.index');
        Route::post('/consultations/{consultation}/dermatome-assessments', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'store'])
            ->name('dermatome-assessments.store');

        Route::patch('/dermatome-assessments/{assessment}', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'update'])
            ->name('dermatome-assessments.update');
        Route::post('/dermatome-assessments/{assessment}/sign', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'sign'])
            ->name('dermatome-assessments.sign');
        Route::delete('/dermatome-assessments/{assessment}', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'destroy'])
            ->name('dermatome-assessments.destroy');

        Route::post('/dermatome-assessments/{assessment}/marks', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'storeMark'])
            ->name('dermatome-assessments.marks.store');
        Route::patch('/dermatome-assessment-marks/{mark}', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'updateMark'])
            ->name('dermatome-assessment-marks.update');
        Route::delete('/dermatome-assessment-marks/{mark}', [\App\Http\Controllers\V2\DermatomeAssessmentController::class, 'destroyMark'])
            ->name('dermatome-assessment-marks.destroy');
    });

/*
|--------------------------------------------------------------------------
| OHIF Viewer — SPA Catch-All (para Nginx/Apache en producción)
|--------------------------------------------------------------------------
| En desarrollo con `php artisan serve`, las rutas /ohif/* se manejan via
| public/ohif/viewer/index.php (SPA fallback). En producción, Nginx usa
| try_files para servir index.html en rutas SPA.
*/
Route::get('/ohif/{any?}', function () {
    $indexPath = public_path('ohif/index.html');
    abort_unless(is_file($indexPath), 404, 'OHIF Viewer no está instalado.');

    return response()->file($indexPath);
})->where('any', '.*')->name('ohif.viewer');

require __DIR__.'/c26/firma.php';
require __DIR__.'/c26/portal.php';
require __DIR__.'/c26/copia-completa.php';
require __DIR__.'/c26/vulneraciones.php';
require __DIR__.'/demo-japon.php';
