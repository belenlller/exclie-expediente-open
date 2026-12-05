<?php

namespace Database\Seeders;

use App\Models\MedicalService;
use App\Models\User;
use Illuminate\Database\Seeder;

class MedicalServiceSeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        $user = User::first();

        if (! $user) {
            $this->command->warn('No hay usuarios en la base de datos. Ejecuta primero: php artisan db:seed');

            return;
        }

        $services = [
            // Servicios
            ['name' => 'Consulta General', 'type' => 'service', 'price' => 500.00, 'code' => 'CONS-001'],
            ['name' => 'Consulta de Seguimiento', 'type' => 'service', 'price' => 350.00, 'code' => 'CONS-002'],
            ['name' => 'Consulta de Urgencia', 'type' => 'service', 'price' => 800.00, 'code' => 'CONS-003'],
            ['name' => 'Electrocardiograma', 'type' => 'service', 'price' => 300.00, 'code' => 'ECG-001'],
            ['name' => 'Inyección Intramuscular', 'type' => 'service', 'price' => 100.00, 'code' => 'INY-001'],
            ['name' => 'Inyección Intravenosa', 'type' => 'service', 'price' => 150.00, 'code' => 'INY-002'],
            ['name' => 'Curación Simple', 'type' => 'service', 'price' => 150.00, 'code' => 'CUR-001'],
            ['name' => 'Curación Compleja', 'type' => 'service', 'price' => 300.00, 'code' => 'CUR-002'],
            ['name' => 'Toma de Presión Arterial', 'type' => 'service', 'price' => 50.00, 'code' => 'MED-001'],
            ['name' => 'Toma de Glucosa', 'type' => 'service', 'price' => 75.00, 'code' => 'MED-002'],

            // Productos
            ['name' => 'Vendaje Elástico', 'type' => 'product', 'price' => 50.00, 'code' => 'VEND-001'],
            ['name' => 'Gasas Estériles (paquete)', 'type' => 'product', 'price' => 30.00, 'code' => 'GAS-001'],
            ['name' => 'Alcohol 70% (250ml)', 'type' => 'product', 'price' => 25.00, 'code' => 'ALC-001'],
            ['name' => 'Guantes Desechables (caja)', 'type' => 'product', 'price' => 120.00, 'code' => 'GUA-001'],
            ['name' => 'Jeringa 5ml', 'type' => 'product', 'price' => 10.00, 'code' => 'JER-001'],
            ['name' => 'Jeringa 10ml', 'type' => 'product', 'price' => 15.00, 'code' => 'JER-002'],
            ['name' => 'Termómetro Digital', 'type' => 'product', 'price' => 150.00, 'code' => 'TERM-001'],
            ['name' => 'Cubrebocas (caja 50 pzas)', 'type' => 'product', 'price' => 200.00, 'code' => 'CUBRE-001'],
        ];

        foreach ($services as $service) {
            MedicalService::create([
                ...$service,
                'user_id' => $user->id,
            ]);
        }

        $this->command->info('✓ Servicios de ejemplo creados exitosamente');
        $this->command->info('  Total: '.count($services).' servicios/productos');
    }
}
