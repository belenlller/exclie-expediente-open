<?php

namespace Database\Seeders;

use App\Models\PrescriptionTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

class DefaultTemplatesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Creates default prescription templates for doctors who don't have any.
     */
    public function run(): void
    {
        $users = User::role(['Médico', 'Super Admin'])->get();

        foreach ($users as $user) {
            self::createForUser($user->id);
        }

        $this->command->info('Default templates created for all doctors.');
    }

    /**
     * Create default templates for a specific user (if they don't have any).
     * Each template is created independently so a failure in one does not
     * prevent the others from being created.
     */
    public static function createForUser(int $userId): void
    {
        if (PrescriptionTemplate::where('user_id', $userId)->exists()) {
            return;
        }

        $templates = self::getDefaultTemplates($userId);

        foreach ($templates as $templateData) {
            try {
                PrescriptionTemplate::create($templateData);
            } catch (\Throwable $e) {
                Log::warning('No se pudo crear plantilla default', [
                    'user_id' => $userId,
                    'template_name' => $templateData['name'] ?? 'unknown',
                    'template_type' => $templateData['type'] ?? 'unknown',
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Get the array of default template definitions.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function getDefaultTemplates(int $userId): array
    {
        return [
            // 1. Receta Médica
            [
                'user_id' => $userId,
                'name' => 'Receta Médica Estándar',
                'type' => 'prescription',
                'is_active' => true,
                'layout_data' => [
                    'doctor_logo' => [
                        'x' => 30, 'y' => 20,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 120, 'height' => 80,
                    ],
                    'doctor_name' => [
                        'x' => 200, 'y' => 25,
                        'fontSize' => 16, 'fontWeight' => 'bold', 'color' => '#00695C',
                        'width' => 380, 'height' => 30,
                    ],
                    'doctor_specialty' => [
                        'x' => 200, 'y' => 55,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#444444',
                        'width' => 380, 'height' => 25,
                    ],
                    'doctor_license' => [
                        'x' => 200, 'y' => 78,
                        'fontSize' => 10, 'fontWeight' => 'normal', 'color' => '#666666',
                        'width' => 380, 'height' => 25,
                    ],
                    'doctor_university' => [
                        'x' => 200, 'y' => 98,
                        'fontSize' => 10, 'fontWeight' => 'normal', 'color' => '#666666',
                        'width' => 380, 'height' => 25,
                    ],
                    'current_date' => [
                        'x' => 420, 'y' => 135,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 160, 'height' => 25,
                    ],
                    'patient_name' => [
                        'x' => 30, 'y' => 160,
                        'fontSize' => 13, 'fontWeight' => 'bold', 'color' => '#000000',
                        'width' => 350, 'height' => 28,
                    ],
                    'patient_age' => [
                        'x' => 400, 'y' => 160,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 80, 'height' => 25,
                    ],
                    'patient_sex' => [
                        'x' => 490, 'y' => 160,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 90, 'height' => 25,
                    ],
                    'diagnosis' => [
                        'x' => 30, 'y' => 200,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 550, 'height' => 60,
                    ],
                    'prescriptions' => [
                        'x' => 30, 'y' => 275,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 550, 'height' => 380,
                    ],
                    'doctor_signature' => [
                        'x' => 200, 'y' => 680,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 200, 'height' => 80,
                    ],
                ],
            ],
            // 2. Orden de Estudios
            [
                'user_id' => $userId,
                'name' => 'Orden de Estudios',
                'type' => 'study_order',
                'is_active' => true,
                'layout_data' => [
                    'doctor_logo' => [
                        'x' => 30, 'y' => 20,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 120, 'height' => 80,
                    ],
                    'doctor_name' => [
                        'x' => 200, 'y' => 25,
                        'fontSize' => 16, 'fontWeight' => 'bold', 'color' => '#00695C',
                        'width' => 380, 'height' => 30,
                    ],
                    'doctor_specialty' => [
                        'x' => 200, 'y' => 55,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#444444',
                        'width' => 380, 'height' => 25,
                    ],
                    'doctor_license' => [
                        'x' => 200, 'y' => 78,
                        'fontSize' => 10, 'fontWeight' => 'normal', 'color' => '#666666',
                        'width' => 380, 'height' => 25,
                    ],
                    'current_date' => [
                        'x' => 420, 'y' => 130,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 160, 'height' => 25,
                    ],
                    'patient_name' => [
                        'x' => 30, 'y' => 155,
                        'fontSize' => 13, 'fontWeight' => 'bold', 'color' => '#000000',
                        'width' => 350, 'height' => 28,
                    ],
                    'patient_age' => [
                        'x' => 400, 'y' => 155,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 80, 'height' => 25,
                    ],
                    'patient_sex' => [
                        'x' => 490, 'y' => 155,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 90, 'height' => 25,
                    ],
                    'diagnosis' => [
                        'x' => 30, 'y' => 200,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 550, 'height' => 60,
                    ],
                    'studies_list' => [
                        'x' => 30, 'y' => 275,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 550, 'height' => 350,
                    ],
                    'doctor_signature' => [
                        'x' => 200, 'y' => 680,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 200, 'height' => 80,
                    ],
                    'consultation_folio' => [
                        'x' => 30, 'y' => 130,
                        'fontSize' => 10, 'fontWeight' => 'normal', 'color' => '#666666',
                        'width' => 160, 'height' => 25,
                    ],
                ],
            ],
            // 3. Recibo de Honorarios
            [
                'user_id' => $userId,
                'name' => 'Recibo de Honorarios',
                'type' => 'receipt',
                'is_active' => true,
                'layout_data' => [
                    'doctor_logo' => [
                        'x' => 30, 'y' => 20,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 120, 'height' => 80,
                    ],
                    'doctor_name' => [
                        'x' => 200, 'y' => 25,
                        'fontSize' => 16, 'fontWeight' => 'bold', 'color' => '#00695C',
                        'width' => 380, 'height' => 30,
                    ],
                    'doctor_specialty' => [
                        'x' => 200, 'y' => 55,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#444444',
                        'width' => 380, 'height' => 25,
                    ],
                    'doctor_license' => [
                        'x' => 200, 'y' => 78,
                        'fontSize' => 10, 'fontWeight' => 'normal', 'color' => '#666666',
                        'width' => 380, 'height' => 25,
                    ],
                    'current_date' => [
                        'x' => 420, 'y' => 130,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#333333',
                        'width' => 160, 'height' => 25,
                    ],
                    'consultation_folio' => [
                        'x' => 30, 'y' => 130,
                        'fontSize' => 10, 'fontWeight' => 'normal', 'color' => '#666666',
                        'width' => 160, 'height' => 25,
                    ],
                    'patient_name' => [
                        'x' => 30, 'y' => 160,
                        'fontSize' => 13, 'fontWeight' => 'bold', 'color' => '#000000',
                        'width' => 350, 'height' => 28,
                    ],
                    'service_description' => [
                        'x' => 30, 'y' => 210,
                        'fontSize' => 11, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 550, 'height' => 300,
                    ],
                    'total_amount' => [
                        'x' => 350, 'y' => 530,
                        'fontSize' => 18, 'fontWeight' => 'bold', 'color' => '#00695C',
                        'width' => 230, 'height' => 40,
                    ],
                    'tax_info' => [
                        'x' => 30, 'y' => 590,
                        'fontSize' => 9, 'fontWeight' => 'normal', 'color' => '#666666',
                        'width' => 550, 'height' => 60,
                    ],
                    'doctor_signature' => [
                        'x' => 200, 'y' => 680,
                        'fontSize' => 12, 'fontWeight' => 'normal', 'color' => '#000000',
                        'width' => 200, 'height' => 80,
                    ],
                ],
            ],
        ];
    }
}
