<?php

namespace Database\Seeders;

use App\Models\VaccineCatalog;
use Illuminate\Database\Seeder;

class VaccineCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('Seeding official vaccine catalog...');

        $vaccines = [
            ['name' => 'BCG', 'code' => 'BCG', 'description' => 'Bacillus Calmette-Guérin — tuberculosis'],
            ['name' => 'Hepatitis B', 'code' => 'HepB', 'description' => 'Vacuna contra Hepatitis B'],
            ['name' => 'Pentavalente (DPT+HB+Hib)', 'code' => 'PENTA', 'description' => 'Difteria, Tos ferina, Tétanos, Hepatitis B, Haemophilus influenzae tipo b'],
            ['name' => 'DPT (Difteria, Tos ferina, Tétanos)', 'code' => 'DPT', 'description' => 'Difteria, Pertussis, Tétanos'],
            ['name' => 'Polio (Sabin/Salk)', 'code' => 'IPV', 'description' => 'Vacuna inactivada contra Poliomielitis'],
            ['name' => 'Rotavirus', 'code' => 'RV', 'description' => 'Vacuna contra Rotavirus'],
            ['name' => 'Neumocócica Conjugada', 'code' => 'PCV13', 'description' => 'Vacuna conjugada 13-valente contra neumococo'],
            ['name' => 'Neumocócica Polisacárida', 'code' => 'PPSV23', 'description' => 'Vacuna polisacárida 23-valente contra neumococo'],
            ['name' => 'Influenza', 'code' => 'INF', 'description' => 'Vacuna contra Influenza estacional'],
            ['name' => 'SRP (Sarampión, Rubéola, Parotiditis)', 'code' => 'SRP', 'description' => 'Triple viral: Sarampión, Rubéola, Parotiditis'],
            ['name' => 'SR (Sarampión, Rubéola)', 'code' => 'SR', 'description' => 'Doble viral: Sarampión, Rubéola'],
            ['name' => 'Varicela', 'code' => 'VAR', 'description' => 'Vacuna contra Varicela'],
            ['name' => 'Hepatitis A', 'code' => 'HepA', 'description' => 'Vacuna contra Hepatitis A'],
            ['name' => 'VPH (Virus del Papiloma Humano)', 'code' => 'VPH', 'description' => 'Vacuna contra Virus del Papiloma Humano'],
            ['name' => 'COVID-19 (Pfizer-BioNTech)', 'code' => 'COVID-PFZ', 'manufacturer' => 'Pfizer-BioNTech', 'description' => 'Vacuna mRNA contra SARS-CoV-2'],
            ['name' => 'COVID-19 (AstraZeneca)', 'code' => 'COVID-AZ', 'manufacturer' => 'AstraZeneca', 'description' => 'Vacuna vector viral contra SARS-CoV-2'],
            ['name' => 'COVID-19 (Moderna)', 'code' => 'COVID-MOD', 'manufacturer' => 'Moderna', 'description' => 'Vacuna mRNA contra SARS-CoV-2'],
            ['name' => 'COVID-19', 'code' => 'COVID', 'description' => 'Vacuna contra SARS-CoV-2 (genérica)'],
            ['name' => 'Td (Tétanos y Difteria)', 'code' => 'Td', 'description' => 'Toxoide tetánico y diftérico para adultos'],
            ['name' => 'Tdap (Tétanos, Difteria, Pertussis)', 'code' => 'Tdap', 'description' => 'Tétanos, Difteria y Pertussis acelular para adultos'],
            ['name' => 'Meningocócica', 'code' => 'MCV4', 'description' => 'Vacuna conjugada meningocócica cuadrivalente'],
            ['name' => 'Fiebre Amarilla', 'code' => 'FA', 'description' => 'Vacuna contra Fiebre Amarilla'],
            ['name' => 'Rabia', 'code' => 'RAB', 'description' => 'Vacuna contra Rabia'],
            ['name' => 'Fiebre Tifoidea', 'code' => 'TIF', 'description' => 'Vacuna contra Salmonella typhi'],
            ['name' => 'Herpes Zóster', 'code' => 'HZ', 'description' => 'Vacuna contra Herpes Zóster (culebrilla)'],
            ['name' => 'Dengue', 'code' => 'DEN', 'description' => 'Vacuna contra Dengue'],
        ];

        foreach ($vaccines as $vaccine) {
            VaccineCatalog::firstOrCreate(
                ['code' => $vaccine['code']],
                array_merge($vaccine, [
                    'is_custom' => false,
                    'created_by_user_id' => null,
                    'organization_id' => null,
                ])
            );
        }

        $this->command->info('Vaccine catalog seeded with ' . count($vaccines) . ' official vaccines.');
    }
}
