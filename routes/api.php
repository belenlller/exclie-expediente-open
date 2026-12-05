<?php

use App\Http\Controllers\Api\ArchivoMedicoController;

use App\Http\Controllers\Api\WebMcpSearchController;
use App\Http\Controllers\Internal\VoiceApiController;
use App\Http\Controllers\Security\CspReportController;
use App\Http\Middleware\VerifyMicroserviceJwt;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| App móvil del paciente (ExclieMovil · specs/01-auth)
|--------------------------------------------------------------------------
| Tokens Sanctum por dispositivo. SOLO rol Paciente (gate en cada método).
*/
Route::post('/patient/login', [\App\Http\Controllers\Api\PatientAuthController::class, 'login'])
    ->middleware('throttle:5,1,app-login'); // 5 intentos/minuto (spec 01, seguridad)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/patient/me', [\App\Http\Controllers\Api\PatientAuthController::class, 'me']);
    Route::post('/patient/logout', [\App\Http\Controllers\Api\PatientAuthController::class, 'logout']);
    Route::get('/patient/home', [\App\Http\Controllers\Api\PatientAuthController::class, 'home']);
    // Cuestionarios (chequeos)
    Route::get('/patient/cuestionarios', [\App\Http\Controllers\Api\PatientQuestionnaireController::class, 'index']);
    Route::get('/patient/cuestionarios/{code}', [\App\Http\Controllers\Api\PatientQuestionnaireController::class, 'show']);
    Route::post('/patient/cuestionarios/{code}', [\App\Http\Controllers\Api\PatientQuestionnaireController::class, 'submit']);
    Route::get('/patient/expediente', [\App\Http\Controllers\Api\PatientRecordController::class, 'summary']);
    Route::get('/patient/expediente/{section}', [\App\Http\Controllers\Api\PatientRecordController::class, 'section']);
    Route::get('/patient/consulta/{id}', [\App\Http\Controllers\Api\PatientRecordController::class, 'consultation']);
    Route::get('/patient/consulta/{id}/receta-pdf', [\App\Http\Controllers\Api\PatientRecordController::class, 'prescriptionPdfUrl']);

    // Mis medicamentos (captura manual estilo Health)
    Route::get('/patient/medicamentos', [\App\Http\Controllers\Api\PatientMedicationController::class, 'index']);
    Route::post('/patient/medicamentos', [\App\Http\Controllers\Api\PatientMedicationController::class, 'store']);
    Route::delete('/patient/medicamentos/{id}', [\App\Http\Controllers\Api\PatientMedicationController::class, 'destroy']);

    // Vacunas (esquema multi-país + registro del paciente)
    Route::get('/patient/vacunas', [\App\Http\Controllers\Api\PatientVaccineController::class, 'index']);
    Route::post('/patient/vacunas', [\App\Http\Controllers\Api\PatientVaccineController::class, 'store']);
    Route::delete('/patient/vacunas/{id}', [\App\Http\Controllers\Api\PatientVaccineController::class, 'destroy']);

    // Foto de perfil del paciente (cámara / carrete)
    Route::post('/patient/foto', [\App\Http\Controllers\Api\PatientProfileController::class, 'uploadPhoto']);

    // Mi Salud (biometría auto-reportada)
    Route::get('/patient/salud', [\App\Http\Controllers\Api\PatientHealthController::class, 'index']);
    Route::get('/patient/salud/{type}', [\App\Http\Controllers\Api\PatientHealthController::class, 'history']);
    Route::post('/patient/salud', [\App\Http\Controllers\Api\PatientHealthController::class, 'store']);

    // Perfil (contacto editable libre + idioma + créditos)
    Route::get('/patient/perfil', [\App\Http\Controllers\Api\PatientProfileController::class, 'show']);
    Route::put('/patient/perfil', [\App\Http\Controllers\Api\PatientProfileController::class, 'update']);
    Route::put('/patient/idioma', [\App\Http\Controllers\Api\PatientProfileController::class, 'setLanguage']);

    // Acompañante (chat síncrono para móvil)
    Route::get('/patient/acompanante/consent', [\App\Http\Controllers\Api\PatientAcompananteController::class, 'consentStatus']);
    Route::post('/patient/acompanante/consent', [\App\Http\Controllers\Api\PatientAcompananteController::class, 'grantConsent']);
    Route::get('/patient/acompanante/history', [\App\Http\Controllers\Api\PatientAcompananteController::class, 'history']);
    Route::get('/patient/acompanante/conversations', [\App\Http\Controllers\Api\PatientAcompananteController::class, 'conversations']);
    Route::post('/patient/acompanante/chat', [\App\Http\Controllers\Api\PatientAcompananteController::class, 'chat'])->middleware('throttle:30,1,app-acompanante-chat');
});


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Protected endpoints for the medical record system.
| Note: for private medical files we always return signed (temporary) URLs.
|
*/

/*
|--------------------------------------------------------------------------
| Colector de violaciones CSP (control SGSI — ISO 27001 A.8.15/A.8.16)
|--------------------------------------------------------------------------
| Endpoint PÚBLICO y sin estado: el navegador hace POST anónimo (sin cookies
| ni CSRF) las violaciones de la CSP Report-Only (ver SecurityHeaders). No
| toca BD ni PHI; solo escribe a la bitácora `csp`. `throttle` evita flooding.
*/
Route::post('/csp-report', CspReportController::class)
    ->middleware('throttle:60,1,csp-report')
    ->name('api.security.csp-report');

Route::middleware(['auth:sanctum'])
    ->prefix('archivos')
    ->group(function () {
        Route::post('/subir', [ArchivoMedicoController::class, 'store'])
            ->name('api.archivos.subir');

        Route::delete('/{archivoMedico}', [ArchivoMedicoController::class, 'destroy'])
            ->name('api.archivos.destroy');
    });

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/pacientes/{patient}/archivos', [ArchivoMedicoController::class, 'indexByPatient'])
        ->whereNumber('patient')
        ->name('api.pacientes.archivos.index');
});

/*
|--------------------------------------------------------------------------
| WebMCP API v1 — AI Agent Integration Endpoints
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('patients/search', [WebMcpSearchController::class, 'searchPatients']);
    Route::get('patients/{id}', [WebMcpSearchController::class, 'getPatient'])->whereNumber('id');
    Route::get('consultations/search', [WebMcpSearchController::class, 'searchConsultations']);
    Route::get('medications/search', [WebMcpSearchController::class, 'searchMedications']);
    Route::get('appointments/upcoming', [WebMcpSearchController::class, 'upcomingAppointments']);
});

// DICOMweb routes moved to web.php for session-based auth (OHIF compatibility)

/*
|--------------------------------------------------------------------------
| Internal Voice Microservice — JWT-authenticated
|--------------------------------------------------------------------------
*/
Route::middleware([VerifyMicroserviceJwt::class])
    ->prefix('internal/voice')
    ->group(function () {
        Route::get('/patients/{patient}/context', [VoiceApiController::class, 'getPatientContext'])
            ->whereNumber('patient');
        Route::post('/consultations/{consultation}/voice-dictation', [VoiceApiController::class, 'saveVoiceDictation'])
            ->whereNumber('consultation');
        Route::post('/radiology-uploads/{upload}/ai-report', [VoiceApiController::class, 'saveRadiologyReport'])
            ->whereNumber('upload');
        Route::post('/usage/track', [VoiceApiController::class, 'trackUsage']);
    });
