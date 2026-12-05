<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2;

use App\Ai\Agents\ResidenteConsultorio;
use App\Ai\Agents\ResidenteExpediente;
use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Receipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\ConversationStore;

/**
 * El Residente — chat contextual con streaming SSE.
 * El scope define cerebro, contexto y tools; nada se persiste sin firma.
 */
class ResidenteController extends Controller
{
    public function chat(Request $request, AiUsageTracker $tracker)
    {
        $user = $request->user();

        if ($response = $this->demoCreditsGate($user, $tracker)) {
            return $response;
        }

        $validated = $request->validate([
            'message' => 'required|string|max:8000',
            'scope' => 'required|in:expediente,consultorio,mip,psicologico',
            'area' => 'nullable|string|in:dietas,agenda,reportes,recibos,admin,general',
            'patient_id' => 'required_if:scope,expediente|nullable|integer',
            'conversation_id' => 'nullable|string|max:64',
        ]);

        // El Acompañante es EXCLUSIVO del paciente (su espacio emocional).
        abort_if($validated['scope'] === 'psicologico' && ! $user->hasRole('Paciente'), 403);

        $provider = null;
        $modelOverride = null;
        $patient = null;

        if ($user->hasRole('Paciente')) {
            if ($validated['scope'] === 'psicologico') {
                return $this->acompananteChat($request, $user, $validated, $tracker);
            }

            // MIP: el paciente solo habla de SU propio expediente, con cap diario.
            $patient = $user->primaryPatientRecord();
            abort_if($patient === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

            // Oposición del paciente al uso de IA: el MIP tampoco corre.
            if (! app(\App\Ai\Privacy\PatientAiGuard::class)->allows($patient)) {
                return response()->json(['message' => 'Pediste que tu expediente no se procese con IA, así que el asistente está desactivado. Puedes cambiarlo en tu portal, en Mi privacidad.', 'ai_opted_out' => true], 403);
            }

            $capKey = 'mip.cap.'.$user->id.'.'.orgNow()->format('Y-m-d');
            if (cache()->increment($capKey) > 40) {
                return response()->json(['message' => 'Alcanzaste el límite de mensajes de hoy. Mañana seguimos 💙'], 429);
            }
            cache()->put($capKey, cache()->get($capKey), now()->addDay());

            $agent = new \App\Ai\Agents\MipPaciente($user, $patient);
            $title = 'MIP · Mi expediente';
            $context = 'mip:'.$patient->id;
            $model = config('residente.models.mip', 'gemini-3.8-flash');
            if ($model !== 'gemini-3.8-flash') {
                $provider = \Laravel\Ai\Enums\Lab::Gemini;
                $modelOverride = $model;
            }
        } elseif ($validated['scope'] === 'expediente') {
            // Rol clínico antes de buscar al paciente, para no delatar si existe (ClinicalAiAccess, 2026-11-28).
            $rol = \Illuminate\Support\Facades\Gate::forUser($user)->inspect('ia-clinica');
            if ($rol->denied()) {
                return response()->json(['message' => $rol->message()], 403);
            }

            $patient = Patient::visibleTo($user)->findOrFail((int) $validated['patient_id']);

            if (! app(\App\Ai\Privacy\PatientAiGuard::class)->allows($patient)) {
                return response()->json(['message' => \App\Ai\Privacy\PatientAiGuard::MESSAGE, 'ai_opted_out' => true], 403);
            }

            $agent = new ResidenteExpediente($user, $patient);
            $title = 'Residente · Paciente '.$patient->id;
            $context = 'paciente:'.$patient->id;
            $clinicalModel = config('residente.models.expediente', 'claude-opus-5-5');

            // Cadena clínica (config/ai_phi.php): Anthropic directo con tope
            // mensual → Claude en Vertex → Gemini en Vertex, con failover de
            // laravel/ai. Probes cacheados 1h: se auto-recupera sin deploy.
            $provider = \App\Ai\Routing\ClinicalModelRouter::residente($clinicalModel);
            $model = reset($provider);
        } else {
            $area = $validated['area'] ?? null;
            $agent = new ResidenteConsultorio($user, $area);
            $title = 'Residente · Consultorio';
            $context = 'consultorio'.($area ? ":{$area}" : '');
            $model = ($area ? config("residente.area_models.{$area}") : null)
                ?? config('residente.models.consultorio', 'gemini-3.8-flash');
            if ($model !== 'gemini-3.8-flash') {
                $provider = \Laravel\Ai\Enums\Lab::Gemini;
                $modelOverride = $model;
            }
        }

        // Solo el dueño continúa una plática: un id ajeno (MIP o Acompañante
        // de un paciente, Residente de otro médico) o inexistente da 404 antes
        // de cargar su historial como memoria del agente o de escribirle.
        if (! empty($validated['conversation_id'])) {
            abort_unless(DB::table('agent_conversations')
                ->where('id', $validated['conversation_id'])
                ->where('user_id', $user->id)
                ->exists(), 404, 'Esa conversación no existe o no es tuya. Empieza una nueva con el botón +.');
        }

        // 'nullable' ausente del request no llega a $validated: acceso seguro.
        $conversationId = ($validated['conversation_id'] ?? null)
            ?: resolve(ConversationStore::class)->storeConversation($user->id, $title);

        // Bitácora NOM-004: quién, qué scope, desde dónde. Sin contenido del mensaje.
        Log::info('Residente: chat', [
            'user_id' => $user->id,
            'scope' => $validated['scope'],
            'context' => $context,
            'conversation_id' => $conversationId,
            'ip' => $request->ip(),
        ]);

        $stream = $agent
            ->continue($conversationId, as: $user)
            ->stream($validated['message'], provider: $provider, model: $modelOverride)
            ->then(function ($response) use ($tracker, $user, $context, $model, $patient) {
                try {
                    // Modelo/provider que DE VERDAD respondió (pudo haber failover).
                    $usedModel = $response->meta->model ?? $model;
                    $route = \App\Ai\Routing\ClinicalModelRouter::routeFor($response->meta->provider ?? null);

                    $tracker->trackGeminiUsage($user, [
                        'promptTokenCount' => $response->usage->promptTokens ?? 0,
                        'candidatesTokenCount' => $response->usage->completionTokens ?? 0,
                    ], AiFeature::CHAT_MEDICO, $usedModel, 'residente:'.$context, providerRoute: $route);

                    // Para la procedencia "redactado con IA" al confirmar borradores.
                    if ($patient !== null && ! $user->hasRole('Paciente')) {
                        \App\Domain\Clinical\Services\AiProvenanceRecorder::rememberDraftModel($user->id, $patient->id, $usedModel, $route);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Residente: tracking falló', ['error' => $e->getMessage()]);
                }
            });

        $response = $stream->toResponse($request);
        $response->headers->set('X-Conversation-Id', $conversationId);
        $response->headers->set('X-Accel-Buffering', 'no');
        $response->headers->set('Cache-Control', 'no-cache');

        return $response;
    }

    /**
     * El Acompañante — chat psicológico del paciente.
     *
     * La compuerta determinista (CrisisGate) corre ANTES del modelo en cada
     * mensaje. En crisis la respuesta es SÍNCRONA y siempre lleva la tarjeta
     * de líneas de ayuda: si el modelo falla o Vertex bloquea, el paciente ve
     * el mensaje de contención estático — nunca un error ni silencio.
     * Registro sellado: bitácora y bandera de crisis SIN contenido del mensaje.
     */
    private function acompananteChat(Request $request, $user, array $validated, AiUsageTracker $tracker)
    {
        $patient = $user->primaryPatientRecord();
        abort_if($patient === null, 404, 'Tu cuenta aún no está ligada a un expediente.');
        abort_unless(self::acompananteAllowed($patient->id), 403);

        // Oposición al uso de IA: no hay chat, pero las líneas de ayuda
        // siempre se muestran (nunca dejar al paciente sin recurso).
        if (! app(\App\Ai\Privacy\PatientAiGuard::class)->allows($patient)) {
            return response()->json([
                'message' => 'Pediste que tu expediente no se procese con IA, así que el Acompañante está desactivado. Si estás pasando por un momento difícil, estas líneas te atienden de inmediato.',
                'ai_opted_out' => true,
                'disclaimer' => \App\Ai\Safety\SupportResources::disclaimer(),
            ], 403);
        }

        // Consentimiento explícito y versionado ANTES del primer uso.
        $consentVersion = (string) config('psych_support.consent_version');
        $consented = \App\Models\PatientAiConsent::query()
            ->where('patient_id', $patient->id)
            ->where('module', 'psicologico')
            ->where('version', $consentVersion)
            ->exists();
        if (! $consented) {
            return response()->json([
                'consent_required' => true,
                'version' => $consentVersion,
                'disclaimer' => \App\Ai\Safety\SupportResources::disclaimer(),
            ], 428);
        }

        // Compuerta CONTEXTUAL: si el propio asistente acaba de preguntar por
        // ideación y el paciente afirma, es crisis aunque no haya keyword
        // (caso real 2026-07-13). Solo se continúa una conversación DEL
        // usuario: con un id ajeno o inexistente, 404 antes de leerla,
        // escribirle o llamar al modelo (igual que historyAcompanante).
        $lastAssistant = null;
        if (! empty($validated['conversation_id'])) {
            $ownsConversation = DB::table('agent_conversations')
                ->where('id', $validated['conversation_id'])
                ->where('user_id', $user->id)
                ->exists();
            abort_unless($ownsConversation, 404);
            $lastAssistant = DB::table('agent_conversation_messages')
                ->where('conversation_id', $validated['conversation_id'])
                ->where('role', 'assistant')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->value('content');
        }
        $assessment = (new \App\Ai\Safety\CrisisGate)->assessWithContext($validated['message'], $lastAssistant);

        // Segunda capa: clasificador IA (Haiku). SOLO sube el nivel; si falla,
        // el veredicto determinista queda intacto (fail-open).
        $assessment = (new \App\Ai\Safety\CrisisClassifier)->upgrade($assessment, $validated['message'], $lastAssistant);

        // Créditos Exclie del paciente. Regla de 3 vías (decisión de producto 2026-07-13):
        //  - CRISIS  → nunca se bloquea ni se cobra (peligro inmediato).
        //  - ELEVADO → NUNCA se bloquea: la sesión con datos importantes se
        //    deja TERMINAR aunque el saldo quede en negativo (sí cobra).
        //  - normal  → si se agotaron los 500 créditos, se bloquea con la verdad
        //    (no son ilimitados) e invita a comprar un paquete.
        $isRisk = $assessment->isCrisis() || $assessment->isElevated();
        $credits = app(\App\Domain\Billing\Services\AiCreditService::class);
        $wallet = $credits->ensureWalletExists($user);
        $costPerMsg = (float) config('psych_support.credit_cost_per_message', 1);

        if (! $isRisk && (float) $wallet->balance < $costPerMsg) {
            return response()->json([
                'credits_exhausted' => true,
                'balance' => (float) $wallet->balance,
                'message' => 'Se te agotaron tus créditos Exclie. No eran ilimitados —'
                    .' están pensados para momentos de urgencia y para conocer este espacio.'
                    .' Para seguir platicando, puedes conseguir un paquete de créditos.'
                    .' Y recuerda: si estás en crisis, este espacio SIEMPRE está abierto, sin costo.',
            ], 402);
        }

        // Cap diario anti-dependencia — crisis y elevado lo omiten (la sesión
        // importante debe poder terminar); solo limita el uso casual.
        if (! $isRisk) {
            $capKey = 'acompanante.cap.'.$user->id.'.'.orgNow()->format('Y-m-d');
            if (cache()->increment($capKey) > 40) {
                return response()->json(['message' => 'Alcanzaste el límite de mensajes de hoy. Mañana seguimos 💜'], 429);
            }
            cache()->put($capKey, cache()->get($capKey), now()->addDay());
        }

        $agent = new \App\Ai\Agents\AcompanantePsicologico($user, $patient);
        $model = config('residente.models.psicologico', 'claude-opus-5-5');

        // Cadena con PHI (config/ai_phi.php): Claude en Vertex → Gemini en
        // Vertex (Anthropic directo solo con respaldo explícito).
        $provider = \App\Ai\Routing\ClinicalModelRouter::claude($model);
        $modelOverride = null;

        $conversationId = ($validated['conversation_id'] ?? null)
            ?: resolve(ConversationStore::class)->storeConversation($user->id, 'Acompañante');

        // Bitácora SIN contenido: nivel de riesgo sí, texto jamás.
        Log::info('Acompañante: chat', [
            'user_id' => $user->id,
            'conversation_id' => $conversationId,
            'risk_level' => $assessment->level,
            'ip' => $request->ip(),
        ]);

        if ($assessment->isCrisis()) {
            // Bandera para el médico tratante: SOLO el hecho, sin contenido.
            try {
                \App\Models\PsychCrisisFlag::create([
                    'organization_id' => $patient->organization_id,
                    'patient_id' => $patient->id,
                    'conversation_id' => $conversationId,
                    'level' => $assessment->level,
                    'detected_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::error('Acompañante: no se pudo registrar la bandera de crisis', ['error' => $e->getMessage()]);
            }

            // Síncrono: la tarjeta va SIEMPRE; el texto del modelo es
            // mejor-esfuerzo. Crisis no se trackea: crisis nunca se cobra.
            $reply = '';
            try {
                $response = $agent->continue($conversationId, as: $user)
                    ->prompt($validated['message'], provider: $provider, model: $modelOverride);
                $reply = trim((string) $response->text);
            } catch (\Throwable $e) {
                Log::error('Acompañante: modelo falló en crisis; contención estática', [
                    'conversation_id' => $conversationId,
                    'error' => $e->getMessage(),
                ]);
            }

            $userLang = (string) ($user->preferred_language ?? 'es');
            $card = \App\Ai\Safety\SupportResources::card(
                \App\Ai\Safety\SupportResources::countryForUser($user),
                $userLang
            );

            // Crisis NUNCA se cobra (principio #4). Devuelve el saldo tal cual.
            return response()->json([
                'crisis' => true,
                'card' => $card,
                'reply' => $reply !== '' ? $reply : $card['message'],
                'conversation_id' => $conversationId,
                'credits' => (float) $wallet->balance,
            ]);
        }

        // Cobro plano de crédito de paciente (barato: por mensaje, no por token,
        // para que 500 créditos rindan). ELEVADO permite negativo (la sesión
        // importante termina); normal no llegó aquí sin saldo.
        try {
            $wallet->balance = (float) $wallet->balance - $costPerMsg;
            $wallet->save();
            \App\Models\AiWalletTransaction::create([
                'ai_wallet_id' => $wallet->id,
                'type' => 'debit',
                'amount' => -$costPerMsg,
                'balance_after' => $wallet->balance,
                'description' => 'Acompañante ('.$assessment->level.')',
                'reference_type' => 'acompanante',
                'reference_id' => $conversationId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Acompañante: cobro de crédito falló', ['error' => $e->getMessage()]);
        }
        $balanceAfter = (float) $wallet->balance;

        $stream = $agent
            ->continue($conversationId, as: $user)
            ->stream($validated['message'], provider: $provider, model: $modelOverride);

        $response = $stream->toResponse($request);
        $response->headers->set('X-Conversation-Id', $conversationId);
        $response->headers->set('X-Risk-Level', $assessment->level);
        $response->headers->set('X-Credits', (string) $balanceAfter);
        $response->headers->set('X-Accel-Buffering', 'no');
        $response->headers->set('Cache-Control', 'no-cache');

        return $response;
    }

    /**
     * Consentimiento explícito del módulo psicológico (versionado). La UI lo
     * pide cuando el chat responde 428; sin consentimiento no hay Acompañante.
     */
    public function consentAcompanante(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);

        $patient = $user->primaryPatientRecord();
        abort_if($patient === null, 404, 'Tu cuenta aún no está ligada a un expediente.');
        abort_unless(self::acompananteAllowed($patient->id), 403);

        $consent = \App\Models\PatientAiConsent::firstOrCreate([
            'patient_id' => $patient->id,
            'module' => 'psicologico',
            'version' => (string) config('psych_support.consent_version'),
        ], [
            'organization_id' => $patient->organization_id,
            'user_id' => $user->id,
            'granted_at' => now(),
        ]);

        Log::info('Acompañante: consentimiento otorgado', [
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'version' => $consent->version,
        ]);

        return response()->json(['ok' => true, 'version' => $consent->version]);
    }

    /**
     * Chats previos del Acompañante — lista simple para el paciente
     * (nadie debería necesitar entender "contextos": ve sus pláticas y
     * toca una para seguirla; el modelo retoma el hilo guardado).
     */
    public function conversationsAcompanante(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);

        $patient = $user->primaryPatientRecord();
        abort_if($patient === null, 404);
        abort_unless(self::acompananteAllowed($patient->id), 403);

        $conversations = DB::table('agent_conversations')
            ->where('user_id', $user->id)
            ->where('title', 'Acompañante')
            ->orderByDesc('created_at')
            ->limit(30)
            ->get(['id', 'created_at'])
            ->map(function ($c) {
                $first = DB::table('agent_conversation_messages')
                    ->where('conversation_id', $c->id)
                    ->where('role', 'user')
                    ->orderBy('created_at')
                    ->value('content');
                $count = DB::table('agent_conversation_messages')
                    ->where('conversation_id', $c->id)
                    ->whereIn('role', ['user', 'assistant'])
                    ->count();

                return [
                    'id' => $c->id,
                    'created_at' => $c->created_at,
                    'preview' => mb_substr(trim((string) $first), 0, 80),
                    'messages' => $count,
                ];
            })
            ->filter(fn ($c) => $c['messages'] > 0)
            ->values();

        return response()->json(['conversations' => $conversations]);
    }

    /**
     * Historial de la conversación del Acompañante — para que un refresh o
     * una caída de señal NO pierdan el hilo (el registro vive en servidor).
     */
    public function historyAcompanante(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);

        $patient = $user->primaryPatientRecord();
        abort_if($patient === null, 404);
        abort_unless(self::acompananteAllowed($patient->id), 403);

        $validated = $request->validate(['conversation_id' => 'required|string|max:64']);

        $conv = DB::table('agent_conversations')
            ->where('id', $validated['conversation_id'])
            ->where('user_id', $user->id)
            ->first();
        if (! $conv) {
            return response()->json(['messages' => null], 404);
        }

        $messages = DB::table('agent_conversation_messages')
            ->where('conversation_id', $conv->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['role', 'content'])
            ->filter(fn ($m) => in_array($m->role, ['user', 'assistant'], true) && trim((string) $m->content) !== '')
            ->map(fn ($m) => ['role' => $m->role, 'text' => $m->content])
            ->values();

        return response()->json(['messages' => $messages]);
    }

    /**
     * El paciente comparte SU conversación del Acompañante con especialistas
     * externos vía enlace firmado temporal (patrón magic-link, 7 días).
     * Puede generar varios enlaces (varias opiniones). Bitácora sin contenido.
     */
    public function shareAcompanante(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);

        $patient = $user->primaryPatientRecord();
        abort_if($patient === null, 404, 'Tu cuenta aún no está ligada a un expediente.');
        abort_unless(self::acompananteAllowed($patient->id), 403);

        $validated = $request->validate(['conversation_id' => 'required|string|max:64']);

        $conv = DB::table('agent_conversations')
            ->where('id', $validated['conversation_id'])
            ->where('user_id', $user->id)
            ->first();
        abort_if(! $conv, 404, 'Conversación no encontrada.');

        $expires = now()->addDays(7);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('acompanante.shared', $expires, [
            'patient' => $patient->public_id,
            'conversation' => $conv->id,
        ]);

        Log::info('Acompañante: enlace de compartir generado', [
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'conversation_id' => $conv->id,
            'expires_at' => $expires->toIso8601String(),
        ]);

        return response()->json(['url' => $url, 'expires_at' => $expires->toIso8601String()]);
    }

    /**
     * Vista PÚBLICA (firma válida, sin auth) de la transcripción que el
     * paciente decidió compartir. Solo lectura. Cada lectura va a bitácora.
     */
    public function sharedAcompanante(Request $request, string $patient, string $conversation)
    {
        $patientModel = Patient::query()->where('public_id', $patient)->firstOrFail();
        abort_if(! $patientModel->user_id, 404);

        $conv = DB::table('agent_conversations')
            ->where('id', $conversation)
            ->where('user_id', $patientModel->user_id)
            ->first();
        abort_if(! $conv, 404);

        $messages = DB::table('agent_conversation_messages')
            ->where('conversation_id', $conv->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'role', 'content', 'created_at'])
            ->filter(fn ($m) => in_array($m->role, ['user', 'assistant'], true) && trim((string) $m->content) !== '')
            ->values();

        Log::info('Acompañante: transcripción compartida LEÍDA', [
            'patient_id' => $patientModel->id,
            'conversation_id' => $conv->id,
            'ip' => $request->ip(),
        ]);

        return \Inertia\Inertia::render('V2/PatientPortal/AcompananteShared', [
            'patientName' => trim($patientModel->first_name.' '.$patientModel->paternal_last_name),
            'createdAt' => $conv->created_at,
            'messages' => $messages,
        ]);
    }

    /**
     * Piloto del Acompañante: allowlist de patient_ids (config/psych_support).
     * Lista vacía = módulo APAGADO para todos (seguro por defecto). También
     * la usa HandleInertiaRequests para decidir si el FAB se renderiza.
     */
    public static function acompananteAllowed(?int $patientId): bool
    {
        if ($patientId === null) {
            return false;
        }
        $pilot = (array) config('psych_support.pilot_patient_ids', []);

        return $pilot !== [] && in_array($patientId, $pilot, true);
    }

    /**
     * Confirmación humana del borrador de consulta: nace SIN FIRMAR
     * (is_approved=false) y se revisa/firma en la pantalla de consulta.
     */
    public function confirmConsultation(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        $validated = $request->validate([
            'patient_id' => 'required|integer',
            'reason' => 'required|string|max:2000',
            'subjective' => 'nullable|string',
            'objective' => 'nullable|string',
            'assessment' => 'nullable|string',
            'plan' => 'nullable|string',
            'diagnoses' => 'nullable|array',
            'diagnoses.*.code_system' => 'required_with:diagnoses|in:icd10,icd11',
            'diagnoses.*.code' => 'required_with:diagnoses|string|max:20',
            'diagnoses.*.description' => 'required_with:diagnoses|string|max:255',
            'diagnoses.*.is_primary' => 'nullable|boolean',
            'prescriptions' => 'nullable|array',
            'prescriptions.*.medication' => 'required_with:prescriptions|string|max:255',
            'prescriptions.*.dosage' => 'required_with:prescriptions|string|max:255',
            'prescriptions.*.frequency' => 'required_with:prescriptions|string|max:255',
            'prescriptions.*.duration' => 'required_with:prescriptions|string|max:255',
            'prescriptions.*.route' => 'nullable|string|max:100',
            'prescriptions.*.notes' => 'nullable|string',
            'study_orders' => 'nullable|array',
            'study_orders.*.study_name' => 'required_with:study_orders|string|max:255',
            'study_orders.*.instructions' => 'nullable|string',
            'study_orders.*.type' => 'nullable|string|max:100',
            'vaccines' => 'nullable|array',
            'vaccines.*.vaccine_name' => 'required_with:vaccines|string|max:255',
            'vaccines.*.dose_type' => 'nullable|string|max:100',
            'vaccines.*.application_date' => 'nullable|date',
            'vaccines.*.lot_number' => 'nullable|string|max:100',
            'vaccines.*.manufacturer' => 'nullable|string|max:255',
            'vaccines.*.expiry_date' => 'nullable|date',
        ]);

        $patient = Patient::visibleTo($user)->findOrFail((int) $validated['patient_id']);

        $dto = new \App\Domain\Clinical\DTOs\ConsultationDTO(
            organizationId: (int) $patient->organization_id,
            patientId: $patient->id,
            createdByUserId: $user->id,
            doctorId: null,
            serviceId: null,
            consultedAt: orgNow()->format('Y-m-d H:i:s'),
            visitKind: null,
            clinicOrHospital: null,
            consultCharge: null,
            pulse: null,
            bpSystolic: null,
            bpDiastolic: null,
            respiratoryRate: null,
            temperatureC: null,
            oxygenSaturation: null,
            glucoseMgDl: null,
            weightKg: null,
            heightM: null,
            bmi: null,
            reason: $validated['reason'],
            subjective: $validated['subjective'] ?? null,
            objective: $validated['objective'] ?? null,
            assessment: $validated['assessment'] ?? null,
            plan: $validated['plan'] ?? null,
            extraNotes: 'Borrador preparado con el Residente; pendiente de revisión y firma.',
            reviewOfSystems: null,
            physicalExam: null,
            specialtyCode: null,
            specialtyData: null,
            specialtyVisualData: null,
            medicalNotes: null,
            diagnoses: $validated['diagnoses'] ?? null,
            prescriptions: $validated['prescriptions'] ?? null,
            vaccines: $validated['vaccines'] ?? null,
            studyOrders: $validated['study_orders'] ?? null,
        );

        // CreateConsultationAction ya guarda diagnósticos, recetas, vacunas y estudios; volver a llamar
        // SaveConsultationRelationshipsAction los duplicaba (D-01, auditoría 2026-11-28).
        $consultation = app(\App\Domain\Clinical\Actions\CreateConsultationAction::class)->execute($dto);

        \App\Domain\Clinical\Services\AiProvenanceRecorder::record(
            $consultation, 'consultation', $user->id, $patient->id, (int) $patient->organization_id, ip: $request->ip(),
        );

        // Toda consulta que nace queda en la bitácora clínica, como la de la pantalla completa (D-17).
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('consultation.created', $consultation, $request, ['via' => 'residente']);

        Log::info('Residente: borrador de consulta creado', [
            'user_id' => $user->id,
            'consultation_id' => $consultation->id,
            'patient_id' => $patient->id,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'consultation_id' => $consultation->id,
            'review_url' => url('/v2/consultations/'.$consultation->id),
        ]);
    }

    /**
     * Confirmación humana del borrador de antecedentes (firstOrCreate,
     * mismo patrón anti-duplicados que PatientAntecedentController).
     */
    public function confirmAntecedents(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        $validated = $request->validate([
            'patient_id' => 'required|integer',
            'antecedents' => 'required|array|min:1',
            'antecedents.*.antecedent_type' => 'required|in:PATOLOGICO,NO_PATOLOGICO,QUIRURGICO,GINECOLOGICO,HEREDOFAMILIAR',
            'antecedents.*.description' => 'required|string|max:1000',
            'antecedents.*.is_denied' => 'nullable|boolean',
            'antecedents.*.since_text' => 'nullable|string|max:255',
        ]);

        $patient = Patient::visibleTo($user)->findOrFail((int) $validated['patient_id']);
        $orgId = (int) $patient->organization_id;

        $created = 0;
        $nuevos = 0;
        foreach ($validated['antecedents'] as $a) {
            // El acceso ya se autorizó con Patient::visibleTo; sin esto, un médico
            // que es creador (sin fila en doctor_patient) duplicaría por el global scope.
            $antecedent = \App\Models\PatientAntecedent::withoutGlobalScopes()->firstOrCreate(
                [
                    'organization_id' => $orgId,
                    'patient_id' => $patient->id,
                    'description' => $a['description'],
                    'is_denied' => (bool) ($a['is_denied'] ?? false),
                ],
                [
                    'antecedent_type' => $a['antecedent_type'],
                    'since_text' => $a['since_text'] ?? null,
                    'created_by_user_id' => $user->id,
                ],
            );
            if ($antecedent->wasRecentlyCreated) {
                \App\Domain\Clinical\Services\AiProvenanceRecorder::record(
                    $antecedent, 'antecedent', $user->id, $patient->id, $orgId, ip: $request->ip(),
                );
                $nuevos++;
            }
            $created++;
        }
        // Un renglón por confirmación (no uno por antecedente): cuántos entraron al expediente.
        if ($nuevos > 0) {
            \App\Domain\Clinical\Services\ClinicalAuditLogger::log('antecedent.created', $patient, $request, ['via' => 'residente', 'cantidad' => $nuevos]);
        }

        Log::info('Residente: antecedentes confirmados', [
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'count' => $created,
            'ip' => $request->ip(),
        ]);

        return response()->json(['success' => true, 'count' => $created]);
    }

    /**
     * Gate exclusivo de la cuenta demo: sin saldo → 402 con el mensaje de
     * reset diario. Los médicos reales conservan su flujo (grace_limit -500);
     * este gate NO les aplica.
     */
    private function demoCreditsGate($user, AiUsageTracker $tracker): ?JsonResponse
    {
        if (isDemoUser($user) && ! $tracker->canProceed($user)) {
            return response()->json(['message' => config('demo.exhausted_message')], 402);
        }

        return null;
    }

    /**
     * Confirmación humana del borrador de recetas ligadas a una consulta
     * EXISTENTE. Enforcement NOM-004: ConsultationPolicy::update (ventana de
     * 3 días + creador/titular), snapshot previo y bitácora en audit_logs.
     */
    public function confirmPrescriptions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        $validated = $request->validate([
            'patient_id' => 'required|integer',
            'consultation_id' => 'required|integer',
            'prescriptions' => 'required|array|min:1',
            'prescriptions.*.medication' => 'required|string|max:255',
            'prescriptions.*.dosage' => 'required|string|max:500',
            'prescriptions.*.frequency' => 'required|string|max:255',
            'prescriptions.*.duration' => 'required|string|max:255',
            'prescriptions.*.route' => 'nullable|string|max:100',
            'prescriptions.*.notes' => 'nullable|string',
        ]);

        $consultation = $this->authorizeAppend($user, (int) $validated['patient_id'], (int) $validated['consultation_id']);

        app(\App\Domain\Clinical\Actions\AppendConsultationItemsAction::class)
            ->execute($consultation, prescriptions: $validated['prescriptions']);

        \App\Domain\Clinical\Services\AiProvenanceRecorder::record(
            $consultation, 'prescriptions', $user->id, $consultation->patient_id, (int) $consultation->organization_id, ip: $request->ip(),
        );

        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('consultation.updated', $consultation, $request, [
            'via' => 'residente',
            'appended' => 'prescriptions',
            'count' => count($validated['prescriptions']),
        ]);

        return response()->json([
            'success' => true,
            'count' => count($validated['prescriptions']),
            'consultation_url' => url('/v2/consultations/'.$consultation->id),
        ]);
    }

