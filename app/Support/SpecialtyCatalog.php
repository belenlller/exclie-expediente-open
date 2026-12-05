<?php

namespace App\Support;

final class SpecialtyCatalog
{
    /**
     * @return array<string, array{label:string,description:string}>
     */
    public static function all(): array
    {
        return [
            'gynecology_obstetrics' => [
                'label' => 'Ginecología y Obstetricia',
                'description' => 'Control del embarazo y salud femenina.',
            ],
            'pediatrics' => [
                'label' => 'Pediatría',
                'description' => 'Niño sano, desarrollo y vacunación.',
            ],
            'internal_cardiology' => [
                'label' => 'Medicina Interna y Cardiología',
                'description' => 'Control metabólico y riesgo cardiovascular.',
            ],
            'traumatology_orthopedics' => [
                'label' => 'Traumatología y Ortopedia',
                'description' => 'Mecánica articular, dolor y fuerza.',
            ],
            'gastroenterology' => [
                'label' => 'Gastroenterología',
                'description' => 'Control digestivo, endoscopia y hepatología.',
            ],
            'dermatology' => [
                'label' => 'Dermatología',
                'description' => 'Control cutáneo clínico y estético.',
            ],
            'plastic_surgery' => [
                'label' => 'Cirugía Plástica y Estética',
                'description' => 'Valoración quirúrgica, riesgo y presupuesto.',
            ],
            'ophthalmology' => [
                'label' => 'Oftalmología',
                'description' => 'Refracción, tonometría y fondo de ojo.',
            ],
            'otolaryngology' => [
                'label' => 'Otorrinolaringología',
                'description' => 'Evaluación anatómica de oído y vía aérea.',
            ],
            'nutrition_bariatrics' => [
                'label' => 'Nutrición y Bariatría',
                'description' => 'Antropometría, metabolismo y dieta.',
            ],
            'neurology' => [
                'label' => 'Neurología',
                'description' => 'Evaluación neurológica y cognitiva.',
            ],
        ];
    }

    /**
     * @return string[]
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return array<int, array{value:string,label:string,description:string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::all() as $code => $meta) {
            $options[] = [
                'value' => $code,
                'label' => $meta['label'],
                'description' => $meta['description'],
            ];
        }

        return $options;
    }

    /**
     * @return string[]
     */
    public static function normalizeCodes(mixed $codes): array
    {
        if (! is_array($codes)) {
            return self::codes();
        }

        $allowed = array_flip(self::codes());
        $normalized = [];

        foreach ($codes as $code) {
            if (is_string($code) && isset($allowed[$code])) {
                $normalized[$code] = $code;
            }
        }

        if (empty($normalized)) {
            return self::codes();
        }

        return array_values($normalized);
    }
}
