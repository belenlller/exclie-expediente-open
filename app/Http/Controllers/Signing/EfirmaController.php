<?php

namespace App\Http\Controllers\Signing;

use App\Domain\Signing\Actions\UploadSigningCertificateAction;
use App\Domain\Signing\DTOs\UploadSigningCertificateDTO;
use App\Domain\Signing\Services\ComplianceRollout;
use App\Domain\Signing\Services\PrescriptionSnapshotter;
use App\Domain\Signing\Services\UnlockVault;
use App\Http\Controllers\Controller;
use App\Http\Requests\Signing\UnlockSigningKeyRequest;
use App\Http\Requests\Signing\UploadSigningCertificateRequest;
use App\Models\SigningCertificate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Ajustes → e.firma: subir una vez, desbloquear por jornada, bloquear. */
class EfirmaController extends Controller
{
    public function show(Request $request, UnlockVault $vault): Response
    {
        abort_unless(ComplianceRollout::enabledFor($request->user()), 403);
        $user = $request->user();
        // Una e.firma pausada por el re-chequeo OCSP (sin respuesta del SAT) se sigue mostrando con su estado.
        $cert = SigningCertificate::activeFor($user)
            ?? SigningCertificate::where('user_id', $user->id)->where('status', SigningCertificate::STATUS_BLOCKED)->latest('id')->first();
        $unlock = $cert ? $vault->isOpen($user, $request) : null;

        return Inertia::render('V2/Settings/Efirma', [
            'certificate' => $cert ? [
                'rfc' => $cert->subject_rfc,
                'nombre' => $cert->subject_name,
                'serie' => $cert->serial_number,
                'vigente_desde' => $cert->valid_from->toDateString(),
                'vigente_hasta' => $cert->valid_to->toDateString(),
                'revocacion' => $cert->revocation_status,
                'usable' => $cert->isUsable(),
                'estado' => $cert->status,
            ] : null,
            'unlockedUntil' => $unlock?->expires_at?->toIso8601String(),
            'missingProfile' => PrescriptionSnapshotter::missingIssuerData($user),
            'profileRfc' => $user->rfc,
            'unlockHours' => (int) config('signing.unlock_hours'),
            'consentVersion' => config('signing.custody_consent_version'),
        ]);
    }

    public function store(UploadSigningCertificateRequest $request, UploadSigningCertificateAction $action): RedirectResponse
    {
        $action->execute($request->user(), UploadSigningCertificateDTO::fromRequest($request));

        return back()->with('success', 'e.firma validada y guardada. Desbloquéala con tu contraseña para empezar a firmar.');
    }

    public function unlock(UnlockSigningKeyRequest $request, UnlockVault $vault): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $cookie = $vault->unlock($request->user(), (string) $request->input('password'), $request);
        if ($request->expectsJson()) {
            return response()->json(['unlocked' => true])->withCookie($cookie);
        }

        return back()->with('success', 'Firma desbloqueada por '.config('signing.unlock_hours').' horas en este navegador.')->withCookie($cookie);
    }

    public function lock(Request $request, UnlockVault $vault): RedirectResponse
    {
        $vault->lock($request->user());

        return back()->with('success', 'Firma bloqueada.')->withCookie(cookie()->forget(config('signing.unlock_cookie')));
    }
}
