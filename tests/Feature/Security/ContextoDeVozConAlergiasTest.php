<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguimiento 2 de la revisión de seguridad (2026-11-25), seguridad clínica: el contexto del paciente que el EMR da al
 * microservicio de voz (dictado y radiología) leía columnas que no existen (`name`, `reaction` y `type` en vez de
 * `allergen`, `reaction_description` y `antecedent_type`; `dose` en vez de `dosage`). Las alergias llegaban al modelo
 * sin nombre: el prompt decía «Alergias: , » y la IA no podía avisar de una receta contraindicada. Las claves del JSON
 * no cambian (el microservicio lee `name`, `reaction`, `type`, `dose`, `frequency`). Datos ficticios.
 *
 * Seguimiento 3 (2026-11-25): el dictado arma «- Alergias: …» con el `name` de cada elemento de `allergies` y no mira
 * `is_active`, así que una alergia superada llegaba al modelo como vigente. Ahora el contexto dice lo mismo que el panel
 * de alergias de la consulta (PatientAllergyStatusService): en `allergies` solo lo vigente, incluidas las alergias del
 * texto de antecedentes de v1; lo superado va aparte en `inactive_allergies`, y el estado (`present`, `denied`,
 * `unknown`) en `allergy_status`.
 */
class ContextoDeVozConAlergiasTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETO = 'secreto-solo-de-prueba-para-jwt-de-voz-0123456789';

    private Organization $org;

    private User $medico;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null', 'services.exclie_voice.jwt_secret' => self::SECRETO]);
        Role::findOrCreate('Médico', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Clínica', 'slug' => 'clinica-'.uniqid(), 'status' => 'active']);
        $this->medico = User::factory()->create(['email' => 'contexto-voz@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->medico->assignRole('Médico');
        $this->medico->organizations()->attach($this->org->id);
    }

    private function paciente(bool $conPivote = true): Patient
    {
        $paciente = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->medico->id]);
        if ($conPivote) {
            $paciente->doctors()->attach($this->medico->id, ['role' => 'owner', 'access_granted_at' => now()]);
        }

        return $paciente;
    }

    private function alergia(Patient $paciente, string $alergeno, bool $activa, array $extra = []): PatientAllergy
    {
        return PatientAllergy::withoutGlobalScopes()->create($extra + [
            'organization_id' => $this->org->id, 'patient_id' => $paciente->id, 'allergy_type' => 'MEDICAMENTO',
            'allergen' => $alergeno, 'severity' => 'LEVE', 'is_active' => $activa, 'created_by_user_id' => $this->medico->id,
        ]);
    }

    private function contexto(Patient $paciente): TestResponse
    {
        $jwt = JWT::encode(['iss' => 'exclie-voice-microservice', 'sub' => (string) $this->medico->id, 'iat' => time(), 'exp' => time() + 600],
            self::SECRETO, 'HS256');

        return $this->getJson("/api/internal/voice/patients/{$paciente->id}/context", ['Authorization' => 'Bearer '.$jwt])->assertOk();
    }

    public function test_el_contexto_trae_el_alergeno_la_reaccion_los_antecedentes_y_la_dosis(): void
    {
        $paciente = $this->paciente();
        $this->alergia($paciente, 'Alergeno ficticio uno', true, ['severity' => 'GRAVE', 'reaction_description' => 'Reacción ficticia']);
        $this->alergia($paciente, 'Alergeno ficticio dos', false, ['allergy_type' => 'ALIMENTO']);
        PatientAntecedent::create([
            'organization_id' => $this->org->id, 'patient_id' => $paciente->id, 'antecedent_type' => 'PATOLOGICO',
            'description' => 'Antecedente ficticio', 'is_denied' => false, 'created_by_user_id' => $this->medico->id,
        ]);
        $consulta = Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $this->org->id, 'patient_id' => $paciente->id, 'created_by_user_id' => $this->medico->id,
        ]));
        ConsultationPrescription::create([
            'consultation_id' => $consulta->id, 'medication' => 'Medicamento ficticio', 'dosage' => '500 mg', 'frequency' => 'cada 8 horas',
        ]);

        $r = $this->contexto($paciente);

        $alergias = collect($r->json('allergies'))->keyBy('name');
        $this->assertSame(['Alergeno ficticio uno'], $alergias->keys()->all(), 'en la lista solo lo vigente');
        $this->assertSame('Reacción ficticia', $alergias['Alergeno ficticio uno']['reaction']);
        $this->assertSame('GRAVE', $alergias['Alergeno ficticio uno']['severity']);
        $this->assertTrue($alergias['Alergeno ficticio uno']['is_active']);
        $this->assertSame(['Alergeno ficticio dos'], collect($r->json('inactive_allergies'))->pluck('name')->all(),
            'la alergia superada llega aparte, no se pierde');
        $this->assertFalse($r->json('inactive_allergies.0.is_active'));

        $this->assertSame([['type' => 'PATOLOGICO', 'description' => 'Antecedente ficticio', 'is_denied' => false]], $r->json('antecedents'));

        $this->assertSame('Medicamento ficticio', $r->json('active_medications.0.name'));
        $this->assertSame('500 mg', $r->json('active_medications.0.dose'));
        $this->assertSame('cada 8 horas', $r->json('active_medications.0.frequency'));

        $this->assertStringContainsString('Alergeno ficticio uno', $r->json('summary'));
    }

    public function test_lo_vigente_va_en_la_lista_lo_superado_aparte_y_el_resumen_no_los_mezcla(): void
    {
        $paciente = $this->paciente();
        $this->alergia($paciente, 'Alergeno vigente', true, ['severity' => 'GRAVE', 'reaction_description' => 'Reacción ficticia']);
        $this->alergia($paciente, 'Alergeno superado', false);
        // Alergia que solo está en el texto de antecedentes importado de v1: el panel de la consulta la muestra como vigente.
        PatientAntecedent::create([
            'organization_id' => $this->org->id, 'patient_id' => $paciente->id, 'antecedent_type' => 'PATOLOGICO',
            'description' => 'Alergias: Alergeno de antecedentes', 'is_denied' => false, 'created_by_user_id' => $this->medico->id,
        ]);

        $r = $this->contexto($paciente);

        // Lo que lee el dictado para «- Alergias: …»: solo lo vigente, sin perder la del texto de antecedentes.
        $this->assertSame(['Alergeno vigente', 'Alergeno de antecedentes'], collect($r->json('allergies'))->pluck('name')->all());
        $this->assertSame('present', $r->json('allergy_status'));
        $this->assertSame([true, true], collect($r->json('allergies'))->pluck('is_active')->all());
        $this->assertSame(['Alergeno superado'], collect($r->json('inactive_allergies'))->pluck('name')->all());
        foreach ([...$r->json('allergies'), ...$r->json('inactive_allergies')] as $fila) {
            $this->assertEqualsCanonicalizing(['name', 'allergy_type', 'severity', 'reaction', 'is_active', 'source'], array_keys($fila));
        }

        // El resumen (lo lee el asistente de radiología) separa lo vigente de lo superado.
        $resumen = $r->json('summary');
        $this->assertStringContainsString('Alergias vigentes: Alergeno vigente (grave), Alergeno de antecedentes.', $resumen);
        $this->assertStringContainsString('Alergias inactivas (superadas, ya no vigentes): Alergeno superado.', $resumen);
    }

    public function test_si_niega_alergias_llega_como_negada_y_sin_lista(): void
    {
        $paciente = $this->paciente();
        $paciente->forceFill(['allergy_status' => 'denied', 'allergy_status_recorded_at' => now()])->save();

        $r = $this->contexto($paciente);

        $this->assertSame('denied', $r->json('allergy_status'));
        $this->assertSame([], $r->json('allergies'));
        $this->assertSame([], $r->json('inactive_allergies'));
        $this->assertStringContainsString('Niega alergias.', $r->json('summary'));
    }

    public function test_sin_registro_de_alergias_llega_como_no_interrogado(): void
    {
        $r = $this->contexto($this->paciente());

        $this->assertSame('unknown', $r->json('allergy_status'));
        $this->assertStringContainsString('Alergias: sin registro (no interrogado).', $r->json('summary'));
    }

    public function test_el_medico_que_creo_al_paciente_sin_pivote_no_pierde_sus_alergias(): void
    {
        // El scope de Patient deja ver al paciente por su creador; el de PatientAllergy solo mira doctor_patient. El panel
        // de la consulta lee las alergias sin ese scope (PatientAllergyStatusService::resolve) y el contexto también.
        $paciente = $this->paciente(conPivote: false);
        $this->alergia($paciente, 'Alergeno del creador', true);

        $r = $this->contexto($paciente);

        $this->assertSame(['Alergeno del creador'], collect($r->json('allergies'))->pluck('name')->all());
        $this->assertSame('present', $r->json('allergy_status'));
    }
}
