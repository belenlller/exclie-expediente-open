<?php

namespace App\Console\Commands;

use App\Models\Patient;
use App\Domain\Clinical\Services\GoogleHealthcareService;
use Illuminate\Console\Command;

class SeedHealthcareData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'healthcare:seed {--patient-id=1}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Seed Google Healthcare API with test patient data';

    private GoogleHealthcareService $healthcareService;

    /**
     * Create a new command instance.
     */
    public function __construct(GoogleHealthcareService $healthcareService)
    {
        parent::__construct();
        $this->healthcareService = $healthcareService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('🏥 Iniciando seed de Google Healthcare API...');
        $this->newLine();

        // Verificar configuración
        if (! GoogleHealthcareService::isConfigured()) {
            $this->error('❌ Google Healthcare API no está configurada');
            $this->info('💡 Verifica las variables de entorno en .env');

            return Command::FAILURE;
        }

        // Obtener ID del paciente
        $patientId = $this->option('patient-id');

        // Buscar paciente en base de datos local
        $patient = Patient::find($patientId);

        if (! $patient) {
            $this->error("❌ Paciente con ID {$patientId} no encontrado en base de datos local");
            $this->info('💡 Creando paciente de prueba...');

            // Crear paciente de prueba
            $patient = Patient::create([
                'first_name' => 'Juan',
                'last_name' => 'Pérez Test',
                'birth_date' => '1985-05-15',
                'gender' => 'Masculino',
                'phone' => '555-0123',
                'email' => 'juan.perez.test@example.com',
                'address' => 'Calle Prueba 123',
                'city' => 'Ciudad de México',
                'state' => 'CDMX',
                'postal_code' => '01000',
            ]);

            $this->info("✅ Paciente creado localmente con ID: {$patient->id}");
            $this->newLine();
        }

        $this->info("📋 Paciente: {$patient->full_name}");
        $this->info("📅 Fecha de nacimiento: {$patient->birth_date}");
        $this->info("👤 Género: {$patient->gender}");
        $this->newLine();

        // Sincronizar con FHIR
        $this->info('🔄 Sincronizando con FHIR Store...');

        try {
            $result = $this->healthcareService->syncPatientToFhir($patient);

            if ($result['success']) {
                $this->info('✅ Paciente sincronizado exitosamente');
                $this->info("🆔 FHIR Resource ID: {$result['fhir_id']}");
                $this->info("🔧 Operación: {$result['operation']}");
                $this->newLine();

                // Mostrar información para DICOM
                $this->info('📸 INFORMACIÓN PARA DICOM:');
                $this->table(
                    ['Campo', 'Valor'],
                    [
                        ['Patient ID', $patient->id],
                        ['Patient Name', $patient->full_name],
                        ['FHIR ID', $result['fhir_id']],
                        ['Birth Date (DICOM)', $patient->birth_date->format('Ymd')],
                        ['Gender (DICOM)', $patient->gender === 'Masculino' ? 'M' : 'F'],
                    ]
                );
                $this->newLine();

                $this->info('💡 Usa estos datos al subir archivos DICOM para vincularlos con este paciente');

                return Command::SUCCESS;
            } else {
                $this->error("❌ Error al sincronizar: {$result['error']}");

                return Command::FAILURE;
            }
        } catch (\Exception $e) {
            $this->error("❌ Excepción: {$e->getMessage()}");
            $this->error("📝 Trace: {$e->getTraceAsString()}");

            return Command::FAILURE;
        }
    }
}
