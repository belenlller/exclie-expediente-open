<?php

namespace Database\Seeders;

use App\Models\NutritionFood;
use Illuminate\Database\Seeder;

class DietIngredientsSeeder extends Seeder
{
    public function run(): void
    {
        $userId = 3; // usuario de demostración
        $orgId = 1;

        // Valores nutricionales aproximados por 100 g (para testing)
        $items = [
            // ── Cereales ──
            ['name' => 'Arroz integral cocido',  'family' => 'Cereales',   'kcal' => 123, 'protein_g' => 2.7,  'carbs_g' => 25.6, 'fat_g' => 1.0,  'fiber_g' => 1.8, 'sodium_mg' => 1],
            ['name' => 'Avena en hojuela cruda',  'family' => 'Cereales',   'kcal' => 389, 'protein_g' => 16.9, 'carbs_g' => 66.3, 'fat_g' => 6.9,  'fiber_g' => 10.6, 'sodium_mg' => 2],
            ['name' => 'Fideo cocido',             'family' => 'Cereales',   'kcal' => 131, 'protein_g' => 5.0,  'carbs_g' => 25.0, 'fat_g' => 1.1,  'fiber_g' => 1.8, 'sodium_mg' => 1],
            ['name' => 'Galleta salma',            'family' => 'Cereales',   'kcal' => 436, 'protein_g' => 8.0,  'carbs_g' => 72.0, 'fat_g' => 14.0, 'fiber_g' => 2.5, 'sodium_mg' => 580],
            ['name' => 'Pan integral',             'family' => 'Cereales',   'kcal' => 247, 'protein_g' => 13.0, 'carbs_g' => 41.3, 'fat_g' => 3.4,  'fiber_g' => 6.8, 'sodium_mg' => 400],
            ['name' => 'Papa cocida',              'family' => 'Cereales',   'kcal' => 87,  'protein_g' => 1.9,  'carbs_g' => 20.1, 'fat_g' => 0.1,  'fiber_g' => 1.8, 'sodium_mg' => 5],
            ['name' => 'Tortilla de maíz',         'family' => 'Cereales',   'kcal' => 218, 'protein_g' => 5.7,  'carbs_g' => 44.6, 'fat_g' => 2.5,  'fiber_g' => 5.2, 'sodium_mg' => 200],

            // ── Grasas ──
            ['name' => 'Aceite de aguacate',       'family' => 'Grasas',     'kcal' => 884, 'protein_g' => 0.0,  'carbs_g' => 0.0,  'fat_g' => 100.0, 'fiber_g' => 0.0, 'sodium_mg' => 0],
            ['name' => 'Aceite de oliva',          'family' => 'Grasas',     'kcal' => 884, 'protein_g' => 0.0,  'carbs_g' => 0.0,  'fat_g' => 100.0, 'fiber_g' => 0.0, 'sodium_mg' => 2],
            ['name' => 'Aguacate',                 'family' => 'Grasas',     'kcal' => 160, 'protein_g' => 2.0,  'carbs_g' => 8.5,  'fat_g' => 14.7, 'fiber_g' => 6.7, 'sodium_mg' => 7],
            ['name' => 'Almendra',                 'family' => 'Grasas',     'kcal' => 579, 'protein_g' => 21.2, 'carbs_g' => 21.6, 'fat_g' => 49.9, 'fiber_g' => 12.5, 'sodium_mg' => 1],
            ['name' => 'Cacahuate',                'family' => 'Grasas',     'kcal' => 567, 'protein_g' => 25.8, 'carbs_g' => 16.1, 'fat_g' => 49.2, 'fiber_g' => 8.5, 'sodium_mg' => 18],
            ['name' => 'Crema',                    'family' => 'Grasas',     'kcal' => 198, 'protein_g' => 2.1,  'carbs_g' => 3.7,  'fat_g' => 19.7, 'fiber_g' => 0.0, 'sodium_mg' => 40],

            // ── Proteínas ──
            ['name' => 'Atún en agua',             'family' => 'Proteínas',  'kcal' => 116, 'protein_g' => 25.5, 'carbs_g' => 0.0,  'fat_g' => 0.8,  'fiber_g' => 0.0, 'sodium_mg' => 340],
            ['name' => 'Huevo entero',             'family' => 'Proteínas',  'kcal' => 155, 'protein_g' => 13.0, 'carbs_g' => 1.1,  'fat_g' => 11.0, 'fiber_g' => 0.0, 'sodium_mg' => 124],
            ['name' => 'Pechuga de pollo',         'family' => 'Proteínas',  'kcal' => 165, 'protein_g' => 31.0, 'carbs_g' => 0.0,  'fat_g' => 3.6,  'fiber_g' => 0.0, 'sodium_mg' => 74],
            ['name' => 'Pescado blanco',           'family' => 'Proteínas',  'kcal' => 96,  'protein_g' => 20.0, 'carbs_g' => 0.0,  'fat_g' => 1.7,  'fiber_g' => 0.0, 'sodium_mg' => 72],
            ['name' => 'Queso oaxaca',             'family' => 'Proteínas',  'kcal' => 316, 'protein_g' => 22.0, 'carbs_g' => 2.0,  'fat_g' => 25.0, 'fiber_g' => 0.0, 'sodium_mg' => 620],
            ['name' => 'Queso panela',             'family' => 'Proteínas',  'kcal' => 256, 'protein_g' => 20.0, 'carbs_g' => 3.0,  'fat_g' => 18.0, 'fiber_g' => 0.0, 'sodium_mg' => 580],
            ['name' => 'Res molida magra',         'family' => 'Proteínas',  'kcal' => 176, 'protein_g' => 20.0, 'carbs_g' => 0.0,  'fat_g' => 10.0, 'fiber_g' => 0.0, 'sodium_mg' => 66],

            // ── Verduras ──
            ['name' => 'Brócoli cocido',           'family' => 'Verduras',   'kcal' => 35,  'protein_g' => 2.4,  'carbs_g' => 7.2,  'fat_g' => 0.4,  'fiber_g' => 3.3, 'sodium_mg' => 41],
            ['name' => 'Calabacita',               'family' => 'Verduras',   'kcal' => 17,  'protein_g' => 1.2,  'carbs_g' => 3.1,  'fat_g' => 0.3,  'fiber_g' => 1.0, 'sodium_mg' => 8],
            ['name' => 'Cebolla morada',           'family' => 'Verduras',   'kcal' => 40,  'protein_g' => 1.1,  'carbs_g' => 9.3,  'fat_g' => 0.1,  'fiber_g' => 1.7, 'sodium_mg' => 4],
            ['name' => 'Champiñón crudo',          'family' => 'Verduras',   'kcal' => 22,  'protein_g' => 3.1,  'carbs_g' => 3.3,  'fat_g' => 0.3,  'fiber_g' => 1.0, 'sodium_mg' => 5],
            ['name' => 'Espinaca cruda',           'family' => 'Verduras',   'kcal' => 23,  'protein_g' => 2.9,  'carbs_g' => 3.6,  'fat_g' => 0.4,  'fiber_g' => 2.2, 'sodium_mg' => 79],
            ['name' => 'Jitomate (Tomate)',        'family' => 'Verduras',   'kcal' => 18,  'protein_g' => 0.9,  'carbs_g' => 3.9,  'fat_g' => 0.2,  'fiber_g' => 1.2, 'sodium_mg' => 5],
            ['name' => 'Lechuga',                  'family' => 'Verduras',   'kcal' => 15,  'protein_g' => 1.4,  'carbs_g' => 2.9,  'fat_g' => 0.2,  'fiber_g' => 1.3, 'sodium_mg' => 28],
            ['name' => 'Pepino',                   'family' => 'Verduras',   'kcal' => 15,  'protein_g' => 0.7,  'carbs_g' => 3.6,  'fat_g' => 0.1,  'fiber_g' => 0.5, 'sodium_mg' => 2],
            ['name' => 'Zanahoria',                'family' => 'Verduras',   'kcal' => 41,  'protein_g' => 0.9,  'carbs_g' => 9.6,  'fat_g' => 0.2,  'fiber_g' => 2.8, 'sodium_mg' => 69],

            // ── Frutas ──
            ['name' => 'Guayaba',                  'family' => 'Frutas',     'kcal' => 68,  'protein_g' => 2.6,  'carbs_g' => 14.3, 'fat_g' => 1.0,  'fiber_g' => 5.4, 'sodium_mg' => 2],
            ['name' => 'Kiwi',                     'family' => 'Frutas',     'kcal' => 61,  'protein_g' => 1.1,  'carbs_g' => 14.7, 'fat_g' => 0.5,  'fiber_g' => 3.0, 'sodium_mg' => 3],
            ['name' => 'Mandarina',                'family' => 'Frutas',     'kcal' => 53,  'protein_g' => 0.8,  'carbs_g' => 13.3, 'fat_g' => 0.3,  'fiber_g' => 1.8, 'sodium_mg' => 2],
            ['name' => 'Manzana',                  'family' => 'Frutas',     'kcal' => 52,  'protein_g' => 0.3,  'carbs_g' => 13.8, 'fat_g' => 0.2,  'fiber_g' => 2.4, 'sodium_mg' => 1],
            ['name' => 'Naranja',                  'family' => 'Frutas',     'kcal' => 47,  'protein_g' => 0.9,  'carbs_g' => 11.8, 'fat_g' => 0.1,  'fiber_g' => 2.4, 'sodium_mg' => 0],
            ['name' => 'Plátano',                  'family' => 'Frutas',     'kcal' => 89,  'protein_g' => 1.1,  'carbs_g' => 22.8, 'fat_g' => 0.3,  'fiber_g' => 2.6, 'sodium_mg' => 1],
        ];

        foreach ($items as $item) {
            NutritionFood::updateOrCreate(
                ['name' => $item['name'], 'organization_id' => $orgId],
                array_merge($item, [
                    'serving_size' => 100,
                    'serving_unit' => 'g',
                    'is_active' => true,
                    'created_by_user_id' => $userId,
                    'organization_id' => $orgId,
                ])
            );
        }
    }
}
