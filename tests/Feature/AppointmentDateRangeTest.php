<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Blinda el bug reportado por un médico usuario el 2026-07-15:
 * "Al programar una consulta en la agenda, si es después de las 18:30, se borra,
 * pero solamente en la agenda. [...] se queda grabado el nombre en pacientes."
 *
 * Causa: FullCalendar manda el rango como ISO con offset (`...T00:00:00-06:00`)
 * y MariaDB trunca el offset en literales datetime (warning 1292). Como `start`
 * se guarda en UTC, la ventana quedaba corrida 6 horas y ocultaba toda cita
 * posterior a las 18:00 hora local.
 */
class AppointmentDateRangeTest extends TestCase
{
    // La suite comparte el esquema ya migrado de la DB `testing`; RefreshDatabase
    // falla al recrear FKs en este entorno. Transacciones bastan para estos casos.
    use DatabaseTransactions;

    /** `appointments.doctor_id` tiene FK NOT NULL a `doctors`. */
    private function makeDoctorId(): int
    {
        $orgId = \DB::table('organizations')->insertGetId([
            'name' => 'Org Test Agenda',
            'slug' => 'org-test-agenda-'.uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) \DB::table('doctors')->insertGetId([
            'organization_id' => $orgId,
            'first_name' => 'Medico',
            'paternal_last_name' => 'Prueba',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeAppointmentAtUtc(User $user, string $utc): Appointment
    {
        return Appointment::create([
            'user_id' => $user->id,
            'doctor_id' => $this->makeDoctorId(),
            'patient_name' => 'Paciente Prueba',
            'title' => 'Consulta',
            'start' => $utc,
            'end' => date('Y-m-d H:i:s', strtotime($utc.' +30 minutes')),
            'status' => Appointment::STATUS_SCHEDULED,
        ]);
    }

    public function test_cita_de_la_noche_sigue_visible_en_el_rango_del_dia(): void
    {
        $user = User::factory()->create();

        // 18:30 hora Chihuahua (UTC-6) del 24 = 00:30 UTC del 25.
        $nocturna = $this->makeAppointmentAtUtc($user, '2026-07-25 00:30:00');
        // 10:00 hora local del 24 = 16:00 UTC del 24.
        $matutina = $this->makeAppointmentAtUtc($user, '2026-07-24 16:00:00');

        // Rango exacto que manda FullCalendar para la vista de DÍA del 24.
        $ids = Appointment::query()
            ->dateRange('2026-07-24T00:00:00-06:00', '2026-07-25T00:00:00-06:00')
            ->pluck('id')
            ->all();

        $this->assertContains($nocturna->id, $ids, 'La cita de las 18:30 desapareció de la agenda.');
        $this->assertContains($matutina->id, $ids, 'La cita de la mañana desapareció de la agenda.');
    }

    public function test_no_arrastra_citas_del_dia_anterior(): void
    {
        $user = User::factory()->create();

        // 20:00 hora local del 23 = 02:00 UTC del 24. NO debe salir en el día 24.
        $vispera = $this->makeAppointmentAtUtc($user, '2026-07-24 02:00:00');

        $ids = Appointment::query()
            ->dateRange('2026-07-24T00:00:00-06:00', '2026-07-25T00:00:00-06:00')
            ->pluck('id')
            ->all();

        $this->assertNotContains($vispera->id, $ids, 'Se coló una cita de la noche anterior.');
    }

    public function test_acepta_rangos_sin_offset(): void
    {
        $user = User::factory()->create();
        $cita = $this->makeAppointmentAtUtc($user, '2026-07-24 16:00:00');

        // La tool MCP GetTodayAgendaTool pasa Carbon en UTC, sin offset ISO.
        $ids = Appointment::query()
            ->dateRange('2026-07-24 00:00:00', '2026-07-24 23:59:59')
            ->pluck('id')
            ->all();

        $this->assertContains($cita->id, $ids);
    }
}
