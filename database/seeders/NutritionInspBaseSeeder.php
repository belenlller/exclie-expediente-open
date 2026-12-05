<?php

namespace Database\Seeders;

use App\Models\NutritionFood;
use App\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo base de alimentos mexicanos. Datos derivados de la
 * Tabla de Composición de Alimentos del INSP (dominio público) y
 * tablas equivalentes (USDA FoodData Central). Valores por 100 g de
 * porción comestible salvo que se indique unidad distinta.
 *
 * Estos alimentos quedan registrados como "Catálogo base" (sin creator).
 * Visibles a todos los usuarios de la org, no editables salvo Super Admin.
 */
class NutritionInspBaseSeeder extends Seeder
{
    public function run(?int $orgId = null): void
    {
        $orgs = $orgId
            ? Organization::query()->where('id', $orgId)->get()
            : Organization::query()->where('diets_enabled', true)->get();

        if ($orgs->isEmpty()) {
            $this->command?->warn('No organizations with diets_enabled — nothing to seed.');

            return;
        }

        $foods = $this->catalog();
        $totalInserted = 0;
        $totalSkipped = 0;

        foreach ($orgs as $org) {
            DB::transaction(function () use ($org, $foods, &$totalInserted, &$totalSkipped) {
                foreach ($foods as $food) {
                    $exists = NutritionFood::where('organization_id', $org->id)
                        ->whereNull('created_by_user_id')
                        ->where('name', $food['name'])
                        ->exists();
                    if ($exists) {
                        $totalSkipped++;
                        continue;
                    }
                    NutritionFood::create(array_merge($food, [
                        'organization_id' => $org->id,
                        'created_by_user_id' => null,
                        'is_active' => true,
                    ]));
                    $totalInserted++;
                }
            }, 3);

            $this->command?->info("Org {$org->id} ({$org->name}): catálogo base sincronizado.");
        }

        $this->command?->info("Total insertados: {$totalInserted}. Ya existentes: {$totalSkipped}.");
    }

