<?php

namespace App\Domain\Clinical\Services;

/**
 * Cómo se llama a la persona en el saludo del tablero («Buenas noches, Dra. Ana»). Sin certeza del título, sin título.
 *
 *  - Si el nombre ya trae un título al inicio («Dra. Ana López», «Dra.Ana», «Lic Juan»), se usa ese.
 *  - Si no, el título del perfil (`users.professional_title`) solo cuando no es el valor por omisión «Dr.»: la columna
 *    nace con ese valor (2026_03_30_192436_add_professional_title_to_users_table.php) y HandleInertiaRequests lo pone
 *    si falta, así que «Dr.» no dice si la persona lo eligió.
 *  - Quien no es médico nunca recibe título.
 *  - El nombre es la primera palabra; si es una abreviatura («Ma.»), va con la siguiente («Ma. Fernanda»).
 */
final class DashboardGreeting
{
    private const DEFAULT_TITLE = 'Dr.';

    /** Títulos que se reconocen al inicio del nombre, sin punto y en minúsculas. */
    private const TITLES = ['dr', 'dra', 'lic', 'licda', 'psic', 'mtro', 'mtra', 'enf', 'nut', 'odont'];

    /** Lo que va después de «Buenas noches, ». Vacío si no hay nombre. */
    public function name(?string $fullName, ?string $professionalTitle, bool $isDoctor): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $fullName) ?? '');
        $titleInName = null;

        // El más largo primero («dra» antes que «dr»), y el título separado por punto o espacio: «Drake» no es título.
        $titles = self::TITLES;
        usort($titles, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        if (preg_match('/^('.implode('|', $titles).')(?:\.\s*|\s+|$)(.*)$/iu', $text, $m)) {
            $titleInName = mb_convert_case(mb_strtolower($m[1]), MB_CASE_TITLE).'.';
            $text = trim($m[2]);
        }

        $words = $text === '' ? [] : explode(' ', $text);
        $first = $words[0] ?? '';
        if ($first !== '' && str_ends_with($first, '.') && isset($words[1])) {
            $first .= ' '.$words[1];
        }
        if ($first === '') {
            return '';
        }

        $title = null;
        if ($isDoctor) {
            $profileTitle = trim((string) $professionalTitle);
            $title = $titleInName ?? (($profileTitle !== '' && $profileTitle !== self::DEFAULT_TITLE) ? $profileTitle : null);
        }

        return $title ? "{$title} {$first}" : $first;
    }
}
