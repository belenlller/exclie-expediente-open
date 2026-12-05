<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services\ClinicalMap;

use Illuminate\Support\Str;

/**
 * Clave de agrupación de un medicamento a partir del texto que escribió el médico.
 *
 * Por qué existe (mapa clínico, 2026-11-28): `consultation_prescriptions.medication` es texto libre y el catálogo
 * aprende cada escritura como un medicamento distinto, así que «Metformina 850 mg», «metformina 850mg» y
 * «METFORMINA 850 MG tabletas» son tres renglones para el mismo fármaco. Esta clave los junta sin adivinar de más:
 *  - sin acentos, en minúsculas y sin signos;
 *  - número y unidad separados («850mg» = «850 mg») y la coma decimal como punto («0,5 g» = «0.5 g»);
 *  - un decimal sin cero inicial es decimal: «.5 mg» y «,5 mg» son «0.5 mg», nunca «5 mg» (revisión del 28-nov, B-3);
 *  - sinónimos de unidad («mgs», «miligramos» = «mg»);
 *  - fuera las palabras de forma sólida («tabletas», «cápsulas», «comprimidos», «grageas»).
 *
 * No junta dosis distintas («Losartán 50 mg» y «Losartán 100 mg» quedan en renglones aparte) ni marca con genérico:
 * el sistema no guarda esa equivalencia (`medications.generic_name` se crea vacío). Clase pura, sin base de datos.
 */
final class MedicationNameNormalizer
{
    /** Palabras de presentación sólida que no cambian el medicamento. */
    private const FORM_WORDS = [
        'tableta', 'tabletas', 'tab', 'tabs', 'comprimido', 'comprimidos',
        'capsula', 'capsulas', 'caps', 'gragea', 'grageas',
    ];

    /** Unidad escrita => unidad canónica. */
    private const UNITS = [
        'mg' => 'mg', 'mgs' => 'mg', 'miligramo' => 'mg', 'miligramos' => 'mg',
        'g' => 'g', 'gr' => 'g', 'grs' => 'g', 'gramo' => 'g', 'gramos' => 'g',
        'mcg' => 'mcg', 'ug' => 'mcg', 'microgramo' => 'mcg', 'microgramos' => 'mcg',
        'ml' => 'ml', 'mls' => 'ml', 'mililitro' => 'ml', 'mililitros' => 'ml', 'cc' => 'ml',
        'ui' => 'ui', 'unidades' => 'ui',
    ];

    public function key(?string $name): string
    {
        $t = Str::of((string) $name)->ascii()->lower()->toString();
        if (trim($t) === '') {
            return '';
        }

        $t = preg_replace('/(\d),(\d)/', '$1.$2', $t);          // coma decimal
        $t = preg_replace('/(?<!\d)[.,](?=\d)/', '0.', $t);     // «.5» y «,5» son 0.5
        $t = preg_replace('/[^a-z0-9.%\/]+/', ' ', $t);            // signos fuera (se quedan . % /)
        $t = preg_replace('/(?<!\d)\.|\.(?!\d)/', ' ', $t);       // el punto solo vive entre dígitos
        $t = preg_replace('/(\d)([a-z%])/', '$1 $2', $t);         // 850mg -> 850 mg
        $t = preg_replace('/([a-z])(\d)/', '$1 $2', $t);          // x30 -> x 30

        $words = [];
        foreach (preg_split('/\s+/', trim($t)) as $w) {
            if ($w === '' || in_array($w, self::FORM_WORDS, true)) {
                continue;
            }
            $words[] = self::UNITS[$w] ?? $w;
        }

        return implode(' ', $words);
    }

    /** Escritura para mostrar: la original sin espacios de sobra. */
    public function label(?string $name): string
    {
        return Str::of((string) $name)->squish()->toString();
    }
}
