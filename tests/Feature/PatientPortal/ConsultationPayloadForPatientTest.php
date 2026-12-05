<?php

namespace Tests\Feature\PatientPortal;

use App\Http\Resources\ConsultationResource;
use App\Models\Consultation;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\ConsultationVaccine;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Contrato del payload de consulta que recibe el PACIENTE.
 *
 * Regla de producto (2026-07-24): el paciente debe recibir información
 * básica (servicio/costo), somatometría, diagnósticos, recetas, órdenes,
 * vacunas y antecedentes. NUNCA el SOAP ni las notas internas del médico.
 */
class ConsultationPayloadForPatientTest extends TestCase
{
    use RefreshDatabase;

    private const SOAP_KEYS = [
        'subjective', 'objective', 'assessment', 'plan',
        'extra_notes', 'review_of_systems', 'physical_exam', 'reason',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Super Admin', 'Administrador'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    private function buildConsultation(): array
    {
        $org = Organization::create([
            'name' => 'Org Payload', 'slug' => 'org-payload', 'status' => 'active',
        ]);

        $patientUser = User::factory()->create([
            'current_organization_id' => $org->id,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $patientUser->assignRole('Paciente');

        $doctorUser = User::factory()->create([
            'current_organization_id' => $org->id,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $doctorUser->assignRole('Médico');

        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $patientUser->id,
        ]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $doctorUser->id,
        ]);

        $consultation = Consultation::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'consulted_at' => now(),
            'visit_kind' => 'PRIMERA_VEZ',
            'consult_charge' => 350.00,
            'clinic_or_hospital' => 'Consultorio Central',
            'reason' => 'MOTIVO INTERNO',
            'subjective' => 'SUBJETIVO CONFIDENCIAL',
            'objective' => 'OBJETIVO CONFIDENCIAL',
            'assessment' => 'ANALISIS CONFIDENCIAL',
            'plan' => 'PLAN CONFIDENCIAL',
            'extra_notes' => 'NOTA PRIVADA',
            'weight_kg' => 70, 'height_m' => 1.70, 'bmi' => 24.2,
            'pulse' => 70, 'bp_systolic' => 118, 'bp_diastolic' => 76,
            'created_by_user_id' => $doctorUser->id,
        ]);

        ConsultationPrescription::create([
            'consultation_id' => $consultation->id,
            'medication' => 'Paracetamol 500 mg',
            'dosage' => '1 tableta', 'frequency' => 'Cada 8 h',
        ]);
        ConsultationOrder::create([
            'consultation_id' => $consultation->id,
            'type' => 'Gabinete',
            'content' => 'Reposo relativo 48 horas',
        ]);
        ConsultationVaccine::create([
            'consultation_id' => $consultation->id,
            'vaccine_name' => 'Influenza estacional',
            'dose_type' => 'Única',
            'application_date' => now()->toDateString(),
            'lot_number' => 'LOTE-123',
            'manufacturer' => 'Laboratorio Demo',
        ]);
        PatientAntecedent::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'antecedent_type' => 'PATOLOGICO',
            'description' => 'Rinitis alérgica',
            'is_denied' => false,
        ]);

        $consultation->load([
            'patient.antecedents', 'doctor', 'prescriptions',
            'orders', 'vaccines', 'studyOrders', 'diagnoses', 'service',
        ]);

        return [$consultation, $patientUser, $doctorUser];
    }

    private function payloadFor(Consultation $consultation, User $user): array
    {
        $request = request();
        $request->setUserResolver(fn () => $user);

        return (new ConsultationResource($consultation))->toArray($request);
    }

    public function test_patient_receives_basic_info_orders_vaccines_and_antecedents(): void
    {
        [$consultation, $patientUser] = $this->buildConsultation();
        $payload = $this->payloadFor($consultation, $patientUser);

        // Información básica administrativa (permite reimprimir sus datos)
        $this->assertSame(350.00, (float) $payload['consult_charge']);
        $this->assertSame('Consultorio Central', $payload['clinic_or_hospital']);

        // Módulos clínicos avanzados
        $this->assertCount(1, $payload['orders']);
        $this->assertSame('Reposo relativo 48 horas', $payload['orders'][0]['content']);
        $this->assertSame('Gabinete', $payload['orders'][0]['type']);

        $this->assertCount(1, $payload['vaccines']);
        $this->assertSame('LOTE-123', $payload['vaccines'][0]['lot_number']);
        $this->assertSame('Laboratorio Demo', $payload['vaccines'][0]['manufacturer']);

        // Antecedentes del propio paciente
        $this->assertCount(1, $payload['antecedents']);
        $this->assertSame('Rinitis alérgica', $payload['antecedents'][0]['description']);

        // Somatometría completa
        $this->assertSame(24.2, (float) $payload['vital_signs']['bmi']);
    }

    public function test_patient_never_receives_soap_or_internal_notes(): void
    {
        [$consultation, $patientUser] = $this->buildConsultation();
        $payload = $this->payloadFor($consultation, $patientUser);

        foreach (self::SOAP_KEYS as $key) {
            $this->assertArrayNotHasKey($key, $payload, "El paciente NO debe recibir '{$key}'.");
        }

        // Defensa en profundidad: el texto confidencial no aparece serializado
        $serialized = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('CONFIDENCIAL', $serialized);
        $this->assertStringNotContainsString('NOTA PRIVADA', $serialized);
        $this->assertStringNotContainsString('MOTIVO INTERNO', $serialized);
    }

    public function test_doctor_still_receives_full_soap(): void
    {
        [$consultation, , $doctorUser] = $this->buildConsultation();
        $payload = $this->payloadFor($consultation, $doctorUser);

        $this->assertSame('SUBJETIVO CONFIDENCIAL', $payload['subjective']);
        $this->assertSame('PLAN CONFIDENCIAL', $payload['plan']);
        $this->assertSame('NOTA PRIVADA', $payload['extra_notes']);
    }
}
