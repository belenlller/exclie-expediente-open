<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Clinical\Services\DicomStudyAccess;
use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Domain\Clinical\Services\LocalDicomService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Proxy DICOMweb con rutas estándar QIDO-RS / WADO-RS.
 *
 * Compatible con OHIF Viewer v3 y cualquier cliente DICOMweb.
 * Soporta estudios en Google Healthcare API y estudios locales (ZIP en disco).
 */
class DicomWebController extends Controller
{
    public function __construct(
        private readonly GoogleHealthcareService $healthcareService,
        private readonly LocalDicomService $localDicomService,
        private readonly DicomStudyAccess $access = new DicomStudyAccess,
    ) {}

    // ── Launch (resuelve UID real para OHIF) ────────────────

    /**
     * GET /api/dicomweb/launch/{studyRef}
     * studyRef = LOCAL-{stored_file_id} | LEGACY-{consultation_file_id} | {stored_file_id} (forma vieja = LOCAL).
     * Verifica que el usuario vea al paciente dueño, extrae el ZIP si hace falta, lee el UID DICOM real y lo
     * cachea POR USUARIO. Inexistente o ajeno responden el mismo 404, para no revelar qué existe.
     */
    public function launch(Request $request, string $studyRef): JsonResponse
    {
        $localUid = ctype_digit($studyRef) ? "LOCAL-{$studyRef}" : $studyRef;
        $notFound = fn () => response()->json([
            'error' => 'No se pudo acceder al archivo DICOM. Es posible que haya sido eliminado.',
        ], 404);

        if (! DicomStudyAccess::isWellFormedLocalUid($localUid)
            || ! $this->access->userCanSeeLocalStudy($request->user(), $localUid)) {
            return $notFound();
        }

        try {
            $resolved = $this->localDicomService->resolveStudy($localUid);
        } catch (\Throwable $e) {
            Log::error('Error resolviendo estudio DICOM para launch', [
                'study_ref' => $localUid,
                'error' => $e->getMessage(),
            ]);

            return $notFound();
        }

        $realUid = array_key_first($resolved['index']['studies'] ?? []);

        if (! $realUid) {
            return response()->json([
                'error' => 'No se encontraron estudios DICOM en el archivo.',
            ], 404);
        }

        // UID real → LOCAL-{id} (24 h), solo para este usuario. Cada petición vuelve a autorizar.
        Cache::put($this->uidCacheKey((string) $realUid), $localUid, 86400);

        // Pre-generar metadata completa para OHIF (async-safe, se cachea en disco)
        $this->localDicomService->buildMetadataCache($localUid);

        return response()->json([
            'study_instance_uid' => $realUid,
            'viewer_url' => "/ohif/viewer/?StudyInstanceUIDs={$realUid}",
        ]);
    }

    // ── QIDO-RS ────────────────────────────────────────────

    /**
     * GET /api/dicomweb/studies
     * QIDO-RS: busca estudios por query params (StudyInstanceUID, PatientID, etc.)
     */
    public function studies(Request $request): JsonResponse
    {
        $studyUid = (string) $request->query('StudyInstanceUID', '');

        // Sin StudyInstanceUID no se lista nada (nunca hubo búsqueda abierta).
        if ($studyUid === '') {
            return $this->dicomJsonResponse([]);
        }

        // LOCAL-* directo o UID real que este usuario lanzó: se sirve del ZIP.
        $localUid = $this->authorizeStudy($studyUid);
        if ($localUid) {
            return $this->dicomJsonResponse(
                $this->localDicomService->getStudyMetadataJson($localUid)
            );
        }

        // Estudio de Healthcare API ya autorizado: QIDO-RS real.
        return $this->tryHealthcareProxy(fn () => $this->proxyQidoStudies($request))
            ?? $this->dicomJsonResponse([]);
    }

    /**
     * GET /api/dicomweb/studies/{studyUID}/series
     */
    public function series(Request $request, string $studyUID): JsonResponse
    {
        $localUid = $this->authorizeStudy($studyUID);
        if ($localUid) {
            return $this->dicomJsonResponse(
                $this->localDicomService->getSeriesMetadataJson($localUid)
            );
        }

        return $this->tryHealthcareProxy(fn () => $this->proxyQidoSeries($studyUID))
            ?? $this->dicomJsonResponse([]);
    }

