<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Acceso temporal vencido (revisión del 2026-11-29). Datos ficticios. Patient::scopeVisibleTo contaba la relación de
 * doctor_patient aunque su access_expires_at ya hubiera pasado, así que /storage le servía al invitado vencido el
 * archivo de un resultado (200), y lo mismo todo lo que usa ese alcance (Consultation::visibleTo,
 * ConsultationAccessGuard::patientIsVisible, el respaldo de datos, el portal). Ahora la relación vencida no cuenta; la
 * vigente y la que no tiene fecha de vencimiento sí.
 */
class AccesoTemporalVencidoTest extends AccesoConsultasTestCase
{
    private ClinicalResult $resultado;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::disk('public')->put('clinical-results/lab-ficticio.pdf', '%PDF-1.4');
        Storage::disk('public')->put("clinical_photos/{$this->paciente->id}/foto-ficticia.jpg", 'jpg');

        $archivo = StoredFile::create([
            'uploaded_by_user_id' => $this->medicaA->id, 'disk' => 'public', 'path' => 'clinical-results/lab-ficticio.pdf',
            'original_name' => 'lab-ficticio.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 8,
        ]);
        $this->resultado = ClinicalResult::create([
            'organization_id' => $this->orgA->id, 'patient_id' => $this->paciente->id, 'created_by_user_id' => $this->medicaA->id,
            'title' => 'RESULTADO-FICTICIO', 'observed_at' => '2026-11-20 09:00:00', 'file_id' => $archivo->id,
        ]);
    }

    /** Invitado de la misma organización con view_all_consultations y el vencimiento indicado. */
    private function invitado(?Carbon $vence): User
    {
        $u = $this->usuario('invitado', 'Médico', $this->orgA);
        $this->paciente->doctors()->attach($u->id, [
            'role' => 'guest', 'permissions' => json_encode(['view_all_consultations' => true]),
            'access_granted_at' => now()->subDays(10), 'access_expires_at' => $vence,
        ]);

        return $u;
    }

    /** @return array<string, bool> camino => lo ve */
    private function caminos(User $u): array
    {
        $guard = app(ConsultationAccessGuard::class);
        $antes = ClinicalResult::withoutGlobalScopes()->count();
        $this->actingAs($u)->post(route('clinical.results.store'), [
            'patient_id' => $this->paciente->id, 'title' => 'NUEVO', 'result_text' => null, 'observed_at' => '2026-11-21 09:00:00',
            'file' => UploadedFile::fake()->create('nuevo.pdf', 5, 'application/pdf'),
        ]);
        $subio = ClinicalResult::withoutGlobalScopes()->count() > $antes;

        return [
            'Patient::visibleTo' => Patient::withoutGlobalScopes()->visibleTo($u)->whereKey($this->paciente->id)->exists(),
            'Consultation::visibleTo' => Consultation::withoutGlobalScopes()->visibleTo($u)->whereKey($this->consulta->id)->exists(),
            'patientIsVisible' => $guard->patientIsVisible($u, (int) $this->paciente->id),
            'expediente /api/patients' => $this->actingAs($u)->getJson(route('api.patients.get', $this->paciente))->isSuccessful(),
            'archivo de resultado /storage' => $this->actingAs($u)->get('/storage/clinical-results/lab-ficticio.pdf')->isSuccessful(),
            'foto clínica /storage' => $this->actingAs($u)->get("/storage/clinical_photos/{$this->paciente->id}/foto-ficticia.jpg")->isSuccessful(),
            'archivo de resultado del portal' => $this->actingAs($u)->get(route('v2.portal.results.file', $this->resultado->id))->isSuccessful(),
            'subir resultado' => $subio,
        ];
    }

    public function test_el_invitado_vencido_no_ve_por_ningun_camino(): void
    {
        $vistos = array_keys(array_filter($this->caminos($this->invitado(now()->subMinute()))));

        $this->assertSame([], $vistos, 'El invitado vencido todavía ve: '.implode(', ', $vistos));
        $this->assertSame(1, ClinicalResult::withoutGlobalScopes()->count(), 'No subió nada.');
    }

    public function test_el_invitado_vigente_ve_por_todos_los_caminos(): void
    {
        $noVistos = array_keys(array_filter($this->caminos($this->invitado(now()->addDay())), fn ($ve) => ! $ve));

        $this->assertSame([], $noVistos, 'El invitado vigente no ve: '.implode(', ', $noVistos));
    }

    public function test_el_invitado_sin_fecha_de_vencimiento_ve_por_todos_los_caminos(): void
    {
        $noVistos = array_keys(array_filter($this->caminos($this->invitado(null)), fn ($ve) => ! $ve));

        $this->assertSame([], $noVistos, 'El invitado sin vencimiento no ve: '.implode(', ', $noVistos));
    }

    public function test_el_equipo_de_un_principal_vencido_tampoco_ve(): void
    {
        $principal = $this->invitado(now()->subMinute());
        $enfermera = $this->usuario('enfermera', 'Enfermería', $this->orgA);
        $this->alEquipoDe($principal, $enfermera, $this->orgA);

        $this->assertFalse(Patient::withoutGlobalScopes()->visibleTo($enfermera)->whereKey($this->paciente->id)->exists());
        $this->assertFalse($this->actingAs($enfermera)->get('/storage/clinical-results/lab-ficticio.pdf')->isSuccessful());
    }
}
