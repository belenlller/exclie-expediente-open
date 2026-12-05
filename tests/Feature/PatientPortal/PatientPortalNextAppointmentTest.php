<?php

namespace Tests\Feature\PatientPortal;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Regresión (auditoría 2026-10-02): con una cita próxima, el portal del
 * paciente daba 500 "Unknown column 'paternal_last_name'" porque
 * Appointment::doctor() apunta a `users` (last_name_paternal).
 */
class PatientPortalNextAppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_con_cita_proxima_muestra_nombre_del_medico(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente'] as $r) {
            Role::query()->firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }

        $org = Organization::create(['name' => 'O', 'slug' => 'o-portal-cita', 'status' => 'active']);

        $doctor = User::factory()->create([
            'name' => 'Dra. Prueba', 'first_name' => 'Ana', 'last_name_paternal' => 'Pruebas',
            'current_organization_id' => $org->id,
        ]);
        $doctor->assignRole('Médico');

        $patientUser = User::factory()->create(['current_organization_id' => $org->id]);
        $patientUser->assignRole('Paciente');
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'user_id' => $patientUser->id]);

        $doctorRecord = Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $doctor->id]);

        Appointment::factory()->create([
            'user_id' => $doctor->id,
            'doctor_id' => $doctorRecord->id,
            'patient_id' => $patient->id,
            'start' => now()->addDays(2),
            'end' => now()->addDays(2)->addHour(),
            'status' => Appointment::STATUS_SCHEDULED,
        ]);

        $this->actingAs($patientUser)
            ->get(route('portal.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/Index')
                ->where('kpis.next_appointment.doctor_name', 'Ana Pruebas'));
    }
}
