<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Clinical\Actions\SyncPatientToFhirAction;
use App\Domain\Clinical\Exceptions\HealthcareWritesDisabledException;
use App\Domain\Clinical\Services\DicomStudyAccess;
use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Imaging\DicomBrowseRequest;
use App\Http\Requests\Api\Imaging\GetWadoUrlRequest;
use App\Http\Requests\Api\Imaging\ProxyDicomRequest;
use App\Http\Requests\Api\Imaging\SyncPatientToFhirRequest;
use App\Http\Requests\Api\Imaging\UploadDicomRequest;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controlador de Imágenes Médicas — Google Cloud Healthcare API
 */
class ImagingController extends Controller
{
    public function __construct(
        private readonly GoogleHealthcareService $healthcareService,
    ) {}

    // ── Lectura ──────────────────────────────────────────

    /**
     * Busca estudios DICOM de un paciente.
     *
     * GET /api/radiology/studies/{patient}
     */
    public function getStudies(Patient $patient, Request $request): JsonResponse
    {
        $this->authorizePatient($request, (int) $patient->id);
        $this->ensureConfigured();

        $filters = [
            'modality' => $request->input('modality'),
            'dateFrom' => $request->input('date_from'),
            'dateTo' => $request->input('date_to'),
        ];

        $patientIdentifier = $patient->fhir_resource_id ?? (string) $patient->id;
        $studies = $this->healthcareService->searchDicomStudies($patientIdentifier, $filters);

        return response()->json([
            'success' => true,
            'patient_id' => $patient->id,
            'patient_name' => $patient->full_name,
            'studies' => $studies,
            'total' => count($studies),
        ]);
    }

    /**
     * Genera token temporal para el visor web.
     *
     * GET /api/radiology/viewer-token
     */
    public function getViewerToken(Request $request): JsonResponse
    {
        // RETIRADO (2026-11-09). Entregaba a cualquier usuario con sesión, sin revisar rol, el token OAuth de
        // la cuenta de servicio de Google (scope cloud-healthcare): con él se leía y escribía TODO el DICOM
        // Store y el FHIR Store, de todos los pacientes, sin pasar por Exclie. Ninguna pantalla lo usa; el
        // visor va por /imaging/proxy-dicom o /api/dicomweb, que autorizan por paciente.
        Log::warning('ImagingController: petición al endpoint retirado de token de Healthcare', [
            'user_id' => $request->user()?->getAuthIdentifier(),
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'success' => false,
            'error' => 'Endpoint retirado: el visor usa /imaging/proxy-dicom.',
        ], 410);
    }

    /**
     * Obtiene URL WADO-RS para una instancia específica.
     *
     * GET /api/radiology/wado-url
     */
    public function getWadoUrl(GetWadoUrlRequest $request): JsonResponse
    {
        $v = $request->validated();
        abort_unless(
            app(DicomStudyAccess::class)->userCanSeeHealthcareStudy(
                $request->user(), (string) $v['study_uid'], isset($v['patient_id']) ? (int) $v['patient_id'] : null
            ),
            404
        );

        $url = $this->healthcareService->getWadoRsUrl(
            $v['study_uid'],
            $v['series_uid'],
            $v['instance_uid']
        );

        return response()->json(['success' => true, 'url' => $url]);
    }

