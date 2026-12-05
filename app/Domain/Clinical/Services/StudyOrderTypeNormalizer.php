<?php

namespace App\Domain\Clinical\Services;

use Illuminate\Support\Str;

/**
 * Tipo de una orden de estudio tal como lo acepta consultation_study_orders.type, enum('Laboratorio','Gabinete')
 * NOT NULL. El Residente y otros caminos mandan texto libre ("laboratorio", "imagen", "otro" o nada) y eso era un
 * error 500 al guardar (D-10, auditoría 2026-11-28). Sin tipo reconocible se deduce del nombre del estudio.
 */
final class StudyOrderTypeNormalizer
{
    private const LABORATORY = ['laboratorio', 'laboratorios', 'lab', 'laboratory'];

    private const CABINET = ['gabinete', 'imagen', 'imagenes', 'imagenologia', 'radiologia', 'imaging'];

    /**
     * Palabras completas, sin acentos, que indican un estudio de gabinete. Antes se buscaban como subcadenas y
     * «tac» casaba con «tacrolimus» y «us » con «virus » (N2 de la revisión del 2026-11-28).
     */
    private const CABINET_WORDS = [
        'radiografia', 'rx', 'tomografia', 'tac', 'ultrasonido', 'us', 'resonancia', 'mri',
        'ecografia', 'electrocardiograma', 'ekg', 'ecg', 'endoscopia', 'colonoscopia',
    ];

    public static function normalize(?string $type, string $studyName): string
    {
        $t = self::fold((string) $type);

        if (in_array($t, self::LABORATORY, true)) {
            return 'Laboratorio';
        }
        if (in_array($t, self::CABINET, true)) {
            return 'Gabinete';
        }

        return self::guessFromName($studyName);
    }

    public static function guessFromName(string $studyName): string
    {
        $words = preg_split('/[^a-z0-9]+/', self::fold($studyName), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_intersect($words, self::CABINET_WORDS) !== [] ? 'Gabinete' : 'Laboratorio';
    }

    /** Minúsculas y sin acentos: «Tomografía» y «TOMOGRAFIA» son la misma palabra. */
    private static function fold(string $value): string
    {
        return strtolower(Str::ascii(trim($value)));
    }
}
