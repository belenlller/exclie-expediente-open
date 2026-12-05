<?php

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Models\GameScore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameScoreController extends Controller
{
    private const VALID_GAMES = ['bloques', 'solitario', 'memoria', 'serpiente'];

    public function index(Request $request): JsonResponse
    {
        $game = $request->input('game');
        $userId = $request->user()->id;

        $data = [];

        if ($game && in_array($game, self::VALID_GAMES)) {
            $data['personal_best'] = GameScore::personalBest($userId, $game)->first();
            $data['personal_history'] = GameScore::where('user_id', $userId)
                ->forGame($game)
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();
            $data['leaderboard'] = GameScore::topScores($game, 10)
                ->with('user:id,name')
                ->get();
        } else {
            foreach (self::VALID_GAMES as $g) {
                $best = GameScore::personalBest($userId, $g)->first();
                $data[$g] = [
                    'best_score' => $best?->score ?? 0,
                    'games_played' => GameScore::where('user_id', $userId)->forGame($g)->count(),
                ];
            }
        }

        return response()->json($data);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'game' => 'required|string|in:' . implode(',', self::VALID_GAMES),
            'score' => 'required|integer|min:0|max:999999',
            'level' => 'nullable|integer|min:1|max:100',
            'time_seconds' => 'nullable|integer|min:0|max:86400',
            'metadata' => 'nullable|array',
        ]);

        $score = GameScore::create([
            'user_id' => $request->user()->id,
            ...$validated,
        ]);

        $personalBest = GameScore::personalBest($request->user()->id, $validated['game'])->first();

        return response()->json([
            'score' => $score,
            'is_new_record' => $score->score >= ($personalBest?->score ?? 0),
            'personal_best' => $personalBest?->score ?? $score->score,
        ], 201);
    }
}
