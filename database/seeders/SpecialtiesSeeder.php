<?php

namespace Database\Seeders;

use App\Models\Specialty;
use Illuminate\Database\Seeder;

class SpecialtiesSeeder extends Seeder
{
    public function run(): void
    {
        $specialties = [
            ['code' => 'gyn',                 'name' => 'Ginecología',                       'has_visual_module' => false, 'sort_order' => 1],
            ['code' => 'ob',                  'name' => 'Obstetricia',                       'has_visual_module' => true,  'sort_order' => 2],
            ['code' => 'peds',                'name' => 'Pediatría',                         'has_visual_module' => true,  'sort_order' => 3],
            ['code' => 'im_cardio',           'name' => 'Medicina Interna / Cardiología',    'has_visual_module' => false, 'sort_order' => 4],
            ['code' => 'trauma_ortho',        'name' => 'Traumatología / Ortopedia',         'has_visual_module' => true,  'sort_order' => 5],
            ['code' => 'gastro',              'name' => 'Gastroenterología',                 'has_visual_module' => false, 'sort_order' => 6],
            ['code' => 'derm',                'name' => 'Dermatología',                      'has_visual_module' => true,  'sort_order' => 7],
            ['code' => 'ent',                 'name' => 'Otorrinolaringología',              'has_visual_module' => true,  'sort_order' => 8],
            ['code' => 'oph',                 'name' => 'Oftalmología',                      'has_visual_module' => true,  'sort_order' => 9],
            ['code' => 'odont',               'name' => 'Odontología',                       'has_visual_module' => false, 'sort_order' => 10],
            ['code' => 'psych',               'name' => 'Psiquiatría',                       'has_visual_module' => false, 'sort_order' => 11],
            ['code' => 'uro',                 'name' => 'Urología',                          'has_visual_module' => false, 'sort_order' => 12],
            ['code' => 'nutrition_bariatric', 'name' => 'Nutrición / Bariatría',             'has_visual_module' => true,  'sort_order' => 13],
            ['code' => 'plastic_surgery',     'name' => 'Cirugía Plástica',                  'has_visual_module' => true,  'sort_order' => 14],
            ['code' => 'neurology',           'name' => 'Neurología',                        'has_visual_module' => true,  'sort_order' => 15],
            // Cuestionarios clínicos (psicología) — el form reemplaza los campos médicos
            ['code' => 'questionnaires',      'name' => 'Cuestionarios clínicos',            'has_visual_module' => false, 'sort_order' => 16],
            // Legacy — backward-compat (no eliminar, consultas existentes lo referencian)
            ['code' => 'gyn_ob',              'name' => 'Ginecología / Obstetricia (legacy)', 'has_visual_module' => true,  'sort_order' => 99],
        ];

        foreach ($specialties as $data) {
            Specialty::updateOrCreate(
                ['code' => $data['code']],
                array_merge($data, ['is_enabled_default' => true])
            );
        }

        $this->command->info('✅ 16 especialidades insertadas/actualizadas (gyn + ob nuevas, gyn_ob legacy).');
    }
}