    /**
     * Lista series de un estudio para el visor DICOM.
     *
     * GET /api/radiology/studies/{studyUid}/series
     */
    public function getSeries(string $studyUid, DicomBrowseRequest $request): JsonResponse
    {
        $this->authorizeHealthcareStudy($request, $studyUid);

        try {
            $series = $this->healthcareService->getSeriesForStudy($studyUid);

            return response()->json([
                'success' => true,
                'series' => $series,
                'total' => count($series),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Error obteniendo series: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Lista instancias de una serie para el visor DICOM.
     *
     * GET /api/radiology/studies/{studyUid}/series/{seriesUid}/instances
     */
    public function getInstances(string $studyUid, string $seriesUid, DicomBrowseRequest $request): JsonResponse
    {
        $this->authorizeHealthcareStudy($request, $studyUid);

        try {
            $instances = $this->healthcareService->getInstancesForSeries($studyUid, $seriesUid);

            return response()->json([
                'success' => true,
                'instances' => $instances,
                'total' => count($instances),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Error obteniendo instancias: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy WADO-RS — evita exponer tokens OAuth2 al frontend.
     *
     * GET /api/imaging/proxy-dicom
     */
    public function proxyDicom(ProxyDicomRequest $request): StreamedResponse
    {
        $v = $request->validated();
        $this->authorizeHealthcareStudy($request, (string) $v['study_uid']);

        $url = $this->healthcareService->getWadoRsUrl(
            $v['study_uid'],
            $v['series_uid'],
            $v['instance_uid']
        );

        try {
            $token = $this->healthcareService->getAccessToken();

            $response = Http::timeout(60)
                ->withToken($token)
                ->withHeaders(['Accept' => 'application/dicom; transfer-syntax=*'])
                ->get($url);

            if (! $response->successful()) {
                Log::error('WADO-RS proxy error', [
                    'status' => $response->status(),
                    'patient_id' => $v['patient_id'],
                    'study_uid' => $v['study_uid'],
                ]);
                abort(500, 'Error al obtener imagen DICOM');
            }

            return response()->stream(
                function () use ($response) {
                    echo $response->body();
                },
                200,
                [
                    'Content-Type' => 'application/dicom',
                    'Content-Length' => strlen($response->body()),
                    'Cache-Control' => 'private, max-age=3600',
                ]
            );
        } catch (\Exception $e) {
            Log::error('WADO-RS proxy exception', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);
            abort(500, 'Error interno del servidor');
        }
    }

    /**
     * Verifica el estado de la configuración de Healthcare API.
     *
     * GET /api/radiology/status
     */
    public function status(): JsonResponse
    {
        $isConfigured = GoogleHealthcareService::isConfigured();

        return response()->json([
            'status' => $isConfigured ? 'connected' : 'not_configured',
            'service' => 'Google Healthcare API (Secured)',
            'features' => [
                'dicom_storage' => $isConfigured,
                'fhir_r4' => $isConfigured,
            ],
        ]);
    }

    // ── Escritura ────────────────────────────────────────

    /**
     * Sincroniza un paciente con el FHIR Store.
     *
     * POST /api/radiology/sync-patient/{patient}
     */
    public function syncPatientToFhir(SyncPatientToFhirRequest $request, Patient $patient): JsonResponse
    {
        $this->authorizePatient($request, (int) $patient->id);
        if ($disabled = $this->writesDisabledResponse()) {
            return $disabled;
        }
        $this->ensureConfigured();

        $result = app(SyncPatientToFhirAction::class)->execute($patient);

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Error desconocido',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => $result['operation'] === 'created'
                ? 'Paciente creado en FHIR Store'
                : 'Paciente actualizado en FHIR Store',
            'fhir_id' => $result['fhir_id'],
            'operation' => $result['operation'],
        ]);
    }

    /**
     * Subir archivo DICOM (STOW-RS) a Google DICOM Store.
     *
     * POST /api/radiology/upload
     *
     * Nota: Para archivos grandes (>10MB), usar el flujo chunked
     * via PacsController (uploadInit/uploadChunk/uploadComplete)
     * que procesa en segundo plano con ProcessRadiologyChunkUpload.
     */
    public function uploadDicom(UploadDicomRequest $request): JsonResponse
    {
        $this->authorizePatient($request, (int) $request->input('patient_id'));
        if ($disabled = $this->writesDisabledResponse()) {
            return $disabled;
        }
        $this->ensureConfigured();

        $file = $request->file('file');
        if (! $file) {
            return response()->json([
                'success' => false,
                'error' => 'No se proporcionó archivo DICOM.',
            ], 422);
        }

        try {
            $absolutePath = $file->getRealPath();
            if (! $absolutePath || ! is_file($absolutePath)) {
                return response()->json([
                    'success' => false,
                    'error' => 'No se pudo acceder al archivo temporal.',
                ], 500);
            }

            $uids = $this->healthcareService->uploadDicomInstance($absolutePath);

            return response()->json([
                'success' => true,
                'message' => 'Instancia DICOM subida exitosamente.',
                'study_uid' => $uids['study_uid'],
                'series_uid' => $uids['series_uid'],
                'instance_uid' => $uids['instance_uid'],
            ]);
        } catch (\Exception $e) {
            Log::error('ImagingController: Error en STOW-RS upload', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Error al subir instancia DICOM: '.$e->getMessage(),
            ], 500);
        }
    }

    // ── Helpers ──────────────────────────────────────────

    /**
     * El estudio debe ser del patient_id pedido (según radiology_uploads) y el usuario debe ver a ese
     * paciente con la misma regla del expediente. Antes bastaba con que patient_id existiera: cualquier
     * médico podía leer cualquier estudio de Healthcare conociendo su UID. 404 uniforme.
     */
    private function authorizeHealthcareStudy(Request $request, string $studyUid): void
    {
        abort_unless(
            app(DicomStudyAccess::class)->userCanSeeHealthcareStudy($request->user(), $studyUid, (int) $request->input('patient_id')),
            404
        );
    }

    /**
     * El usuario ve a este paciente con la regla del expediente (DicomStudyAccess). Inexistente o ajeno → 404.
     * Va ANTES de ensureConfigured() para que el 503 no distinga pacientes.
     */
    private function authorizePatient(Request $request, int $patientId): void
    {
        abort_unless(app(DicomStudyAccess::class)->userCanSeePatient($request->user(), $patientId ?: null), 404);
    }

    /**
     * Escrituras a Google (STOW-RS, FHIR) apagadas por defecto (GOOGLE_HC_WRITE_ENABLED). Va DESPUÉS de
     * authorizePatient(): un paciente ajeno o inexistente sigue dando 404 y el 409 no delata a nadie.
     */
    private function writesDisabledResponse(): ?JsonResponse
    {
        if (GoogleHealthcareService::writeEnabled()) {
            return null;
        }

        return response()->json([
            'success' => false,
            'error' => HealthcareWritesDisabledException::MESSAGE,
        ], 409);
    }

    private function ensureConfigured(): void
    {
        abort_unless(
            GoogleHealthcareService::isConfigured(),
            503,
            'Google Healthcare API no está configurada'
        );
    }
}