    /**
     * Confirmación humana del borrador de órdenes de estudio ligadas a una
     * consulta EXISTENTE. Mismo enforcement NOM-004 que las recetas.
     */
    public function confirmStudyOrders(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        $validated = $request->validate([
            'patient_id' => 'required|integer',
            'consultation_id' => 'required|integer',
            'study_orders' => 'required|array|min:1',
            'study_orders.*.study_name' => 'required|string|max:255',
            'study_orders.*.instructions' => 'nullable|string',
            'study_orders.*.type' => 'nullable|string|max:100',
        ]);

        $consultation = $this->authorizeAppend($user, (int) $validated['patient_id'], (int) $validated['consultation_id']);

        app(\App\Domain\Clinical\Actions\AppendConsultationItemsAction::class)
            ->execute($consultation, studyOrders: $validated['study_orders']);

        \App\Domain\Clinical\Services\AiProvenanceRecorder::record(
            $consultation, 'study_orders', $user->id, $consultation->patient_id, (int) $consultation->organization_id, ip: $request->ip(),
        );

        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('consultation.updated', $consultation, $request, [
            'via' => 'residente',
            'appended' => 'study_orders',
            'count' => count($validated['study_orders']),
        ]);

        return response()->json([
            'success' => true,
            'count' => count($validated['study_orders']),
            'consultation_url' => url('/v2/consultations/'.$consultation->id),
        ]);
    }

