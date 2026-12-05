<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Clinical\Services\QuestionnaireInstrumentPresenter;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PsychCrisisFlag;
use App\Models\QuestionnaireInstrument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cuestionarios ("chequeos") del paciente en la app móvil.
 * Se ofrecen los tamizajes de salud mental (PHQ-9/GAD-7/K6) en el idioma del
 * paciente. El resultado NO diagnostica; el ítem centinela (PHQ-9 í.9) genera
 * bandera de crisis para el médico. Las respuestas se guardan como reportadas.
 */
class PatientQuestionnaireController extends Controller
{
    // Tamizajes ofrecidos al paciente en la app (auto-servicio).
    private const SCREENERS = ['phq9', 'gad7', 'k6'];

    private function patient(Request $request): Patient
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);
        $p = $user->primaryPatientRecord();
        abort_if($p === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

        return $p;
    }

    /** Chequeos disponibles en el idioma del paciente. */
    public function index(Request $request): JsonResponse
    {
        $this->patient($request);
        $lang = (string) ($request->user()->preferred_language ?? 'es');
        $lang = in_array($lang, ['es', 'ko', 'ja'], true) ? $lang : 'es';

        $available = [];
        foreach (self::SCREENERS as $base) {
            $inst = QuestionnaireInstrument::where('code', "{$base}_{$lang}")->where('is_active', true)->first();
            if ($inst) {
                $available[] = [
                    'code' => $inst->code,
                    'name' => $inst->name,
                    'short_name' => $inst->short_name,
                    'items' => $inst->subdomains->sum('item_count'),
                ];
            }
        }

        return response()->json(['available' => $available, 'language' => $lang]);
    }

    /** Preguntas de un cuestionario (árbol data-driven). */
    public function show(Request $request, string $code, QuestionnaireInstrumentPresenter $presenter): JsonResponse
    {
        $p = $this->patient($request);
        // Solo tamizajes de salud mental (no cargar otros instrumentos por code arbitrario).
        abort_unless(preg_match('/^(phq9|gad7|k6)_(es|ko|ja)$/', $code), 404);

        $inst = $presenter->findByCode($code);
        abort_if(! $inst, 404);

        return response()->json(['instrument' => $presenter->present($inst)]);
    }

    /** Envío de respuestas → se guarda como invitación submitted + centinela. */
    public function submit(Request $request, string $code): JsonResponse
    {
        $p = $this->patient($request);
        abort_unless(preg_match('/^(phq9|gad7|k6)_(es|ko|ja)$/', $code), 404);

        $inst = QuestionnaireInstrument::where('code', $code)->where('is_active', true)->firstOrFail();
        $v = $request->validate([
            'responses' => 'required|array', // { subdomain_code: { itemNumber: value } }
        ]);

        $inv = \App\Models\QuestionnaireInvitation::create([
            'token' => \Illuminate\Support\Str::random(48),
            'questionnaire_instrument_id' => $inst->id,
            'patient_id' => $p->id,
            'organization_id' => $p->organization_id,
            'created_by_user_id' => $request->user()->id,
            'status' => 'submitted',
            // expires_at es NOT NULL sin default (500 en PROD). Mismo plazo
            // máximo que las invitaciones que crea el médico; como ya nace
            // `submitted`, la caducidad solo documenta la ventana.
            'expires_at' => now()->addDays(\App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction::MAX_DAYS),
            'responses' => $v['responses'],
            'submitted_at' => now(),
            'submitted_ip' => $request->ip(),
        ]);

        // Centinela: PHQ-9 ítem 9 (ideación) > 0 → bandera para el médico.
        $this->flagSentinel($inst, $p, $v['responses'], $inv->id);

        Log::info('AppMovil: cuestionario enviado', [
            'user_id' => $request->user()->id, 'code' => $code, 'invitation_id' => $inv->id,
        ]);

        return response()->json(['ok' => true]);
    }

    private function flagSentinel(QuestionnaireInstrument $inst, Patient $p, array $responses, int $invId): void
    {
        try {
            $item = (int) ($inst->metadata['crisis_item'] ?? 0);
            if ($item <= 0) {
                return;
            }
            $value = 0;
            foreach ($responses as $items) {
                if (isset($items[$item]) || isset($items[(string) $item])) {
                    $value = max($value, (int) ($items[$item] ?? $items[(string) $item]));
                }
            }
            if ($value <= 0) {
                return;
            }
            PsychCrisisFlag::create([
                'organization_id' => $p->organization_id, 'patient_id' => $p->id,
                'conversation_id' => 'questionnaire:'.$invId,
                'level' => $value >= 2 ? 'crisis' : 'elevated', 'detected_at' => now(),
            ]);
            Log::warning('AppMovil: centinela de cuestionario positivo', ['patient_id' => $p->id, 'code' => $inst->code, 'level' => $value >= 2 ? 'crisis' : 'elevated']);
        } catch (\Throwable $e) {
            Log::error('AppMovil: centinela falló', ['error' => $e->getMessage()]);
        }
    }
}
