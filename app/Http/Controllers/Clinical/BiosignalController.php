<?php

namespace App\Http\Controllers\Clinical;

use App\Jobs\ProcessBiosignalJob;
use App\Models\BiosignalStudy;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BiosignalController extends ClinicalBaseController
{
    public function index(Patient $patient): JsonResponse
    {
        $studies = $patient->biosignalStudies()
            ->orderByDesc('created_at')
            ->get(['id', 'file_type', 'specialty', 'original_filename', 'status', 'size_bytes', 'error_message', 'processed_at', 'created_at']);

        return response()->json($studies);
    }

    /**
     * Paso 1: Inicializar upload — crea el registro y retorna upload_uuid.
     */
    public function uploadInit(Request $request, Patient $patient): JsonResponse
    {
        $request->validate([
            'file_name' => 'required|string|max:255',
            'size_bytes' => 'required|integer|min:1|max:214748364800',
            'total_chunks' => 'required|integer|min:1|max:10000',
            'specialty' => 'nullable|string|in:neurologia,cardiologia,ginecologia,general',
            // La consulta debe ser de este mismo paciente (antes bastaba con que existiera).
            'consultation_id' => ['nullable', 'integer', Rule::exists('consultations', 'id')->where('patient_id', $patient->id)],
        ]);

        $fileName = $request->input('file_name');
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (! in_array($ext, BiosignalStudy::$allowedExtensions, true)) {
            return response()->json([
                'error' => "Formato .{$ext} no soportado. Formatos válidos: EDF, BDF, EEG, ECG.",
            ], 422);
        }

        $uploadUuid = Str::uuid()->toString();

        // specialty NULL = "Auto-detectar": el job la resuelve por los nombres de
        // canales del archivo. Solo se fija aquí si el médico eligió una explícita.
        $specialty = $request->input('specialty') ?: null;

        $study = BiosignalStudy::create([
            'patient_id' => $patient->id,
            'organization_id' => $this->currentOrganizationId(),
            'consultation_id' => $request->input('consultation_id'),
            'file_type' => $ext,
            'specialty' => $specialty,
            'original_filename' => $fileName,
            'disk' => 'public',
            'storage_path' => '',
            'status' => 'uploading',
            'size_bytes' => $request->integer('size_bytes'),
            'uploaded_by' => auth()->id(),
        ]);

        // Crear directorio para chunks
        $chunksDir = storage_path("app/private/biosignals/chunks/{$uploadUuid}");
        if (! is_dir($chunksDir)) {
            mkdir($chunksDir, 0775, true);
        }

        return response()->json([
            'upload_uuid' => $uploadUuid,
            'study_id' => $study->id,
            'total_chunks' => $request->integer('total_chunks'),
        ]);
    }

    /**
     * Paso 2: Recibir un chunk individual (~2MB).
     */
    public function uploadChunk(Request $request, Patient $patient): JsonResponse
    {
        $request->validate([
            'upload_uuid' => 'required|string|uuid',
            'chunk_index' => 'required|integer|min:0',
            'chunk' => 'required|file|max:3072', // 3MB máximo por chunk
        ]);

        $uuid = $request->input('upload_uuid');
        $index = $request->integer('chunk_index');
        $chunk = $request->file('chunk');

        $chunksDir = storage_path("app/private/biosignals/chunks/{$uuid}");
        if (! is_dir($chunksDir)) {
            return response()->json(['error' => 'Upload UUID no válido.'], 404);
        }

        $chunk->move($chunksDir, "{$index}.part");

        return response()->json(['received' => $index]);
    }

    /**
     * Paso 3: Completar upload — ensamblar chunks y despachar procesamiento.
     */
    public function uploadComplete(Request $request, Patient $patient): JsonResponse
    {
        $request->validate([
            'upload_uuid' => 'required|string|uuid',
            'study_id' => 'required|integer|exists:biosignal_studies,id',
            'total_chunks' => 'required|integer|min:1',
        ]);

        $uuid = $request->input('upload_uuid');
        $studyId = $request->integer('study_id');
        $totalChunks = $request->integer('total_chunks');

        $study = BiosignalStudy::find($studyId);
        if (! $study || (int) $study->patient_id !== (int) $patient->id) {
            return response()->json(['error' => 'Estudio no encontrado.'], 404);
        }

        // Solo se completa una subida en curso: un estudio ya procesado no se vuelve a ensamblar.
        if ($study->status !== 'uploading') {
            return response()->json(['error' => 'Este estudio ya fue recibido.'], 409);
        }

        $chunksDir = storage_path("app/private/biosignals/chunks/{$uuid}");

        try {
            // Ensamblar chunks en un archivo final
            $timestamp = now()->format('Ymd_His');
            $finalFileName = "{$timestamp}_{$uuid}.{$study->file_type}";
            $storagePath = "biosignals/patients/{$patient->id}/{$finalFileName}";
            $finalAbsolutePath = storage_path("app/public/{$storagePath}");

            $finalDir = dirname($finalAbsolutePath);
            if (! is_dir($finalDir)) {
                mkdir($finalDir, 0775, true);
            }

            $out = fopen($finalAbsolutePath, 'wb');
            if ($out === false) {
                throw new \RuntimeException('No se pudo crear archivo final.');
            }

            try {
                for ($i = 0; $i < $totalChunks; $i++) {
                    $chunkPath = "{$chunksDir}/{$i}.part";
                    if (! is_file($chunkPath)) {
                        throw new \RuntimeException("Chunk faltante: {$i}");
                    }
                    $in = fopen($chunkPath, 'rb');
                    if ($in === false) {
                        throw new \RuntimeException("No se pudo leer chunk {$i}");
                    }
                    stream_copy_to_stream($in, $out);
                    fclose($in);
                }
            } finally {
                fclose($out);
            }

            // Actualizar estudio con la ruta final
            $study->update([
                'disk' => 'public',
                'storage_path' => $storagePath,
                'status' => 'pending',
                'size_bytes' => filesize($finalAbsolutePath),
            ]);

            // Limpiar chunks
            $this->cleanupDirectory($chunksDir);

            // Ejecutar procesamiento síncrono — queue worker puede no estar activo
            // y dispatch() al driver database no lanza excepción, solo inserta en tabla jobs
            try {
                (new ProcessBiosignalJob($study->id))->handle();
            } catch (\Throwable $processError) {
                Log::warning('Biosignal processing failed', [
                    'study_id' => $study->id,
                    'error' => $processError->getMessage(),
                ]);
            }

            Log::info('Biosignal upload complete', [
                'study_id' => $study->id,
                'patient_id' => $patient->id,
                'file_type' => $study->file_type,
                'size' => $study->size_bytes,
            ]);

            $study->refresh();

            return response()->json([
                'message' => $study->isFailed() ? 'El archivo se recibió, pero no se pudo leer.' : 'Estudio recibido.',
                'study_id' => $study->id,
                'status' => $study->status,
                'error_message' => $study->isFailed() ? $study->error_message : null,
            ]);

        } catch (\Throwable $e) {
            $study->update([
                'status' => 'failed',
                'error_message' => 'La subida no se completó. Vuelve a subir el archivo.',
            ]);
            $this->cleanupDirectory($chunksDir);

            Log::error('Biosignal upload assembly failed', [
                'study_id' => $study->id,
                'error' => $e->getMessage(),
            ]);

            // El detalle (rutas del servidor, fragmento faltante) queda en el log, no en la respuesta.
            return response()->json(['error' => 'La subida no se completó. Vuelve a subir el archivo.'], 500);
        }
    }

    /**
     * Solicitar evaluación IA (Gemini) de un estudio de bioseñales.
     * Si ya existe caché en ai_evaluation, la retorna sin gastar tokens.
     */
    public function aiEvaluation(Patient $patient, BiosignalStudy $biosignal): JsonResponse
    {
        if ((int) $biosignal->patient_id !== (int) $patient->id) {
            abort(404);
        }

        if (! $biosignal->isReady()) {
            return response()->json([
                'error' => 'El estudio aún no ha sido procesado.',
            ], 422);
        }

        // La interpretación automática de bioseñales NO existe todavía: el texto que se generaba aquí era fijo
        // ("dentro de límites normales") y se presentaba como IA (retirado 2026-10-19). Solo se devuelve una
        // evaluación real si algún día se genera; la interpretación es del especialista.
        $evaluation = $biosignal->realAiEvaluation();
        if ($evaluation) {
            return response()->json([
                'success' => true,
                'cached' => true,
                'summary' => $evaluation['summary'],
                'model' => $evaluation['model'] ?? 'IA',
                'generated_at' => $evaluation['generated_at'] ?? null,
            ]);
        }

        return response()->json([
            'success' => false,
            'error' => 'La interpretación automática de bioseñales no está disponible. El estudio lo interpreta el especialista.',
        ], 422);
    }

    public function show(Patient $patient, BiosignalStudy $biosignal): JsonResponse|Response
    {
        if ((int) $biosignal->patient_id !== (int) $patient->id) {
            abort(404);
        }

        $meta = $biosignal->only(
            'id', 'patient_id', 'file_type', 'specialty', 'original_filename',
            'status', 'size_bytes', 'error_message', 'processed_at', 'created_at'
        );
        $meta['has_ai_evaluation'] = $biosignal->realAiEvaluation() !== null;

        if ($biosignal->isReady() && $biosignal->processed_data) {
            // Construir JSON manualmente para evitar decodificar/re-codificar 3+ MB
            $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE);
            $metaJson = rtrim($metaJson, '}');
            $rawJson = $metaJson.',"processed_data":'.$biosignal->processed_data.'}';

            return response($rawJson, 200, ['Content-Type' => 'application/json']);
        }

        return response()->json($meta);
    }

    private function cleanupDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }
}