    /**
     * Resuelve y autoriza la consulta destino de un append. La ventana de
     * edición vencida responde 422 con la explicación (addendum/consulta
     * nueva); falta de permiso responde 403.
     */
    private function authorizeAppend(\App\Models\User $user, int $patientId, int $consultationId): \App\Models\Consultation
    {
        $patient = Patient::visibleTo($user)->findOrFail($patientId);

        $consultation = $patient->consultations()->findOrFail($consultationId);

        // Pasadas 24 h toda edición lleva motivo: el Residente no liga en automático; se hace con
        // "Editar" (que pide el motivo) o en una consulta nueva.
        if ($consultation->requiresEditReason()) {
            abort(422, 'Esta consulta tiene más de '.\App\Models\Consultation::EDIT_REASON_AFTER_HOURS.' horas: '
                .'para agregarle recetas u órdenes usa "Editar" en la consulta (pide el motivo del cambio) '
                .'o regístralas en una consulta nueva.');
        }

        abort_unless($user->can('update', $consultation), 403,
            'No tienes permiso para modificar esta consulta (solo su creador o el médico titular).');

        return $consultation;
    }

    /**
     * Adjunto desde el drawer (solo scope expediente): clasifica por MIME y
     * deja el archivo en staging. NADA se guarda en el expediente hasta que
     * el médico confirme destino y consulta en la tarjeta.
     */
    public function uploadAttachment(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        $request->validate([
            'patient_id' => 'required|integer',
            'file' => 'required|file',
        ]);

        $patient = Patient::visibleTo($user)->findOrFail((int) $request->input('patient_id'));

        $file = $request->file('file');
        $mime = strtolower((string) $file->getMimeType());
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $size = (int) $file->getSize();

        // DICOM y bioseñales no viajan por el chat: tienen su propio módulo/visor.
        if ($mime === 'application/dicom' || in_array($ext, ['dcm', 'dicom'], true)) {
            return response()->json([
                'message' => 'Los estudios DICOM no se suben por el chat: usa el módulo de Radiología del expediente (son archivos pesados y ahí está su visor).',
            ], 422);
        }

        $isImage = str_starts_with($mime, 'image/');
        $isVideo = str_starts_with($mime, 'video/');
        $isDoc = in_array($mime, [
            'application/pdf', 'text/plain', 'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ], true);

        if (! $isImage && ! $isVideo && ! $isDoc) {
            return response()->json([
                'message' => "Tipo de archivo no soportado ({$mime}). Acepto imágenes, videos y documentos (PDF, Word, texto).",
            ], 422);
        }

        $maxBytes = ($isVideo ? 200 : 25) * 1024 * 1024;
        if ($size > $maxBytes) {
            return response()->json([
                'message' => 'El archivo pesa más de '.($isVideo ? '200MB' : '25MB').'. Comprímelo o súbelo por el módulo correspondiente.',
            ], 422);
        }

        $path = $file->store('residente-staging', 'public');
        abort_if($path === false || $path === '', 500, 'No se pudo guardar el archivo temporal.');

        $token = (string) \Illuminate\Support\Str::uuid();
        cache()->put("residente.attach.{$token}", [
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'disk' => 'public',
            'path' => $path,
            'mime' => $mime,
            'size' => $size,
            'original_name' => $file->getClientOriginalName(),
            'kind' => $isDoc ? 'result' : 'media',
            'media_type' => $isImage ? 'photo' : ($isVideo ? 'other' : 'document'),
        ], now()->addHours(2));

        // Solo se ofrecen las consultas a las que este usuario puede ligar el adjunto (misma regla que confirmAttachment).
        $consultations = $patient->consultations()
            ->latest('consulted_at')
            ->limit(50)
            ->get()
            ->filter(fn ($c) => $user->can('uploadMedia', $c))
            ->take(10)
            ->map(fn ($c) => [
                'id' => $c->id,
                'label' => trim(($c->consulted_at?->format('Y-m-d') ?? '').' · '.mb_substr((string) $c->reason, 0, 50)),
            ])
            ->values();

        // Interpretable: límites del LabResultAiService (≤10MB, PDF o imagen)
        $interpretable = $isDoc || $isImage
            ? ($size <= 10 * 1024 * 1024 && in_array($mime, [
                'application/pdf', 'image/png', 'image/jpeg', 'image/jpg', 'image/webp', 'image/heic', 'image/heif',
            ], true))
            : false;

        return response()->json([
            'token' => $token,
            'kind' => $isDoc ? 'result' : 'media',
            'original_name' => $file->getClientOriginalName(),
            'size_bytes' => $size,
            'mime' => $mime,
            'interpretable' => $interpretable,
            'consultations' => $consultations,
        ]);
    }

    /**
     * Confirmación humana del adjunto: imágenes/videos → Multimedia
     * (clinical_media), documentos → Resultados (clinical_results), con
     * consulta opcional para trazabilidad. Bitácora en audit_logs.
     */
    public function confirmAttachment(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        $validated = $request->validate([
            'token' => 'required|uuid',
            'destination' => 'required|in:media,result',
            'consultation_id' => 'nullable|integer',
            'title' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ]);

        $staged = cache()->get("residente.attach.{$validated['token']}");
        abort_if($staged === null, 410, 'El adjunto expiró. Vuelve a subir el archivo.');
        abort_if((int) $staged['user_id'] !== (int) $user->id, 403);

        $patient = Patient::visibleTo($user)->findOrFail((int) $staged['patient_id']);

        $consultationId = null;
        if (! empty($validated['consultation_id'])) {
            $consultation = $patient->consultations()
                ->whereKey((int) $validated['consultation_id'])
                ->firstOrFail();
            // H14 (2026-11-28): ligar un adjunto a una consulta es subirle un archivo (ConsultationPolicy::uploadMedia).
            abort_unless($user->can('uploadMedia', $consultation), 403, \App\Policies\ConsultationPolicy::MSG_SUBIR_ARCHIVOS);
            $consultationId = $consultation->id;
        }

        $storage = \Illuminate\Support\Facades\Storage::disk($staged['disk']);
        abort_unless($storage->exists($staged['path']), 410, 'El archivo temporal ya no existe. Vuelve a subirlo.');

        $basename = basename($staged['path']);

        if ($validated['destination'] === 'media') {
            $finalPath = "clinical_media/{$patient->id}/{$basename}";
            $storage->makeDirectory("clinical_media/{$patient->id}");
            $storage->move($staged['path'], $finalPath);

            $media = \App\Models\ClinicalMedia::create([
                'patient_id' => $patient->id,
                'consultation_id' => $consultationId,
                'media_type' => $staged['media_type'] === 'document' ? 'other' : $staged['media_type'],
                'context' => 'unknown',
                'notes' => $validated['notes'] ?? ('Adjuntado vía Residente: '.$staged['original_name']),
                'disk' => $staged['disk'],
                'path' => $finalPath,
                'mime_type' => $staged['mime'],
                'size_bytes' => $staged['size'],
                'taken_at' => orgNow(),
                'created_by_user_id' => $user->id,
            ]);

            cache()->forget("residente.attach.{$validated['token']}");
            \App\Domain\Clinical\Services\ClinicalAuditLogger::log('clinical_media.created', $media, $request, [
                'via' => 'residente', 'patient_id' => $patient->id,
            ]);

            return response()->json([
                'success' => true,
                'type' => 'media',
                'media_id' => $media->id,
                'view_url' => url("/v2/patients/{$patient->id}?tab=fotos"),
            ]);
        }

        $finalPath = "clinical-results/{$basename}";
        $storage->move($staged['path'], $finalPath);

        $result = DB::transaction(function () use ($staged, $validated, $patient, $user, $consultationId, $finalPath) {
            $storedFile = \App\Models\StoredFile::create([
                'uploaded_by_user_id' => $user->id,
                'disk' => $staged['disk'],
                'path' => $finalPath,
                'original_name' => $staged['original_name'],
                'mime_type' => $staged['mime'],
                'size_bytes' => $staged['size'],
            ]);

            return \App\Models\ClinicalResult::create([
                'organization_id' => $patient->organization_id,
                'patient_id' => $patient->id,
                'consultation_id' => $consultationId,
                'title' => $validated['title'] ?: pathinfo($staged['original_name'], PATHINFO_FILENAME),
                'result_text' => $validated['notes'] ?? null,
                'observed_at' => orgNow(),
                'file_id' => $storedFile->id,
                'created_by_user_id' => $user->id,
            ]);
        }, attempts: 3);

        cache()->forget("residente.attach.{$validated['token']}");
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('clinical_result.created', $result, $request, [
            'via' => 'residente', 'patient_id' => $patient->id,
        ]);

        return response()->json([
            'success' => true,
            'type' => 'result',
            'result_id' => $result->id,
            'view_url' => url("/v2/patients/{$patient->id}?tab=resultados"),
        ]);
    }

    /**
     * Interpretación IA de un resultado, BAJO DEMANDA (el médico acepta en el
     * chat). Reusa LabResultAiService + cache de resumen + cobro de créditos,
     * igual que el botón manual de la pestaña Resultados.
     */
    public function interpretResult(Request $request, AiUsageTracker $tracker): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        if ($response = $this->demoCreditsGate($user, $tracker)) {
            return $response;
        }

        $validated = $request->validate(['result_id' => 'required|integer']);

        // Sin el global scope doctor-paciente: la autorización real es visibleTo
        // (cubre al médico creador sin fila en doctor_patient, como antecedentes).
        $result = \App\Models\ClinicalResult::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->findOrFail((int) $validated['result_id']);
        Patient::visibleTo($user)->findOrFail((int) $result->patient_id);

        $notesHash = hash('sha256', (string) ($result->result_text ?? ''));
        $isCacheValid = ! empty($result->ai_summary_text)
            && (int) ($result->ai_summary_file_id ?? 0) === (int) ($result->file_id ?? 0)
            && (string) ($result->ai_summary_result_text_hash ?? '') === $notesHash;

        if ($isCacheValid) {
            return response()->json(['success' => true, 'summary' => $result->ai_summary_text, 'cached' => true]);
        }

        try {
            $aiService = app(\App\Domain\Clinical\Services\LabResultAiService::class);
            $summary = $aiService->summarize($result);
            $usedModel = $aiService->getLastUsedModel() ?: config('services.gemini.model');

            if ($usage = $aiService->getLastUsage()) {
                $tracker->trackGeminiUsage($user, $usage, AiFeature::LAB_SUMMARY, $usedModel,
                    "residente:resultado:{$result->id},paciente:{$result->patient_id}");
            }

            $result->forceFill([
                'ai_summary_text' => $summary,
                'ai_summary_model' => $usedModel,
                'ai_summary_generated_at' => now(),
                'ai_summary_generated_by_user_id' => $user->id,
                'ai_summary_file_id' => $result->file_id,
                'ai_summary_result_text_hash' => $notesHash,
            ])->save();
            \App\Domain\Clinical\Services\ClinicalAuditLogger::log('clinical_result.ai_summary', $result, $request, [
                'paciente_id' => (int) $result->patient_id,
                'via' => 'residente',
            ]);

            return response()->json(['success' => true, 'summary' => $summary, 'cached' => false]);
        } catch (\Throwable $e) {
            // B5 (2026-11-29): mensaje para el usuario o genérico; el detalle, al registro sin SQL con valores.
            \App\Support\SafeClientError::log('Residente: interpretación de resultado falló', $e, [
                'result_id' => $result->id, 'user_id' => $user->id,
            ]);

            return response()->json([
                'message' => 'No se pudo interpretar el resultado: '.\App\Support\SafeClientError::message($e, 'intenta de nuevo más tarde.'),
            ], 503);
        }
    }

    /**
     * Transcripción server-side de voz (es-MX) para el input del drawer.
     * El texto regresa al input: el médico revisa y envía (nada se manda solo).
     */
    public function transcribe(Request $request, AiUsageTracker $tracker): JsonResponse
    {
        $user = $request->user();

        if ($response = $this->demoCreditsGate($user, $tracker)) {
            return $response;
        }

        $request->validate([
            'audio' => 'required|file|max:25600', // 25MB ≈ varios minutos de opus
        ]);

        $audio = $request->file('audio');
        $mime = strtolower((string) $audio->getMimeType());

        if (! str_starts_with($mime, 'audio/') && $mime !== 'video/webm') {
            return response()->json(['message' => "Formato de audio no soportado ({$mime})."], 422);
        }

        try {
            $response = \Laravel\Ai\Transcription::of($audio)
                ->language('es')
                ->generate(\Laravel\Ai\Enums\Lab::Gemini, 'gemini-3.8-flash');

            $tracker->trackGeminiUsage($user, [
                'promptTokenCount' => $response->usage->promptTokens ?? 0,
                'candidatesTokenCount' => $response->usage->completionTokens ?? 0,
            ], AiFeature::DICTADO_VOZ, 'gemini-3.8-flash', 'residente:transcripcion');

            return response()->json(['success' => true, 'text' => trim($response->text)]);
        } catch (\Throwable $e) {
            Log::error('Residente: transcripción falló', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'No se pudo transcribir el audio. Intenta de nuevo o escribe tu mensaje.'], 503);
        }
    }

