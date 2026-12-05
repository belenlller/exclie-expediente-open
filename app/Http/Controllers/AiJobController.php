<?php

namespace App\Http\Controllers;

use App\Models\AiJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AiJobController extends Controller
{
    public function show(Request $request, AiJob $aiJob): Response
    {
        $this->authorizeView($request, $aiJob);

        return Inertia::render('Jobs/Show', [
            'jobId' => $aiJob->id,
            'jobType' => $aiJob->type,
        ]);
    }

    public function status(Request $request, AiJob $aiJob): JsonResponse
    {
        $this->authorizeView($request, $aiJob);

        return response()->json([
            'id' => $aiJob->id,
            'type' => $aiJob->type,
            'status' => $aiJob->status,
            'current_step' => $aiJob->current_step,
            'progress' => [
                'current' => (int) $aiJob->progress_current,
                'total' => (int) $aiJob->progress_total,
            ],
            'result' => $aiJob->result,
            'error_message' => $aiJob->error_message,
            'started_at' => $aiJob->started_at?->toIso8601String(),
            'finished_at' => $aiJob->finished_at?->toIso8601String(),
        ]);
    }

    private function authorizeView(Request $request, AiJob $aiJob): void
    {
        $user = $request->user();
        abort_unless($user, 401);

        if ($user->hasRole('Super Admin')) {
            return;
        }

        abort_unless((int) $aiJob->user_id === (int) $user->id, 404);
    }
}