    /**
     * GET /api/dicomweb/studies/{studyUID}/series/{seriesUID}/instances
     */
    public function instances(Request $request, string $studyUID, string $seriesUID): JsonResponse
    {
        $localUid = $this->authorizeStudy($studyUID);
        if ($localUid) {
            return $this->dicomJsonResponse(
                $this->localDicomService->getInstancesMetadataJson($localUid, $seriesUID)
            );
        }

        return $this->tryHealthcareProxy(fn () => $this->proxyQidoInstances($studyUID, $seriesUID))
            ?? $this->dicomJsonResponse([]);
    }

    /**
     * GET /api/dicomweb/studies/{studyUID}/metadata
     */
    public function studyMetadata(Request $request, string $studyUID): JsonResponse
    {
        $localUid = $this->authorizeStudy($studyUID);
        if ($localUid) {
            $completeMetadata = $this->localDicomService->getCompleteStudyMetadata($localUid);

            if (! empty($completeMetadata)) {
                return $this->dicomJsonResponse($completeMetadata);
            }

            // Fallback mínimo si no hay metadata completa
            $resolved = $this->localDicomService->resolveStudy($localUid);
            $allInstances = [];
            foreach ($resolved['index']['studies'] ?? [] as $realStudyUid => $studyData) {
                foreach ($studyData['series'] ?? [] as $seriesUid => $seriesData) {
                    foreach ($seriesData['instances'] ?? [] as $sopUid => $instanceData) {
                        $allInstances[] = [
                            '0020000D' => ['vr' => 'UI', 'Value' => [$realStudyUid]],
                            '0020000E' => ['vr' => 'UI', 'Value' => [$seriesUid]],
                            '00080018' => ['vr' => 'UI', 'Value' => [$sopUid]],
                            '00080060' => ['vr' => 'CS', 'Value' => [$seriesData['modality'] ?? 'OT']],
                        ];
                    }
                }
            }

            return $this->dicomJsonResponse($allInstances);
        }

        return $this->tryHealthcareProxy(fn () => $this->proxyQidoStudyMetadata($studyUID))
            ?? $this->dicomJsonResponse([]);
    }

    /**
     * GET /api/dicomweb/studies/{studyUID}/series/{seriesUID}/metadata
     */
    public function seriesMetadata(Request $request, string $studyUID, string $seriesUID): JsonResponse
    {
        $localUid = $this->authorizeStudy($studyUID);
        if ($localUid) {
            return $this->dicomJsonResponse(
                $this->localDicomService->getInstancesMetadataJson($localUid, $seriesUID)
            );
        }

        return $this->tryHealthcareProxy(fn () => $this->proxyQidoSeriesMetadata($studyUID, $seriesUID))
            ?? $this->dicomJsonResponse([]);
    }

    // ── WADO-RS ─────────────────────────────────────────────

    /**
     * GET /api/dicomweb/studies/{studyUID}/series/{seriesUID}/instances/{instanceUID}
     * Retorna el archivo .dcm binario.
     */
    public function retrieveInstance(Request $request, string $studyUID, string $seriesUID, string $instanceUID): StreamedResponse
    {
        $localUid = $this->authorizeStudy($studyUID);
        if ($localUid) {
            return $this->streamLocalInstance($localUid, $seriesUID, $instanceUID);
        }

        $proxy = $this->tryHealthcareProxy(fn () => $this->proxyWadoRs($studyUID, $seriesUID, $instanceUID));
        if ($proxy) {
            return $proxy;
        }

        abort(404, 'Instancia DICOM no encontrada.');
    }

    /**
     * GET /api/dicomweb/studies/{studyUID}/series/{seriesUID}/instances/{instanceUID}/frames/{frames}
     * WADO-RS RetrieveFrames: retorna pixel data como multipart/related.
     *
     * OHIF/Cornerstone3D pide este endpoint para obtener los pixel data.
     * Retornamos el archivo .dcm completo envuelto en multipart — Cornerstone
     * sabe extraer pixel data de un DICOM completo cuando se usa singlepart.
     */
    public function retrieveFrames(Request $request, string $studyUID, string $seriesUID, string $instanceUID, string $frames): StreamedResponse
    {
        $localUid = $this->authorizeStudy($studyUID);
        if ($localUid) {
            return $this->streamLocalFrames($localUid, $seriesUID, $instanceUID);
        }

        // Para Healthcare API, proxy al endpoint de frames
        $proxy = $this->tryHealthcareProxy(fn () => $this->proxyWadoRsFrames($studyUID, $seriesUID, $instanceUID, $frames));
        if ($proxy) {
            return $proxy;
        }

        abort(404, 'Instancia DICOM no encontrada.');
    }

