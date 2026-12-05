<?php

namespace App\Domain\Signing\Actions;

use App\Domain\Signing\DTOs\UploadSigningCertificateDTO;
use App\Domain\Signing\Services\CertificateInspector;
use App\Domain\Signing\Services\EnvelopeCipher;
use App\Domain\Signing\Services\OcspChecker;
use App\Domain\Signing\Services\UnlockVault;
use App\Models\SigningCertificate;
use App\Models\SigningEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Recibe la e.firma una sola vez: valida (SAT, vigencia, RFC, par de llaves, OCSP), guarda el .cer y la .key en sobre
 * cifrado (la contraseña NO se guarda) y deja constancia del consentimiento de custodia.
 */
final class UploadSigningCertificateAction
{
    public function __construct(
        private readonly CertificateInspector $inspector,
        private readonly OcspChecker $ocsp,
        private readonly EnvelopeCipher $envelope,
        private readonly UnlockVault $vault,
    ) {}

    public function execute(User $user, UploadSigningCertificateDTO $dto): SigningCertificate
    {
        try {
            $checked = $this->inspector->inspect($dto->cerBytes, $dto->keyBytes, $dto->password, $user);
        } catch (ValidationException $e) {
            SigningEvent::record('rejected', $user, [], ['motivo' => collect($e->errors())->flatten()->first()]);
            throw $e;
        }
        $certificate = $checked['certificate'];

        $revocation = $this->ocsp->check($certificate->pem(), $checked['issuer_pem']);
        if ($revocation === 'revoked') {
            SigningEvent::record('rejected', $user, [], ['motivo' => 'revocado (OCSP SAT)']);
            throw ValidationException::withMessages(['cer' => 'El SAT reporta esta e.firma como revocada.']);
        }

        $der = $this->der($certificate->pem());
        $cerSha = hash('sha256', $der);
        $sealed = $this->envelope->seal($dto->keyBytes, UnlockVault::keyAad($user->id, $cerSha));

        $cert = DB::transaction(function () use ($user, $certificate, $der, $cerSha, $sealed, $revocation, $dto) {
            SigningCertificate::where('user_id', $user->id)->where('status', SigningCertificate::STATUS_ACTIVE)
                ->update(['status' => SigningCertificate::STATUS_SUPERSEDED]);

            $cert = SigningCertificate::create([
                'user_id' => $user->id,
                'provider' => 'sat_efirma',
                // El SAT codifica su número de serie como texto ASCII (p. ej. 30001000000500003416); otros
                // certificados X.509 traen bytes binarios: se guardan en hexadecimal.
                'serial_number' => $certificate->serialNumber()->bytesArePrintable()
                    ? $certificate->serialNumber()->bytes()
                    : strtoupper($certificate->serialNumber()->hexadecimal()),
                'issuer_dn' => $certificate->issuerAsRfc4514(),
                'subject_rfc' => strtoupper($certificate->rfc()),
                'subject_curp' => $this->curp(json_encode($certificate->subject(), JSON_UNESCAPED_UNICODE)),
                'subject_name' => $certificate->legalName(),
                'valid_from' => $certificate->validFromDateTime(),
                'valid_to' => $certificate->validToDateTime(),
                'cer_der' => $der,
                'cer_sha256' => $cerSha,
                'key_ciphertext' => $sealed['ciphertext'],
                'key_nonce' => $sealed['nonce'],
                'dek_wrapped' => $sealed['dek_wrapped'],
                'kek_ref' => $sealed['kek_ref'],
                'revocation_status' => $revocation,
                'revocation_checked_at' => now(),
                'status' => SigningCertificate::STATUS_ACTIVE,
                'consent_version' => config('signing.custody_consent_version'),
                'consent_accepted_at' => now(),
                'consent_ip' => $dto->ip,
            ]);

            SigningEvent::record('uploaded', $user, ['certificate_id' => $cert->id], [
                'serie' => $cert->serial_number, 'ocsp' => $revocation, 'vigente_hasta' => $cert->valid_to->toDateString(),
            ]);

            return $cert;
        }, attempts: 3);

        // Una e.firma nueva cierra cualquier ventana de firma abierta con la anterior.
        $this->vault->lock($user, 'nueva_efirma');

        return $cert;
    }

    private function der(string $pem): string
    {
        return base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));
    }

    private function curp(string $subject): ?string
    {
        return preg_match('/\b([A-Z][AEIOUX][A-Z]{2}\d{6}[HM][A-Z]{5}[0-9A-Z]\d)\b/', $subject, $m) ? $m[1] : null;
    }
}
