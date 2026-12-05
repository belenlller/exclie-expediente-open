<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Transcripciones de los asistentes IA del paciente, para revisión por
 * especialistas.
 *
 * Reglas de acceso (fieles al consentimiento firmado por el paciente):
 * - MIP (asistente médico): médico con acceso al paciente o admin.
 * - Acompañante (psicológico): SOLO rol Psicólogo o Super Admin. El médico
 *   tratante recibe la bandera de crisis, NUNCA el contenido — cambiar esto
 *   exige nueva versión de consentimiento y re-consentir.
 *
 * Toda lectura queda en bitácora (quién leyó qué conversación y cuándo).
 */
class AiTranscriptController extends Controller
{
    public function index(Patient $patient): Response
    {
        $user = Auth::user();
        abort_if($user->hasRole('Paciente'), 403);
        $this->mismoEstablecimiento($user, $patient);
        abort_unless($this->canSeeMip($user, $patient), 403);

        $conversations = collect();
        if ($patient->user_id) {
            $conversations = DB::table('agent_conversations')
                ->where('user_id', $patient->user_id)
                ->orderByDesc('created_at')
                ->get(['id', 'title', 'created_at'])
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'title' => $c->title,
                    'kind' => $this->kind($c->title),
                    'created_at' => $c->created_at,
                    'messages' => DB::table('agent_conversation_messages')
                        ->where('conversation_id', $c->id)->count(),
                ])
                // El Acompañante solo aparece en la lista para quien puede leerlo.
                ->filter(fn ($c) => $c['kind'] !== 'psicologico' || $this->canSeePsych($user))
                ->values();
        }

        Log::info('TranscripcionesIA: listado', [
            'viewer_user_id' => $user->id, 'patient_id' => $patient->id,
        ]);

        return Inertia::render('V2/Clinical/AiTranscripts', [
            'patient' => [
                'id' => $patient->id,
                'name' => trim($patient->first_name.' '.$patient->paternal_last_name.' '.$patient->maternal_last_name),
            ],
            'conversations' => $conversations,
            'canSeePsych' => $this->canSeePsych($user),
        ]);
    }

    public function show(Patient $patient, string $conversation): Response
    {
        $user = Auth::user();
        abort_if($user->hasRole('Paciente'), 403);
        $this->mismoEstablecimiento($user, $patient);

        $conv = DB::table('agent_conversations')
            ->where('id', $conversation)
            ->where('user_id', $patient->user_id ?? 0)
            ->first();
        abort_if(! $conv, 404);

        $kind = $this->kind($conv->title);
        if ($kind === 'psicologico') {
            abort_unless($this->canSeePsych($user), 403);
        } else {
            abort_unless($this->canSeeMip($user, $patient), 403);
        }

        $messages = DB::table('agent_conversation_messages')
            ->where('conversation_id', $conv->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'role', 'content', 'created_at'])
            ->filter(fn ($m) => in_array($m->role, ['user', 'assistant'], true) && trim((string) $m->content) !== '')
            ->values();

        // Bitácora obligatoria: quién leyó el contenido de qué conversación.
        Log::info('TranscripcionesIA: lectura de transcripción', [
            'viewer_user_id' => $user->id,
            'patient_id' => $patient->id,
            'conversation_id' => $conv->id,
            'kind' => $kind,
        ]);

        return Inertia::render('V2/Clinical/AiTranscripts', [
            'patient' => [
                'id' => $patient->id,
                'name' => trim($patient->first_name.' '.$patient->paternal_last_name.' '.$patient->maternal_last_name),
            ],
            'transcript' => [
                'id' => $conv->id,
                'title' => $conv->title,
                'kind' => $kind,
                'created_at' => $conv->created_at,
                'messages' => $messages,
            ],
            'canSeePsych' => $this->canSeePsych($user),
        ]);
    }

    /**
     * Resumen de síntomas para el médico desde una plática con el MIP.
     * SOLO conversaciones MIP (las psicológicas jamás — consentimiento).
     * Generado bajo demanda con la cadena Claude en Vertex → Gemini en Vertex; si la IA
     * no está disponible devuelve 503 sin romper nada.
     */
    public function summarize(Request $request, Patient $patient, string $conversation)
    {
        $user = Auth::user();
        abort_if($user->hasRole('Paciente'), 403);
        $this->mismoEstablecimiento($user, $patient);
        abort_unless($this->canSeeMip($user, $patient), 403);

        $conv = DB::table('agent_conversations')
            ->where('id', $conversation)
            ->where('user_id', $patient->user_id ?? 0)
            ->first();
        abort_if(! $conv, 404);
        abort_unless($this->kind($conv->title) === 'mip', 403, 'Solo pláticas del MIP.');

        $messages = DB::table('agent_conversation_messages')
            ->where('conversation_id', $conv->id)
            ->orderBy('created_at')
            ->get(['role', 'content'])
            ->filter(fn ($m) => in_array($m->role, ['user', 'assistant'], true) && trim((string) $m->content) !== '')
            ->map(fn ($m) => strtoupper($m->role === 'user' ? 'PACIENTE' : 'ASISTENTE').': '.mb_substr($m->content, 0, 1200))
            ->implode("\n\n");
        abort_if(trim($messages) === '', 404, 'Conversación vacía.');

        // Cadena con PHI (config/ai_phi.php): Claude en Vertex → Gemini en Vertex
        if (! app(\App\Ai\Privacy\PatientAiGuard::class)->allows($patient)) {
            return response()->json(['message' => \App\Ai\Privacy\PatientAiGuard::MESSAGE], 403);
        }
        $provider = \App\Ai\Routing\ClinicalModelRouter::claude('claude-opus-5-5');
        $model = null;

        try {
            $response = (new \App\Ai\Agents\ResumenSintomas)
                ->prompt(mb_substr($messages, -12000), provider: $provider, model: $model, timeout: 45);
            $summary = trim((string) $response->text);
        } catch (\Throwable $e) {
            Log::warning('TranscripcionesIA: resumen falló', ['error' => mb_substr($e->getMessage(), 0, 200)]);

            return response()->json(['message' => 'El resumen no está disponible en este momento.'], 503);
        }

        Log::info('TranscripcionesIA: resumen MIP generado', [
            'viewer_user_id' => $user->id,
            'patient_id' => $patient->id,
            'conversation_id' => $conv->id,
        ]);

        return response()->json([
            'summary' => $summary,
            'label' => 'Reportado por el paciente vía asistente IA — no es diagnóstico.',
        ]);
    }

    /**
     * El binding de {patient} usa el scope global, que deja pasar a Super Admin y Administrador de cualquier
     * establecimiento: aquí se exige el establecimiento actual del usuario, a todos (A2, 2026-11-29). 404 para no
     * delatar si el paciente existe. El rol clínico lo revisa la ruta (ia.rol:clinica) antes del binding.
     */
    private function mismoEstablecimiento($user, Patient $patient): void
    {
        abort_unless((int) $patient->organization_id === (int) $user->current_organization_id, 404);
    }

    private function kind(?string $title): string
    {
        return str_contains((string) $title, 'Acompañante') ? 'psicologico' : 'mip';
    }

    private function canSeePsych($user): bool
    {
        return $user->hasAnyRole(['Psicólogo', 'Super Admin']) || (bool) ($user->is_admin ?? false);
    }

    private function canSeeMip($user, Patient $patient): bool
    {
        if ($user->hasAnyRole(['Super Admin', 'Administrador']) || (bool) ($user->is_admin ?? false)) {
            return true;
        }

        return method_exists($user, 'hasAccessToPatient') && $user->hasAccessToPatient($patient);
    }
}
