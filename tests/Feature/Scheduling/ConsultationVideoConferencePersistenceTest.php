<?php

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * H-014: la liga de Meet de una CONSULTA debe guardarse. Antes el update()
 * la descartaba en silencio (campos fuera de $fillable) y el evento quedaba
 * huérfano en el calendario del médico, sin forma de borrarlo después.
 */
class ConsultationVideoConferencePersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function makeConsultation(): Consultation
    {
        $organization = Organization::factory()->create();
        $patient = Patient::factory()->create(['organization_id' => $organization->id]);

        return Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patient->id,
        ]);
    }

    private function reload(Consultation $consultation): Consultation
    {
        return Consultation::withoutGlobalScopes()->findOrFail($consultation->id);
    }

    public function test_create_meet_for_consultation_persists_link_and_event_id(): void
    {
        $consultation = $this->makeConsultation();

        $service = Mockery::mock(GoogleCalendarService::class)->makePartial();
        $service->shouldReceive('createVideoConference')->once()->andReturn([
            'meet_link' => 'https://meet.google.com/abc-defg-hij',
            'event_id' => 'evt-123',
        ]);

        // La consulta del factory puede no traer doctor con usuario: lo
        // resolvemos aquí para probar solo la persistencia.
        $consultation->setRelation('doctor', (object) ['user' => User::factory()->create()]);

        $service->createVideoConferenceForConsultation($consultation);

        $fresh = $this->reload($consultation);
        $this->assertTrue((bool) $fresh->is_telemedicine);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $fresh->google_meet_link);
        $this->assertSame('evt-123', $fresh->google_event_id);
    }

    public function test_clearing_meet_fields_on_consultation_persists(): void
    {
        $consultation = $this->makeConsultation();
        $consultation->forceFill([
            'is_telemedicine' => true,
            'google_meet_link' => 'https://meet.google.com/x',
            'google_event_id' => 'evt-9',
        ])->save();

        // Mismo update() que hace DeleteVideoConferenceAction.
        $consultation->update([
            'is_telemedicine' => false,
            'google_meet_link' => null,
            'google_event_id' => null,
        ]);

        $fresh = $this->reload($consultation);
        $this->assertFalse((bool) $fresh->is_telemedicine);
        $this->assertNull($fresh->google_meet_link);
        $this->assertNull($fresh->google_event_id);
    }
}
