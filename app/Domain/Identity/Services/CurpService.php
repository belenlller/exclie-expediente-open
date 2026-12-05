<?php

namespace App\Domain\Identity\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class CurpService
{
    /**
     * Generate a CURP "base" (16 chars) WITHOUT RENAPO homoclave/check digit.
     *
     * This is useful to suggest/candidate values, but it is NOT an official CURP.
     */
    public function generateBase(
        string $first,
        string $paternal,
        ?string $maternal,
        Carbon $birthDate,
        string $sex,
        string $birthStateCurpCode
    ): string {
        $first = $this->normalize($first);
        $paternal = $this->normalize($paternal);
        $maternal = $this->normalize($maternal ?? '');

        $initial1 = $this->firstLetter($paternal);
        $vowel1 = $this->firstInternalVowel($paternal);
        $initial2 = $this->firstLetter($maternal) ?: 'X';
        $initial3 = $this->firstLetter($first);

        $yy = $birthDate->format('y');
        $mm = $birthDate->format('m');
        $dd = $birthDate->format('d');

        $sex = strtoupper($sex);
        $state = strtoupper($birthStateCurpCode);

        $cons1 = $this->firstInternalConsonant($paternal) ?: 'X';
        $cons2 = $this->firstInternalConsonant($maternal) ?: 'X';
        $cons3 = $this->firstInternalConsonant($first) ?: 'X';

        // 1-4: initials
        // 5-10: birth date
        // 11: sex
        // 12-13: state code
        // 14-16: internal consonants
        $base = $initial1.$vowel1.$initial2.$initial3.$yy.$mm.$dd.$sex.$state.$cons1.$cons2.$cons3;

        return Str::upper(Str::padRight($base, 16, 'X'));
    }

    private function normalize(string $value): string
    {
        $value = Str::upper($value);
        $value = Str::ascii($value);
        $value = preg_replace('/[^A-Z\s]/', '', $value) ?? '';
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        return $value;
    }

    private function firstLetter(string $value): string
    {
        return $value !== '' ? $value[0] : '';
    }

    private function firstInternalVowel(string $value): string
    {
        if (strlen($value) < 2) {
            return 'X';
        }

        $tail = substr($value, 1);
        if (preg_match('/[AEIOU]/', $tail, $m)) {
            return $m[0];
        }

        return 'X';
    }

    private function firstInternalConsonant(string $value): string
    {
        if (strlen($value) < 2) {
            return '';
        }

        $tail = substr($value, 1);
        if (preg_match('/[BCDFGHJKLMNPQRSTVWXYZ]/', $tail, $m)) {
            return $m[0];
        }

        return '';
    }
}
