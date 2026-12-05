<?php

namespace Tests\Feature\Bitacora;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationImage;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\PsychologyNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Bitacora\Concerns\RevisaBitacora;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Acciones del expediente que antes no dejaban registro (punto 9 de plataforma-frente-a-obligaciones.md) y ahora
 * dejan un renglón encadenado: paciente, antecedentes, resultados, psicología, fotos y medios de consulta, y archivos
 * del sistema anterior. Cada prueba revisa también que el registro no copie el dato clínico. Datos ficticios.
 */
class BitacoraExpedienteTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;
    use RevisaBitacora;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        foreach (['view psychology_notes', 'create psychology_notes'] as $p) {
            Permission::findOrCreate($p, 'web');
            Role::findByName('Médico', 'web')->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function consulta(): Consultation
    {
        return Consultation::withoutGlobalScopes()->create(array_merge(Consultation::factory()->raw(), [
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id,
        ]));
    }

    public function test_alta_de_paciente(): void
    {
        $this->actingAs($this->doctor)->post(route('clinical.patients.store'), [
            'first_name' => 'Paciente', 'paternal_last_name' => 'Ficticio', 'sex' => 'F',
        ])->assertRedirect();

        $nuevo = Patient::withoutGlobalScopes()->where('paternal_last_name', 'Ficticio')->firstOrFail();
        $this->assertAccionRegistrada('patient.created', $this->doctor->id);
        $this->assertSame($nuevo->id, (int) \DB::table('audit_logs')->where('action', 'patient.created')->value('entity_id'));
    }

    public function test_edicion_de_paciente_guarda_los_nombres_de_los_campos_no_los_valores(): void
    {
        $this->actingAs($this->doctor)->put(route('clinical.patients.update', $this->patient), [
            'first_name' => 'NombreNuevoFicticio', 'paternal_last_name' => (string) $this->patient->paternal_last_name, 'sex' => $this->patient->sex ?: 'F',
        ])->assertRedirect();

        $ctx = $this->assertAccionRegistrada('patient.updated', $this->doctor->id, [], 'NombreNuevoFicticio');
        $this->assertContains('first_name', $ctx['campos']);
    }

    public function test_baja_de_paciente(): void
    {
        Role::findOrCreate('Super Admin', 'web');
        $this->doctor->assignRole('Super Admin');

        $this->actingAs($this->doctor)->delete(route('clinical.patients.destroy', $this->patient))->assertRedirect();

        $this->assertSoftDeleted('patients', ['id' => $this->patient->id]);
        $this->assertAccionRegistrada('patient.deleted', $this->doctor->id);
    }

    public function test_antecedentes_lectura_alta_edicion_y_baja(): void
    {
        $this->actingAs($this->doctor)->get(route('clinical.patients.antecedents.index', $this->patient))->assertOk();
        $this->assertLecturaRegistrada('view_antecedents', $this->patient->id, $this->doctor->id);

        $this->actingAs($this->doctor)->post(route('clinical.patients.antecedents.store', $this->patient), [
            'antecedent_type' => 'PATOLOGICO', 'description' => 'Antecedente ficticio A',
        ])->assertRedirect();
        $a = PatientAntecedent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->firstOrFail();
        $this->assertAccionRegistrada('antecedent.created', $this->doctor->id, ['paciente_id' => $this->patient->id], 'Antecedente ficticio');

        $this->actingAs($this->doctor)->put(route('clinical.patients.antecedents.update', [$this->patient, $a]), [
            'antecedent_type' => 'PATOLOGICO', 'description' => 'Antecedente ficticio B',
        ])->assertRedirect();
        $ctx = $this->assertAccionRegistrada('antecedent.updated', $this->doctor->id, ['paciente_id' => $this->patient->id], 'Antecedente ficticio');
        $this->assertContains('description', $ctx['campos']);

        $this->actingAs($this->doctor)->delete(route('clinical.patients.antecedents.destroy', [$this->patient, $a]))->assertRedirect();
        $this->assertAccionRegistrada('antecedent.deleted', $this->doctor->id, ['paciente_id' => $this->patient->id]);
    }

    public function test_resultados_alta_edicion_y_baja(): void
    {
        $this->actingAs($this->doctor)->post(route('clinical.results.store'), [
            'patient_id' => $this->patient->id, 'title' => 'Estudio ficticio', 'observed_at' => '2026-11-20',
            'result_text' => 'Texto clínico ficticio', 'link' => 'https://ejemplo.test/estudio',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $r = ClinicalResult::withoutGlobalScopes()->where('patient_id', $this->patient->id)->firstOrFail();
        $this->assertAccionRegistrada('clinical_result.created', $this->doctor->id, ['paciente_id' => $this->patient->id], 'Texto clínico');

        $this->actingAs($this->doctor)->put(route('clinical.results.update', $r), [
            'patient_id' => $this->patient->id, 'title' => 'Estudio ficticio', 'observed_at' => '2026-11-20',
            'result_text' => 'Texto clínico ficticio corregido', 'link' => 'https://ejemplo.test/estudio',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $ctx = $this->assertAccionRegistrada('clinical_result.updated', $this->doctor->id, ['paciente_id' => $this->patient->id], 'Texto clínico');
        $this->assertContains('result_text', $ctx['campos']);

        $this->actingAs($this->doctor)->delete(route('clinical.results.destroy', $r))->assertRedirect();
        $this->assertAccionRegistrada('clinical_result.deleted', $this->doctor->id, ['paciente_id' => $this->patient->id, 'con_archivo' => false]);
    }

    public function test_notas_de_psicologia_lectura_alta_edicion_y_baja(): void
    {
        // `objective` va aunque la validación lo deja opcional: la columna no acepta NULL (hallazgo aparte, sin tocar).
        $datos = ['consultation_date' => '2026-11-20', 'subjective' => 'Relato ficticio', 'objective' => 'Hallazgo ficticio',
            'assessment' => 'Valoración ficticia', 'plan' => 'Plan ficticio'];

        $this->actingAs($this->doctor)->get(route('v2.psychology.notes.index', $this->patient))->assertOk();
        $this->assertLecturaRegistrada('view_psychology_notes', $this->patient->id, $this->doctor->id);

        $this->actingAs($this->doctor)->post(route('v2.psychology.notes.store', $this->patient), $datos)->assertRedirect();
        $nota = PsychologyNote::where('patient_id', $this->patient->id)->firstOrFail();
        $this->assertAccionRegistrada('psychology_note.created', $this->doctor->id, ['paciente_id' => $this->patient->id, 'estado' => 'draft'], 'Relato ficticio');

        $this->actingAs($this->doctor)->get(route('v2.psychology.notes.show', [$this->patient, $nota]))->assertOk();
        $this->assertLecturaRegistrada('view_psychology_note', $this->patient->id, $this->doctor->id);

        // Editar y borrar por su ruta (la ruta pasa {patient} y {note}; arreglado en arreglos-2).
        $this->actingAs($this->doctor)->put(route('v2.psychology.notes.update', [$this->patient, $nota]), ['subjective' => 'Relato ficticio 2'] + $datos)
            ->assertRedirect();
        $ctx = $this->assertAccionRegistrada('psychology_note.updated', $this->doctor->id, ['paciente_id' => $this->patient->id], 'Relato ficticio');
        $this->assertContains('subjective', $ctx['campos']);

        $this->actingAs($this->doctor)->delete(route('v2.psychology.notes.destroy', [$this->patient, $nota]))->assertRedirect();
        $this->assertAccionRegistrada('psychology_note.deleted', $this->doctor->id, ['paciente_id' => $this->patient->id]);
    }

    public function test_fotos_de_consulta_lectura_alta_y_baja(): void
    {
        Storage::fake('public');
        $c = $this->consulta();

        $this->actingAs($this->doctor)->getJson(route('clinical.consultations.photos.index', $c))->assertOk();
        $this->assertLecturaRegistrada('view_consultation_photos', $this->patient->id, $this->doctor->id);

        $this->actingAs($this->doctor)->post(route('clinical.consultations.photos.store', $c), [
            'image' => UploadedFile::fake()->image('foto.jpg'), 'notes' => 'Nota clínica ficticia',
        ])->assertOk();
        $this->assertAccionRegistrada('consultation_image.created', $this->doctor->id,
            ['paciente_id' => $this->patient->id, 'consulta_id' => $c->id], 'Nota clínica');

        $img = ConsultationImage::where('consultation_id', $c->id)->firstOrFail();
        $this->actingAs($this->doctor)->deleteJson(route('clinical.consultations.photos.destroy', [$c, $img]))->assertOk();
        $this->assertAccionRegistrada('consultation_image.deleted', $this->doctor->id, ['paciente_id' => $this->patient->id, 'consulta_id' => $c->id]);
    }

    public function test_medios_clinicos_lectura_y_alta(): void
    {
        Storage::fake('public');
        $c = $this->consulta();

        $this->actingAs($this->doctor)->getJson(route('consultations.media.index', $c))->assertOk();
        $this->assertLecturaRegistrada('view_clinical_media', $this->patient->id, $this->doctor->id);

        $this->actingAs($this->doctor)->post(route('consultations.media.store', $c), [
            'file' => UploadedFile::fake()->image('medio.jpg'), 'notes' => 'Nota clínica ficticia',
        ])->assertCreated();
        $this->assertAccionRegistrada('clinical_media.created', $this->doctor->id,
            ['paciente_id' => $this->patient->id, 'consulta_id' => $c->id], 'Nota clínica');
    }

    public function test_archivo_del_sistema_anterior_deja_una_lectura_cada_seis_horas(): void
    {
        $this->patient->forceFill(['legacy_id' => 777])->save();
        $legacy = \Mockery::mock(\App\Domain\Clinical\Services\LegacyAssetService::class);
        $legacy->shouldReceive('exists')->andReturn(true);
        $legacy->shouldReceive('readStream')->andReturnUsing(fn () => fopen('php://memory', 'r'));
        $legacy->shouldReceive('mimeType')->andReturn('application/pdf');
        $this->app->instance(\App\Domain\Clinical\Services\LegacyAssetService::class, $legacy);

        $this->actingAs($this->doctor)->get(route('clinical.patients.legacy.file', [$this->patient, 'estudio.pdf']))->assertOk();
        $this->actingAs($this->doctor)->get(route('clinical.patients.legacy.file', [$this->patient, 'otro.pdf']))->assertOk();

        $this->assertLecturaRegistrada('view_file', $this->patient->id, $this->doctor->id);
        $this->assertSame(1, \DB::table('patient_record_views')->where('patient_id', $this->patient->id)->where('action', 'view_file')->count());
    }
}
