<?php

namespace App\Rules;

use App\Domain\Identity\Services\CurpValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * CURP con estructura oficial, fecha existente y dígito verificador correcto (CurpValidator). No la vuelve obligatoria:
 * va junto a 'nullable'. Un borrador (16 posiciones válidas y «XX», o «00» los anteriores; CurpValidator::isDraft) se acepta sin
 * revisar el dígito: la recepción completa la CURP después, y el alta de pacientes no se bloquea.
 *
 * $storedCurp: la CURP que ya tiene guardada el registro que se edita. Si llega la misma, no se vuelve a validar, para
 * que una clave capturada antes de esta regla no impida guardar el resto del formulario.
 */
final class ValidCurp implements ValidationRule
{
    public function __construct(private readonly ?string $storedCurp = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! is_string($value)) {
            $fail('La CURP debe ser texto.');

            return;
        }

        $curp = CurpValidator::normalize($value);
        if ($this->storedCurp !== null && $this->storedCurp !== '' && $curp === CurpValidator::normalize($this->storedCurp)) {
            return;
        }

        $problem = CurpValidator::problem($curp);
        if ($problem !== CurpValidator::OK && CurpValidator::isDraft($curp)) {
            return;
        }

        $message = match ($problem) {
            CurpValidator::OK => null,
            CurpValidator::ERROR_FECHA => 'La fecha de nacimiento dentro de la CURP (caracteres 5 a 10) no existe. Revisa que esté bien escrita.',
            CurpValidator::ERROR_DIGITO => 'El último carácter de la CURP (dígito verificador) no corresponde a los anteriores. Revisa que esté bien escrita; si aún no conoces los dos últimos caracteres, escribe XX y queda por confirmar.',
            default => 'La CURP no tiene la estructura oficial: 18 caracteres con iniciales, fecha AAMMDD, sexo (H, M o X), entidad de nacimiento, tres consonantes, diferenciador y dígito verificador.',
        };
        if ($message !== null) {
            $fail($message);
        }
    }
}
