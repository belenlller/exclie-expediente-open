<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Ai\Agents\AcompanantePsicologico;
use App\Ai\Safety\CrisisClassifier;
use App\Ai\Safety\CrisisGate;
use App\Ai\Safety\SupportResources;
use App\Http\Controllers\Controller;
use App\Http\Controllers\V2\ResidenteController;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\ConversationStore;

/**
 * Acompañante psicológico para la APP MÓVIL — versión SÍNCRONA (sin SSE, más
 * confiable en RN). Reutiliza TODA la seguridad ya construida: CrisisGate +
 * clasificador, consentimiento versionado, créditos de 3 vías, bandera sin
 * contenido, líneas por país/idioma, principios del PLAN_IA_PSICOLOGICA.
 */
class PatientAcompananteController extends Controller
{
    private function patient(Request $request): Patient
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);
        $p = $user->primaryPatientRecord();
        abort_if($p === null, 404, 'Tu cuenta aún no está ligada a un expediente.');
        abort_unless(ResidenteController::acompananteAllowed($p->id), 403);

        return $p;
    }

    public function consentStatus(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $version = (string) config('psych_support.consent_version');
        $ok = \App\Models\PatientAiConsent::where('patient_id', $p->id)
            ->where('module', 'psicologico')->where('version', $version)->exists();

        return response()->json([
            'consented' => $ok,
            'version' => $version,
            'disclaimer' => SupportResources::disclaimer(),
        ]);
    }

    public function grantConsent(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        \App\Models\PatientAiConsent::firstOrCreate([
            'patient_id' => $p->id, 'module' => 'psicologico',
            'version' => (string) config('psych_support.consent_version'),
        ], [
            'organization_id' => $p->organization_id,
            'user_id' => $request->user()->id, 'granted_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    /** Lista de pláticas previas del paciente (para "chats anteriores"). */
    public function conversations(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $user = $request->user();

        $items = DB::table('agent_conversations')
            ->where('user_id', $user->id)
            ->where('title', 'Acompañante')
            ->orderByDesc('created_at')
            ->limit(30)
            ->get(['id', 'created_at'])
            ->map(function ($c) {
                $first = DB::table('agent_conversation_messages')
                    ->where('conversation_id', $c->id)->where('role', 'user')
                    ->orderBy('created_at')->value('content');
                $count = DB::table('agent_conversation_messages')
                    ->where('conversation_id', $c->id)
                    ->whereIn('role', ['user', 'assistant'])->count();

                return [
                    'id' => $c->id,
                    'preview' => mb_substr(trim((string) $first), 0, 80),
                    'messages' => $count,
                    'created_at' => \Illuminate\Support\Carbon::parse($c->created_at)->locale('es')->isoFormat('D MMM YYYY · H:mm'),
                ];
            })
            ->filter(fn ($c) => $c['messages'] > 0)
            ->values();

        return response()->json(['conversations' => $items]);
    }

    public function history(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $user = $request->user();
        $cid = $request->query('conversation_id');
        if (! $cid) {
            return response()->json(['messages' => []]);
        }
        $owns = DB::table('agent_conversations')->where('id', $cid)->where('user_id', $user->id)->exists();
        abort_unless($owns, 404);

        $messages = DB::table('agent_conversation_messages')
            ->where('conversation_id', $cid)->orderBy('created_at')->orderBy('id')
            ->get(['role', 'content'])
            ->filter(fn ($m) => in_array($m->role, ['user', 'assistant'], true) && trim((string) $m->content) !== '')
            ->map(fn ($m) => ['role' => $m->role, 'text' => $m->content])->values();

        return response()->json(['messages' => $messages]);
    }

    public function chat(Request $request): JsonResponse
    {
        $p = $this->patient($request);
        $user = $request->user();
        $v = $request->validate([
            'message' => 'required|string|max:8000',
            'conversation_id' => 'nullable|string|max:64',
        ]);

        // 0. Oposición al uso de IA: sin chat, pero con líneas de ayuda.
        if (! app(\App\Ai\Privacy\PatientAiGuard::class)->allows($p)) {
            return response()->json([
                'message' => 'Pediste que tu expediente no se procese con IA, así que el Acompañante está desactivado. Si estás pasando por un momento difícil, estas líneas te atienden de inmediato.',
                'ai_opted_out' => true,
                'disclaimer' => \App\Ai\Safety\SupportResources::disclaimer(),
            ], 403);
        }

        // 1. Consentimiento
        $version = (string) config('psych_support.consent_version');
        $consented = \App\Models\PatientAiConsent::where('patient_id', $p->id)
            ->where('module', 'psicologico')->where('version', $version)->exists();
        if (! $consented) {
            return response()->json(['consent_required' => true, 'version' => $version,
                'disclaimer' => SupportResources::disclaimer()], 428);
        }

        // 2. Contexto para la compuerta contextual. Solo se continúa una
        // plática DEL usuario: con un id ajeno o inexistente, 404 antes de
        // leerla, escribirle o llamar al modelo (igual que history).
        $lastAssistant = null;
        if (! empty($v['conversation_id'])) {
            $owns = DB::table('agent_conversations')->where('id', $v['conversation_id'])->where('user_id', $user->id)->exists();
            abort_unless($owns, 404);
            $lastAssistant = DB::table('agent_conversation_messages')
                ->where('conversation_id', $v['conversation_id'])->where('role', 'assistant')
                ->orderByDesc('created_at')->orderByDesc('id')->value('content');
        }

        // 3. Compuerta determinista + clasificador (solo sube nivel)
        $assessment = (new CrisisGate)->assessWithContext($v['message'], $lastAssistant);
        $assessment = (new CrisisClassifier)->upgrade($assessment, $v['message'], $lastAssistant);
        $isRisk = $assessment->isCrisis() || $assessment->isElevated();

        // 4. Créditos (3 vías: crisis nunca; elevado no bloquea; normal sí)
        $credits = app(\App\Domain\Billing\Services\AiCreditService::class);
        $wallet = $credits->ensureWalletExists($user);
        $cost = (float) config('psych_support.credit_cost_per_message', 1);
        if (! $isRisk && (float) $wallet->balance < $cost) {
            return response()->json(['credits_exhausted' => true, 'balance' => (float) $wallet->balance,
                'message' => 'Se te agotaron tus créditos Exclie. No eran ilimitados —'
                    .' están para momentos de urgencia y para conocer este espacio.'
                    .' Consigue un paquete para seguir. En crisis, siempre es gratis.'], 402);
        }

        // 5. Modelo con PHI (config/ai_phi.php): Claude en Vertex → Gemini en Vertex
        $model = config('residente.models.psicologico', 'claude-opus-5-5');
        $provider = \App\Ai\Routing\ClinicalModelRouter::claude($model);
        $modelOverride = null;

        $conversationId = ($v['conversation_id'] ?? null)
            ?: resolve(ConversationStore::class)->storeConversation($user->id, 'Acompañante');

        Log::info('AppMovil Acompañante: chat', ['user_id' => $user->id, 'risk' => $assessment->level]);

        $agent = new AcompanantePsicologico($user, $p);
        $reply = '';
        try {
            $resp = $agent->continue($conversationId, as: $user)
                ->prompt($v['message'], provider: $provider, model: $modelOverride, timeout: 60);
            $reply = trim((string) $resp->text);
        } catch (\Throwable $e) {
            Log::error('AppMovil Acompañante: modelo falló', ['error' => mb_substr($e->getMessage(), 0, 200)]);
        }

        // 6. Crisis: bandera + tarjeta; NO cobra
        if ($assessment->isCrisis()) {
            try {
                \App\Models\PsychCrisisFlag::create([
                    'organization_id' => $p->organization_id, 'patient_id' => $p->id,
                    'conversation_id' => $conversationId, 'level' => $assessment->level, 'detected_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::error('AppMovil Acompañante: bandera falló', ['error' => $e->getMessage()]);
            }
            $card = SupportResources::card(SupportResources::countryForUser($user), (string) ($user->preferred_language ?? 'es'));

            return response()->json([
                'crisis' => true, 'card' => $card,
                'reply' => $reply !== '' ? $reply : $card['message'],
                'conversation_id' => $conversationId, 'credits' => (float) $wallet->balance,
            ]);
        }

        // 7. Cobro plano (elevado permite negativo; normal ya tenía saldo)
        try {
            $wallet->balance = (float) $wallet->balance - $cost;
            $wallet->save();
            \App\Models\AiWalletTransaction::create([
                'ai_wallet_id' => $wallet->id, 'type' => 'debit', 'amount' => -$cost,
                'balance_after' => $wallet->balance, 'description' => 'Acompañante móvil ('.$assessment->level.')',
                'reference_type' => 'acompanante', 'reference_id' => $conversationId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('AppMovil Acompañante: cobro falló', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'crisis' => false,
            'reply' => $reply !== '' ? $reply : 'Aquí sigo contigo. ¿Me cuentas un poco más?',
            'conversation_id' => $conversationId,
            'credits' => (float) $wallet->balance,
            'risk' => $assessment->level,
        ]);
    }
}
