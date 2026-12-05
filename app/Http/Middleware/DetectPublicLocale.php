<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the Laravel app locale for public (non-authenticated) pages
 * based on, in order of precedence:
 *
 *   1. Bots — use the default locale ('es') with no redirect so each
 *      public URL gets indexed as a single canonical variant.
 *   2. ?setlang=xx query — persists the value as a 30-day "locale"
 *      cookie and redirects to the clean URL.
 *   3. Existing "locale" cookie — respects the user's prior choice.
 *   4. Accept-Language header (q-values aware).
 *   5. Fallback: 'es'.
 *
 * This middleware does NOT redirect between
 * URLs. Public pages keep a single URL and switch language via cookie
 * (so SEO behavior for these pages is: one indexable URL per page,
 * served in the visitor's chosen language).
 */
class DetectPublicLocale
{
    private const SUPPORTED = ['es', 'en', 'fr', 'ja'];
    private const DEFAULT = 'es';
    private const COOKIE_NAME = 'locale';
    private const COOKIE_MINUTES = 60 * 24 * 30;

    public function handle(Request $request, Closure $next): Response
    {
        // 1. Bots → default locale, no side effects.
        if ($this->isBot($request)) {
            app()->setLocale(self::DEFAULT);
            return $next($request);
        }

        // 2. Explicit selection via ?setlang=xx.
        $setlang = $request->query('setlang');
        if (is_string($setlang) && in_array($setlang, self::SUPPORTED, true)) {
            cookie()->queue(cookie(
                self::COOKIE_NAME,
                $setlang,
                self::COOKIE_MINUTES,
                '/',
                null,
                $request->secure(),
                false,
                false,
                'Lax'
            ));

            // Redirect to clean URL (strip setlang) while preserving other params.
            $params = $request->except('setlang');
            $target = $request->url() . (empty($params) ? '' : ('?' . http_build_query($params)));
            return redirect($target, 302);
        }

        // 3. Cookie wins.
        $cookie = $request->cookie(self::COOKIE_NAME);
        if (is_string($cookie) && in_array($cookie, self::SUPPORTED, true)) {
            app()->setLocale($cookie);
            return $next($request);
        }

        // 4. Accept-Language.
        app()->setLocale($this->detectFromHeader($request->header('Accept-Language', '')));
        return $next($request);
    }

    private function detectFromHeader(string $acceptLanguage): string
    {
        if ($acceptLanguage === '') {
            return self::DEFAULT;
        }

        $languages = [];
        foreach (explode(',', $acceptLanguage) as $entry) {
            $parts = explode(';q=', trim($entry));
            $code = strtolower(substr($parts[0], 0, 2));
            $quality = isset($parts[1]) ? (float) $parts[1] : 1.0;

            if (in_array($code, self::SUPPORTED, true)) {
                if (! isset($languages[$code]) || $quality > $languages[$code]) {
                    $languages[$code] = $quality;
                }
            }
        }

        if ($languages === []) {
            return self::DEFAULT;
        }

        arsort($languages);
        return array_key_first($languages);
    }

    private function isBot(Request $request): bool
    {
        $userAgent = $request->userAgent() ?? '';

        if ($userAgent === '') {
            return false;
        }

        $bots = [
            'Googlebot', 'Bingbot', 'Slurp', 'DuckDuckBot', 'Baiduspider',
            'YandexBot', 'Applebot', 'facebookexternalhit', 'Twitterbot',
            'LinkedInBot', 'WhatsApp', 'TelegramBot',
            'ClaudeBot', 'GPTBot', 'ChatGPT-User', 'PerplexityBot',
            'Google-Extended', 'CCBot', 'anthropic-ai',
        ];

        foreach ($bots as $bot) {
            if (stripos($userAgent, $bot) !== false) {
                return true;
            }
        }

        return false;
    }
}
