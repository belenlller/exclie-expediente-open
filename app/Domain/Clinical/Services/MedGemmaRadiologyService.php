<?php

namespace App\Domain\Clinical\Services;

use App\Support\ProviderErrorSummary;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class MedGemmaRadiologyService
{
    private string $projectId;

    private string $location;

    private string $endpointId;

    private string $model;

    private bool $enabled;

    private bool $mockEnabled;

    /**
     * DNS dedicado del endpoint Vertex Model Garden cuando se despliega como
     * "Dedicated Endpoint" (Acceso público dedicado). En ese caso el dominio
     * compartido aiplatform.googleapis.com responde 400 FAILED_PRECONDITION
     * y hay que pegarle al subdominio único del endpoint.
     *
     * Formato: {endpoint_id}.{location}-{project_number}.prediction.vertexai.goog
     */
    private ?string $dedicatedDns;

    /**
     * Endpoint opcional con MedGemma 27B multimodal (plan Imagen de la Mujer):
     * mejor en mastografía (BI-RADS, densidad, calcificaciones) y US. Si está
     * configurado, las modalidades MG/US se rutean allá; si no, usan el default.
     */
    private string $endpoint27bId;

    private ?string $dedicatedDns27b;

    public const NO_IMAGES_MESSAGE = 'No se pudieron preparar las imágenes de este estudio para la IA. La interpretación con IA '
        .'necesita el archivo DICOM del estudio guardado en el expediente (súbelo como ZIP); sin imagen no se genera un informe.';

    /**
     * @param  (\Closure(): string)|null  $accessTokenProvider  de dónde sale el token de Vertex; por omisión, la cuenta de
     *                                                         servicio (getVertexAccessToken). Las pruebas pasan uno ficticio.
     */
    public function __construct(private readonly ?\Closure $accessTokenProvider = null)
    {
        $this->projectId = config('services.medgemma.project_id', '');
        $this->location = config('services.medgemma.location', 'us-central1');
        $this->endpointId = config('services.medgemma.endpoint_id', '');
        $this->model = config('services.medgemma.model', 'medgemma-1.5-4b');
        $this->enabled = (bool) config('services.medgemma.enabled', false);
        $this->mockEnabled = (bool) config('services.medgemma.mock_enabled', false);
        $this->dedicatedDns = config('services.medgemma.dedicated_dns') ?: null;
        $this->endpoint27bId = config('services.medgemma.endpoint_27b_id', '') ?: '';
        $this->dedicatedDns27b = config('services.medgemma.dedicated_dns_27b') ?: null;
    }

    /**
     * Resuelve endpoint + DNS según la modalidad: MG/US van al 27B si existe.
     *
     * @return array{0: string, 1: ?string} [endpointId, dedicatedDns]
     */
    private function resolveEndpoint(string $modality): array
    {
        $wants27b = in_array(strtoupper($modality), ['MG', 'US'], true);

        if ($wants27b && $this->endpoint27bId !== '') {
            return [$this->endpoint27bId, $this->dedicatedDns27b];
        }

        return [$this->endpointId, $this->dedicatedDns];
    }

    /**
     * Genera reporte radiológico a partir de imágenes procesadas.
     */
    public function generateReport(
        string $modality,
        array $imagesPaths,
        string $bodyPart,
        ?string $clinicalInfo,
        ?string $patientAge,
        ?string $patientSex,
    ): MedGemmaReportResult {
        // Mock mode: retorna datos simulados sin llamar a Vertex AI
        if ($this->mockEnabled) {
            Log::info('MedGemmaRadiologyService: Mock mode activo', [
                'modality' => $modality,
                'body_part' => $bodyPart,
            ]);

            return $this->buildMockResponse($modality, $bodyPart, $clinicalInfo, $patientAge, $patientSex);
        }

        if (! $this->enabled) {
            return MedGemmaReportResult::notConfigured();
        }

        // El endpoint efectivo depende de la modalidad (MG/US → 27B si existe),
        // así que el guard valida el resuelto, no solo el default.
        [$endpointId, $dedicatedDns] = $this->resolveEndpoint($modality);

        if (empty($this->projectId) || empty($endpointId)) {
            return MedGemmaReportResult::failed('Faltan credenciales de Vertex AI (project_id o endpoint_id).');
        }

        try {
            $promptVersion = $this->resolvePromptVersion($modality, $bodyPart);
            $prompt = $this->buildPrompt($modality, $bodyPart, $clinicalInfo, $patientAge, $patientSex, $promptVersion);
            $images = $this->encodeImages($imagesPaths);

            // Sin imagen el modelo solo ve el texto clínico y "describe" hallazgos que no observó.
            if ($images === []) {
                return MedGemmaReportResult::failed(self::NO_IMAGES_MESSAGE);
            }

            $response = $this->callVertexAI($prompt, $images, $endpointId, $dedicatedDns);

            return $this->parseResponse($response, $promptVersion);
        } catch (\App\Domain\Clinical\Exceptions\RadiologyGenerationException $e) {
            // Cold start (warming): propagar tal cual para que el controller
            // responda amigable SIN persistir un borrador con el error.
            Log::info('MedGemmaRadiologyService: endpoint en scale-up, se pide reintento', [
                'modality' => $modality,
                'body_part' => $bodyPart,
            ]);

            throw $e;
        } catch (\Throwable $e) {
            Log::error('MedGemmaRadiologyService: Error generando reporte', [
                'modality' => $modality,
                'body_part' => $bodyPart,
                'error' => $e->getMessage(),
            ]);

            return MedGemmaReportResult::failed('Error al generar reporte IA: '.$e->getMessage());
        }
    }

    /**
     * Dispara una petición mínima al endpoint para iniciar el scale-up desde cero.
     * Fire-and-forget: cualquier respuesta (incluido el 429 de warming) es éxito,
     * porque el objetivo es solo despertar la GPU antes de que el médico genere.
     */
    public function warmup(): void
    {
        if ($this->mockEnabled || ! $this->enabled || empty($this->projectId) || empty($this->endpointId)) {
            return;
        }

        try {
            $accessToken = $this->getVertexAccessToken();
            $host = $this->dedicatedDns ?: sprintf('%s-aiplatform.googleapis.com', $this->location);
            $url = sprintf(
                'https://%s/v1/projects/%s/locations/%s/endpoints/%s:predict',
                $host,
                $this->projectId,
                $this->location,
                $this->endpointId,
            );

            Http::withToken($accessToken)
                ->timeout(10)
                ->post($url, [
                    'instances' => [[
                        '@requestFormat' => 'chatCompletions',
                        'messages' => [['role' => 'user', 'content' => 'ping']],
                        'max_tokens' => 1,
                    ]],
                ]);

            Log::info('MedGemmaRadiologyService: warmup disparado');
        } catch (\Throwable $e) {
            // El timeout corto es esperado: la petición ya despertó el endpoint.
            Log::debug('MedGemmaRadiologyService: warmup terminó con '.$e->getMessage());
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    private function resolvePromptVersion(string $modality, string $bodyPart): string
    {
        $bodyNormalized = strtolower($bodyPart);
        $modalityNormalized = strtolower($modality);

        $map = [
            'cr' => ['chest' => 'rx-chest-v1', 'torax' => 'rx-chest-v1'],
            'dx' => ['chest' => 'rx-chest-v1', 'torax' => 'rx-chest-v1'],
            'ct' => [
                'chest' => 'ct-chest-v1',
                'torax' => 'ct-chest-v1',
                'abdomen' => 'ct-abdomen-v1',
                'head' => 'ct-head-v1',
                'cabeza' => 'ct-head-v1',
            ],
            'mr' => [
                'brain' => 'mri-brain-v1',
                'cerebro' => 'mri-brain-v1',
                'head' => 'mri-brain-v1',
                'abdomen' => 'mri-abdomen-v1',
                'knee' => 'mri-knee-v1',
                'rodilla' => 'mri-knee-v1',
            ],
            'pt' => ['*' => 'pet-general-v1'],
            // Imagen de la Mujer (plan v3): mastografía siempre es mama;
            // US se especializa en mama y gine/obstétrico, resto genérico.
            'mg' => ['*' => 'mg-breast-v1'],
            'us' => [
                'breast' => 'us-breast-v1',
                'mama' => 'us-breast-v1',
                'pelvis' => 'us-obgyn-v1',
                'pelvico' => 'us-obgyn-v1',
                'pélvico' => 'us-obgyn-v1',
                'obstetrico' => 'us-obgyn-v1',
                'obstétrico' => 'us-obgyn-v1',
                'gineco' => 'us-obgyn-v1',
                'utero' => 'us-obgyn-v1',
                'útero' => 'us-obgyn-v1',
                '*' => 'us-general-v1',
            ],
        ];

        $modalityMap = $map[$modalityNormalized] ?? [];
        if (isset($modalityMap[$bodyNormalized])) {
            return $modalityMap[$bodyNormalized];
        }
        if (isset($modalityMap['*'])) {
            return $modalityMap['*'];
        }

        return $modalityNormalized.'-general-v1';
    }

    private function buildPrompt(
        string $modality,
        string $bodyPart,
        ?string $clinicalInfo,
        ?string $patientAge,
        ?string $patientSex,
        string $promptVersion,
    ): string {
        // Intentar cargar template desde archivo
        $templatePath = resource_path("prompts/radiology/{$promptVersion}.txt");
        if (file_exists($templatePath)) {
            $template = file_get_contents($templatePath);

            return str_replace(
                ['{modality}', '{body_part}', '{clinical_info}', '{patient_age}', '{patient_sex}'],
                [$modality, $bodyPart, $clinicalInfo ?? 'No proporcionada', $patientAge ?? 'Desconocida', $patientSex ?? 'Desconocido'],
                $template,
            );
        }

        // Fallback: prompt genérico
        $sexLabel = match ($patientSex) {
            'M', 'male' => 'masculino',
            'F', 'female' => 'femenino',
            default => 'no especificado',
        };

        return <<<PROMPT
        Eres un radiólogo experto. Analiza las siguientes imágenes médicas y genera un reporte radiológico estructurado.

        MODALIDAD: {$modality}
        REGIÓN ANATÓMICA: {$bodyPart}
        EDAD DEL PACIENTE: {$patientAge}
        SEXO: {$sexLabel}
        INFORMACIÓN CLÍNICA: {$clinicalInfo}

        Genera el reporte con las siguientes secciones, separadas por los encabezados exactos:

        TÉCNICA:
        [Describe la técnica del estudio]

        HALLAZGOS:
        [Describe todos los hallazgos relevantes de forma sistemática]

        IMPRESIÓN:
        [Resume los hallazgos principales y diagnósticos diferenciales]

        Responde SOLO con las tres secciones. Sé preciso y conciso. Usa terminología radiológica estándar en español.
        PROMPT;
    }

    /**
     * Codifica imágenes a base64 para enviar a Vertex AI.
     */
    private function encodeImages(array $paths): array
    {
        $encoded = [];
        foreach ($paths as $path) {
            if (! file_exists($path)) {
                continue;
            }
            $content = file_get_contents($path);
            $mime = mime_content_type($path) ?: 'image/png';
            $encoded[] = [
                'mimeType' => $mime,
                'data' => base64_encode($content),
            ];
        }

        return $encoded;
    }

    /**
     * Llama a Vertex AI Predict API.
     *
     * Endpoint deployed desde Vertex Model Garden usa vLLM con adapter
     * chatCompletions (formato estilo OpenAI). El payload se envuelve en
     * `instances[]` y se marca con `@requestFormat=chatCompletions`.
     * Imágenes van como data URLs base64 dentro de `image_url`.
     */
    /**
     * Genera token OAuth2 con scope cloud-platform (Vertex AI requiere este
     * scope amplio, NO cloud-healthcare que sí cubre el DICOM Store).
     */
    private function getVertexAccessToken(): string
    {
        $credentialsPath = config('services.google_healthcare.credentials_path');

        $client = new \Google\Client;
        if ($credentialsPath && file_exists(base_path($credentialsPath))) {
            $client->setAuthConfig(base_path($credentialsPath));
        } elseif ($credentialsPath && file_exists($credentialsPath)) {
            // En prod el path es absoluto, no relativo a base_path
            $client->setAuthConfig($credentialsPath);
        }
        $client->addScope('https://www.googleapis.com/auth/cloud-platform');
        $client->setApplicationName('Exclie MedGemma Radiology');
        $client->fetchAccessTokenWithAssertion();
        $token = $client->getAccessToken();

        return $token['access_token'] ?? '';
    }

    private function callVertexAI(string $prompt, array $images, ?string $endpointId = null, ?string $dedicatedDns = null): array
    {
        $accessToken = $this->accessTokenProvider !== null
            ? (string) ($this->accessTokenProvider)()
            : $this->getVertexAccessToken();

        $endpointId = $endpointId ?: $this->endpointId;
        $dedicatedDns = $dedicatedDns ?? $this->dedicatedDns;

        // Si es Dedicated Endpoint, pegar al subdominio único; si no, al genérico.
        // Los endpoints desplegados desde Vertex Model Garden con "Acceso
        // público dedicado" REQUIEREN el dedicated DNS (el shared responde 400).
        $host = $dedicatedDns
            ?: sprintf('%s-aiplatform.googleapis.com', $this->location);

        $url = sprintf(
            'https://%s/v1/projects/%s/locations/%s/endpoints/%s:predict',
            $host,
            $this->projectId,
            $this->location,
            $endpointId,
        );

        // Construir mensaje user en formato chatCompletions (texto + imágenes como data URLs)
        $userContent = [
            ['type' => 'text', 'text' => $prompt],
        ];
        foreach ($images as $image) {
            $userContent[] = [
                'type' => 'image_url',
                'image_url' => [
                    'url' => sprintf('data:%s;base64,%s', $image['mimeType'], $image['data']),
                ],
            ];
        }

        $payload = [
            'instances' => [
                [
                    '@requestFormat' => 'chatCompletions',
                    'messages' => [
                        ['role' => 'user', 'content' => $userContent],
                    ],
                    'max_tokens' => 4096,
                    'temperature' => 0.2,
                ],
            ],
        ];

        // Scale-to-zero: el primer call después de inactividad recibe 429
        // "Model is not yet ready for inference. Please wait while model
        // completes scale-up from zero". Reintentamos con backoff hasta 90s
        // total. Una vez caliente, latencia normal es 10-20s.
        $maxAttempts = 6;
        $waitSeconds = [5, 10, 15, 20, 20, 20]; // total 90s
        $response = null;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $response = Http::withToken($accessToken)
                ->timeout(180)
                ->post($url, $payload);

            if ($response->successful()) {
                break;
            }

            $body = $response->body();
            $isScaleUp = $response->status() === 429
                && stripos($body, 'scale-up') !== false;

            if (! $isScaleUp || $attempt === $maxAttempts - 1) {
                if ($isScaleUp) {
                    // Cold start más largo que nuestra ventana de retry (CT puede tardar
                    // 3-10 min). No es un error: avisar al médico que reintente.
                    throw new \App\Domain\Clinical\Exceptions\RadiologyGenerationException(
                        'El modelo de radiología IA está despertando (escala desde cero para ahorrar costos). '
                        .'Suele tardar de 2 a 5 minutos — vuelve a intentar en un momento.',
                        warming: true,
                    );
                }

                // Error real (no es cold start). Sin el cuerpo: puede repetir el texto clínico de la petición, y este
                // mensaje va al log y, por MedGemmaReportResult, al navegador del médico (seguimiento 2 de la revisión
                // de seguridad, 2026-11-25).
                throw new \RuntimeException(
                    'Vertex AI respondió con error '.ProviderErrorSummary::describe($response)
                );
            }

            Log::info('MedGemma scale-up from zero, esperando '.$waitSeconds[$attempt].'s', [
                'attempt' => $attempt + 1,
            ]);
            sleep($waitSeconds[$attempt]);
        }

        return $response->json();
    }

    /**
     * Parsea la respuesta de Vertex AI en secciones del reporte.
     *
     * Soporta dos formatos: chatCompletions (vLLM en Model Garden — formato
     * principal hoy) y el formato Vertex Predict genérico (legacy / fallback).
     */
    private function parseResponse(array $response, string $promptVersion): MedGemmaReportResult
    {
        // Vertex Model Garden + vLLM serializa `predictions` como objeto
        // (no array) cuando el adapter es chatCompletions. Otros surfaces lo
        // entregan como array. Probamos ambos paths.
        $text = data_get($response, 'predictions.choices.0.message.content')
            ?? data_get($response, 'predictions.0.choices.0.message.content')
            ?? data_get($response, 'predictions.0.content.parts.0.text')
            ?? data_get($response, 'predictions.0.candidates.0.content.parts.0.text')
            ?? data_get($response, 'predictions.0')
            ?? '';

        if (is_array($text)) {
            $text = json_encode($text);
        }

        // MedGemma 1.5 4B Multimodal a veces incluye un "thinking" /
        // razonamiento extenso ANTES del reporte final. El reporte real es
        // la ÚLTIMA aparición de "TÉCNICA:" en el texto, no la primera.
        // Recortamos hasta ahí para evitar que extractSection capture el
        // razonamiento en lugar del reporte.
        $lastTechnique = max(
            stripos($text, "\nTÉCNICA"),
            stripos($text, "**TÉCNICA"),
        );
        if ($lastTechnique > 0) {
            // Buscar la última aparición real (no solo la primera encontrada)
            $offset = 0;
            $lastPos = false;
            while (($pos = stripos($text, 'TÉCNICA', $offset)) !== false) {
                $lastPos = $pos;
                $offset = $pos + 1;
            }
            if ($lastPos !== false) {
                $cut = ($lastPos >= 2 && substr($text, $lastPos - 2, 2) === '**') ? $lastPos - 2 : $lastPos;
                $text = substr($text, $cut);
            }
        }

        // Extraer secciones
        $technique = $this->extractSection($text, 'TÉCNICA', 'HALLAZGOS');
        $findings = $this->extractSection($text, 'HALLAZGOS', 'IMPRESIÓN');
        $impression = $this->extractSection($text, 'IMPRESIÓN');

        return MedGemmaReportResult::fromParsedResponse(
            findings: $findings ?: $text,
            impression: $impression ?: '',
            technique: $technique ?: '',
            rawResponse: $response,
            confidence: null,
            promptVersion: $promptVersion,
        );
    }

    /**
     * Extrae una sección del texto entre dos encabezados.
     *
     * Soporta encabezados en plano (`TÉCNICA:`) y en markdown bold
     * (`**TÉCNICA:**`), porque MedGemma alterna entre ambos formatos.
     * No requiere salto de línea después del header (puede venir inline).
     */
    private function extractSection(string $text, string $startHeader, ?string $endHeader = null): string
    {
        $start = preg_quote($startHeader, '/');

        if ($endHeader !== null) {
            $end = preg_quote($endHeader, '/');
            $pattern = '/(?:\*\*)?'.$start.'(?:\*\*)?\s*:?\s*(.*?)(?=(?:\*\*)?'.$end.'(?:\*\*)?\s*:)/si';
        } else {
            $pattern = '/(?:\*\*)?'.$start.'(?:\*\*)?\s*:?\s*(.*)$/si';
        }

        if (preg_match($pattern, $text, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * Genera una respuesta simulada realista según modalidad y región anatómica.
     * Se usa cuando MEDGEMMA_MOCK_ENABLED=true (Vertex AI no disponible por cuota de GPU).
     */
    private function buildMockResponse(
        string $modality,
        string $bodyPart,
        ?string $clinicalInfo,
        ?string $patientAge,
        ?string $patientSex,
    ): MedGemmaReportResult {
        $promptVersion = $this->resolvePromptVersion($modality, $bodyPart);
        $mockData = $this->getMockDataByModality($modality, $bodyPart);

        $sexLabel = match ($patientSex) {
            'M', 'male' => 'masculino',
            'F', 'female' => 'femenino',
            default => 'no especificado',
        };

        // Personalizar técnica con datos del paciente
        $technique = str_replace(
            ['{patient_age}', '{patient_sex}'],
            [$patientAge ?? 'no especificada', $sexLabel],
            $mockData['technique'],
        );

        return MedGemmaReportResult::fromParsedResponse(
            findings: $mockData['findings'],
            impression: $mockData['impression'],
            technique: $technique,
            rawResponse: [
                'mock' => true,
                'model' => 'medgemma-1.5-4b (simulado)',
                'modality' => $modality,
                'body_part' => $bodyPart,
                'clinical_info' => $clinicalInfo,
                'patient_age' => $patientAge,
                'patient_sex' => $patientSex,
                'generated_at' => now()->toIso8601String(),
            ],
            confidence: [
                'overall_score' => 0.92,
                'findings_confidence' => 0.94,
                'impression_confidence' => 0.89,
                'note' => 'Datos simulados — mock mode activo',
            ],
            promptVersion: $promptVersion.'-mock',
        );
    }

    /**
     * Retorna datos clínicos simulados realistas según modalidad + región.
     */
    private function getMockDataByModality(string $modality, string $bodyPart): array
    {
        $bodyNormalized = strtolower($bodyPart);
        $key = strtolower($modality).'-'.$bodyNormalized;

        $library = [
            // ── Radiografía de tórax ──
            'cr-chest' => [
                'technique' => 'Radiografía posteroanterior (PA) de tórax en bipedestación. Paciente de {patient_age} años, sexo {patient_sex}. Adecuada inspiración y penetración. Sin rotación significativa.',
                'findings' => "Se observan campos pulmonares limpios, sin infiltrados alveolares ni consolidaciones. No se identifican opacidades nodulares ni masas.\n\nSilueta cardíaca de tamaño y morfología normal, con índice cardiotorácico dentro de límites normales (< 0.50).\n\nMediastino de amplitud conservada. Hilios pulmonares de tamaño y densidad normales.\n\nÁngulos costofrénicos libres bilateralmente. No hay evidencia de derrame pleural ni neumotórax.\n\nDiafragma de morfología y posición normales.\n\nEstructuras óseas sin fracturas agudas ni lesiones líticas o blásticas visibles.\n\nTejidos blandos sin alteraciones.",
                'impression' => 'Estudio radiológico de tórax sin hallazgos patológicos significativos. No hay evidencia de enfermedad cardiopulmonar aguda.',
            ],
            'dx-chest' => null, // alias → cr-chest

            // ── CT de tórax ──
            'ct-chest' => [
                'technique' => 'Tomografía computarizada de tórax con protocolo estándar sin medio de contraste IV. Paciente de {patient_age} años, sexo {patient_sex}. Cortes axiales de 1.25 mm con reconstrucciones coronales y sagitales.',
                'findings' => "Parénquima pulmonar: No se identifican nódulos, masas ni consolidaciones parenquimatosas. No hay opacidades en vidrio esmerilado ni patrón intersticial. Tráquea y bronquios principales permeables, sin engrosamiento de paredes bronquiales.\n\nMediastino: Ganglios linfáticos mediastínicos e hiliares de tamaño normal (< 10 mm en eje corto). No se observan masas mediastínicas.\n\nEstructuras vasculares: Aorta de calibre normal sin dilatación aneurismática. Arteria pulmonar principal de calibre normal. No hay evidencia de tromboembolismo en las ramas principales.\n\nCorazón y pericardio: Cámaras cardíacas de tamaño normal. No hay derrame pericárdico.\n\nPleura: Sin derrame pleural ni engrosamiento pleural.\n\nPared torácica: Tejidos blandos sin lesiones. Estructuras óseas sin fracturas ni lesiones focales.\n\nAbdomen superior visualizado: Hígado, bazo y glándulas suprarrenales sin hallazgos incidentales significativos.",
                'impression' => "1. Estudio tomográfico de tórax sin evidencia de patología parenquimatosa pulmonar.\n2. Sin linfadenopatías mediastínicas ni hiliares.\n3. Estructuras vasculares de calibre normal.\n4. Sin derrame pleural ni pericárdico.",
            ],

            // ── CT de abdomen ──
            'ct-abdomen' => [
                'technique' => 'Tomografía computarizada de abdomen y pelvis con protocolo estándar, fase portal. Paciente de {patient_age} años, sexo {patient_sex}. Cortes axiales de 2.5 mm con reconstrucciones coronales.',
                'findings' => "Hígado: Tamaño normal, densidad homogénea sin lesiones focales. No hay esteatosis ni siderosis. Venas suprahepáticas y porta de calibre normal.\n\nVesícula biliar: Distendida, sin cálculos ni engrosamiento de pared. Vías biliares intra y extrahepáticas sin dilatación.\n\nPáncreas: Tamaño y morfología conservados. Sin masas ni dilatación del conducto pancreático principal.\n\nBazo: Tamaño normal (12 cm en eje longitudinal), densidad homogénea.\n\nRiñones: Simétricos, de tamaño normal bilateral. Nefrograma homogéneo. No se observan cálculos, masas ni dilatación de sistemas colectores.\n\nGlándulas suprarrenales: De tamaño y morfología normales.\n\nAorta abdominal: Calibre conservado sin dilatación aneurismática. Calcificaciones ateromatosas mínimas.\n\nGanglios linfáticos retroperitoneales y mesentéricos de tamaño normal.\n\nAsas intestinales sin dilatación ni engrosamiento de pared.",
                'impression' => "1. Estudio tomográfico de abdomen y pelvis sin hallazgos patológicos agudos.\n2. Órganos sólidos abdominales de aspecto normal.\n3. Sin linfadenopatías retroperitoneales.",
            ],

            // ── CT de cabeza ──
            'ct-head' => [
                'technique' => 'Tomografía computarizada simple de cráneo sin medio de contraste. Paciente de {patient_age} años, sexo {patient_sex}. Cortes axiales de 5 mm en fosa posterior y 5 mm supratentoriales.',
                'findings' => "Parénquima cerebral: Densidad normal de la sustancia gris y blanca, con adecuada diferenciación cortico-subcortical. No se identifican áreas de hipodensidad que sugieran infarto agudo ni hiperdensidad que indique hemorragia.\n\nSistema ventricular: Ventrículos laterales simétricos, de tamaño normal para la edad. Tercer y cuarto ventrículos de aspecto normal. No hay hidrocefalia.\n\nLínea media: Centrada, sin desviación.\n\nCisternas basales: Permeables.\n\nFosa posterior: Cerebelo y tallo cerebral de aspecto normal. Ángulos pontocerebelosos libres.\n\nSenos paranasales: Neumatización normal. No se observa opacificación patológica. Celdillas mastoideas neumatizadas.\n\nÓrbitas: Simétricas, sin masas ni hallazgos patológicos.\n\nCalota y base de cráneo: Sin fracturas ni lesiones óseas.",
                'impression' => "1. Estudio tomográfico de cráneo sin evidencia de patología intracraneal aguda.\n2. Sin hemorragia, infarto ni efecto de masa.\n3. Sistema ventricular de tamaño normal.",
            ],
            'ct-cabeza' => null, // alias → ct-head

            // ── MRI cerebro ──
            'mr-brain' => [
                'technique' => 'Resonancia magnética de cráneo sin medio de contraste (gadolinio). Paciente de {patient_age} años, sexo {patient_sex}. Secuencias obtenidas: T1 sagital, T2 axial, FLAIR axial y coronal, DWI/ADC axial.',
                'findings' => "Parénquima cerebral: Intensidad de señal normal en todas las secuencias. Adecuada diferenciación de sustancia gris y blanca. No se observan lesiones focales ni áreas de restricción en difusión (DWI).\n\nSustancia blanca: Sin hiperintensidades en FLAIR que sugieran desmielinización, gliosis ni enfermedad de pequeño vaso.\n\nGanglios basales y tálamos: Señal y morfología normales bilateralmente.\n\nSistema ventricular: Simétrico, sin dilatación. Tercer y cuarto ventrículos de aspecto normal.\n\nLínea media centrada. Cisternas basales permeables.\n\nFosa posterior: Cerebelo de señal homogénea, sin lesiones focales. Tallo cerebral de morfología y señal normales.\n\nRegión selar: Hipófisis de tamaño y señal normales. Silla turca sin erosión.\n\nMeninges: Sin engrosamiento ni realce patológico.\n\nEstructuras óseas de la calota: Sin señales anormales en la médula ósea.",
                'impression' => "1. Estudio de resonancia magnética cerebral sin evidencia de patología intracraneal.\n2. Sin lesiones en sustancia blanca.\n3. Sistema ventricular y cisternas de aspecto normal.",
            ],
            'mr-cerebro' => null, // alias → mr-brain
            'mr-head' => null,    // alias → mr-brain

            // ── MRI rodilla ──
            'mr-knee' => [
                'technique' => 'Resonancia magnética de rodilla sin medio de contraste. Paciente de {patient_age} años, sexo {patient_sex}. Secuencias obtenidas: sagital DP con saturación grasa, coronal T2 con saturación grasa, axial DP, sagital T1.',
                'findings' => "Meniscos: Menisco medial con señal homogénea normal, sin evidencia de desgarros. Menisco lateral íntegro, sin alteraciones en la señal intrasustancial.\n\nLigamentos cruzados: Ligamento cruzado anterior (LCA) de grosor y señal normales, con trayecto íntegro. Ligamento cruzado posterior (LCP) de aspecto normal.\n\nLigamentos colaterales: Ligamento colateral medial (LCM) y lateral (LCL) íntegros, sin signos de esguince.\n\nCartílago articular: Cartílago hialino de los cóndilos femorales, meseta tibial y superficie rotuliana de grosor y señal conservados. No se identifican defectos condrales.\n\nHueso: No hay edema de médula ósea ni fracturas ocultas. Sin lesiones líticas ni blásticas.\n\nTendones: Tendón rotuliano y tendón del cuádriceps de grosor y señal normales.\n\nDerrame articular: Mínima cantidad de líquido fisiológico. No hay engrosamiento sinovial.\n\nNo se identifica quiste de Baker.",
                'impression' => "1. Resonancia magnética de rodilla sin hallazgos patológicos significativos.\n2. Meniscos, ligamentos cruzados y colaterales íntegros.\n3. Cartílago articular conservado.\n4. Sin derrame articular significativo.",
            ],
            'mr-rodilla' => null, // alias → mr-knee

            // ── MRI abdomen ──
            'mr-abdomen' => [
                'technique' => 'Resonancia magnética de abdomen con protocolo estándar, sin medio de contraste. Paciente de {patient_age} años, sexo {patient_sex}. Secuencias: T2 axial y coronal con saturación grasa, T1 in-phase/out-of-phase, DWI.',
                'findings' => "Hígado: Tamaño normal, señal homogénea en todas las secuencias. Sin caída de señal en secuencia out-of-phase que sugiera esteatosis focal. No se identifican lesiones focales sólidas ni quísticas.\n\nVesícula biliar y vías biliares: Vesícula de paredes finas, sin cálculos. Colédoco de calibre normal (4 mm). Vías biliares intrahepáticas sin dilatación.\n\nPáncreas: Tamaño y señal normales. Conducto pancreático principal no dilatado.\n\nBazo: Tamaño conservado (11 cm), señal homogénea.\n\nRiñones: Simétricos, de tamaño normal. Diferenciación cortico-medular conservada. Sin masas ni dilatación del sistema colector. No hay restricción en DWI.\n\nGlándulas suprarrenales: Morfología y señal normales.\n\nGanglios linfáticos retroperitoneales de tamaño normal.",
                'impression' => "1. Resonancia magnética de abdomen sin hallazgos patológicos.\n2. Órganos sólidos de señal y morfología normales.\n3. Sin lesiones focales hepáticas.",
            ],

            // ── PET/CT ──
            'pt-chest' => [
                'technique' => 'PET/CT con 18F-FDG. Administración IV de 370 MBq (10 mCi). Tiempo de captación: 60 minutos. Glucemia basal: 95 mg/dL. Paciente de {patient_age} años, sexo {patient_sex}. Adquisición de cuerpo completo desde vértex hasta tercio medio de muslos.',
                'findings' => "Cerebro: Distribución cortical simétrica del radiotrazador, sin focos hipermetabólicos anormales.\n\nCabeza y cuello: No se observan ganglios cervicales hipermetabólicos. Tiroides sin captación focal anormal.\n\nTórax: Campos pulmonares sin focos de hipermetabolismo patológico. No hay captación mediastínica anormal. Hilios pulmonares sin actividad sospechosa. Captación miocárdica fisiológica.\n\nAbdomen y pelvis: Hígado con captación homogénea basal. Bazo sin focos hipermetabólicos. Riñones con captación y excreción fisiológica. Actividad intestinal fisiológica variable. Vejiga con actividad urinaria esperada. No se observan ganglios retroperitoneales ni pélvicos hipermetabólicos.\n\nEsqueleto: Sin focos de captación ósea patológica. Captación articular degenerativa leve esperada para la edad.\n\nTejidos blandos: Sin lesiones hipermetabólicas.",
                'impression' => "1. Estudio PET/CT con FDG sin evidencia de enfermedad hipermetabólica.\n2. Sin focos sospechosos de malignidad.\n3. Hallazgos fisiológicos dentro de lo esperado.",
            ],
        ];

        // Resolver aliases
        $aliases = [
            'dx-chest' => 'cr-chest',
            'ct-cabeza' => 'ct-head',
            'mr-cerebro' => 'mr-brain',
            'mr-head' => 'mr-brain',
            'mr-rodilla' => 'mr-knee',
        ];

        // Buscar por key exacta, luego por alias, luego fallback genérico por modalidad
        $data = $library[$key] ?? null;
        if ($data === null && isset($aliases[$key])) {
            $data = $library[$aliases[$key]];
        }

        // Fallback: buscar solo por modalidad con la primera región disponible
        if ($data === null) {
            $modalityPrefix = strtolower($modality).'-';
            foreach ($library as $k => $v) {
                if ($v !== null && str_starts_with($k, $modalityPrefix)) {
                    $data = $v;
                    break;
                }
            }
        }

        // Último fallback: respuesta genérica
        return $data ?? [
            'technique' => "Estudio de imagen ({$modality}) de {$bodyPart}. Paciente de {patient_age} años, sexo {patient_sex}. Técnica estándar.",
            'findings' => "Se observan campos anatómicos dentro de límites normales para la región de {$bodyPart}. No se identifican lesiones focales, masas ni colecciones. Estructuras óseas visualizadas sin fracturas agudas ni lesiones líticas o blásticas. Tejidos blandos sin alteraciones significativas.",
            'impression' => "Estudio de {$bodyPart} sin hallazgos patológicos significativos. Sin evidencia de patología aguda.",
        ];
    }
}
