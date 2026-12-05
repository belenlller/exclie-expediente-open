<?php

namespace Tests\Feature\PatientPortal;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Regresiones encontradas al rediseñar el portal del paciente (2026-11-09):
 *  1. La pestaña Recetas mostraba cada receta SIN el nombre del medicamento (el controlador leía `medication_name`,
 *     que no existe; la columna es `medication`).
 *  2. "Mis citas" respondía 500 con cualquier cita reciente (eager load 'doctor.user' sobre un User).
 *  3. El detalle de consulta decía "Médico" en lugar del nombre del médico (faltaba user_id en el select).
 * Datos sintéticos; sin PHI.
 */
class PatientPortalVisualRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $patientUser;

    private User $doctorUser;

    private Patient $patient;

    private Doctor $doctor;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente'] as $r) {
            Role::query()->firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }

        $this->org = Organization::create(['name' => 'O', 'slug' => 'o-portal-visual', 'status' => 'active']);

        $this->doctorUser = User::factory()->create([
            'name' => 'Dra. Prueba Visual', 'first_name' => 'Ana', 'last_name_paternal' => 'Visual',
            'current_organization_id' => $this->org->id,
        ]);
        $this->doctorUser->assignRole('Médico');

        $this->patientUser = User::factory()->create(['current_organization_id' => $this->org->id]);
        $this->patientUser->assignRole('Paciente');

        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->patientUser->id]);
        $this->doctor = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctorUser->id]);
    }

    private function consultationWithPrescription(): Consultation
    {
        $consultation = Consultation::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'consulted_at' => now()->subDay(),
            'visit_kind' => 'SUBSECUENTE',
            'created_by_user_id' => $this->doctorUser->id,
        ]);

        ConsultationPrescription::create([
            'consultation_id' => $consultation->id,
            'medication' => 'Metformina de prueba 850 mg',
            'dosage' => '1 tableta', 'frequency' => 'Cada 12 h', 'duration' => '30 días',
        ]);

        return $consultation;
    }

    public function test_recetas_del_portal_traen_el_nombre_del_medicamento(): void
    {
        $this->consultationWithPrescription();

        $this->actingAs($this->patientUser)
            ->get(route('v2.portal.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/Index')
                ->where('expediente.active_prescriptions.0.medication_name', 'Metformina de prueba 850 mg'));
    }

    public function test_mis_citas_con_cita_reciente_no_truena_y_trae_al_medico(): void
    {
        Appointment::factory()->create([
            'user_id' => $this->doctorUser->id,
            'doctor_id' => $this->doctor->id,
            'patient_id' => $this->patient->id,
            'start' => now()->addDays(3),
            'end' => now()->addDays(3)->addHour(),
            'status' => Appointment::STATUS_SCHEDULED,
        ]);

        $this->actingAs($this->patientUser)
            ->get(route('v2.portal.appointments'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/Appointments')
                ->where('appointments.0.doctor_name', 'Dra. Prueba Visual'));
    }

    /**
     * El peso capturado fuera de la consulta (Dietas, Nutrición) vive en patient_anthropometrics. Un paciente sin
     * signos en consultas debe ver igual su tendencia de peso y su IMC más reciente.
     */
    public function test_paciente_con_antropometria_y_sin_signos_de_consulta_ve_su_tendencia_de_peso(): void
    {
        PatientAnthropometric::create(['patient_id' => $this->patient->id, 'recorded_at' => '2026-01-10 09:00:00', 'weight_kg' => 100, 'height_cm' => 180]);
        PatientAnthropometric::create(['patient_id' => $this->patient->id, 'recorded_at' => '2026-03-10 09:00:00', 'weight_kg' => 95]);
        PatientAnthropometric::create(['patient_id' => $this->patient->id, 'recorded_at' => '2026-06-10 09:00:00', 'weight_kg' => 90, 'waist_cm' => 98]);

        $this->actingAs($this->patientUser)
            ->get(route('v2.portal.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/Index')
                ->has('vital_signs_chart.weight', 3)
                ->where('vital_signs_chart.weight.0.value', 100)
                ->where('vital_signs_chart.weight.2.value', 90)
                ->where('vital_signs_chart.weight.2.source', 'antropometria')
                ->where('vital_signs_chart.height_last', 1.8)
                ->has('vital_signs_chart.waist', 1)
                ->where('kpis.health_snapshot.weight.value', 90)
                ->where('kpis.health_snapshot.weight.date', '2026-06-10')
                // La fila del 10-jun no trae talla: el IMC se calcula con la anterior (90 / 1.8² = 27.8).
                ->where('kpis.health_snapshot.bmi.value', 27.8));
    }

    public function test_el_mismo_dia_la_consulta_manda_y_no_se_duplica_la_fecha(): void
    {
        PatientAnthropometric::create(['patient_id' => $this->patient->id, 'recorded_at' => now()->subDays(10)->setTime(9, 0), 'weight_kg' => 80]);
        PatientAnthropometric::create(['patient_id' => $this->patient->id, 'recorded_at' => now()->subDays(2)->setTime(9, 0), 'weight_kg' => 78]);
        Consultation::create([
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'consulted_at' => now()->subDays(2)->setTime(17, 0),
            'visit_kind' => 'SUBSECUENTE',
            'weight_kg' => 77.5,
            'created_by_user_id' => $this->doctorUser->id,
        ]);

        $this->actingAs($this->patientUser)
            ->get(route('v2.portal.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('vital_signs_chart.weight', 2)
                ->where('vital_signs_chart.weight.1.value', 77.5)
                ->where('vital_signs_chart.weight.1.source', 'consulta')
                ->where('kpis.health_snapshot.weight.value', 77.5));
    }

    public function test_detalle_de_consulta_muestra_el_nombre_del_medico(): void
    {
        $consultation = $this->consultationWithPrescription();

        $this->actingAs($this->patientUser)
            ->get(route('v2.portal.consultation.show', $consultation->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/ConsultationDetail')
                ->where('consultation.doctor.user.name', 'Dra. Prueba Visual')
                ->missing('consultation.subjective')
                ->missing('consultation.assessment'));
    }
}
