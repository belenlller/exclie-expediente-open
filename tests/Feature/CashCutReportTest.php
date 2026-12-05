<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashCutReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_corte_de_caja_resume_recibos_y_consultas_sin_cobrar(): void
    {
        Role::findOrCreate('Médico', 'web');

        $organization = Organization::create([
            'name' => 'Org Corte',
            'slug' => 'org-corte',
            'status' => 'active',
        ]);

        $doctor = User::factory()->create([
            'current_organization_id' => $organization->id,
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $doctor->assignRole('Médico');

        $patient = Patient::factory()->create([
            'organization_id' => $organization->id,
            'created_by_user_id' => $doctor->id,
        ]);

        // Consulta cobrada (con recibo ligado) y consulta sin cobrar
        $charged = Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $doctor->id,
            'consult_charge' => 1000,
        ]);

        Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $doctor->id,
            'consult_charge' => 500,
        ]);

        $today = orgNow()->format('Y-m-d');

        Receipt::create([
            'user_id' => $doctor->id,
            'patient_id' => $patient->id,
            'consultation_id' => $charged->id,
            'folio' => 'RH-0001',
            'total_amount' => 1000,
            'payment_method' => 'Efectivo',
            'issued_at' => $today,
        ]);

        $response = $this->actingAs($doctor)->get(route('admin.reports.cash-cut', ['date' => $today]));

        $response->assertOk();

        $page = $response->inertiaPage();
        $this->assertEquals(1000, $page['props']['summary']['total_collected']);
        $this->assertSame(1, $page['props']['summary']['receipts_count']);
        $this->assertSame(2, $page['props']['summary']['consultations_count']);
        $this->assertEquals(500, $page['props']['summary']['uncollected_total']);
        $this->assertSame(1, $page['props']['summary']['uncollected_count']);
        $this->assertSame('Efectivo', $page['props']['by_method'][0]['method']);
        $this->assertSame('RH-0001', $page['props']['receipts'][0]['folio']);
    }
}
