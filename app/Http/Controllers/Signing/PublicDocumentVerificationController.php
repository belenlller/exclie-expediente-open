<?php

namespace App\Http\Controllers\Signing;

use App\Domain\Signing\Services\DocumentTypes;
use App\Domain\Signing\Services\IssuedDocumentRenderer;
use App\Domain\Signing\Services\Nom151Stamper;
use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Verificación pública del QR (farmacia, laboratorio, hospital): sin login, sin datos clínicos del paciente (solo
 * iniciales), estado vigente/cancelado y comprobación de la firma contra el certificado guardado.
 */
class PublicDocumentVerificationController extends Controller
{
    public function show(string $token, Nom151Stamper $nom151): Response
    {
        $doc = $this->find($token);
        $s = $doc->snapshotData();
        $cert = $doc->certificate;
        $pub = openssl_pkey_get_public($cert->certificatePem());
        $signatureOk = $pub && openssl_verify($doc->canonical_string, base64_decode($doc->signature), $pub, OPENSSL_ALGO_SHA256) === 1
            && hash_equals($doc->content_sha256, hash('sha256', $doc->canonical_string));

        return response()->view('public.verify-document', [
            'doc' => $doc,
            's' => $s,
            'signatureOk' => $signatureOk,
            'nom151Ok' => $nom151->verify($doc),
            'initials' => $this->initials($s['patient']['nombre'] ?? ''),
            'typeLabel' => DocumentTypes::label($doc->type),
            'tz' => IssuedDocumentRenderer::timezone($doc),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }

    /**
     * Sello del documento. La cadena original lleva el snapshot completo (nombre, CURP, diagnósticos, medicamentos):
     * solo la ven el médico que firmó y el paciente con su sesión (2026-11-02). Al público van la huella sha256, el sello
     * y el certificado, que bastan para verificar la firma (RSA PKCS#1 v1.5 sobre SHA-256) sin exponer datos personales.
     */
    public function seal(Request $request, string $token): Response
    {
        $doc = $this->find($token);
        $full = $this->canSeeCanonical($request->user(), $doc);

        $body = $full
            ? "cadena_original:\n{$doc->canonical_string}\n\n"
            : "cadena_original: reservada. Contiene datos personales del paciente; solo la ven el médico que firmó y el paciente con su sesión de Exclie.\n\n";
        $body .= "sha256: {$doc->content_sha256}\nalgoritmo: {$doc->signature_alg}\ncertificado: {$doc->certificate_serial}\nsello:\n{$doc->signature}\n";
        if (! $full) {
            $body .= "\nVerificar la firma sin la cadena (certificado en {$doc->verificationUrl()}/certificado.cer):\n"
                ."  printf '%s' <sha256> | xxd -r -p > huella.bin\n"
                ."  printf '%s' <sello> | base64 -d > sello.bin\n"
                ."  openssl x509 -inform der -in certificado.cer -pubkey -noout > llave.pem\n"
                ."  openssl pkeyutl -verify -pubin -inkey llave.pem -pkeyopt digest:sha256 -in huella.bin -sigfile sello.bin\n";
        }

        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function canSeeCanonical(?User $user, IssuedDocument $doc): bool
    {
        if (! $user) {
            return false;
        }
        if ((int) $doc->issuer_user_id === (int) $user->id) {
            return true;
        }

        return $doc->patient_id !== null
            && Patient::withoutGlobalScopes()->whereKey($doc->patient_id)->where('user_id', $user->id)->exists();
    }

    public function certificate(string $token): Response
    {
        $doc = $this->find($token);

        return response($doc->certificate->cer_der, 200, [
            'Content-Type' => 'application/pkix-cert',
            'Content-Disposition' => 'attachment; filename="'.$doc->certificate_serial.'.cer"',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function nom151(string $token): Response
    {
        $doc = $this->find($token);
        abort_unless($doc->nom151_status === Nom151Stamper::STAMPED && $doc->nom151_receipt, 404);

        return response($doc->nom151_receipt, 200, [
            'Content-Type' => 'application/timestamp-reply',
            'Content-Disposition' => 'attachment; filename="'.$doc->folio_display.'-nom151.tsr"',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function find(string $token): IssuedDocument
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);

        return IssuedDocument::where('verification_token', $token)->with(['certificate', 'replacedBy'])->firstOrFail();
    }

    private function initials(string $name): string
    {
        return collect(preg_split('/\s+/u', trim($name)) ?: [])->filter()->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)).'.')->implode(' ');
    }
}
