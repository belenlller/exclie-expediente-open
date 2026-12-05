<?php

namespace Database\Seeders;

use App\Models\Dermatome;
use Illuminate\Database\Seeder;

class DermatomesSeeder extends Seeder
{
    /**
     * Seed catálogo canónico de dermatomas.
     *
     * 32 entradas: 3 trigéminos (V1/V2/V3) + 29 espinales (C2-C8, T1-T12, L1-L5, S1-S5).
     * fill_color se puebla aquí desde la paleta por región: los mapas anatómicos
     * son propios (tools/dermatomes/build_dermatome_svg.py) y la detección del
     * dermatoma va por `data-dermatome`, no por color, así que el color solo
     * alimenta la leyenda y debe concordar con el SVG.
     *
     * Idempotente: usa updateOrCreate con `code` como pivot.
     */
    public function run(): void
    {
        $catalog = [
            // Trigéminos
            ['code' => 'V1', 'region' => 'trigeminal', 'spinal' => false, 'sort' => 1,
                'description' => 'Rama oftálmica del trigémino',
                'covers' => ['frente', 'parpado_superior', 'cuero_cabelludo_anterior']],
            ['code' => 'V2', 'region' => 'trigeminal', 'spinal' => false, 'sort' => 2,
                'description' => 'Rama maxilar del trigémino',
                'covers' => ['mejilla', 'labio_superior', 'ala_nasal']],
            ['code' => 'V3', 'region' => 'trigeminal', 'spinal' => false, 'sort' => 3,
                'description' => 'Rama mandibular del trigémino',
                'covers' => ['mandibula', 'labio_inferior', 'preauricular']],

            // Cervicales
            ['code' => 'C2', 'region' => 'cervical', 'spinal' => true, 'sort' => 10,
                'description' => 'C2 — occipital mayor + cuello posterior alto',
                'covers' => ['occipital_mayor', 'cuero_cabelludo_posterior', 'cuello_posterior_alto']],
            ['code' => 'C3', 'region' => 'cervical', 'spinal' => true, 'sort' => 11,
                'description' => 'C3 — cuello anterior + submentoniano',
                'covers' => ['cuello_anterior', 'submentoniano']],
            ['code' => 'C4', 'region' => 'cervical', 'spinal' => true, 'sort' => 12,
                'description' => 'C4 — clavícula y trapecio superior',
                'covers' => ['clavicula', 'trapecio_superior']],
            ['code' => 'C5', 'region' => 'cervical', 'spinal' => true, 'sort' => 13,
                'description' => 'C5 — hombro lateral, brazo superior lateral',
                'covers' => ['hombro_lateral', 'brazo_superior_lateral']],
            ['code' => 'C6', 'region' => 'cervical', 'spinal' => true, 'sort' => 14,
                'description' => 'C6 — antebrazo lateral, pulgar e índice',
                'covers' => ['antebrazo_lateral', 'pulgar', 'indice']],
            ['code' => 'C7', 'region' => 'cervical', 'spinal' => true, 'sort' => 15,
                'description' => 'C7 — dedo medio, dorso de mano central',
                'covers' => ['dedo_medio', 'dorso_mano_central']],
            ['code' => 'C8', 'region' => 'cervical', 'spinal' => true, 'sort' => 16,
                'description' => 'C8 — antebrazo medial, anular y meñique',
                'covers' => ['antebrazo_medial', 'anular', 'menique']],

            // Torácicas
            ['code' => 'T1', 'region' => 'toracic', 'spinal' => true, 'sort' => 20,
                'description' => 'T1 — brazo medial y axila',
                'covers' => ['brazo_medial', 'axila']],
            ['code' => 'T2', 'region' => 'toracic', 'spinal' => true, 'sort' => 21,
                'description' => 'T2 — axila inferior y tórax superior anterolateral',
                'covers' => ['axila_inferior', 'torax_superior_anterolateral']],
            ['code' => 'T3', 'region' => 'toracic', 'spinal' => true, 'sort' => 22,
                'description' => 'T3 — intercostal 3', 'covers' => ['torax_intercostal_3']],
            ['code' => 'T4', 'region' => 'toracic', 'spinal' => true, 'sort' => 23,
                'description' => 'T4 — línea de pezones', 'covers' => ['linea_pezones']],
            ['code' => 'T5', 'region' => 'toracic', 'spinal' => true, 'sort' => 24,
                'description' => 'T5 — intercostal 5', 'covers' => ['torax_intercostal_5']],
            ['code' => 'T6', 'region' => 'toracic', 'spinal' => true, 'sort' => 25,
                'description' => 'T6 — apófisis xifoides', 'covers' => ['xifoides']],
            ['code' => 'T7', 'region' => 'toracic', 'spinal' => true, 'sort' => 26,
                'description' => 'T7 — epigastrio', 'covers' => ['epigastrio']],
            ['code' => 'T8', 'region' => 'toracic', 'spinal' => true, 'sort' => 27,
                'description' => 'T8 — mesogastrio superior', 'covers' => ['mesogastrio_superior']],
            ['code' => 'T9', 'region' => 'toracic', 'spinal' => true, 'sort' => 28,
                'description' => 'T9 — mesogastrio central', 'covers' => ['mesogastrio_central']],
            ['code' => 'T10', 'region' => 'toracic', 'spinal' => true, 'sort' => 29,
                'description' => 'T10 — banda umbilical', 'covers' => ['umbilical']],
            ['code' => 'T11', 'region' => 'toracic', 'spinal' => true, 'sort' => 30,
                'description' => 'T11 — hipogastrio', 'covers' => ['hipogastrio']],
            ['code' => 'T12', 'region' => 'toracic', 'spinal' => true, 'sort' => 31,
                'description' => 'T12 — cresta ilíaca', 'covers' => ['cresta_iliaca']],

            // Lumbares
            ['code' => 'L1', 'region' => 'lumbar', 'spinal' => true, 'sort' => 40,
                'description' => 'L1 — región inguinal e ingle', 'covers' => ['inguinal', 'ingle']],
            ['code' => 'L2', 'region' => 'lumbar', 'spinal' => true, 'sort' => 41,
                'description' => 'L2 — muslo anterior superior', 'covers' => ['muslo_anterior_superior']],
            ['code' => 'L3', 'region' => 'lumbar', 'spinal' => true, 'sort' => 42,
                'description' => 'L3 — muslo anterior medial y rodilla medial',
                'covers' => ['muslo_anterior_medial', 'rodilla_medial']],
            ['code' => 'L4', 'region' => 'lumbar', 'spinal' => true, 'sort' => 43,
                'description' => 'L4 — pierna medial, tobillo medial, dorso medial del pie',
                'covers' => ['pierna_medial', 'tobillo_medial', 'pie_dorso_medial']],
            ['code' => 'L5', 'region' => 'lumbar', 'spinal' => true, 'sort' => 44,
                'description' => 'L5 — pierna lateral, dorso del pie, primer dedo',
                'covers' => ['pierna_lateral', 'pie_dorso', 'primer_dedo']],

            // Sacrales
            ['code' => 'S1', 'region' => 'sacro', 'spinal' => true, 'sort' => 50,
                'description' => 'S1 — pie lateral, 5º dedo, planta',
                'covers' => ['pie_lateral', '5to_dedo', 'planta']],
            ['code' => 'S2', 'region' => 'sacro', 'spinal' => true, 'sort' => 51,
                'description' => 'S2 — muslo posterior central', 'covers' => ['muslo_posterior_central']],
            ['code' => 'S3', 'region' => 'sacro', 'spinal' => true, 'sort' => 52,
                'description' => 'S3 — glúteo medial, perineo lateral',
                'covers' => ['gluteo_medial', 'perineo_lateral']],
            ['code' => 'S4', 'region' => 'sacro', 'spinal' => true, 'sort' => 53,
                'description' => 'S4 — perineo, ano circumferencial',
                'covers' => ['perineo', 'ano_circumferencial']],
            ['code' => 'S5', 'region' => 'sacro', 'spinal' => true, 'sort' => 54,
                'description' => 'S5 — coccígeo, ano central', 'covers' => ['coccigeo', 'ano_central']],
        ];

        // Color con que se pinta cada región en los mapas anatómicos propios
        // (tools/dermatomes/build_dermatome_svg.py). Debe coincidir con la
        // paleta REGION_COLOR de ese script para que catálogo y SVG concuerden.
        $colorPorRegion = [
            'trigeminal' => '#f2b8c6',
            'cervical' => '#a5c8f0',
            'toracic' => '#a8dcc0',
            'lumbar' => '#f5d79b',
            'sacro' => '#c9b3e8',
        ];

        foreach ($catalog as $entry) {
            Dermatome::updateOrCreate(
                ['code' => $entry['code']],
                [
                    'region' => $entry['region'],
                    'spinal' => $entry['spinal'],
                    'description' => $entry['description'],
                    'covers' => $entry['covers'],
                    'sort_order' => $entry['sort'],
                    'fill_color' => $colorPorRegion[$entry['region']] ?? null,
                ]
            );
        }

        $this->command?->info(sprintf('Seeded %d dermatomes.', count($catalog)));
    }
}
