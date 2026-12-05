<?php

namespace App\Jobs;

use App\Domain\Clinical\Events\BiosignalFailed;
use App\Domain\Clinical\Events\BiosignalReady;
use App\Models\BiosignalStudy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessBiosignalJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 3;

    public array $backoff = [30, 60];

    /** Lo que ve el médico cuando el archivo no trae señal legible (el detalle técnico va al log). */
    public const UNREADABLE_MESSAGE = 'No se pudieron leer los canales del archivo. Verifica que sea el registro exportado por el equipo (EDF o BDF) y súbelo de nuevo.';

    public function __construct(private readonly int $studyId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $study = BiosignalStudy::find($this->studyId);
        if (! $study) {
            return;
        }

        try {
            $study->update(['status' => 'processing', 'error_message' => null]);

            // Resolver URL del archivo para el microservicio
            $filePath = $this->resolveFilePath($study);

            $engineUrl = config('services.biosignal_engine.url', 'http://localhost:8001');
            $body = null;

            try {
                $response = Http::timeout(280)
                    ->post($engineUrl.'/api/v1/process', [
                        'gcs_path' => $filePath,
                        'file_type' => $study->file_type,
                        'patient_id' => $study->patient_id,
                    ]);

                if ($response->successful()) {
                    $body = $response->body();
                } else {
                    Log::warning('Biosignal Engine responded with error, using local fallback', [
                        'study_id' => $study->id,
                        'status' => $response->status(),
                    ]);
                }
            } catch (Throwable $connError) {
                // Biosignal Engine no disponible — usar procesamiento local básico
                Log::warning('Biosignal Engine not available, using local fallback', [
                    'study_id' => $study->id,
                    'engine_url' => $engineUrl,
                    'error' => $connError->getMessage(),
                ]);
            }

            // Si el Engine no respondió, generar metadata básica del archivo
            if ($body === null) {
                $body = $this->generateLocalFallbackData($study, $filePath);
            }

            // Un estudio sin canales no está "listo": antes quedaba en verde y el visor abría vacío.
            if (! $this->hasChannels($body)) {
                $study->update(['status' => 'failed', 'error_message' => self::UNREADABLE_MESSAGE]);

                try {
                    BiosignalFailed::dispatch($study);
                } catch (Throwable) {
                    // Broadcast falla sin Redis — no bloquear
                }

                Log::warning('Biosignal study has no readable channels', [
                    'study_id' => $study->id,
                    'file_type' => $study->file_type,
                    'engine_url' => $engineUrl,
                ]);

                return;
            }

            $update = [
                'status' => 'ready',
                'processed_data' => $body,
                'processed_at' => now(),
            ];

            // Auto-detección: si el médico eligió "Auto-detectar" la especialidad
            // quedó NULL. La resolvemos por los nombres reales de los canales del
            // archivo (no por la extensión), que es lo que falla hoy: un ECG en
            // contenedor EDF/BDF se etiquetaba como neurología.
            if ($study->specialty === null) {
                $update['specialty'] = $this->detectSpecialty($body, $study->file_type);
            }

            $study->update($update);

            try {
                BiosignalReady::dispatch($study);
            } catch (Throwable) {
                // Broadcast falla sin Redis — no bloquear el procesamiento
            }

            Log::info('Biosignal study processed successfully', [
                'study_id' => $study->id,
                'response_size_mb' => round(strlen($body) / 1024 / 1024, 2),
                'used_fallback' => ! str_contains($body, '"channels"'),
            ]);

        } catch (Throwable $e) {
            $study->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            try {
                BiosignalFailed::dispatch($study);
            } catch (Throwable) {
                // Broadcast falla sin Redis — no bloquear
            }

            Log::error('Biosignal processing failed', [
                'study_id' => $study->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function hasChannels(string $processedJson): bool
    {
        $decoded = json_decode($processedJson, true);
        if (! is_array($decoded)) {
            return false;
        }

        foreach ($decoded['channels'] ?? [] as $channel) {
            if (! empty($channel['data'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Genera datos del archivo de bioseñales sin el Engine externo.
     * Parsea archivos EDF/BDF completos (header + data records) para
     * producir datos de canales reales que el visualizador puede renderizar.
     * Funciona con .edf, .bdf y archivos .eeg que usen formato EDF internamente.
     */
    private function generateLocalFallbackData(BiosignalStudy $study, string $filePath): string
    {
        if (is_file($filePath)) {
            try {
                $parsed = $this->parseEdfBdfFile($study, $filePath);
                if ($parsed !== null) {
                    return json_encode($parsed, JSON_UNESCAPED_UNICODE);
                }
            } catch (Throwable $e) {
                Log::warning('EDF/BDF parsing failed, returning metadata only', [
                    'study_id' => $study->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return json_encode([
            'study_type' => $study->file_type,
            'channels' => [],
            'duration_seconds' => 0,
            'events' => [],
            'metadata' => [
                'source' => 'local_fallback',
                'note' => 'Formato no soportado para procesamiento local. Requiere Biosignal Engine.',
                'file_size_bytes' => $study->size_bytes,
                'original_filename' => $study->original_filename,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Parser EDF/BDF completo: lee header global, headers de canales,
     * y data records con conversión a valores físicos y downsampling.
     * Retorna null si el archivo no es formato EDF/BDF válido.
     */
    private function parseEdfBdfFile(BiosignalStudy $study, string $filePath): ?array
    {
        $fh = fopen($filePath, 'rb');
        if ($fh === false) {
            return null;
        }

        try {
            // --- Global header (256 bytes) ---
            $header = fread($fh, 256);
            if ($header === false || strlen($header) < 256) {
                return null;
            }

            $isBdf = (ord($header[0]) === 255);
            $isEdf = (trim(substr($header, 0, 8)) === '0');
            if (! $isEdf && ! $isBdf) {
                return null;
            }

            $patientId = trim(substr($header, 8, 80));
            $recordingId = trim(substr($header, 88, 80));
            $startDate = trim(substr($header, 168, 8));
            $startTime = trim(substr($header, 176, 8));
            $headerBytes = (int) trim(substr($header, 184, 8));
            $numRecords = (int) trim(substr($header, 236, 8));
            $recordDuration = (float) trim(substr($header, 244, 8));
            $numChannels = (int) trim(substr($header, 252, 4));

            if ($numChannels <= 0 || $numChannels > 512 || $recordDuration <= 0) {
                return null;
            }

            // numRecords = -1 means unknown; estimate from file size later
            if ($numRecords <= 0) {
                $numRecords = 0;
            }

            // --- Channel headers (numChannels * 256 bytes) ---
            $chHeaderSize = $headerBytes - 256;
            if ($chHeaderSize < $numChannels * 256) {
                return null;
            }
            $chHeader = fread($fh, $chHeaderSize);
            if ($chHeader === false || strlen($chHeader) < $numChannels * 256) {
                return null;
            }

            $offset = 0;

            // Labels (16 bytes × numChannels)
            $labels = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $labels[] = trim(substr($chHeader, $offset + $i * 16, 16));
            }
            $offset += $numChannels * 16;

            // Transducer type (80 bytes × numChannels) — skip
            $offset += $numChannels * 80;

            // Physical dimension/unit (8 bytes × numChannels)
            $units = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $units[] = trim(substr($chHeader, $offset + $i * 8, 8));
            }
            $offset += $numChannels * 8;

            // Physical minimum (8 bytes × numChannels)
            $physMin = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $physMin[] = (float) trim(substr($chHeader, $offset + $i * 8, 8));
            }
            $offset += $numChannels * 8;

            // Physical maximum (8 bytes × numChannels)
            $physMax = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $physMax[] = (float) trim(substr($chHeader, $offset + $i * 8, 8));
            }
            $offset += $numChannels * 8;

            // Digital minimum (8 bytes × numChannels)
            $digMin = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $digMin[] = (int) trim(substr($chHeader, $offset + $i * 8, 8));
            }
            $offset += $numChannels * 8;

            // Digital maximum (8 bytes × numChannels)
            $digMax = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $digMax[] = (int) trim(substr($chHeader, $offset + $i * 8, 8));
            }
            $offset += $numChannels * 8;

            // Prefiltering (80 bytes × numChannels) — skip
            $offset += $numChannels * 80;

            // Number of samples per data record (8 bytes × numChannels)
            $samplesPerRecord = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $samplesPerRecord[] = (int) trim(substr($chHeader, $offset + $i * 8, 8));
            }
            $offset += $numChannels * 8;

            // --- Calibration factors ---
            $scales = [];
            $offsets = [];
            for ($i = 0; $i < $numChannels; $i++) {
                $digRange = $digMax[$i] - $digMin[$i];
                $physRange = $physMax[$i] - $physMin[$i];
                if ($digRange != 0) {
                    $scales[$i] = $physRange / $digRange;
                    $offsets[$i] = $physMin[$i] - $digMin[$i] * $scales[$i];
                } else {
                    $scales[$i] = 1;
                    $offsets[$i] = 0;
                }
            }

            // --- Calculate sampling rates and downsampling ---
            $maxPointsPerChannel = 50000;
            $samplingRates = [];
            $totalSamples = [];
            $steps = [];

            for ($i = 0; $i < $numChannels; $i++) {
                $samplingRates[$i] = $recordDuration > 0
                    ? $samplesPerRecord[$i] / $recordDuration
                    : 256;
                $totalSamples[$i] = $samplesPerRecord[$i] * max(1, $numRecords);
                $steps[$i] = max(1, (int) floor($totalSamples[$i] / $maxPointsPerChannel));
            }

            // --- Read data records ---
            fseek($fh, $headerBytes);
            $bytesPerSample = $isBdf ? 3 : 2;
            $channelData = array_fill(0, $numChannels, []);
            // Reducción por promedio de bloque: tomar una muestra de cada N sin filtrar hace que la interferencia
            // de 60 Hz reaparezca como actividad lenta falsa (aliasing). El promedio la atenúa.
            $blockSum = array_fill(0, $numChannels, 0.0);
            $blockCount = array_fill(0, $numChannels, 0);
            $maxRecords = min($numRecords ?: 100000, 100000);
            $recordsRead = 0;

            for ($rec = 0; $rec < $maxRecords; $rec++) {
                for ($ch = 0; $ch < $numChannels; $ch++) {
                    $chunkSize = $samplesPerRecord[$ch] * $bytesPerSample;
                    $rawData = fread($fh, $chunkSize);

                    if ($rawData === false || strlen($rawData) < $chunkSize) {
                        break 2; // EOF or incomplete record
                    }

                    $step = $steps[$ch];
                    $scale = $scales[$ch];
                    $offsetVal = $offsets[$ch];

                    // Decodificar el registro completo del canal de una vez (EDF: enteros de 16 bits little-endian).
                    $ints = $isBdf ? null : array_values(unpack('v*', $rawData));

                    for ($s = 0; $s < $samplesPerRecord[$ch]; $s++) {
                        if ($isBdf) {
                            $pos = $s * 3;
                            $val = ord($rawData[$pos])
                                 | (ord($rawData[$pos + 1]) << 8)
                                 | (ord($rawData[$pos + 2]) << 16);
                            if ($val & 0x800000) {
                                $val -= 0x1000000;
                            }
                        } else {
                            $val = $ints[$s];
                            if ($val >= 32768) {
                                $val -= 65536;
                            }
                        }

                        if ($step === 1) {
                            $channelData[$ch][] = round($val * $scale + $offsetVal, 2);

                            continue;
                        }

                        $blockSum[$ch] += $val;
                        if (++$blockCount[$ch] === $step) {
                            $channelData[$ch][] = round(($blockSum[$ch] / $step) * $scale + $offsetVal, 2);
                            $blockSum[$ch] = 0.0;
                            $blockCount[$ch] = 0;
                        }
                    }
                }
                $recordsRead++;
            }

            if ($recordsRead === 0) {
                return null;
            }

            // Update numRecords if it was unknown
            if ($numRecords <= 0) {
                $numRecords = $recordsRead;
            }

            // --- Build result ---
            $channels = [];
            $isAnnotation = false;
            $originalRate = null;
            for ($i = 0; $i < $numChannels; $i++) {
                $label = $labels[$i] ?: "Canal {$i}";
                // Skip EDF+ annotation channels (no numeric data)
                $isAnnotation = stripos($label, 'annotation') !== false
                    || stripos($label, 'Status') !== false;

                if ($isAnnotation || empty($channelData[$i])) {
                    continue;
                }

                $effectiveRate = $steps[$i] > 1
                    ? $samplingRates[$i] / $steps[$i]
                    : $samplingRates[$i];

                $originalRate ??= round($samplingRates[$i], 2);

                $channels[] = [
                    'name' => $label,
                    'unit' => $units[$i] ?: 'uV',
                    'sampling_rate' => round($effectiveRate, 2),
                    'data' => $channelData[$i],
                ];
            }

            return [
                'study_type' => $study->file_type,
                'channels' => $channels,
                'duration_seconds' => $recordsRead * $recordDuration,
                'events' => [],
                'metadata' => [
                    'source' => 'local_edf_parser',
                    'version' => $isEdf ? 'EDF' : 'BDF',
                    'patient_id' => $patientId,
                    'recording_id' => $recordingId,
                    'start_date' => $startDate,
                    'start_time' => $startTime,
                    'meas_date' => ($startDate && $startTime) ? "{$startDate} {$startTime}" : null,
                    'num_channels' => count($channels),
                    'num_records' => $recordsRead,
                    'record_duration' => $recordDuration,
                    'file_size_bytes' => filesize($filePath),
                    'original_filename' => $study->original_filename,
                    'is_bdf' => $isBdf,
                    // Mismas llaves que el motor: muestreo original y el que realmente se guarda.
                    'sampling_rate_hz' => $originalRate,
                    'effective_sampling_rate_hz' => count($channels) > 0 ? $channels[0]['sampling_rate'] : null,
                    'downsampled' => max($steps) > 1,
                    'points_per_channel' => count($channels) > 0 ? count($channels[0]['data']) : 0,
                ],
            ];
        } finally {
            fclose($fh);
        }
    }

    /**
     * Detecta la especialidad clínica a partir de los nombres de canales del
     * estudio ya procesado. Reemplaza la "detección" por extensión, que no
     * distingue un ECG guardado en contenedor EDF/BDF de un EEG.
     *
     * Estrategia: clasificar cada canal (EEG 10-20 → neurología; derivaciones
     * de ECG → cardiología) y quedarse con la categoría dominante. Si nada
     * coincide, cae al mapa por extensión y finalmente a 'general'.
     */
    private function detectSpecialty(string $processedJson, string $fileType): string
    {
        $decoded = json_decode($processedJson, true);
        $channels = $decoded['channels'] ?? [];

        $neuro = 0;
        $cardio = 0;

        foreach ($channels as $ch) {
            $name = $ch['name'] ?? '';
            if ($this->isCardiologyChannel($name)) {
                $cardio++;
            } elseif ($this->isNeurologyChannel($name)) {
                $neuro++;
            }
        }

        if ($cardio > 0 && $cardio >= $neuro) {
            return 'cardiologia';
        }

        if ($neuro > 0) {
            return 'neurologia';
        }

        // Sin canales reconocibles (p. ej. Engine no disponible y 0 canales):
        // usar el mapa por extensión como pista, luego 'general'.
        return BiosignalStudy::$specialtyMap[$fileType] ?? 'general';
    }

    private function isCardiologyChannel(string $name): bool
    {
        $n = strtoupper(trim($name));
        // Quitar referencia y sufijos: "II-aVF" → "II", "ECG1" → "ECG"
        $base = preg_replace('/[\s\-_].*$/', '', $n);

        if (str_contains($n, 'ECG') || str_contains($n, 'EKG') || str_contains($n, 'MLII')) {
            return true;
        }

        // Derivaciones estándar de ECG de 12 canales.
        $leads = ['I', 'II', 'III', 'AVR', 'AVL', 'AVF', 'V1', 'V2', 'V3', 'V4', 'V5', 'V6'];

        return in_array($base, $leads, true);
    }

    private function isNeurologyChannel(string $name): bool
    {
        $n = strtoupper(trim($name));
        // Base del electrodo antes de la referencia: "FP1-A1" → "FP1"
        $base = preg_replace('/[\s\-_].*$/', '', $n);

        // Electrodos del sistema internacional 10-20 (y extensiones 10-10).
        $tenTwenty = [
            'FP1', 'FP2', 'FPZ', 'F3', 'F4', 'F7', 'F8', 'FZ',
            'C3', 'C4', 'CZ', 'P3', 'P4', 'PZ', 'PG1', 'PG2',
            'O1', 'O2', 'OZ', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8',
            'A1', 'A2', 'AFZ', 'FCZ', 'CPZ', 'FC3', 'FC4', 'CP3', 'CP4',
            'TP7', 'TP8', 'FT7', 'FT8',
        ];

        if (in_array($base, $tenTwenty, true)) {
            return true;
        }

        return str_contains($n, 'EEG');
    }

    private function resolveFilePath(BiosignalStudy $study): string
    {
        if ($study->disk === 'gcs') {
            return $study->storage_path;
        }

        // Para desarrollo local, retorna la ruta absoluta del archivo
        return Storage::disk($study->disk)->path($study->storage_path);
    }
}
