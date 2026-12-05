<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\DTOs\ExtractIneDTO;
use App\Domain\Identity\Services\CurpValidator;
use App\Domain\Identity\Services\ExtractIneDataService;
use App\Models\MxState;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Orquesta la extracción de datos de un INE: llama al servicio de visión,
 * normaliza el resultado al shape del formulario de pacientes y deja
 * bitácora del evento (sin PHI ni imagen).
 */
class ExtractIdentityFromIneAction
{

    public function __construct(
        private readonly ExtractIneDataService $service,
    ) {}

    public function execute(ExtractIneDTO $dto, User $user, ?string $ip): array
    {
        $raw = $this->service->extract($dto->imageBase64, $dto->imageMime);

        // Bitácora de trazabilidad (NOM-004): quién, cuándo, desde dónde.
        // Sin nombres, sin CURP, sin imagen.
        Log::info('IneExtraction: solicitud procesada', [
            'user_id' => $user->id,
            'ip' => $ip,
            'is_identity_document' => $raw['is_identity_document'],
            'confidence' => $raw['confidence'],
        ]);

        if (! $raw['is_identity_document']) {
            return [
                'success' => false,
                'message' => 'La imagen no parece ser una credencial INE/IFE legible. Intenta con mejor luz y sin reflejos.',
                'confidence' => $raw['confidence'],
            ];
        }

        $warnings = [];

        $curp = $this->normalizeCurp($raw['curp'], $warnings);
        $sex = $this->resolveSex($raw['sex'], $curp, $warnings);
        $birthDate = $this->resolveBirthDate($raw['birth_date'], $curp, $warnings);
        $address = $raw['address'] ?? null;

        $data = array_filter([
            'curp' => $curp,
            'first_name' => $raw['first_name'],
            'paternal_last_name' => $raw['paternal_last_name'],
            'maternal_last_name' => $raw['maternal_last_name'],
            'birth_date' => $birthDate,
            'sex' => $sex,
            'birth_state_id' => $this->birthStateIdFromCurp($curp),
            'address_street' => $address['street'] ?? null,
            'address_ext_number' => $address['ext_number'] ?? null,
            'address_int_number' => $address['int_number'] ?? null,
            'address_neighborhood' => $address['neighborhood'] ?? null,
            'address_postal_code' => $this->normalizePostalCode($address['postal_code'] ?? null),
            'address_state_id' => $this->stateIdFromName($address['state'] ?? null),
        ], fn ($v) => $v !== null);

        if ($raw['confidence'] < 0.7) {
            $warnings[] = 'Confianza baja en la lectura: revisa cada campo contra el documento físico.';
        }

        return [
            'success' => true,
            'document_type' => $raw['document_type'],
            'confidence' => $raw['confidence'],
            'warnings' => $warnings,
            'data' => $data,
        ];
    }

    private function normalizeCurp(?string $curp, array &$warnings): ?string
    {
        if ($curp === null) {
            $warnings[] = 'No se pudo leer la CURP del documento.';

            return null;
        }

        $curp = strtoupper(preg_replace('/\s+/', '', $curp));

        // Estructura oficial y dígito verificador: el dígito detecta una letra mal leída por el OCR.
        if (! CurpValidator::isValid($curp)) {
            $warnings[] = 'La CURP leída no tiene un formato válido: captúrala manualmente.';

            return null;
        }

        return $curp;
    }

    /**
     * La CURP es más confiable que el OCR del campo sexo: posición 11
     * es H (hombre), M (mujer) o X (no binario; no fija el sexo del expediente).
     */
    private function resolveSex(?string $extracted, ?string $curp, array &$warnings): ?string
    {
        $fromCurp = match ($curp[10] ?? null) {
            'H' => 'M',
            'M' => 'F',
            default => null,
        };

        $extracted = in_array($extracted, ['M', 'F'], true) ? $extracted : null;

        if ($fromCurp !== null && $extracted !== null && $fromCurp !== $extracted) {
            $warnings[] = 'El sexo leído no coincide con la CURP; se usó el de la CURP.';
        }

        return $fromCurp ?? $extracted;
    }

    private function resolveBirthDate(?string $extracted, ?string $curp, array &$warnings): ?string
    {
        $date = null;
        if ($extracted !== null) {
            try {
                $date = Carbon::createFromFormat('Y-m-d', $extracted)->format('Y-m-d');
            } catch (\Throwable) {
                $warnings[] = 'La fecha de nacimiento leída no es válida.';
            }
        }

        // Fallback / verificación cruzada con la CURP (posiciones 5-10: AAMMDD).
        if ($curp !== null) {
            $fromCurp = $this->birthDateFromCurp($curp);
            if ($fromCurp !== null) {
                if ($date === null) {
                    return $fromCurp;
                }
                if ($date !== $fromCurp) {
                    $warnings[] = 'La fecha de nacimiento no coincide con la CURP; se usó la de la CURP.';

                    return $fromCurp;
                }
            }
        }

        return $date;
    }

    private function birthDateFromCurp(string $curp): ?string
    {
        $yy = (int) substr($curp, 4, 2);
        $mm = substr($curp, 6, 2);
        $dd = substr($curp, 8, 2);

        // Dígito 17: número → siglo XX, letra → siglo XXI.
        $century = ctype_digit($curp[16]) ? 1900 : 2000;
        $year = $century + $yy;

        try {
            return Carbon::createFromFormat('Y-m-d', sprintf('%d-%s-%s', $year, $mm, $dd))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function birthStateIdFromCurp(?string $curp): ?int
    {
        if ($curp === null) {
            return null;
        }

        return MxState::where('curp_code', substr($curp, 11, 2))->value('id');
    }

    private function stateIdFromName(?string $name): ?int
    {
        if ($name === null) {
            return null;
        }

        $needle = Str::upper(Str::ascii($name));

        return MxState::get(['id', 'name'])
            ->first(fn ($s) => Str::upper(Str::ascii($s->name)) === $needle)
            ?->id;
    }

    private function normalizePostalCode(?string $cp): ?string
    {
        if ($cp === null) {
            return null;
        }

        $cp = preg_replace('/\D/', '', $cp);

        return strlen($cp) === 5 ? $cp : null;
    }
}
