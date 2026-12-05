<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Domain\Clinical\Exceptions\HealthcareWritesDisabledException;
use App\Models\Patient;
use App\Support\ProviderErrorSummary;
use Exception;
use Google\Client as GoogleClient;
use Google\Service\CloudHealthcare;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RecursiveArrayIterator;
use RecursiveIteratorIterator;

/**
 * GoogleHealthcareService - Servicio de integración con Google Cloud Healthcare API
 *
 * Maneja la comunicación con DICOM Store y FHIR Store para gestión de imágenes
 * médicas y recursos clínicos estándar.
 */
class GoogleHealthcareService
{
    private ?GoogleClient $client = null;

    private ?CloudHealthcare $healthcareService = null;

    private ?string $projectId = null;

    private ?string $location = null;

    private ?string $datasetId = null;

    private ?string $dicomStoreId = null;

    private ?string $fhirStoreId = null;

    private ?string $baseUrl = null;

    public function __construct()
    {
        $this->projectId = config('services.google_healthcare.project_id');
        $this->location = config('services.google_healthcare.location');
        $this->datasetId = config('services.google_healthcare.dataset');
        $this->dicomStoreId = config('services.google_healthcare.dicom_store');
        $this->fhirStoreId = config('services.google_healthcare.fhir_store');

        // Solo inicializar si hay configuración
        if ($this->projectId && $this->location) {
            $this->baseUrl = "https://{$this->location}-healthcare.googleapis.com/v1";
            $this->initializeClient();
        }
    }

    /**
     * Inicializa el cliente de Google con autenticación de servicio
     */
    private function initializeClient(): void
    {
        $credentialsPath = config('services.google_healthcare.credentials_path');

        $this->client = new GoogleClient;

        if ($credentialsPath && file_exists(base_path($credentialsPath))) {
            $this->client->setAuthConfig(base_path($credentialsPath));
        }

        $this->client->addScope('https://www.googleapis.com/auth/cloud-healthcare');
        $this->client->setApplicationName('Exclie Healthcare Integration');

        $this->healthcareService = new CloudHealthcare($this->client);
    }

