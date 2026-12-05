<?php

namespace Database\Seeders;

use App\Models\Medication;
use Illuminate\Database\Seeder;

class MedicationsSeeder extends Seeder
{
    /**
     * Seed basic medications for testing
     */
    public function run(): void
    {
        $this->command->info('Seeding basic medications...');

        // Get first organization ID (for testing)
        $orgId = \App\Models\Organization::first()->id ?? 1;

        $medications = [
            // Analgésicos
            ['name' => 'Paracetamol', 'generic_name' => 'Paracetamol', 'presentation' => 'Tabletas', 'concentration' => '500mg', 'notes' => 'Tomar cada 6-8 horas'],
            ['name' => 'Ibuprofeno', 'generic_name' => 'Ibuprofeno', 'presentation' => 'Tabletas', 'concentration' => '400mg', 'notes' => 'Tomar cada 6-8 horas'],
            ['name' => 'Naproxeno', 'generic_name' => 'Naproxeno sódico', 'presentation' => 'Tabletas', 'concentration' => '250mg', 'notes' => 'Tomar 250-500mg cada 12 horas'],
            ['name' => 'Ketorolaco', 'generic_name' => 'Ketorolaco trometamina', 'presentation' => 'Tabletas', 'concentration' => '10mg', 'notes' => 'Tomar cada 6-8 horas'],

            // Antibióticos
            ['name' => 'Amoxicilina', 'generic_name' => 'Amoxicilina', 'presentation' => 'Cápsulas', 'concentration' => '500mg', 'notes' => 'Tomar cada 8 horas'],
            ['name' => 'Azitromicina', 'generic_name' => 'Azitromicina', 'presentation' => 'Tabletas', 'concentration' => '500mg', 'notes' => 'Tomar cada 24 horas'],
            ['name' => 'Ciprofloxacino', 'generic_name' => 'Ciprofloxacino', 'presentation' => 'Tabletas', 'concentration' => '500mg', 'notes' => 'Tomar cada 12 horas'],
            ['name' => 'Cefalexina', 'generic_name' => 'Cefalexina', 'presentation' => 'Cápsulas', 'concentration' => '500mg', 'notes' => 'Tomar cada 6 horas'],

            // Antiinflamatorios
            ['name' => 'Diclofenaco', 'generic_name' => 'Diclofenaco sódico', 'presentation' => 'Tabletas', 'concentration' => '50mg', 'notes' => 'Tomar cada 8 horas'],
            ['name' => 'Meloxicam', 'generic_name' => 'Meloxicam', 'presentation' => 'Tabletas', 'concentration' => '15mg', 'notes' => 'Tomar cada 24 horas'],

            // Antihistamínicos
            ['name' => 'Loratadina', 'generic_name' => 'Loratadina', 'presentation' => 'Tabletas', 'concentration' => '10mg', 'notes' => 'Tomar cada 24 horas'],
            ['name' => 'Cetirizina', 'generic_name' => 'Cetirizina', 'presentation' => 'Tabletas', 'concentration' => '10mg', 'notes' => 'Tomar cada 24 horas'],
            ['name' => 'Desloratadina', 'generic_name' => 'Desloratadina', 'presentation' => 'Tabletas', 'concentration' => '5mg', 'notes' => 'Tomar cada 24 horas'],

            // Antihipertensivos
            ['name' => 'Losartán', 'generic_name' => 'Losartán potásico', 'presentation' => 'Tabletas', 'concentration' => '50mg', 'notes' => 'Tomar 50-100mg cada 24 horas'],
            ['name' => 'Enalapril', 'generic_name' => 'Enalapril maleato', 'presentation' => 'Tabletas', 'concentration' => '10mg', 'notes' => 'Tomar 10-20mg cada 24 horas'],
            ['name' => 'Amlodipino', 'generic_name' => 'Amlodipino besilato', 'presentation' => 'Tabletas', 'concentration' => '5mg', 'notes' => 'Tomar 5-10mg cada 24 horas'],

            // Antidiabéticos
            ['name' => 'Metformina', 'generic_name' => 'Metformina clorhidrato', 'presentation' => 'Tabletas', 'concentration' => '850mg', 'notes' => 'Tomar cada 12 horas'],
            ['name' => 'Glibenclamida', 'generic_name' => 'Glibenclamida', 'presentation' => 'Tabletas', 'concentration' => '5mg', 'notes' => 'Tomar cada 24 horas'],

            // Antiácidos y gastroprotectores
            ['name' => 'Omeprazol', 'generic_name' => 'Omeprazol', 'presentation' => 'Cápsulas', 'concentration' => '20mg', 'notes' => 'Tomar cada 24 horas'],
            ['name' => 'Ranitidina', 'generic_name' => 'Ranitidina', 'presentation' => 'Tabletas', 'concentration' => '150mg', 'notes' => 'Tomar cada 12 horas'],
            ['name' => 'Pantoprazol', 'generic_name' => 'Pantoprazol', 'presentation' => 'Tabletas', 'concentration' => '40mg', 'notes' => 'Tomar cada 24 horas'],

            // Broncodilatadores
            ['name' => 'Salbutamol', 'generic_name' => 'Salbutamol', 'presentation' => 'Inhalador', 'concentration' => '100mcg', 'notes' => '2 inhalaciones cada 6 horas'],
            ['name' => 'Montelukast', 'generic_name' => 'Montelukast sódico', 'presentation' => 'Tabletas', 'concentration' => '10mg', 'notes' => 'Tomar cada 24 horas'],

            // Vitaminas y suplementos
            ['name' => 'Ácido Fólico', 'generic_name' => 'Ácido fólico', 'presentation' => 'Tabletas', 'concentration' => '5mg', 'notes' => 'Tomar cada 24 horas'],
            ['name' => 'Complejo B', 'generic_name' => 'Vitaminas del complejo B', 'presentation' => 'Tabletas', 'concentration' => 'Multivitamínico', 'notes' => '1 tableta cada 24 horas'],
            ['name' => 'Vitamina D3', 'generic_name' => 'Colecalciferol', 'presentation' => 'Cápsulas', 'concentration' => '2000 UI', 'notes' => 'Tomar cada 24 horas'],

            // Anticoagulantes
            ['name' => 'Ácido Acetilsalicílico', 'generic_name' => 'Ácido acetilsalicílico', 'presentation' => 'Tabletas', 'concentration' => '100mg', 'notes' => 'Tomar cada 24 horas'],
            ['name' => 'Clopidogrel', 'generic_name' => 'Clopidogrel', 'presentation' => 'Tabletas', 'concentration' => '75mg', 'notes' => 'Tomar cada 24 horas'],

            // Antidepresivos/Ansiolíticos
            ['name' => 'Sertralina', 'generic_name' => 'Sertralina', 'presentation' => 'Tabletas', 'concentration' => '50mg', 'notes' => 'Tomar 50-100mg cada 24 horas'],
            ['name' => 'Alprazolam', 'generic_name' => 'Alprazolam', 'presentation' => 'Tabletas', 'concentration' => '0.5mg', 'notes' => 'Tomar cada 8-12 horas'],

            // Corticosteroides
            ['name' => 'Prednisona', 'generic_name' => 'Prednisona', 'presentation' => 'Tabletas', 'concentration' => '5mg', 'notes' => 'Tomar 5-60mg cada 24 horas según indicación'],
            ['name' => 'Dexametasona', 'generic_name' => 'Dexametasona', 'presentation' => 'Tabletas', 'concentration' => '0.5mg', 'notes' => 'Tomar 0.5-9mg cada 24 horas según indicación'],
        ];

        foreach ($medications as $medication) {
            Medication::create([
                'organization_id' => $orgId,
                ...$medication,
            ]);
        }

        $this->command->info('✅ '.count($medications).' medications seeded successfully!');
    }
}
