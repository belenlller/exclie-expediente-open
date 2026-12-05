<?php

namespace App\Domain\Clinical\Services;

use Firebase\JWT\JWT;
use RuntimeException;

final class VoiceJwtService
{
    public function generateToken(int $userId): string
    {
        $secret = config('services.exclie_voice.jwt_secret');

        if (! $secret) {
            throw new RuntimeException('EXCLIE_INTERNAL_JWT_SECRET not configured');
        }

        $payload = [
            'iss' => 'exclie-laravel',
            'sub' => (string) $userId,
            'exp' => now()->addMinutes(15)->timestamp,
            'iat' => now()->timestamp,
        ];

        return JWT::encode($payload, $secret, 'HS256');
    }
}