    /**
     * Obtiene token de acceso OAuth2
     */
    public function getAccessToken(): string
    {
        try {
            $this->client->fetchAccessTokenWithAssertion();
            $token = $this->client->getAccessToken();

            return $token['access_token'] ?? '';
        } catch (Exception $e) {
            Log::error('GoogleHealthcare: Error obteniendo token de acceso', [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Busca estudios DICOM por ID de paciente usando QIDO-RS
     *
     * @param  string  $patientId  ID del paciente
     * @param  array  $filters  Filtros adicionales (modalidad, fecha, etc.)
     * @return array Lista de estudios encontrados
     */
    public function searchDicomStudies(string $patientId, array $filters = []): array
    {
        try {
            $token = $this->getAccessToken();

            $dicomStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
                             "datasets/{$this->datasetId}/dicomStores/{$this->dicomStoreId}";

            $url = "{$this->baseUrl}/{$dicomStorePath}/dicomWeb/studies";

            // Parámetros QIDO-RS
            $params = [
                'PatientID' => $patientId,
                'includefield' => 'all',
            ];

            // Agregar filtros adicionales
            if (! empty($filters['modality'])) {
                $params['ModalitiesInStudy'] = $filters['modality'];
            }
            if (! empty($filters['dateFrom'])) {
                $params['StudyDate'] = $filters['dateFrom'].'-'.($filters['dateTo'] ?? '');
            }

            $response = Http::withToken($token)
                ->withHeaders([
                    'Accept' => 'application/dicom+json',
                ])
                ->get($url, $params);

            if (! $response->successful()) {
                // Sin el cuerpo: el error de QIDO-RS puede repetir el PatientID consultado (seguimiento de la revisión
                // de seguridad 2026-11-25).
                Log::error('GoogleHealthcare: Error en búsqueda DICOM', ProviderErrorSummary::fromResponse($response));

                return [];
            }

            $studies = $response->json();

            // Verificar que la respuesta es un array válido
            if (! is_array($studies) || empty($studies)) {
                Log::info('GoogleHealthcare: No se encontraron estudios DICOM', [
                    'patient_id' => $patientId,
                ]);

                return [];
            }

            // Formatear resultados
            return $this->formatDicomStudies($studies);

        } catch (Exception $e) {
            Log::error('GoogleHealthcare: Error buscando estudios DICOM', [
                'patient_id' => $patientId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Formatea los estudios DICOM para uso en frontend
     */
    private function formatDicomStudies(array $studies): array
    {
        $formatted = [];

        foreach ($studies as $study) {
            $tags = $study['0020000D'] ?? []; // StudyInstanceUID
            $date = $study['00080020'] ?? []; // StudyDate
            $time = $study['00080030'] ?? []; // StudyTime
            $modality = $study['00080061'] ?? []; // ModalitiesInStudy
            $description = $study['00081030'] ?? []; // StudyDescription
            $patientName = $study['00100010'] ?? []; // PatientName
            $studyId = $study['00200010'] ?? []; // StudyID
            $instances = $study['00201208'] ?? []; // NumberOfStudyRelatedInstances

            $formatted[] = [
                'study_instance_uid' => $tags['Value'][0] ?? null,
                'study_date' => $this->formatDicomDate($date['Value'][0] ?? null),
                'study_time' => $this->formatDicomTime($time['Value'][0] ?? null),
                'modalities' => $modality['Value'] ?? [],
                'description' => $description['Value'][0] ?? 'Sin descripción',
                'patient_name' => $patientName['Value'][0]['Alphabetic'] ?? 'Desconocido',
                'study_id' => $studyId['Value'][0] ?? null,
                'number_of_instances' => $instances['Value'][0] ?? 0,
            ];
        }

        return $formatted;
    }

    /**
     * Formatea fecha DICOM (YYYYMMDD) a formato legible
     */
    private function formatDicomDate(?string $dicomDate): ?string
    {
        if (! $dicomDate || strlen($dicomDate) !== 8) {
            return null;
        }

        $year = substr($dicomDate, 0, 4);
        $month = substr($dicomDate, 4, 2);
        $day = substr($dicomDate, 6, 2);

        return "{$year}-{$month}-{$day}";
    }

    /**
     * Formatea tiempo DICOM (HHMMSS) a formato legible
     */
    private function formatDicomTime(?string $dicomTime): ?string
    {
        if (! $dicomTime || strlen($dicomTime) < 4) {
            return null;
        }

        $hour = substr($dicomTime, 0, 2);
        $minute = substr($dicomTime, 2, 2);
        $second = substr($dicomTime, 4, 2) ?? '00';

        return "{$hour}:{$minute}:{$second}";
    }

    // generateWebViewerToken() retirado (2026-11-09): armaba el token OAuth de la cuenta de servicio para
    // mandarlo al navegador (ImagingController::getViewerToken, sin control de rol) y lo dejaba en el caché
    // compartido. El token de Google nunca sale del servidor: el visor usa los proxies que autorizan por paciente.

    /**
     * Sincroniza un paciente local con el FHIR Store
     *
     * @param  Patient  $patient  Modelo de paciente
     * @return array Resultado de la sincronización
     */
    public function syncPatientToFhir(Patient $patient): array
    {
        // Fuera del try: con la copia apagada debe fallar fuerte, no devolver un success=false genérico.
        $this->assertWritesEnabled();

        try {
            $token = $this->getAccessToken();

            $fhirStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
                            "datasets/{$this->datasetId}/fhirStores/{$this->fhirStoreId}";

            // Buscar si el paciente ya existe en FHIR
            $searchUrl = "{$this->baseUrl}/{$fhirStorePath}/fhir/Patient";
            $searchResponse = Http::withToken($token)
                ->get($searchUrl, [
                    'identifier' => $patient->id,
                ]);

            $fhirPatient = $this->buildFhirPatientResource($patient);

            if ($searchResponse->successful()) {
                $bundle = $searchResponse->json();
                $existingPatients = $bundle['entry'] ?? [];

                if (! empty($existingPatients)) {
                    // Actualizar paciente existente
                    $existingId = $existingPatients[0]['resource']['id'];
                    $updateUrl = "{$searchUrl}/{$existingId}";

                    $response = Http::withToken($token)
                        ->withHeaders([
                            'Content-Type' => 'application/fhir+json',
                        ])
                        ->put($updateUrl, $fhirPatient);

                    // Si falla, solo el resumen: el OperationOutcome puede repetir los datos del paciente enviados
                    // (seguimiento 2 de la revisión de seguridad, 2026-11-25).
                    if (! $response->successful()) {
                        return [
                            'success' => false,
                            'operation' => 'failed',
                            'error' => 'FHIR no actualizó el paciente: '.ProviderErrorSummary::describe($response),
                        ];
                    }

                    return [
                        'success' => $response->successful(),
                        'operation' => 'updated',
                        'fhir_id' => $existingId,
                        'response' => $response->json(),
                    ];
                }
            }

            // Crear nuevo paciente
            $createResponse = Http::withToken($token)
                ->withHeaders([
                    'Content-Type' => 'application/fhir+json',
                ])
                ->post($searchUrl, $fhirPatient);

            if ($createResponse->successful()) {
                $createdResource = $createResponse->json();

                // Guardar referencia FHIR en el paciente local
                $patient->update([
                    'fhir_id' => $createdResource['id'] ?? null,
                    'fhir_synced_at' => now(),
                ]);

                return [
                    'success' => true,
                    'operation' => 'created',
                    'fhir_id' => $createdResource['id'] ?? null,
                    'response' => $createdResource,
                ];
            }

            // Antes iba el cuerpo completo, y ImagingController::syncPatientToFhir lo devuelve al navegador.
            return [
                'success' => false,
                'operation' => 'failed',
                'error' => 'FHIR no creó el paciente: '.ProviderErrorSummary::describe($createResponse),
            ];

        } catch (Exception $e) {
            Log::error('GoogleHealthcare: Error sincronizando paciente a FHIR', [
                'patient_id' => $patient->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Construye el recurso FHIR Patient desde el modelo local
     */
    private function buildFhirPatientResource(Patient $patient): array
    {
        $resource = [
            'resourceType' => 'Patient',
            'identifier' => [
                [
                    'system' => 'https://exclie.com/patient-id',
                    'value' => (string) $patient->id,
                ],
            ],
            'name' => [
                [
                    'use' => 'official',
                    'family' => $patient->last_name ?? 'Unknown',
                    'given' => explode(' ', $patient->first_name ?? 'Unknown'),
                ],
            ],
            'gender' => $this->mapGenderToFhir($patient->gender),
        ];

        // Fecha de nacimiento
        if ($patient->birth_date) {
            $resource['birthDate'] = $patient->birth_date->format('Y-m-d');
        }

        // Teléfono
        if ($patient->phone) {
            $resource['telecom'] = [
                [
                    'system' => 'phone',
                    'value' => $patient->phone,
                    'use' => 'mobile',
                ],
            ];
        }

        // Email
        if ($patient->email) {
            $resource['telecom'][] = [
                'system' => 'email',
                'value' => $patient->email,
                'use' => 'home',
            ];
        }

        // Dirección
        if ($patient->address) {
            $resource['address'] = [
                [
                    'use' => 'home',
                    'text' => $patient->address,
                    'city' => $patient->city,
                    'state' => $patient->state,
                    'postalCode' => $patient->postal_code,
                ],
            ];
        }

        return $resource;
    }

    /**
     * Mapea género local a formato FHIR
     */
    private function mapGenderToFhir(?string $gender): string
    {
        $mapping = [
            'Masculino' => 'male',
            'Femenino' => 'female',
            'Otro' => 'other',
        ];

        return $mapping[$gender] ?? 'unknown';
    }

    /**
     * Obtiene URL WADO-RS para una instancia DICOM específica
     *
     * @return string URL completa
     */
    public function getWadoRsUrl(string $studyInstanceUid, string $seriesInstanceUid, string $sopInstanceUid): string
    {
        $dicomStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
                         "datasets/{$this->datasetId}/dicomStores/{$this->dicomStoreId}";

        return "{$this->baseUrl}/{$dicomStorePath}/dicomWeb/studies/{$studyInstanceUid}/".
               "series/{$seriesInstanceUid}/instances/{$sopInstanceUid}";
    }

    /**
     * Sube una instancia DICOM al DICOM Store usando STOW-RS.
     *
     * @param  string  $absoluteFilePath  Ruta absoluta al archivo .dcm
     * @return array{study_uid:?string,series_uid:?string,instance_uid:?string}
     */
    public function uploadDicomInstance(string $absoluteFilePath): array
    {
        $this->assertWritesEnabled();
        $token = $this->getAccessToken();

        $dicomStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
            "datasets/{$this->datasetId}/dicomStores/{$this->dicomStoreId}";

        $url = "{$this->baseUrl}/{$dicomStorePath}/dicomWeb/studies";

        $response = Http::withToken($token)
            ->withHeaders([
                'Content-Type' => 'application/dicom',
                'Accept' => 'application/dicom+json',
            ])
            ->withBody(file_get_contents($absoluteFilePath) ?: '', 'application/dicom')
            ->post($url);

        if (! $response->successful()) {
            // El mensaje de la excepción acaba en el log: sin el cuerpo de la respuesta.
            throw new Exception('STOW-RS failed: '.ProviderErrorSummary::describe($response));
        }

        return $this->extractUidsFromStowResponse($response->body());
    }

    /**
     * Obtiene metadatos resumidos de un estudio por StudyInstanceUID.
     */
    public function getStudyByUid(string $studyInstanceUid): ?array
    {
        $token = $this->getAccessToken();

        $dicomStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
            "datasets/{$this->datasetId}/dicomStores/{$this->dicomStoreId}";

        $url = "{$this->baseUrl}/{$dicomStorePath}/dicomWeb/studies";

        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get($url, [
                'StudyInstanceUID' => $studyInstanceUid,
                'includefield' => 'all',
                'limit' => 1,
            ]);

        if (! $response->successful()) {
            return null;
        }

        $studies = $response->json();
        if (! is_array($studies) || empty($studies)) {
            return null;
        }

        $formatted = $this->formatDicomStudies($studies);

        return $formatted[0] ?? null;
    }

    /**
     * Lista series de un estudio (QIDO-RS).
     *
     * @return array<int, array{series_instance_uid:string,modality:?string,description:?string,number_of_instances:int}>
     */
    public function getSeriesForStudy(string $studyInstanceUid): array
    {
        $token = $this->getAccessToken();
        $dicomStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
            "datasets/{$this->datasetId}/dicomStores/{$this->dicomStoreId}";

        $url = "{$this->baseUrl}/{$dicomStorePath}/dicomWeb/studies/{$studyInstanceUid}/series";
        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get($url, ['includefield' => 'all']);

        if (! $response->successful()) {
            return [];
        }

        $series = $response->json();
        if (! is_array($series)) {
            return [];
        }

        return array_values(array_map(static function (array $item): array {
            return [
                'series_instance_uid' => (string) ($item['0020000E']['Value'][0] ?? ''),
                'modality' => $item['00080060']['Value'][0] ?? null,
                'description' => $item['0008103E']['Value'][0] ?? null,
                'number_of_instances' => (int) ($item['00201209']['Value'][0] ?? 0),
            ];
        }, $series));
    }

    /**
     * Lista instancias de una serie (QIDO-RS).
     *
     * @return array<int, array{sop_instance_uid:string}>
     */
    public function getInstancesForSeries(string $studyInstanceUid, string $seriesInstanceUid): array
    {
        $token = $this->getAccessToken();
        $dicomStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
            "datasets/{$this->datasetId}/dicomStores/{$this->dicomStoreId}";

        $url = "{$this->baseUrl}/{$dicomStorePath}/dicomWeb/studies/{$studyInstanceUid}/series/{$seriesInstanceUid}/instances";
        $response = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/dicom+json'])
            ->get($url, ['includefield' => 'all']);

        if (! $response->successful()) {
            return [];
        }

        $instances = $response->json();
        if (! is_array($instances)) {
            return [];
        }

        return array_values(array_map(static function (array $item): array {
            return [
                'sop_instance_uid' => (string) ($item['00080018']['Value'][0] ?? ''),
            ];
        }, $instances));
    }

    /**
     * @return array{study_uid:?string,series_uid:?string,instance_uid:?string}
     */
    private function extractUidsFromStowResponse(string $payload): array
    {
        $result = [
            'study_uid' => null,
            'series_uid' => null,
            'instance_uid' => null,
        ];

        $decoded = json_decode($payload, true);
        if (is_array($decoded)) {
            $nodes = [];
            $iterator = new RecursiveIteratorIterator(new RecursiveArrayIterator($decoded));
            foreach ($iterator as $value) {
                if (is_string($value) && $value !== '') {
                    $nodes[] = $value;
                }
            }

            // Preferencia 1: Tags DICOM explícitos en respuesta STOW-RS
            if (isset($decoded[0]) && is_array($decoded[0])) {
                $first = $decoded[0];
                $result['study_uid'] = $result['study_uid']
                    ?? ($first['0020000D']['Value'][0] ?? null); // StudyInstanceUID
                $result['series_uid'] = $result['series_uid']
                    ?? ($first['0020000E']['Value'][0] ?? null); // SeriesInstanceUID
                $result['instance_uid'] = $result['instance_uid']
                    ?? ($first['00080018']['Value'][0] ?? null); // SOPInstanceUID

                // ReferencedSOPSequence (común en respuestas STOW)
                $referenced = $first['00081199']['Value'][0]['00081155']['Value'][0] ?? null;
                if (! $result['instance_uid'] && is_string($referenced) && $referenced !== '') {
                    $result['instance_uid'] = $referenced;
                }
            }

            // Preferencia 2: extraer desde URLs embebidas en respuesta
            foreach ($nodes as $value) {
                $normalized = str_replace('\\/', '/', $value);

                if (! $result['study_uid']) {
                    $study = $this->extractUidFromUrl($normalized, 'studies');
                    if ($study) {
                        $result['study_uid'] = $study;
                    }
                }

                if (! $result['series_uid']) {
                    $series = $this->extractUidFromUrl($normalized, 'series');
                    if ($series) {
                        $result['series_uid'] = $series;
                    }
                }

                if (! $result['instance_uid']) {
                    $instance = $this->extractUidFromUrl($normalized, 'instances');
                    if ($instance) {
                        $result['instance_uid'] = $instance;
                    }
                }
            }
        }

        // Fallback final: regex sobre payload bruto (incluye respuestas sin JSON parseable)
        $normalizedPayload = str_replace('\\/', '/', $payload);
        if (! $result['study_uid'] && preg_match('~/studies/([0-9.]{3,128})~', $normalizedPayload, $matchStudy) === 1) {
            $result['study_uid'] = $matchStudy[1];
        }
        if (! $result['series_uid'] && preg_match('~/series/([0-9.]{3,128})~', $normalizedPayload, $matchSeries) === 1) {
            $result['series_uid'] = $matchSeries[1];
        }
        if (! $result['instance_uid'] && preg_match('~/instances/([0-9.]{3,128})~', $normalizedPayload, $matchInstance) === 1) {
            $result['instance_uid'] = $matchInstance[1];
        }

        return $result;
    }

    private function extractUidFromUrl(string $value, string $segment): ?string
    {
        $pattern = '~/'.preg_quote($segment, '~').'/([0-9.]{3,128})~';
        if (preg_match($pattern, $value, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Retorna la URL base DICOMweb del DICOM Store para proxying directo.
     */
    public function getDicomWebBaseUrl(): string
    {
        $dicomStorePath = "projects/{$this->projectId}/locations/{$this->location}/".
            "datasets/{$this->datasetId}/dicomStores/{$this->dicomStoreId}";

        return "{$this->baseUrl}/{$dicomStorePath}/dicomWeb";
    }

    /**
     * Verifica si el servicio está configurado correctamente
     */
    public static function isConfigured(): bool
    {
        return ! empty(config('services.google_healthcare.project_id')) &&
               ! empty(config('services.google_healthcare.dataset')) &&
               ! empty(config('services.google_healthcare.dicom_store'));
    }

    /**
     * ¿Se permite ESCRIBIR en Google Healthcare (STOW-RS al DICOM Store, Patient al FHIR Store)? Apagado por
     * defecto: decisión de producto (2026-11-09), producción vive en el servidor y Google es reserva; no se
     * manda PHI a Google. La LECTURA de los estudios que ya viven solo en Healthcare (proxy del visor) sigue
     * dependiendo únicamente de isConfigured().
     */
    public static function writeEnabled(): bool
    {
        return (bool) config('services.google_healthcare.write_enabled', false);
    }

    /** Defensa de fondo: ningún llamador (controlador, job, comando) escribe en Google con la bandera apagada. */
    private function assertWritesEnabled(): void
    {
        if (! self::writeEnabled()) {
            throw new HealthcareWritesDisabledException;
        }
    }
}
