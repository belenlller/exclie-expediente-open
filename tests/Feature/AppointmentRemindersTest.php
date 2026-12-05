<?php

namespace Tests\Feature;

use App\Ai\Tools\TodayAgendaTool;
use App\Domain\Scheduling\Actions\CloseStaleAppointmentsAction;
use App\Domain\Scheduling\Actions\LinkAppointmentToConsultationAction;
use App\Domain\Scheduling\Services\AppointmentReminderService;
use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Mail\AppointmentReminderMail;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentReminderNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Mockery;
use Tests\TestCase;

/**
 * Recordatorios de cita, liga cita ↔ consulta, cierre automático y cancelación
 * con motivo (auditoría de agenda 2026-10-02).
 */
class AppointmentRemindersTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $org;

    private User $doctorUser;

    private Doctor $doctor;

    /**
     * La BD `testing` es compartida entre worktrees y otros tests la recrean con
     * RefreshDatabase desde SU árbol de migraciones. Si a esta corrida le falta la
     * migración aditiva de recordatorios, se aplica ANTES de abrir la transacción
     * (el DDL en MariaDB hace commit implícito).
     */
    protected function setUpTraits()
    {
        if (! Schema::hasColumn('appointments', 'auto_closed_at')) {
            (require database_path('migrations/2026_10_02_120000_add_reminders_and_cancellation_to_appointments.php'))->up();
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::create([
            'name' => 'Consultorio Prueba Recordatorios',
            'slug' => 'org-recordatorios-'.Str::random(8),
            'timezone' => 'America/Chihuahua', // UTC-6 todo el año
            'address' => 'Av. Prueba 123, Chihuahua',
        ]);
        $this->org->forceFill(['phone' => '614 111 2233'])->save();

        $this->doctorUser = User::factory()->create([
            'name' => 'Ana Ruiz',
            'professional_title' => 'Dra.',
            'current_organization_id' => $this->org->id,
        ]);
        $this->doctorUser->forceFill(['is_onboarding_complete' => true, 'is_active' => true])->save();
        $this->org->users()->attach($this->doctorUser->id, ['role' => 'doctor']);

        $this->doctor = Doctor::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->doctorUser->id,
            'first_name' => 'Ana',
            'paternal_last_name' => 'Ruiz',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function patient(array $attrs = []): Patient
    {
        $patient = Patient::create(array_merge([
            'organization_id' => $this->org->id,
            'first_name' => 'JUAN',
            'paternal_last_name' => 'Pérez',
            'email' => 'juan.paciente@example.com',
            'mobile_phone' => '614 555 1234',
        ], $attrs));

        // Visibilidad clínica (DoctorPatientScope): el médico es titular.
        \DB::table('doctor_patient')->insert([
            'patient_id' => $patient->id,
            'user_id' => $this->doctorUser->id,
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $patient;
    }

    private function appointment(?Patient $patient, string $startUtc, array $attrs = []): Appointment
    {
        // legacy_id no es fillable (solo lo escribe la importación v1).
        $legacyId = $attrs['legacy_id'] ?? null;
        unset($attrs['legacy_id']);

        $appointment = Appointment::create(array_merge([
            'user_id' => $this->doctorUser->id,
            'doctor_id' => $this->doctor->id,
            'patient_id' => $patient?->id,
            'patient_name' => $patient ? 'Juan Pérez' : 'Prospecto Sin Expediente',
            'title' => 'Consulta',
            'start' => $startUtc,
            'end' => Carbon::parse($startUtc)->addMinutes(30)->format('Y-m-d H:i:s'),
            'status' => Appointment::STATUS_SCHEDULED,
            'notes' => 'NOTA CLINICA PRIVADA',
        ], $attrs));

        if ($legacyId) {
            $appointment->forceFill(['legacy_id' => $legacyId])->saveQuietly();
        }

        return $appointment;
    }

    private function consultation(Patient $patient, string $consultedAtUtc): Consultation
    {
        return Consultation::create([
            'organization_id' => $this->org->id,
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'created_by_user_id' => $this->doctorUser->id,
            'consulted_at' => $consultedAtUtc,
        ]);
    }

    // ── Recordatorios por correo ──────────────────────────────────────────

    public function test_envia_un_solo_recordatorio_aunque_el_comando_corra_varias_veces(): void
    {
        Notification::fake();
        // 10:00 en Chihuahua (16:00 UTC): horario hábil.
        Carbon::setTestNow('2026-10-05 16:00:00');
        $appointment = $this->appointment($this->patient(), '2026-10-06 16:00:00');

        $this->artisan('exclie:appointments:send-reminders')->assertSuccessful();
        $this->artisan('exclie:appointments:send-reminders')->assertSuccessful();

        Notification::assertSentOnDemandTimes(AppointmentReminderNotification::class, 1);
        Notification::assertSentOnDemand(
            AppointmentReminderNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'juan.paciente@example.com'
                && $notification->appointmentId === $appointment->id
        );
        $this->assertNotNull($appointment->fresh()->reminder_sent_at);
    }

    public function test_respeta_horario_habil_y_zona_de_la_organizacion(): void
    {
        Notification::fake();
        // 03:00 UTC = 21:00 del día anterior en Chihuahua → fuera de horario.
        Carbon::setTestNow('2026-10-06 03:00:00');
        $appointment = $this->appointment($this->patient(), '2026-10-06 17:30:00');

        $this->artisan('exclie:appointments:send-reminders')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertNull($appointment->fresh()->reminder_sent_at);

        // 14:00 UTC = 08:00 en Chihuahua → ya puede salir.
        Carbon::setTestNow('2026-10-06 14:00:00');
        $this->artisan('exclie:appointments:send-reminders')->assertSuccessful();
        Notification::assertSentOnDemandTimes(AppointmentReminderNotification::class, 1);

        // Fecha y hora del mensaje en la zona de la organización (17:30 UTC = 11:30 Chihuahua).
        $context = app(AppointmentReminderService::class)->context($appointment->fresh());
        $this->assertSame('11:30 a. m.', $context['time_label']);
        $this->assertSame('martes 6 de octubre de 2026', $context['date_label']);
    }

    public function test_respeta_opt_out_del_paciente_y_de_la_organizacion(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-10-05 16:00:00');

        $optedOut = $this->appointment($this->patient(['appointment_reminders_opt_out' => true]), '2026-10-06 16:00:00');
        $this->artisan('exclie:appointments:send-reminders')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertNull($optedOut->fresh()->reminder_sent_at);

        $this->org->update(['appointment_reminders_enabled' => false]);
        $this->appointment($this->patient(['email' => 'otra@example.com']), '2026-10-06 17:00:00');
        $this->artisan('exclie:appointments:send-reminders')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_no_envia_a_citas_pasadas_legacy_canceladas_ni_sin_correo(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-10-05 16:00:00');

        $this->appointment($this->patient(), '2026-10-04 16:00:00'); // pasada
        $this->appointment($this->patient(), '2026-10-06 16:00:00', ['legacy_id' => 999001]); // importada v1
        $this->appointment($this->patient(), '2026-10-06 16:00:00', ['status' => Appointment::STATUS_CANCELED]);
        $this->appointment($this->patient(['email' => null]), '2026-10-06 16:00:00'); // sin correo
        $this->appointment(null, '2026-10-06 16:00:00'); // prospecto
        $this->appointment($this->patient(), '2026-10-05 17:00:00'); // en 1 h: demasiado tarde

        $this->artisan('exclie:appointments:send-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_reagendar_limpia_el_recordatorio_enviado(): void
    {
        Carbon::setTestNow('2026-10-05 16:00:00');
        $appointment = $this->appointment($this->patient(), '2026-10-06 16:00:00', [
            'reminder_sent_at' => now(),
            'whatsapp_reminded_at' => now(),
        ]);

        $appointment->update(['start' => '2026-10-09 16:00:00', 'end' => '2026-10-09 16:30:00']);

        $fresh = $appointment->fresh();
        $this->assertNull($fresh->reminder_sent_at);
        $this->assertNull($fresh->whatsapp_reminded_at);
    }

    public function test_el_correo_no_lleva_datos_clinicos(): void
    {
        $appointment = $this->appointment($this->patient(), '2026-10-06 17:30:00');
        $context = app(AppointmentReminderService::class)->context($appointment);

        $html = (new AppointmentReminderMail($context))->render();

        $this->assertStringContainsString('Dra. Ana Ruiz', $html);
        $this->assertStringContainsString('11:30 a. m.', $html);
        $this->assertStringContainsString('Av. Prueba 123', $html);
        $this->assertStringContainsString('614 111 2233', $html);
        $this->assertStringContainsString('Hola Juan', $html);
        $this->assertStringNotContainsString('NOTA CLINICA PRIVADA', $html);
        $this->assertStringNotContainsString('Pérez', $html);
    }

    // ── Panel de recepción (WhatsApp wa.me) ───────────────────────────────

    public function test_panel_de_manana_con_whatsapp_y_sin_forma_de_contacto(): void
    {
        Carbon::setTestNow('2026-10-05 16:00:00');
        $withPhone = $this->appointment($this->patient(), '2026-10-06 16:00:00');
        $noContact = $this->appointment(null, '2026-10-06 18:00:00');

        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('clinical.appointment-reminders.index', ['date' => '2026-10-06']))
            ->assertOk();

        $rows = collect($response->json('rows'))->keyBy('id');
        $this->assertSame('whatsapp', $rows[$withPhone->id]['contact']);
        $this->assertStringStartsWith('https://wa.me/526145551234?text=', $rows[$withPhone->id]['whatsapp_url']);
        $this->assertStringNotContainsString(rawurlencode('NOTA CLINICA'), $rows[$withPhone->id]['whatsapp_url']);
        $this->assertSame('none', $rows[$noContact->id]['contact']);
        $this->assertSame(1, $response->json('summary.no_contact'));

        $this->actingAs($this->doctorUser)
            ->postJson(route('clinical.appointments.whatsapp-reminded', $withPhone))
            ->assertOk();
        $this->assertNotNull($withPhone->fresh()->whatsapp_reminded_at);
        $this->assertSame($this->doctorUser->id, (int) $withPhone->fresh()->whatsapp_reminded_by);

        $this->actingAs($this->doctorUser)
            ->patchJson(route('clinical.appointments.reminder-opt-out', $withPhone), ['opt_out' => true])
            ->assertOk()
            ->assertJsonPath('row.opted_out', true)
            ->assertJsonPath('row.whatsapp_url', null);
    }

    public function test_normaliza_telefonos_mexicanos(): void
    {
        $this->assertSame('526145551234', AppointmentReminderService::normalizeMxPhone('(614) 555-1234'));
        $this->assertSame('526145551234', AppointmentReminderService::normalizeMxPhone('+52 1 614 555 1234'));
        $this->assertSame('526145551234', AppointmentReminderService::normalizeMxPhone('044 614 555 1234'));
        $this->assertNull(AppointmentReminderService::normalizeMxPhone('5551234'));
        $this->assertNull(AppointmentReminderService::normalizeMxPhone(null));
    }

    // ── Cita ↔ consulta ───────────────────────────────────────────────────

    public function test_liga_la_cita_del_mismo_dia_paciente_y_medico(): void
    {
        $patient = $this->patient();
        // 10:00 Chihuahua del 6.
        $appointment = $this->appointment($patient, '2026-10-06 16:00:00');
        // Otra cita del mismo paciente, otro día: no se toca.
        $otherDay = $this->appointment($patient, '2026-10-08 16:00:00');
        // Consulta a las 10:20 Chihuahua, sin appointment_id.
        $consultation = $this->consultation($patient, '2026-10-06 16:20:00');

        $linked = app(LinkAppointmentToConsultationAction::class)->execute($consultation);

        $this->assertSame($appointment->id, $linked?->id);
        $this->assertSame($consultation->id, (int) $appointment->fresh()->consultation_id);
        $this->assertSame(Appointment::STATUS_FINISHED, $appointment->fresh()->status);
        $this->assertNull($otherDay->fresh()->consultation_id);
        $this->assertSame($appointment->id, $consultation->appointment?->id);
    }

    public function test_la_cita_de_la_noche_se_liga_por_dia_local_no_utc(): void
    {
        $patient = $this->patient();
        // 19:00 Chihuahua del 6 = 01:00 UTC del 7.
        $appointment = $this->appointment($patient, '2026-10-07 01:00:00');
        // Consulta 18:50 Chihuahua del 6 = 00:50 UTC del 7.
        $consultation = $this->consultation($patient, '2026-10-07 00:50:00');

        app(LinkAppointmentToConsultationAction::class)->execute($consultation);

        $this->assertSame($consultation->id, (int) $appointment->fresh()->consultation_id);
    }

    public function test_no_liga_otro_paciente_ni_citas_canceladas(): void
    {
        $patient = $this->patient();
        $other = $this->patient(['first_name' => 'Otro']);
        $canceled = $this->appointment($patient, '2026-10-06 16:00:00', ['status' => Appointment::STATUS_CANCELED]);
        $otherPatientAppt = $this->appointment($other, '2026-10-06 16:30:00');
        $consultation = $this->consultation($patient, '2026-10-06 16:20:00');

        $this->assertNull(app(LinkAppointmentToConsultationAction::class)->execute($consultation));
        // appointment_id explícito de otro paciente → rechazado.
        $this->assertNull(app(LinkAppointmentToConsultationAction::class)->execute($consultation, $otherPatientAppt->id));

        $this->assertNull($canceled->fresh()->consultation_id);
        $this->assertSame(Appointment::STATUS_CANCELED, $canceled->fresh()->status);
        $this->assertNull($otherPatientAppt->fresh()->consultation_id);
    }

    // ── Cierre automático ────────────────────────────────────────────────

    public function test_cierre_automatico_marca_atendidas_y_faltas_sin_enviar_nada(): void
    {
        Notification::fake();
        Mail::fake();
        Carbon::setTestNow('2026-10-10 12:00:00');

        $patient = $this->patient();
        $linked = $this->appointment($patient, '2026-10-06 16:00:00');
        $linked->update(['consultation_id' => $this->consultation($patient, '2026-10-06 16:10:00')->id]);

        $p2 = $this->patient(['first_name' => 'Maria']);
        $unlinkedButAttended = $this->appointment($p2, '2026-10-07 16:00:00');
        $sameDay = $this->consultation($p2, '2026-10-07 17:00:00');

        $arrived = $this->appointment($this->patient(), '2026-10-07 18:00:00', ['is_in_office' => true, 'arrived_at' => '2026-10-07 17:55:00']);
        $noShow = $this->appointment($this->patient(), '2026-10-08 16:00:00');
        $legacy = $this->appointment($this->patient(), '2026-10-08 16:00:00', ['legacy_id' => 999002]);
        $recent = $this->appointment($this->patient(), '2026-10-10 00:00:00'); // hace 12 h
        $canceled = $this->appointment($this->patient(), '2026-10-08 16:00:00', ['status' => Appointment::STATUS_CANCELED]);

        $this->artisan('exclie:appointments:close-stale')->assertSuccessful();

        $this->assertSame(Appointment::STATUS_FINISHED, $linked->fresh()->status);
        $this->assertSame(Appointment::STATUS_FINISHED, $unlinkedButAttended->fresh()->status);
        $this->assertSame($sameDay->id, (int) $unlinkedButAttended->fresh()->consultation_id);
        $this->assertSame(Appointment::STATUS_FINISHED, $arrived->fresh()->status);
        $this->assertSame(Appointment::STATUS_NO_SHOW, $noShow->fresh()->status);
        $this->assertNotNull($noShow->fresh()->auto_closed_at);
        $this->assertSame(Appointment::STATUS_SCHEDULED, $legacy->fresh()->status);
        $this->assertSame(Appointment::STATUS_SCHEDULED, $recent->fresh()->status);
        $this->assertSame(Appointment::STATUS_CANCELED, $canceled->fresh()->status);

        // El cierre de citas viejas nunca dispara recordatorios ni correos.
        Notification::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertNull($noShow->fresh()->reminder_sent_at);
    }

    public function test_cierre_automatico_en_dry_run_no_modifica(): void
    {
        Carbon::setTestNow('2026-10-10 12:00:00');
        $noShow = $this->appointment($this->patient(), '2026-10-08 16:00:00');

        $counts = app(CloseStaleAppointmentsAction::class)->execute(now(), dryRun: true);

        $this->assertGreaterThanOrEqual(1, $counts['no_show']);
        $this->assertSame(Appointment::STATUS_SCHEDULED, $noShow->fresh()->status);
    }

    // ── Cancelación con motivo ───────────────────────────────────────────

    public function test_cancelar_requiere_motivo_y_lo_guarda(): void
    {
        $appointment = $this->appointment($this->patient(), '2026-10-20 16:00:00');

        $this->actingAs($this->doctorUser)
            ->postJson(route('clinical.appointments.cancel', $appointment), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->doctorUser)
            ->postJson(route('clinical.appointments.cancel', $appointment), ['reason' => 'El paciente avisó que no puede asistir'])
            ->assertOk()
            ->assertJsonPath('calendar_synced', null)
            ->assertJsonPath('appointment.extendedProps.status', Appointment::STATUS_CANCELED);

        $fresh = $appointment->fresh();
        $this->assertSame(Appointment::STATUS_CANCELED, $fresh->status);
        $this->assertSame('El paciente avisó que no puede asistir', $fresh->cancellation_reason);
        $this->assertNotNull($fresh->canceled_at);
        $this->assertSame($this->doctorUser->id, (int) $fresh->canceled_by_user_id);
    }

    public function test_cancelar_elimina_el_evento_de_google_calendar(): void
    {
        $appointment = $this->appointment($this->patient(), '2026-10-20 16:00:00', [
            'is_telemedicine' => true,
            'google_event_id' => 'evt_123',
            'google_meet_link' => 'https://meet.google.com/abc-defg-hij',
        ]);

        $calendar = Mockery::mock(GoogleCalendarService::class);
        $calendar->shouldReceive('deleteEvent')
            ->once()
            ->withArgs(fn (User $user, string $eventId) => $user->id === $this->doctorUser->id && $eventId === 'evt_123')
            ->andReturn(true);
        $this->app->instance(GoogleCalendarService::class, $calendar);

        $this->actingAs($this->doctorUser)
            ->postJson(route('clinical.appointments.cancel', $appointment), ['reason' => 'Reagendará por teléfono'])
            ->assertOk()
            ->assertJsonPath('calendar_synced', true);

        $this->assertNull($appointment->fresh()->google_event_id);
    }

    public function test_no_se_cancela_una_cita_ya_atendida(): void
    {
        $patient = $this->patient();
        $appointment = $this->appointment($patient, '2026-10-06 16:00:00');
        $appointment->update([
            'status' => Appointment::STATUS_FINISHED,
            'consultation_id' => $this->consultation($patient, '2026-10-06 16:10:00')->id,
        ]);

        $this->actingAs($this->doctorUser)
            ->postJson(route('clinical.appointments.cancel', $appointment), ['reason' => 'Error de captura'])
            ->assertStatus(422);

        $this->assertSame(Appointment::STATUS_FINISHED, $appointment->fresh()->status);
    }

    // ── Regla 12: el Residente ve recordatorios, faltas y liga cita–consulta ─

    public function test_residente_ve_recordatorios_faltas_y_consulta_ligada(): void
    {
        $patient = $this->patient();
        // 10:00 Chihuahua del 6 de octubre.
        $attended = $this->appointment($patient, '2026-10-06 16:00:00', ['reminder_sent_at' => '2026-10-05 16:00:00']);
        $attended->update(['consultation_id' => $this->consultation($patient, '2026-10-06 16:10:00')->id]);
        $this->appointment($this->patient(), '2026-10-06 18:00:00', [
            'status' => Appointment::STATUS_CANCELED,
            'cancellation_reason' => 'Viaje',
        ]);
        $this->appointment($this->patient(), '2026-10-01 16:00:00', ['status' => Appointment::STATUS_NO_SHOW]);

        $this->actingAs($this->doctorUser);
        $json = json_decode((new TodayAgendaTool($this->doctorUser))
            ->handle(new Request(['date' => '2026-10-06'])), true);

        $this->assertSame(2, $json['total']);
        $this->assertSame('10:00', $json['citas'][0]['hora']);
        $this->assertTrue($json['citas'][0]['consulta_ligada']);
        $this->assertSame('2026-10-05 10:00', $json['citas'][0]['recordatorio_correo']);
        $this->assertSame('Viaje', $json['citas'][1]['motivo_cancelacion']);
        $this->assertSame(1, $json['faltas_ultimos_30_dias']);
    }
}
