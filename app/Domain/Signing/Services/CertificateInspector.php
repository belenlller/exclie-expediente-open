<?php

namespace App\Domain\Signing\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use PhpCfdi\Credentials\Certificate;
use PhpCfdi\Credentials\Credential;
use Throwable;

/**
 * Valida una e.firma (FIEL) del SAT antes de aceptarla en custodia: que sea FIEL (no CSD), emitida por una AC del SAT
 * de confianza (resources/certs/sat/ac), vigente, del RFC del médico y que la .key corresponda y abra con su contraseña.
 */
final class CertificateInspector
{
    /** @return array{credential:Credential,certificate:Certificate,issuer_pem:?string} */
    public function inspect(string $cerBytes, string $keyBytes, string $password, User $user): array
    {
        try {
            $certificate = new Certificate($cerBytes);
        } catch (Throwable) {
            $this->fail('cer', 'El archivo .cer no es un certificado válido.');
        }

        if (! $certificate->satType()->isFiel()) {
            $this->fail('cer', 'Ese certificado es un Certificado de Sello Digital (CSD, para facturar). Necesitamos tu e.firma (FIEL).');
        }

        $issuerPem = $this->issuerPem($certificate);
        if (config('signing.verify_chain') && ! $issuerPem) {
            $this->fail('cer', 'El certificado no fue emitido por una autoridad certificadora del SAT reconocida.');
        }

        if (! now()->between($certificate->validFromDateTime(), $certificate->validToDateTime())) {
            $this->fail('cer', 'Tu e.firma no está vigente (válida del '.$certificate->validFromDateTime()->format('d/m/Y')
                .' al '.$certificate->validToDateTime()->format('d/m/Y').'). Renuévala en el SAT.');
        }

        $userRfc = strtoupper(preg_replace('/\s+/', '', (string) $user->rfc));
        if ($userRfc === '') {
            $this->fail('cer', 'Captura tu RFC en tu perfil antes de subir la e.firma.');
        }
        if ($userRfc !== strtoupper($certificate->rfc())) {
            $this->fail('cer', 'La e.firma es del RFC '.$certificate->rfc().' y tu perfil dice '.$userRfc.'. Deben coincidir.');
        }

        try {
            $credential = Credential::create($cerBytes, $keyBytes, $password);
        } catch (Throwable $e) {
            $msg = str_contains(strtolower($e->getMessage()), 'belong')
                ? 'La llave (.key) no corresponde a este certificado (.cer).'
                : 'No se pudo abrir la llave (.key): revisa la contraseña de tu e.firma.';
            $this->fail('key', $msg);
        }

        $probe = 'exclie-probe|'.bin2hex(random_bytes(8));
        if (! $certificate->publicKey()->verify($probe, $credential->sign($probe, OPENSSL_ALGO_SHA256), OPENSSL_ALGO_SHA256)) {
            $this->fail('key', 'La llave (.key) no corresponde a este certificado (.cer).');
        }

        return ['credential' => $credential, 'certificate' => $certificate, 'issuer_pem' => $issuerPem];
    }

    /** PEM de la AC del SAT que firmó el certificado, o null. */
    public function issuerPem(Certificate $certificate): ?string
    {
        foreach (glob(rtrim(config('signing.sat_ca_dir'), '/').'/*.pem') ?: [] as $file) {
            $ca = (string) file_get_contents($file);
            $pub = openssl_pkey_get_public($ca);
            if ($pub && openssl_x509_verify($certificate->pem(), $pub) === 1) {
                return $ca;
            }
        }

        return null;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
