<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Horario de consultorio configurable en /v2/profile — define el rango de horas
 * que muestra la agenda (slotMinTime/slotMaxTime de FullCalendar).
 */
class OfficeHoursTest extends TestCase
{
    use DatabaseTransactions;

    public function test_usa_el_default_cuando_no_esta_configurado(): void
    {
        $user = User::factory()->create([
            'office_hours_start' => null,
            'office_hours_end' => null,
        ]);

        $this->assertSame(
            ['start' => '07:00:00', 'end' => '21:00:00'],
            $user->officeHoursRange()
        );
    }

    public function test_respeta_el_horario_configurado(): void
    {
        $user = User::factory()->create([
            'office_hours_start' => '08:00:00',
            'office_hours_end' => '20:00:00',
        ]);

        $this->assertSame(
            ['start' => '08:00:00', 'end' => '20:00:00'],
            $user->officeHoursRange()
        );
    }

    public function test_un_rango_invertido_cae_al_default_para_no_dejar_la_agenda_vacia(): void
    {
        $user = User::factory()->create([
            'office_hours_start' => '20:00:00',
            'office_hours_end' => '08:00:00',
        ]);

        $this->assertSame(
            ['start' => '07:00:00', 'end' => '21:00:00'],
            $user->officeHoursRange()
        );
    }

    public function test_el_medico_puede_guardar_su_horario_desde_el_perfil(): void
    {
        // `EnsureOnboardingIsComplete` redirige a /v2/onboarding si el flag es false.
        $user = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);

        $this->actingAs($user)
            ->patch(route('v2.profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'office_hours_start' => '08:00',
                'office_hours_end' => '20:00',
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('08:00:00', $user->office_hours_start);
        $this->assertSame('20:00:00', $user->office_hours_end);
    }

    public function test_rechaza_una_hora_de_cierre_anterior_a_la_de_apertura(): void
    {
        $user = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);

        $this->actingAs($user)
            ->patch(route('v2.profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'office_hours_start' => '20:00',
                'office_hours_end' => '08:00',
            ])
            ->assertSessionHasErrors('office_hours_end');
    }
}
