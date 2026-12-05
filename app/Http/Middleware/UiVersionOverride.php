<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UiVersionOverride
{
    private const COOKIE_NAME = 'ui_version_override';

    private const ALLOWED = ['classic', 'v2'];

    public function handle(Request $request, Closure $next): Response
    {
        $override = $request->query('ui');

        /** @var Response $response */
        $response = $next($request);

        // If a user previously forced the new UI (v2) and the layout is currently broken,
        // we want a safe default (classic) for everyone. Keep the explicit query override,
        // but clear any persisted v2 cookie so normal navigation goes back to classic.
        if ($override === null && $request->cookie(self::COOKIE_NAME) === 'v2') {
            return $response->withoutCookie(self::COOKIE_NAME);
        }

        if ($override === null) {
            return $response;
        }

        if ($override === 'clear') {
            return $response->withoutCookie(self::COOKIE_NAME);
        }

        if (! in_array($override, self::ALLOWED, true)) {
            return $response;
        }

        // Persist the override so the user can always fall back even if the new UI breaks.
        return $response->withCookie(cookie(
            name: self::COOKIE_NAME,
            value: $override,
            minutes: 60 * 24 * 30 // 30 days
        ));
    }
}
