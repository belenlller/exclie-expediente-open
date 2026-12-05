<?php

namespace App\Domain\Signing\Services;

use App\Domain\Signing\Contracts\KeyCustodian;
use Google\Client;
use Google\Service\CloudKMS;
use Google\Service\CloudKMS\DecryptRequest;
use Google\Service\CloudKMS\EncryptRequest;

/**
 * KEK en Cloud KMS (exclie-keyring/efirma-kek). Solo la cuenta de servicio de Laravel tiene encrypt/decrypt sobre
 * esa llave; la DEK envuelta sola no sirve fuera de GCP.
 */
final class KmsKeyCustodian implements KeyCustodian
{
    public function wrap(string $dek): array
    {
        $resp = $this->kms()->projects_locations_keyRings_cryptoKeys->encrypt(
            config('signing.kms_key'),
            new EncryptRequest(['plaintext' => base64_encode($dek)])
        );

        // name trae la versión de la llave que cifró (rotación cada 90 días).
        return [base64_decode($resp->getCiphertext()), (string) $resp->getName()];
    }

    public function unwrap(string $wrapped, string $kekRef): string
    {
        $resp = $this->kms()->projects_locations_keyRings_cryptoKeys->decrypt(
            config('signing.kms_key'),
            new DecryptRequest(['ciphertext' => base64_encode($wrapped)])
        );

        return base64_decode($resp->getPlaintext());
    }

    private function kms(): CloudKMS
    {
        // Misma cuenta de servicio que el resto de las integraciones de Google (con config:cache, ADC no ve el
        // GOOGLE_APPLICATION_CREDENTIALS del .env y caería en la cuenta de la VM, que no tiene acceso a la llave).
        $client = new Client;
        $path = config('services.google_healthcare.credentials_path');
        $file = $path && file_exists(base_path($path)) ? base_path($path) : ($path && file_exists($path) ? $path : null);
        $file ? $client->setAuthConfig($file) : $client->useApplicationDefaultCredentials();
        $client->addScope('https://www.googleapis.com/auth/cloudkms');
        $client->setApplicationName('Exclie e.firma');

        return new CloudKMS($client);
    }
}