    // ── Local streaming ─────────────────────────────────────

    private function streamLocalInstance(string $studyUID, string $seriesUID, string $instanceUID): StreamedResponse
    {
        $filePath = $this->localDicomService->getInstanceFilePath($studyUID, $seriesUID, $instanceUID);

        if ($filePath === null || ! is_file($filePath)) {
            abort(404, 'Archivo DICOM no encontrado.');
        }

        $fileSize = (int) filesize($filePath);

        return response()->stream(function () use ($filePath) {
            while (ob_get_level()) {
                ob_end_flush();
            }

            $fh = fopen($filePath, 'rb');
            if ($fh === false) {
                return;
            }

            try {
                while (! feof($fh)) {
                    echo fread($fh, 65536);
                    flush();
                }
            } finally {
                fclose($fh);
            }
        }, 200, [
            'Content-Type' => 'application/dicom',
            'Content-Length' => (string) $fileSize,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Retorna pixel data para WADO-RS RetrieveFrames como multipart/related.
     *
     * Para datos comprimidos (JPEG Lossless, etc.), incluye transfer-syntax
     * en el Content-Type de cada part para que Cornerstone3D sepa qué codec usar.
     * Para datos sin comprimir, retorna application/octet-stream.
     */
    private function streamLocalFrames(string $studyUID, string $seriesUID, string $instanceUID): StreamedResponse
    {
        $filePath = $this->localDicomService->getInstanceFilePath($studyUID, $seriesUID, $instanceUID);

        if ($filePath === null || ! is_file($filePath)) {
            abort(404, 'Archivo DICOM no encontrado.');
        }

        $pixelData = $this->localDicomService->extractFramePixelData($filePath);

        if ($pixelData !== null) {
            $body = $pixelData['data'];

            if ($pixelData['compressed']) {
                // Para datos comprimidos: multipart/related con transfer-syntax
                $transferSyntax = $this->localDicomService->getTransferSyntaxFromFile($filePath);
                $partContentType = $this->getMediaTypeForTransferSyntax($transferSyntax);
                $boundary = 'ExclieDICOMBoundary' . bin2hex(random_bytes(8));

                $multipartBody = "\r\n--{$boundary}\r\n"
                    . "Content-Type: {$partContentType}; transfer-syntax={$transferSyntax}\r\n"
                    . "\r\n"
                    . $body . "\r\n"
                    . "--{$boundary}--\r\n";

                return response()->stream(function () use ($multipartBody) {
                    echo $multipartBody;
                    flush();
                }, 200, [
                    'Content-Type' => "multipart/related; type=\"{$partContentType}\"; boundary=\"{$boundary}\"",
                    'Content-Length' => (string) strlen($multipartBody),
                    'Cache-Control' => 'private, max-age=3600',
                ]);
            }

            // Datos sin comprimir: multipart/related como pide DICOMweb (PS3.18 §8.7.3.5) y como responde Orthanc.
            // Con application/octet-stream suelto, el cargador de cornerstone en modo streaming tomaba el primer
            // fragmento de red como cuadro completo, la textura WebGL se rechazaba y el visor quedaba en negro.
            $transferSyntax = $this->localDicomService->getTransferSyntaxFromFile($filePath) ?: '1.2.840.10008.1.2.1';
            $boundary = 'ExclieDICOMBoundary' . bin2hex(random_bytes(8));
            $multipartBody = "\r\n--{$boundary}\r\n"
                . "Content-Type: application/octet-stream; transfer-syntax={$transferSyntax}\r\n"
                . "\r\n"
                . $body . "\r\n"
                . "--{$boundary}--\r\n";

            return response()->stream(function () use ($multipartBody) {
                echo $multipartBody;
                flush();
            }, 200, [
                'Content-Type' => "multipart/related; type=\"application/octet-stream\"; boundary=\"{$boundary}\"",
                'Content-Length' => (string) strlen($multipartBody),
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }

        // Fallback: servir el DICOM completo
        Log::warning('No se pudo extraer pixel data, sirviendo DICOM completo como fallback', [
            'file' => $filePath,
        ]);

        return $this->streamLocalInstance($studyUID, $seriesUID, $instanceUID);
    }

    /**
     * Determina el media type DICOM para una Transfer Syntax UID.
     */
    private function getMediaTypeForTransferSyntax(string $transferSyntax): string
    {
        return match ($transferSyntax) {
            '1.2.840.10008.1.2.4.70' => 'image/dicom+jpeg',     // JPEG Lossless
            '1.2.840.10008.1.2.4.57' => 'image/dicom+jpeg',     // JPEG Lossless Process 14
            '1.2.840.10008.1.2.4.50' => 'image/jpeg',           // JPEG Baseline
            '1.2.840.10008.1.2.4.51' => 'image/jpeg',           // JPEG Extended
            '1.2.840.10008.1.2.4.90' => 'image/dicom+jp2',      // JPEG 2000 Lossless
            '1.2.840.10008.1.2.4.91' => 'image/dicom+jp2',      // JPEG 2000
            '1.2.840.10008.1.2.5'    => 'image/dicom+rle',      // RLE Lossless
            default => 'application/octet-stream',
        };
    }

    // ── Google Healthcare API Proxy ─────────────────────────

    private function proxyQidoStudies(Request $request): JsonResponse
    {
        $token = $this->healthcareService->getAccessToken();
        $baseUrl = $this->healthcareService->getDicomWebBaseUrl();

        $params = array_filter([
            'StudyInstanceUID' => $request->query('StudyInstanceUID'),
            'PatientID' => $request->query('PatientID'),
            'ModalitiesInStudy' => $request->query('ModalitiesInStudy'),
            'StudyDate' => $request->query('StudyDate'),
            'includefield' => 'all',
            'limit' => $request->query('limit', '100'),
            'offset' => $request->query('offset', '0'),
        ]);

        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get("{$baseUrl}/studies", $params);

        if (! $response->successful()) {
            Log::warning('DicomWeb proxy QIDO studies failed', [
                'status' => $response->status(),
            ]);

            return $this->dicomJsonResponse([]);
        }

        $data = $response->json();

        return $this->dicomJsonResponse(is_array($data) ? $data : []);
    }

    private function proxyQidoSeries(string $studyUID): JsonResponse
    {
        $token = $this->healthcareService->getAccessToken();
        $baseUrl = $this->healthcareService->getDicomWebBaseUrl();

        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get("{$baseUrl}/studies/{$studyUID}/series", ['includefield' => 'all']);

        if (! $response->successful()) {
            return $this->dicomJsonResponse([]);
        }

        $data = $response->json();

        return $this->dicomJsonResponse(is_array($data) ? $data : []);
    }

    private function proxyQidoInstances(string $studyUID, string $seriesUID): JsonResponse
    {
        $token = $this->healthcareService->getAccessToken();
        $baseUrl = $this->healthcareService->getDicomWebBaseUrl();

        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get("{$baseUrl}/studies/{$studyUID}/series/{$seriesUID}/instances", ['includefield' => 'all']);

        if (! $response->successful()) {
            return $this->dicomJsonResponse([]);
        }

        $data = $response->json();

        return $this->dicomJsonResponse(is_array($data) ? $data : []);
    }

    private function proxyQidoStudyMetadata(string $studyUID): JsonResponse
    {
        $token = $this->healthcareService->getAccessToken();
        $baseUrl = $this->healthcareService->getDicomWebBaseUrl();

        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get("{$baseUrl}/studies/{$studyUID}/metadata");

        if (! $response->successful()) {
            return $this->dicomJsonResponse([]);
        }

        $data = $response->json();

        return $this->dicomJsonResponse(is_array($data) ? $data : []);
    }

    private function proxyQidoSeriesMetadata(string $studyUID, string $seriesUID): JsonResponse
    {
        $token = $this->healthcareService->getAccessToken();
        $baseUrl = $this->healthcareService->getDicomWebBaseUrl();

        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get("{$baseUrl}/studies/{$studyUID}/series/{$seriesUID}/metadata");

        if (! $response->successful()) {
            return $this->dicomJsonResponse([]);
        }

        $data = $response->json();

        return $this->dicomJsonResponse(is_array($data) ? $data : []);
    }

    private function proxyWadoRs(string $studyUID, string $seriesUID, string $instanceUID): StreamedResponse
    {
        $token = $this->healthcareService->getAccessToken();
        $url = $this->healthcareService->getWadoRsUrl($studyUID, $seriesUID, $instanceUID);

        $response = Http::timeout(60)
            ->withToken($token)
            ->withHeaders(['Accept' => 'application/dicom; transfer-syntax=*'])
            ->get($url);

        if (! $response->successful()) {
            Log::error('DicomWeb WADO-RS proxy failed', [
                'status' => $response->status(),
                'study_uid' => $studyUID,
            ]);
            abort(502, 'Error obteniendo instancia DICOM desde Healthcare API.');
        }

        $body = $response->body();

        return response()->stream(function () use ($body) {
            echo $body;
        }, 200, [
            'Content-Type' => 'application/dicom',
            'Content-Length' => (string) strlen($body),
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function proxyWadoRsFrames(string $studyUID, string $seriesUID, string $instanceUID, string $frames): StreamedResponse
    {
        $token = $this->healthcareService->getAccessToken();
        $baseUrl = $this->healthcareService->getDicomWebBaseUrl();
        $url = "{$baseUrl}/studies/{$studyUID}/series/{$seriesUID}/instances/{$instanceUID}/frames/{$frames}";

        $response = Http::timeout(60)
            ->withToken($token)
            ->withHeaders(['Accept' => 'multipart/related; type="application/octet-stream"'])
            ->get($url);

        if (! $response->successful()) {
            Log::error('DicomWeb WADO-RS frames proxy failed', [
                'status' => $response->status(),
                'study_uid' => $studyUID,
            ]);
            abort(502, 'Error obteniendo frames DICOM desde Healthcare API.');
        }

        $body = $response->body();
        $contentType = $response->header('Content-Type') ?: 'multipart/related; type="application/octet-stream"';

        return response()->stream(function () use ($body) {
            echo $body;
        }, 200, [
            'Content-Type' => $contentType,
            'Content-Length' => (string) strlen($body),
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    // ── Healthcare API safe wrapper ─────────────────────────

    /**
     * Intenta ejecutar un proxy a Google Healthcare API.
     * Retorna null si la API no está configurada o si falla (credenciales, red, etc.)
     */
    private function tryHealthcareProxy(callable $fn): mixed
    {
        if (! GoogleHealthcareService::isConfigured()) {
            return null;
        }

        try {
            return $fn();
        } catch (\Throwable $e) {
            Log::warning('Healthcare API proxy unavailable', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    // ── UID Resolution + autorización ────────────────────────

    /**
     * Autoriza el estudio pedido y dice de dónde servirlo. Corre en CADA endpoint, también cuando el UID
     * sale del caché de launch. Inexistente o ajeno → el mismo 404 (no revela que el estudio exista).
     * Sin memo en el controlador: Laravel reutiliza la instancia entre peticiones (Octane, pruebas) y el
     * resultado de un usuario no puede servirle a otro.
     *
     * @return string|null LOCAL-/LEGACY- para servir del ZIP; null para el proxy de Healthcare (ya autorizado).
     */
    private function authorizeStudy(string $uid): ?string
    {
        $user = request()->user();
        $localUid = LocalDicomService::isLocalUid($uid) ? $uid : $this->resolveLocalUid($uid);

        if ($localUid !== null) {
            abort_unless(
                DicomStudyAccess::isWellFormedLocalUid($localUid) && $this->access->userCanSeeLocalStudy($user, $localUid),
                404
            );
        } else {
            abort_unless(
                GoogleHealthcareService::isConfigured() && $this->access->userCanSeeHealthcareStudy($user, $uid),
                404
            );
        }

        return $localUid;
    }

    /** El mapa UID real → LOCAL-* es por usuario: lo que lanzó un médico no le sirve a otro. */
    private function uidCacheKey(string $realUid): string
    {
        return 'dicomweb.uid.'.(int) request()->user()?->getAuthIdentifier().'.'.$realUid;
    }

    /**
     * Busca en cache (del usuario actual) si un UID DICOM real corresponde a un estudio local.
     */
    private function resolveLocalUid(string $realUid): ?string
    {
        $local = Cache::get($this->uidCacheKey($realUid));

        return is_string($local) && $local !== '' ? $local : null;
    }

    // ── Helpers ──────────────────────────────────────────────

    private function dicomJsonResponse(array $data): JsonResponse
    {
        return response()->json($data, 200, [
            'Content-Type' => 'application/dicom+json',
        ]);
    }
}
