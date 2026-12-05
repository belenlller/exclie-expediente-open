<?php

use App\Models\Organization;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * ¿Es este user la cuenta demo compartida? (config/demo.php)
 */
function isDemoUser(?\App\Models\User $user): bool
{
    return $user !== null
        && config('demo.enabled')
        && $user->email === config('demo.user_email');
}

/**
 * Organización demo aislada (null si no existe todavía o demo apagado).
 */
function demoOrganization(): ?Organization
{
    if (! config('demo.enabled')) {
        return null;
    }

    return Organization::query()
        ->where('slug', config('demo.org_slug'))
        ->first();
}

/**
 * Get the timezone of the current user's organization.
 * Falls back to America/Chihuahua if no org is set.
 */
function orgTimezone(): string
{
    $user = Auth::user();

    if ($user && $user->current_organization_id) {
        $tz = Organization::query()
            ->where('id', $user->current_organization_id)
            ->value('timezone');

        if ($tz) {
            return $tz;
        }
    }

    return 'America/Chihuahua';
}

/**
 * Get "now" in the organization's timezone.
 */
function orgNow(): Carbon
{
    return Carbon::now(orgTimezone());
}

/**
 * Get "today" (start of day) in the organization's timezone.
 */
function orgToday(): Carbon
{
    return Carbon::today(orgTimezone());
}

/**
 * Get start and end of "today" in UTC, based on the organization's timezone.
 * Useful for whereDate-equivalent queries that work correctly across timezones.
 */
function orgTodayRangeUtc(): array
{
    $tz = orgTimezone();

    return [
        Carbon::today($tz)->utc(),
        Carbon::tomorrow($tz)->utc(),
    ];
}
