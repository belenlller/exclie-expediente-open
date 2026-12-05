<?php

namespace App\Http\Middleware;

use App\Domain\Privacy\Services\LegalDocumentRegistry;
use App\Domain\Privacy\Services\PatientPortalRollout;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reaceptación versionada (Cumplimiento 2026, Fase 3): si el aviso de privacidad o las condiciones cambiaron de
 * versión, el paciente las acepta al entrar antes de seguir. Las cuentas que creó el médico aceptan en su primer acceso.
 * Solo pacientes con el portal nuevo (PatientPortalRollout); fail-open si algo falla (nunca deja fuera a nadie).
 */
class EnsureLegalDocumentsAccepted
{
    private const EXEMPT_ROUTE_PREFIXES = [
        'legal.', 'logout', 'password.', 'verification.', 'portal.activate', 'privacy.', 'terms.', 'verify.document',
        'c26.legal.',
        // El derecho de acceso no se condiciona a aceptar: descargar sus documentos y su copia siempre funciona.
        'issued-documents.pdf', 'c26.portal.signed-documents.pdf', 'c26.portal.copy.',
    ];

    public function __construct(private readonly LegalDocumentRegistry $registry) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! method_exists($user, 'hasRole') || ! $user->hasRole('Paciente') || $request->session()->has('impersonator_id')) {
            return $next($request);
        }
        $route = (string) $request->route()?->getName();
        foreach (self::EXEMPT_ROUTE_PREFIXES as $prefix) {
            if ($route !== '' && str_starts_with($route, $prefix)) {
                return $next($request);
            }
        }

        // Ya verificado en esta sesión para las versiones vigentes: no repetir las consultas en cada petición.
        $key = self::versionKey();
        if ($request->session()->get('legal_ok') === $key) {
            return $next($request);
        }

        try {
            $enabled = PatientPortalRollout::enabledForUser($user);
            $pending = $enabled && $this->registry->pendingFor($user, (array) config('privacy.patient_required'))->isNotEmpty();
        } catch (\Throwable $e) {
            Log::warning('EnsureLegalDocumentsAccepted: fail-open', ['error' => $e->getMessage()]);

            return $next($request);
        }
        if (! $pending) {
            if ($enabled) {
                $request->session()->put('legal_ok', $key);
            }

            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Acepta el aviso de privacidad actualizado para continuar.', 'legal_acceptance_required' => true], 428);
        }
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('c26.legal.accept');
    }

    public static function versionKey(): string
    {
        return collect((array) config('privacy.patient_required'))
            ->map(fn (string $t) => $t.'@'.config("privacy.documents.{$t}.version"))->implode('|');
    }
}
