<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesOrganizationSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class SettingsLocaleController extends Controller
{
    use AuthorizesOrganizationSettings;

    /** La que muestra la pantalla cuando la organización no tiene zona guardada. */
    private const DEFAULT_TIMEZONE = 'America/Chihuahua';

    private const SUPPORTED_LANGUAGES = ['es', 'en', 'fr', 'ja', 'ko'];

    private const LANGUAGE_LABELS = [
        'es' => 'Español',
        'en' => 'English',
        'fr' => 'Français',
        'ja' => '日本語',
        'ko' => '한국어',
    ];

    /**
     * Regions grouped by primary language.
     * Each region maps to a default timezone.
     */
    private const REGIONS = [
        // Spanish-speaking
        'MX' => ['label' => 'México', 'lang' => 'es', 'flag' => '🇲🇽', 'timezone' => 'America/Mexico_City'],
        'CO' => ['label' => 'Colombia', 'lang' => 'es', 'flag' => '🇨🇴', 'timezone' => 'America/Bogota'],
        'AR' => ['label' => 'Argentina', 'lang' => 'es', 'flag' => '🇦🇷', 'timezone' => 'America/Argentina/Buenos_Aires'],
        'CL' => ['label' => 'Chile', 'lang' => 'es', 'flag' => '🇨🇱', 'timezone' => 'America/Santiago'],
        'PE' => ['label' => 'Perú', 'lang' => 'es', 'flag' => '🇵🇪', 'timezone' => 'America/Lima'],
        'EC' => ['label' => 'Ecuador', 'lang' => 'es', 'flag' => '🇪🇨', 'timezone' => 'America/Guayaquil'],
        'VE' => ['label' => 'Venezuela', 'lang' => 'es', 'flag' => '🇻🇪', 'timezone' => 'America/Caracas'],
        'GT' => ['label' => 'Guatemala', 'lang' => 'es', 'flag' => '🇬🇹', 'timezone' => 'America/Guatemala'],
        'CU' => ['label' => 'Cuba', 'lang' => 'es', 'flag' => '🇨🇺', 'timezone' => 'America/Havana'],
        'DO' => ['label' => 'República Dominicana', 'lang' => 'es', 'flag' => '🇩🇴', 'timezone' => 'America/Santo_Domingo'],
        'HN' => ['label' => 'Honduras', 'lang' => 'es', 'flag' => '🇭🇳', 'timezone' => 'America/Tegucigalpa'],
        'SV' => ['label' => 'El Salvador', 'lang' => 'es', 'flag' => '🇸🇻', 'timezone' => 'America/El_Salvador'],
        'NI' => ['label' => 'Nicaragua', 'lang' => 'es', 'flag' => '🇳🇮', 'timezone' => 'America/Managua'],
        'CR' => ['label' => 'Costa Rica', 'lang' => 'es', 'flag' => '🇨🇷', 'timezone' => 'America/Costa_Rica'],
        'PA' => ['label' => 'Panamá', 'lang' => 'es', 'flag' => '🇵🇦', 'timezone' => 'America/Panama'],
        'UY' => ['label' => 'Uruguay', 'lang' => 'es', 'flag' => '🇺🇾', 'timezone' => 'America/Montevideo'],
        'PY' => ['label' => 'Paraguay', 'lang' => 'es', 'flag' => '🇵🇾', 'timezone' => 'America/Asuncion'],
        'BO' => ['label' => 'Bolivia', 'lang' => 'es', 'flag' => '🇧🇴', 'timezone' => 'America/La_Paz'],
        'PR' => ['label' => 'Puerto Rico', 'lang' => 'es', 'flag' => '🇵🇷', 'timezone' => 'America/Puerto_Rico'],
        'ES' => ['label' => 'España', 'lang' => 'es', 'flag' => '🇪🇸', 'timezone' => 'Europe/Madrid'],
        'GQ' => ['label' => 'Guinea Ecuatorial', 'lang' => 'es', 'flag' => '🇬🇶', 'timezone' => 'Africa/Malabo'],
        // English-speaking
        'US' => ['label' => 'United States', 'lang' => 'en', 'flag' => '🇺🇸', 'timezone' => 'America/New_York'],
        'GB' => ['label' => 'United Kingdom', 'lang' => 'en', 'flag' => '🇬🇧', 'timezone' => 'Europe/London'],
        'CA' => ['label' => 'Canada', 'lang' => 'en', 'flag' => '🇨🇦', 'timezone' => 'America/Toronto'],
        'AU' => ['label' => 'Australia', 'lang' => 'en', 'flag' => '🇦🇺', 'timezone' => 'Australia/Sydney'],
        'IE' => ['label' => 'Ireland', 'lang' => 'en', 'flag' => '🇮🇪', 'timezone' => 'Europe/Dublin'],
        'NZ' => ['label' => 'New Zealand', 'lang' => 'en', 'flag' => '🇳🇿', 'timezone' => 'Pacific/Auckland'],
        'PH' => ['label' => 'Philippines', 'lang' => 'en', 'flag' => '🇵🇭', 'timezone' => 'Asia/Manila'],
        'IN' => ['label' => 'India', 'lang' => 'en', 'flag' => '🇮🇳', 'timezone' => 'Asia/Kolkata'],
        // French-speaking
        'FR' => ['label' => 'France', 'lang' => 'fr', 'flag' => '🇫🇷', 'timezone' => 'Europe/Paris'],
        'BE' => ['label' => 'Belgique', 'lang' => 'fr', 'flag' => '🇧🇪', 'timezone' => 'Europe/Brussels'],
        'CH' => ['label' => 'Suisse', 'lang' => 'fr', 'flag' => '🇨🇭', 'timezone' => 'Europe/Zurich'],
        'SN' => ['label' => 'Sénégal', 'lang' => 'fr', 'flag' => '🇸🇳', 'timezone' => 'Africa/Dakar'],
        'CI' => ['label' => "Côte d'Ivoire", 'lang' => 'fr', 'flag' => '🇨🇮', 'timezone' => 'Africa/Abidjan'],
        'HT' => ['label' => 'Haïti', 'lang' => 'fr', 'flag' => '🇭🇹', 'timezone' => 'America/Port-au-Prince'],
        // Japanese
        'JP' => ['label' => '日本 (Japan)', 'lang' => 'ja', 'flag' => '🇯🇵', 'timezone' => 'Asia/Tokyo'],
        'KR' => ['label' => '대한민국 (Korea)', 'lang' => 'ko', 'flag' => '🇰🇷', 'timezone' => 'Asia/Seoul'],
    ];

    /**
     * Timezones available per region (for regions with multiple zones).
     */
    private const REGION_TIMEZONES = [
        'MX' => [
            'America/Mexico_City' => 'Centro (CDMX, Guadalajara, Monterrey)',
            'America/Chihuahua' => 'Chihuahua',
            'America/Mazatlan' => 'Pacífico (Sinaloa, Nayarit, BCS)',
            'America/Tijuana' => 'Noroeste (Baja California)',
            'America/Cancun' => 'Sureste (Quintana Roo)',
        ],
        'US' => [
            'America/New_York' => 'Eastern (New York, Miami)',
            'America/Chicago' => 'Central (Chicago, Houston)',
            'America/Denver' => 'Mountain (Denver, Phoenix)',
            'America/Los_Angeles' => 'Pacific (Los Angeles, Seattle)',
            'America/Anchorage' => 'Alaska',
            'Pacific/Honolulu' => 'Hawaii',
        ],
        'CA' => [
            'America/Toronto' => 'Eastern (Toronto, Ottawa)',
            'America/Winnipeg' => 'Central (Winnipeg)',
            'America/Edmonton' => 'Mountain (Edmonton, Calgary)',
            'America/Vancouver' => 'Pacific (Vancouver)',
            'America/Halifax' => 'Atlantic (Halifax)',
        ],
        'AU' => [
            'Australia/Sydney' => 'Eastern (Sydney, Melbourne)',
            'Australia/Brisbane' => 'Queensland (Brisbane)',
            'Australia/Adelaide' => 'Central (Adelaide)',
            'Australia/Perth' => 'Western (Perth)',
        ],
        'CL' => [
            'America/Santiago' => 'Continental',
            'Pacific/Easter' => 'Isla de Pascua',
        ],
        'BR' => [
            'America/Sao_Paulo' => 'Brasília (São Paulo, Rio)',
            'America/Manaus' => 'Amazonas (Manaus)',
            'America/Fortaleza' => 'Nordeste (Fortaleza)',
        ],
    ];

    public function index(): Response
    {
        $user = Auth::user();
        $org = $user->currentOrganization;
        $currentRegion = $user->preferred_region ?? 'MX';

        $languages = collect(self::SUPPORTED_LANGUAGES)->map(fn ($code) => [
            'value' => $code,
            'label' => self::LANGUAGE_LABELS[$code] ?? $code,
        ])->values()->all();

        $regions = collect(self::REGIONS)->map(fn ($data, $code) => [
            'value' => $code,
            'label' => $data['flag'].' '.$data['label'],
            'lang' => $data['lang'],
            'default_timezone' => $data['timezone'],
        ])->values()->all();

        // Timezones for the current region
        $timezones = $this->getTimezonesForRegion($currentRegion);

        return Inertia::render('Settings/Locale', [
            'currentLanguage' => $user->preferred_language ?? 'es',
            'currentRegion' => $currentRegion,
            'currentTimezone' => $org?->timezone ?? self::DEFAULT_TIMEZONE,
            // Mismo criterio que update(): la pantalla deshabilita el selector de zona a quien no puede cambiarla.
            'canChangeTimezone' => $org !== null && $this->canConfigureOrganization($user, $org),
            'languages' => $languages,
            'regions' => $regions,
            'timezones' => $timezones,
            'allRegionTimezones' => $this->getAllRegionTimezones(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'preferred_language' => ['required', 'string', 'in:'.implode(',', self::SUPPORTED_LANGUAGES)],
            'preferred_region' => ['required', 'string', 'in:'.implode(',', array_keys(self::REGIONS))],
            // Opcional desde el 2026-11-25: la pantalla solo la manda si quien guarda puede cambiarla y la cambió, para
            // que guardar el idioma o la región no toque la zona de toda la organización. Si llega, se valida igual.
            'organization_timezone' => ['sometimes', 'required', 'string', 'timezone:all'],
        ]);

        // Idioma y región son del usuario: los guarda cualquiera.
        $user = Auth::user();
        $user->update([
            'preferred_language' => $validated['preferred_language'],
            'preferred_region' => $validated['preferred_region'],
        ]);

        // La zona horaria es de la organización (mueve la agenda y las fechas de todos): mismo criterio que sus datos,
        // personal clínico miembro o quien la administra. Antes bastaba tener sesión (seguimiento de la revisión de
        // seguridad 2026-11-25). Sin permiso solo se avisa si llegó una zona distinta (pantalla vieja en caché o
        // permiso retirado con la pantalla abierta); sin zona en la petición no se toca.
        $org = $user->currentOrganization;
        if ($org && array_key_exists('organization_timezone', $validated)) {
            if ($this->canConfigureOrganization($user, $org)) {
                $org->update(['timezone' => $validated['organization_timezone']]);
            } elseif ($validated['organization_timezone'] !== ($org->timezone ?? self::DEFAULT_TIMEZONE)) {
                return back()->with('error', 'Se guardaron tu idioma y tu región. La zona horaria de la organización solo la cambia su personal clínico o quien la administra.');
            }
        }

        return back()->with('success', 'Preferencias actualizadas.');
    }

    private function getTimezonesForRegion(string $regionCode): array
    {
        if (isset(self::REGION_TIMEZONES[$regionCode])) {
            return collect(self::REGION_TIMEZONES[$regionCode])
                ->map(fn ($label, $tz) => ['value' => $tz, 'label' => $label])
                ->values()
                ->all();
        }

        // Single timezone for this region
        $regionData = self::REGIONS[$regionCode] ?? null;
        if ($regionData) {
            return [['value' => $regionData['timezone'], 'label' => $regionData['label']]];
        }

        return [['value' => 'America/Mexico_City', 'label' => 'Default']];
    }

    private function getAllRegionTimezones(): array
    {
        $result = [];
        foreach (self::REGIONS as $code => $data) {
            if (isset(self::REGION_TIMEZONES[$code])) {
                $result[$code] = collect(self::REGION_TIMEZONES[$code])
                    ->map(fn ($label, $tz) => ['value' => $tz, 'label' => $label])
                    ->values()
                    ->all();
            } else {
                $result[$code] = [['value' => $data['timezone'], 'label' => $data['label']]];
            }
        }

        return $result;
    }
}
