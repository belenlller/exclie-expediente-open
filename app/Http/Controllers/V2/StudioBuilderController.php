<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Models\AiWallet;
use App\Models\CustomTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class StudioBuilderController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $wallet = AiWallet::firstWhere('user_id', $user->id);

        $myTemplates = CustomTemplate::query()
            ->where('requested_by', $user->id)
            ->latest()
            ->limit(20)
            ->get(['id', 'title', 'status', 'model_snapshot', 'tokens_consumed', 'credits_charged', 'created_at'])
            ->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'status' => $t->status,
                'status_label' => self::statusLabel($t->status),
                'model_snapshot' => $t->model_snapshot,
                'tokens_consumed' => (int) $t->tokens_consumed,
                'credits_charged' => round((float) $t->credits_charged, 2),
                'created_at_human' => $t->created_at?->diffForHumans(),
            ]);

        return Inertia::render('V2/Studio/Index', [
            'config' => [
                'premier_model' => config('services.exclie_studio.premier_model'),
                'premier_provider' => config('services.exclie_studio.premier_provider'),
                'platform_fee_usd' => (int) config('services.exclie_studio.platform_fee_usd'),
                'session_token_cap' => (int) config('services.exclie_studio.session_token_cap'),
                'enabled' => (bool) config('services.exclie_studio.enabled'),
            ],
            'wallet' => [
                'balance' => $wallet ? round((float) $wallet->balance, 2) : 0,
                'has_wallet' => (bool) $wallet,
            ],
            'myTemplates' => $myTemplates,
        ]);
    }

    public function start(Request $request): JsonResponse|RedirectResponse
    {
        if (! config('services.exclie_studio.enabled')) {
            return response()->json(['error' => 'Studio desactivado'], 503);
        }

        $sessionId = (string) Str::uuid();

        return response()->json([
            'session_id' => $sessionId,
            'model' => config('services.exclie_studio.premier_model'),
            'provider' => config('services.exclie_studio.premier_provider'),
            'started_at' => now()->toIso8601String(),
            'token_cap' => (int) config('services.exclie_studio.session_token_cap'),
        ]);
    }

    public function stream(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Endpoint stream — agente Claude Opus se conecta en sesión 2',
            'session_id' => $request->input('session_id'),
        ]);
    }

    public function submit(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Endpoint submit — guarda template draft y lo manda a aprobación',
            'session_id' => $request->input('session_id'),
        ]);
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Borrador',
            'pending_review' => 'En revisión Exclie',
            'in_progress' => 'En construcción',
            'review' => 'En revisión',
            'approved' => 'Aprobada',
            'active' => 'Activa',
            'rejected' => 'Rechazada',
            'archived' => 'Archivada',
            'delivered' => 'Entregada',
            default => ucfirst($status),
        };
    }
}