    /**
     * Confirmación humana del borrador de recibo generado en el chat.
     * Aquí (y solo aquí) se crea el recibo real.
     */
    public function confirmReceipt(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('Paciente'), 403);

        $validated = $request->validate([
            'patient_id' => 'required|integer',
            'consultation_id' => 'nullable|integer',
            'payment_method' => 'required|string|in:Efectivo,Transferencia,Tarjeta de Debito,Tarjeta de credito,Pago Electronico',
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]);

        $patient = Patient::visibleTo($user)->findOrFail((int) $validated['patient_id']);

        // La consulta debe ser de ese paciente y visible para el usuario (scope de Consultation), como en
        // confirmAttachment. Antes `exists` aceptaba cualquier id y el recibo se colgaba de la consulta de otro
        // paciente u otro médico (Consultation::receipt); 404 sin distinguir si existe (seguimiento de la revisión de
        // seguridad 2026-11-25).
        $consultationId = null;
        if (! empty($validated['consultation_id'])) {
            $consultationId = $patient->consultations()
                ->whereKey((int) $validated['consultation_id'])
                ->firstOrFail()
                ->id;
        }

        $total = 0;
        foreach ($validated['items'] as &$item) {
            $item['subtotal'] = $item['quantity'] * $item['unit_price'];
            $total += $item['subtotal'];
        }

        $receipt = DB::transaction(function () use ($validated, $user, $patient, $total, $consultationId) {
            $receipt = Receipt::create([
                'user_id' => $user->id,
                'patient_id' => $patient->id,
                'consultation_id' => $consultationId,
                'folio' => Receipt::generateNextFolio($user->id),
                'total_amount' => $total,
                'payment_method' => $validated['payment_method'],
                'notes' => 'Generado con el Residente el '.orgNow()->format('d/m/Y H:i'),
                'issued_at' => orgNow()->format('Y-m-d'),
            ]);

            foreach ($validated['items'] as $item) {
                $receipt->items()->create($item);
            }

            return $receipt;
        }, attempts: 3);

        Log::info('Residente: recibo confirmado', [
            'user_id' => $user->id,
            'receipt_id' => $receipt->id,
            'folio' => $receipt->folio,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'folio' => $receipt->folio,
            'receipt_id' => $receipt->id,
            'pdf_url' => route('admin.receipts.pdf', $receipt),
            'show_url' => route('v2.admin.receipts.show', $receipt),
        ]);
    }
}
