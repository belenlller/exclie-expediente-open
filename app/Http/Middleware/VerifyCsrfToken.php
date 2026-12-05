<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'stripe/webhook',
        'clinical/patients/*/pacs/upload',
    ];

    /**
     * Indicates whether the XSRF-TOKEN cookie should be set on the response.
     *
     * @var bool
     */
    protected $addHttpCookie = true;

    /**
     * Laravel expects the X-XSRF-TOKEN header to contain the raw encrypted cookie value.
     * Some clients send the URL-encoded cookie value (e.g. contains %3D). Decode first.
     */
    protected function getTokenFromRequest($request)
    {
        $token = $request->input('_token') ?: $request->header('X-CSRF-TOKEN');

        if (! $token && ($header = $request->header('X-XSRF-TOKEN'))) {
            $header = rawurldecode($header);

            try {
                $token = CookieValuePrefix::remove(
                    $this->encrypter->decrypt($header, static::serialized())
                );
            } catch (DecryptException) {
                // Fallback to the original behavior for clients that already send the correct value.
                try {
                    $token = CookieValuePrefix::remove(
                        $this->encrypter->decrypt($request->header('X-XSRF-TOKEN'), static::serialized())
                    );
                } catch (DecryptException) {
                    $token = '';
                }
            }
        }

        return $token;
    }
}