    /**
     * @return array<array{name:string,family:string,brand:?string,serving_size:float,serving_unit:string,kcal:float,protein_g:float,carbs_g:float,fat_g:float,fiber_g:float,sodium_mg:float,synonyms:?array}>
     */
    private function catalog(): array
    {
        // Format: f(name, family, serving_size, unit, kcal, P, C, G, fiber, sodium)
        $f = fn (string $name, string $family, float $size, string $unit, float $kcal, float $p, float $c, float $g, float $fiber = 0, float $sodium = 0, ?array $syn = null) => [
            'name' => $name, 'family' => $family, 'brand' => null,
            'serving_size' => $size, 'serving_unit' => $unit,
            'kcal' => $kcal, 'protein_g' => $p, 'carbs_g' => $c, 'fat_g' => $g,
            'fiber_g' => $fiber, 'sodium_mg' => $sodium, 'synonyms' => $syn,
        ];

        return [
            // ─── VERDURAS (porción ~100g cruda salvo indicado) ───
            $f('Acelga cruda', 'Verdura', 100, 'g', 19, 1.8, 3.7, 0.2, 1.6, 213),
            $f('Acelga cocida', 'Verdura', 100, 'g', 20, 1.9, 4.1, 0.1, 2.1, 179),
            $f('Apio crudo', 'Verdura', 100, 'g', 16, 0.7, 3.0, 0.2, 1.6, 80),
            $f('Berenjena cruda', 'Verdura', 100, 'g', 25, 1.0, 5.9, 0.2, 3.0, 2),
            $f('Brócoli crudo', 'Verdura', 100, 'g', 34, 2.8, 6.6, 0.4, 2.6, 33),
            $f('Brócoli cocido', 'Verdura', 100, 'g', 35, 2.4, 7.2, 0.4, 3.3, 41),
            $f('Calabacita cruda', 'Verdura', 100, 'g', 17, 1.2, 3.1, 0.3, 1.0, 8),
            $f('Calabacita cocida', 'Verdura', 100, 'g', 20, 1.5, 3.6, 0.4, 1.1, 4),
            $f('Cebolla blanca', 'Verdura', 100, 'g', 40, 1.1, 9.3, 0.1, 1.7, 4),
            $f('Cebolla morada', 'Verdura', 100, 'g', 42, 1.1, 9.5, 0.1, 1.7, 4),
            $f('Champiñón crudo', 'Verdura', 100, 'g', 22, 3.1, 3.3, 0.3, 1.0, 5),
            $f('Chayote cocido', 'Verdura', 100, 'g', 19, 0.8, 4.5, 0.1, 1.7, 1),
            $f('Chile poblano crudo', 'Verdura', 100, 'g', 20, 0.8, 4.2, 0.1, 1.8, 3),
            $f('Chile jalapeño', 'Verdura', 100, 'g', 29, 0.9, 6.5, 0.4, 2.8, 3),
            $f('Cilantro fresco', 'Verdura', 10, 'g', 2.3, 0.21, 0.37, 0.05, 0.28, 4.6),
            $f('Col cruda', 'Verdura', 100, 'g', 25, 1.3, 5.8, 0.1, 2.5, 18),
            $f('Coliflor cruda', 'Verdura', 100, 'g', 25, 1.9, 5.0, 0.3, 2.0, 30),
            $f('Coliflor cocida', 'Verdura', 100, 'g', 23, 1.8, 4.1, 0.5, 2.3, 15),
            $f('Ejote crudo', 'Verdura', 100, 'g', 31, 1.8, 7.0, 0.2, 2.7, 6),
            $f('Espinaca cruda', 'Verdura', 100, 'g', 23, 2.9, 3.6, 0.4, 2.2, 79),
            $f('Espinaca cocida', 'Verdura', 100, 'g', 23, 3.0, 3.8, 0.3, 2.4, 70),
            $f('Jitomate / tomate rojo', 'Verdura', 100, 'g', 18, 0.9, 3.9, 0.2, 1.2, 5, ['tomate']),
            $f('Jitomate cherry', 'Verdura', 100, 'g', 18, 0.9, 3.9, 0.2, 1.2, 5, ['tomate cherry']),
            $f('Lechuga romana', 'Verdura', 100, 'g', 17, 1.2, 3.3, 0.3, 2.1, 8),
            $f('Mix de vegetales verdes', 'Verdura', 100, 'g', 22, 1.9, 4.3, 0.3, 2.0, 25),
            $f('Nopal crudo', 'Verdura', 100, 'g', 16, 1.3, 3.3, 0.1, 2.2, 21),
            $f('Pepino crudo', 'Verdura', 100, 'g', 16, 0.7, 3.6, 0.1, 0.5, 2),
            $f('Pimiento morrón', 'Verdura', 100, 'g', 31, 1.0, 6.0, 0.3, 2.1, 4),
            $f('Rábano', 'Verdura', 100, 'g', 16, 0.7, 3.4, 0.1, 1.6, 39),
            $f('Tomate verde / tomatillo', 'Verdura', 100, 'g', 32, 1.0, 5.8, 1.0, 1.9, 1),
            $f('Zanahoria cruda', 'Verdura', 100, 'g', 41, 0.9, 9.6, 0.2, 2.8, 69),
            $f('Zanahoria cocida', 'Verdura', 100, 'g', 35, 0.8, 8.2, 0.2, 3.0, 58),

            // ─── FRUTAS ───
            $f('Aguacate Hass', 'Fruta', 100, 'g', 160, 2.0, 8.5, 14.7, 6.7, 7),
            $f('Ciruela roja', 'Fruta', 100, 'g', 46, 0.7, 11.4, 0.3, 1.4, 0),
            $f('Durazno fresco', 'Fruta', 100, 'g', 39, 0.9, 9.5, 0.3, 1.5, 0),
            $f('Fresa fresca', 'Fruta', 100, 'g', 32, 0.7, 7.7, 0.3, 2.0, 1),
            $f('Guayaba', 'Fruta', 100, 'g', 68, 2.6, 14.3, 1.0, 5.4, 2),
            $f('Kiwi', 'Fruta', 100, 'g', 61, 1.1, 14.7, 0.5, 3.0, 3),
            $f('Mandarina', 'Fruta', 100, 'g', 53, 0.8, 13.3, 0.3, 1.8, 2),
            $f('Mango ataulfo', 'Fruta', 100, 'g', 60, 0.8, 15.0, 0.4, 1.6, 1),
            $f('Manzana roja', 'Fruta', 100, 'g', 52, 0.3, 13.8, 0.2, 2.4, 1, ['manzana']),
            $f('Manzana verde', 'Fruta', 100, 'g', 52, 0.3, 13.8, 0.2, 2.4, 1),
            $f('Melón', 'Fruta', 100, 'g', 34, 0.8, 8.2, 0.2, 0.9, 16),
            $f('Naranja', 'Fruta', 100, 'g', 47, 0.9, 11.8, 0.1, 2.4, 0),
            $f('Papaya', 'Fruta', 100, 'g', 43, 0.5, 10.8, 0.3, 1.7, 8),
            $f('Pasitas', 'Fruta', 30, 'g', 90, 0.9, 23.9, 0.1, 1.1, 3),
            $f('Pera', 'Fruta', 100, 'g', 57, 0.4, 15.2, 0.1, 3.1, 1),
            $f('Piña', 'Fruta', 100, 'g', 50, 0.5, 13.1, 0.1, 1.4, 1),
            $f('Plátano (tabasco)', 'Fruta', 100, 'g', 89, 1.1, 22.8, 0.3, 2.6, 1, ['plátano']),
            $f('Plátano dominico', 'Fruta', 100, 'g', 92, 1.1, 23.4, 0.3, 2.4, 1),
            $f('Sandía', 'Fruta', 100, 'g', 30, 0.6, 7.6, 0.2, 0.4, 1),
            $f('Toronja', 'Fruta', 100, 'g', 42, 0.8, 10.7, 0.1, 1.6, 0),
            $f('Uvas verdes', 'Fruta', 100, 'g', 69, 0.7, 18.1, 0.2, 0.9, 2),
            $f('Zarzamora', 'Fruta', 100, 'g', 43, 1.4, 9.6, 0.5, 5.3, 1),

            // ─── CEREALES SIN GRASA ───
            $f('Arroz blanco cocido', 'Cereal', 100, 'g', 130, 2.7, 28.2, 0.3, 0.4, 1),
            $f('Arroz integral cocido', 'Cereal', 100, 'g', 112, 2.6, 23.0, 0.9, 1.8, 5),
            $f('Avena en hojuelas cruda', 'Cereal', 30, 'g', 117, 4.0, 19.7, 2.1, 3.2, 1, ['avena']),
            $f('Bolillo / pan blanco', 'Cereal', 50, 'g', 137, 4.6, 25.2, 1.5, 1.2, 230, ['bolillo']),
            $f('Cereal de salvado', 'Cereal', 30, 'g', 73, 4.0, 23.0, 0.6, 7.5, 220),
            $f('Elote desgranado cocido', 'Cereal', 100, 'g', 96, 3.4, 21.0, 1.5, 2.4, 1),
            $f('Fideo cocido', 'Cereal', 100, 'g', 158, 5.8, 30.9, 0.9, 1.8, 1),
            $f('Galleta María', 'Cereal', 20, 'g', 84, 1.5, 17.2, 1.2, 0.4, 53),
            $f('Galleta salada tipo salma', 'Cereal', 25, 'g', 110, 2.3, 18.6, 2.9, 0.6, 220, ['galleta salma']),
            $f('Pan integral', 'Cereal', 30, 'g', 75, 3.7, 12.5, 1.0, 2.0, 152),
            $f('Pasta integral cocida', 'Cereal', 100, 'g', 124, 5.3, 25.1, 1.4, 3.2, 4),
            $f('Pasta blanca cocida', 'Cereal', 100, 'g', 158, 5.8, 30.9, 0.9, 1.8, 1),
            $f('Papa cocida', 'Cereal', 100, 'g', 87, 1.9, 20.1, 0.1, 1.8, 6),
            $f('Tortilla de maíz', 'Cereal', 30, 'g', 65, 1.5, 13.6, 0.7, 1.4, 11),
            $f('Tortilla de harina', 'Cereal', 35, 'g', 105, 2.8, 17.8, 2.3, 1.1, 195),
            $f('Tortitas de arroz', 'Cereal', 10, 'g', 39, 0.8, 8.2, 0.3, 0.4, 29),
            $f('Tostadas horneadas', 'Cereal', 20, 'g', 88, 1.9, 17.0, 1.2, 1.8, 3),
            $f('Totopos horneados', 'Cereal', 30, 'g', 130, 2.0, 18.0, 6.0, 1.6, 110),

            // ─── LEGUMINOSAS ───
            $f('Frijol bayo cocido', 'Leguminosa', 100, 'g', 127, 9.0, 22.8, 0.5, 7.4, 1),
            $f('Frijol negro cocido', 'Leguminosa', 100, 'g', 132, 8.9, 23.7, 0.5, 8.7, 2),
            $f('Frijol pinto cocido', 'Leguminosa', 100, 'g', 143, 9.0, 26.2, 0.6, 9.0, 1),
            $f('Garbanzo cocido', 'Leguminosa', 100, 'g', 164, 8.9, 27.4, 2.6, 7.6, 7),
            $f('Lenteja cocida', 'Leguminosa', 100, 'g', 116, 9.0, 20.1, 0.4, 7.9, 2),
            $f('Soya en grano cocida', 'Leguminosa', 100, 'g', 173, 16.6, 9.9, 9.0, 6.0, 1),

            // ─── ORIGEN ANIMAL — BAJO/MODERADO/ALTO APORTE DE GRASA ───
            $f('Atún en agua escurrido', 'Proteína', 100, 'g', 116, 25.5, 0.0, 1.0, 0, 320, ['atún']),
            $f('Bistec de res sin grasa', 'Proteína', 100, 'g', 158, 26.0, 0.0, 5.6, 0, 67),
            $f('Carne molida 80/20 cocida', 'Proteína', 100, 'g', 254, 25.8, 0.0, 16.0, 0, 75),
            $f('Carne molida magra cocida', 'Proteína', 100, 'g', 195, 27.4, 0.0, 8.8, 0, 72),
            $f('Chuleta de cerdo magra', 'Proteína', 100, 'g', 198, 28.0, 0.0, 9.0, 0, 65),
            $f('Filete de pescado blanco', 'Proteína', 100, 'g', 96, 20.4, 0.0, 1.2, 0, 80),
            $f('Huevo entero', 'Proteína', 50, 'g', 70, 6.0, 0.4, 5.0, 0, 70, ['huevo']),
            $f('Huevo clara', 'Proteína', 30, 'g', 15, 3.5, 0.2, 0.1, 0, 50, ['clara de huevo']),
            $f('Jamón de pavo', 'Proteína', 30, 'g', 32, 5.4, 0.8, 0.9, 0, 360),
            $f('Pechuga de pollo sin piel', 'Proteína', 100, 'g', 165, 31.0, 0.0, 3.6, 0, 74, ['pollo']),
            $f('Pierna de pollo sin piel', 'Proteína', 100, 'g', 172, 28.3, 0.0, 5.7, 0, 86),
            $f('Salmón fresco', 'Proteína', 100, 'g', 208, 20.4, 0.0, 13.4, 0, 59),
            $f('Sardina en agua', 'Proteína', 100, 'g', 208, 24.6, 0.0, 11.5, 0, 307),

            // ─── LÁCTEOS ───
            $f('Leche descremada', 'Lácteo', 240, 'ml', 83, 8.3, 12.2, 0.2, 0, 103),
            $f('Leche semidescremada (2%)', 'Lácteo', 240, 'ml', 122, 8.1, 11.7, 4.8, 0, 100),
            $f('Leche entera', 'Lácteo', 240, 'ml', 149, 7.7, 11.7, 8.0, 0, 105),
            $f('Leche vegetal almendra sin azúcar', 'Lácteo', 240, 'ml', 30, 1.0, 1.0, 2.5, 0, 180, ['leche de almendra']),
            $f('Leche de soya sin azúcar', 'Lácteo', 240, 'ml', 80, 7.0, 4.0, 4.0, 1.0, 90),
            $f('Queso oaxaca', 'Lácteo', 30, 'g', 89, 7.0, 0.7, 6.5, 0, 200),
            $f('Queso oaxaca light', 'Lácteo', 30, 'g', 70, 8.5, 1.0, 3.5, 0, 200),
            $f('Queso panela', 'Lácteo', 40, 'g', 99, 7.0, 1.7, 7.0, 0, 187),
            $f('Queso fresco', 'Lácteo', 30, 'g', 88, 5.5, 1.2, 6.5, 0, 320),
            $f('Yogurt natural sin azúcar', 'Lácteo', 200, 'g', 122, 7.0, 9.4, 6.4, 0, 92),
            $f('Yogurt griego natural', 'Lácteo', 170, 'g', 100, 17.0, 6.0, 0.7, 0, 61),

            // ─── GRASAS SIN PROTEÍNA ───
            $f('Aceite de oliva', 'Grasa', 5, 'ml', 40, 0, 0, 4.5, 0, 0),
            $f('Aceite de aguacate', 'Grasa', 5, 'ml', 40, 0, 0, 4.5, 0, 0),
            $f('Aceite de canola', 'Grasa', 5, 'ml', 40, 0, 0, 4.5, 0, 0),
            $f('Aceite en spray', 'Grasa', 1, 'ml', 1, 0, 0, 0.1, 0, 0),
            $f('Crema de leche', 'Grasa', 15, 'g', 51, 0.4, 0.5, 5.4, 0, 6, ['crema']),
            $f('Guacamole', 'Grasa', 30, 'g', 50, 0.6, 2.6, 4.5, 2.0, 100),
            $f('Mantequilla', 'Grasa', 5, 'g', 36, 0, 0, 4.1, 0, 30),
            $f('Mayonesa light', 'Grasa', 10, 'g', 35, 0.1, 0.6, 3.5, 0, 90),
            $f('Vinagreta casera', 'Grasa', 15, 'ml', 60, 0, 0.5, 6.5, 0, 5),

            // ─── GRASAS CON PROTEÍNA / OLEAGINOSAS ───
            $f('Almendra natural', 'Grasa', 14, 'g', 81, 3.0, 3.0, 7.0, 1.7, 0),
            $f('Cacahuate natural', 'Grasa', 14, 'g', 79, 3.6, 2.3, 6.9, 1.2, 2, ['maní']),
            $f('Crema de cacahuate natural', 'Grasa', 15, 'g', 94, 4.0, 3.0, 8.0, 1.3, 75),
            $f('Nuez de Castilla', 'Grasa', 14, 'g', 91, 2.1, 1.9, 9.1, 0.9, 0),
            $f('Pistache', 'Grasa', 14, 'g', 78, 2.8, 3.8, 6.3, 1.4, 0),
            $f('Semilla de chía', 'Grasa', 12, 'g', 59, 2.0, 5.0, 3.7, 4.1, 2),
            $f('Semilla de calabaza tostada', 'Grasa', 14, 'g', 76, 4.1, 2.0, 6.4, 0.8, 8),
            $f('Semilla de girasol', 'Grasa', 14, 'g', 82, 2.9, 2.8, 7.2, 1.2, 1),

            // ─── AZÚCARES ───
            $f('Azúcar blanca', 'Azúcar', 5, 'g', 20, 0, 5.0, 0, 0, 0),
            $f('Miel de abeja', 'Azúcar', 7, 'g', 22, 0, 6.0, 0, 0, 0),
            $f('Mermelada light', 'Azúcar', 15, 'g', 30, 0, 7.5, 0, 0, 0),
            $f('Chocolate amargo 70%', 'Azúcar', 20, 'g', 120, 1.6, 9.0, 8.6, 2.3, 4),
            $f('Galleta de avena con chispas', 'Azúcar', 20, 'g', 92, 1.2, 13.0, 4.0, 0.8, 60),

            // ─── LIBRES DE ENERGÍA (CONDIMENTOS) ───
            $f('Ajo crudo', 'Condimento', 5, 'g', 7, 0.3, 1.7, 0, 0.1, 1),
            $f('Albahaca fresca', 'Condimento', 5, 'g', 1, 0.2, 0.1, 0, 0.1, 0),
            $f('Canela en polvo', 'Condimento', 2, 'g', 5, 0.1, 1.6, 0, 1.1, 0),
            $f('Comino molido', 'Condimento', 2, 'g', 8, 0.4, 0.9, 0.4, 0.2, 4),
            $f('Jengibre fresco rallado', 'Condimento', 5, 'g', 4, 0.1, 0.9, 0, 0.1, 1),
            $f('Jugo de limón', 'Condimento', 15, 'ml', 4, 0.1, 1.3, 0, 0.1, 1),
            $f('Mostaza Dijon', 'Condimento', 5, 'g', 5, 0.4, 0.3, 0.3, 0.1, 170),
            $f('Orégano seco', 'Condimento', 2, 'g', 5, 0.2, 1.4, 0.2, 0.8, 0),
            $f('Pimienta negra molida', 'Condimento', 1, 'g', 3, 0.1, 0.6, 0, 0.3, 0),
            $f('Sal', 'Condimento', 1, 'g', 0, 0, 0, 0, 0, 388),
            $f('Salsa Maggi', 'Condimento', 5, 'ml', 5, 0.4, 0.9, 0, 0, 480),
            $f('Salsa de soya baja en sodio', 'Condimento', 5, 'ml', 4, 0.6, 0.5, 0, 0, 300),
            $f('Salsa Tabasco', 'Condimento', 5, 'ml', 1, 0.1, 0.1, 0, 0, 95),
            $f('Sriracha', 'Condimento', 5, 'g', 5, 0.1, 1.0, 0, 0.1, 70),
            $f('Vinagre balsámico', 'Condimento', 15, 'ml', 14, 0.1, 2.7, 0, 0, 4),

            // ─── BEBIDAS ───
            $f('Agua mineral sin azúcar', 'Bebida', 240, 'ml', 0, 0, 0, 0, 0, 12),
            $f('Café americano sin azúcar', 'Bebida', 240, 'ml', 2, 0.3, 0, 0, 0, 5),
            $f('Té verde sin azúcar', 'Bebida', 240, 'ml', 2, 0.5, 0.5, 0, 0, 2),
            $f('Té de manzanilla', 'Bebida', 240, 'ml', 1, 0, 0.2, 0, 0, 2),
        ];
    }
}
