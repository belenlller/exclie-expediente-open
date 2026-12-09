<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\AuditLog;
use App\Models\CurpValidation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * «Aplicar datos de RENAPO» (`v2.identity.apply-renapo`) dejaba a cualquier usuario con sesión reescribir nombre,
 * apellidos, sexo, fecha de nacimiento, nacionalidad y CURP de cualquier paciente (o de cualquier cuenta) con los
 * valores que mandara el navegador, y sellaba la CURP como verificada, sin bitácora. Ahora pide acceso
 * clínico y la Policy del paciente, toma los valores de una validación guardada (válida, de esa CURP, de quien aplica y
 * reciente) y deja antes y después en audit_logs. La consulta a Verificamex (`v2.identity.validate-curp`, de pago)
 * también pide acceso clínico, ver al paciente y tiene límite por minuto.
 *
 * CURP de ejemplo público de RENAPO; nombres ficticios. Ninguna petición sale a la red (Http::fake).
 */
class RenapoAplicarTest extends TestCase
{
    use RefreshDatabase;

    private const CURP = 'HEGG560427MVZRRL04';

    private Organization $orgA;

    private Organization $orgZ;

    private User $medicaA;

    private User $medicoB;

    private User $medicoZ;

    private Patient $pacienteA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null', 'services.verificamex.token' => 'token-de-prueba']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response($this->respuestaRenapo())]);

        foreach (['Médico', 'Paciente', 'Administrador'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z', 'slug' => 'org-z-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuario('renapo-medica-a', 'Médico', $this->orgA);
        $this->medicoB = $this->usuario('renapo-medico-b', 'Médico', $this->orgA);
        $this->medicoZ = $this->usuario('renapo-medico-z', 'Médico', $this->orgZ);

        $this->pacienteA = Patient::factory()->create([
            'organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id,
            'first_name' => 'Capturado', 'paternal_last_name' => 'Ficticio', 'maternal_last_name' => 'Prueba',
            'sex' => 'M', 'birth_date' => '1990-01-01', 'nationality' => 'Mexicana', 'curp' => null,
            'mobile_phone' => '5500000000',
        ]);
        $this->pacienteA->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function usuario(string $alias, string $rol, Organization $org): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}@example.test", 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org->id,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($org->id);

        return $u;
    }

    /** Respuesta de Verificamex con un registro válido, tal como queda en curp_validations.response. */
    private function respuestaRenapo(): array
    {
        return ['status' => true, 'data' => ['citizen' => [
            'status' => true, 'mensaje' => 'CURP válida',
            'registros' => [[
                'curp' => self::CURP, 'nombres' => 'NOMBRE OFICIAL', 'primerApellido' => 'PATERNO OFICIAL',
                'segundoApellido' => 'MATERNO OFICIAL', 'sexo' => 'MUJER', 'fechaNacimiento' => '27/04/1956',
                'nacionalidad' => 'MEX', 'entidad' => 'VERACRUZ', 'claveEntidad' => 'VZ', 'statusCurp' => 'RCN',
            ]],
        ]]];
    }

    private function validacion(User $by, array $overrides = []): CurpValidation
    {
        return CurpValidation::create(array_merge([
            'user_id' => $by->id, 'curp' => self::CURP, 'status' => 'valid', 'response' => $this->respuestaRenapo(),
        ], $overrides));
    }

    private function aplicar(User $user, array $fields, ?int $patientId = null, ?int $userId = null): TestResponse
    {
        return $this->actingAs($user)->postJson(route('v2.identity.apply-renapo'), [
            'patient_id' => $patientId ?? ($userId === null ? $this->pacienteA->id : null),
            'user_id' => $userId,
            'curp' => self::CURP,
            'fields' => $fields,
        ]);
    }

    private function assertPacienteSinCambios(): void
    {
        $fresh = Patient::withoutGlobalScopes()->find($this->pacienteA->id);
        $this->assertSame('Capturado', $fresh->first_name);
        $this->assertSame('Ficticio', $fresh->paternal_last_name);
        $this->assertSame('M', $fresh->sex);
        $this->assertSame('1990-01-01', $fresh->birth_date->format('Y-m-d'));
        $this->assertNull($fresh->curp);
        $this->assertNull($fresh->curp_verified_at);
        $this->assertSame(0, AuditLog::where('action', 'patient.renapo_applied')->count());
    }

    /** Lo que la pantalla manda hoy: el objeto `citizen` completo, con valores. */
    private function camposInventados(): array
    {
        return [
            'first_name' => 'INVENTADO', 'paternal_last_name' => 'INVENTADO', 'sex' => 'F',
            'birth_date' => '2001-01-01', 'nationality' => 'INVENTADA',
        ];
    }

    public function test_caso_feliz_escribe_los_datos_de_la_validacion_y_deja_bitacora_con_antes_y_despues(): void
    {
        $validacion = $this->validacion($this->medicaA);

        $this->aplicar($this->medicaA, ['first_name', 'paternal_last_name', 'maternal_last_name', 'sex', 'birth_date', 'nationality'])
            ->assertOk()->assertExactJson(['success' => true]);

        $fresh = Patient::withoutGlobalScopes()->find($this->pacienteA->id);
        $this->assertSame('NOMBRE OFICIAL', $fresh->first_name);
        $this->assertSame('PATERNO OFICIAL', $fresh->paternal_last_name);
        $this->assertSame('MATERNO OFICIAL', $fresh->maternal_last_name);
        $this->assertSame('F', $fresh->sex);
        $this->assertSame('1956-04-27', $fresh->birth_date->format('Y-m-d'), '«dd/mm/aaaa» se guarda como aaaa-mm-dd.');
        $this->assertSame('MEX', $fresh->nationality);
        $this->assertSame(self::CURP, $fresh->curp);
        $this->assertNotNull($fresh->curp_verified_at);
        $this->assertSame('5500000000', $fresh->mobile_phone, 'Lo que no viene de RENAPO no se toca.');

        $audit = AuditLog::where('action', 'patient.renapo_applied')->sole();
        $this->assertSame($this->medicaA->id, $audit->actor_user_id);
        $this->assertSame('Patient', $audit->entity_type);
        $this->assertSame($this->pacienteA->id, (int) $audit->entity_id);
        $this->assertNotNull($audit->ip_address);
        $this->assertSame($validacion->id, $audit->context['curp_validation_id']);
        $this->assertSame('Capturado', $audit->context['antes']['first_name']);
        $this->assertSame('1990-01-01', $audit->context['antes']['birth_date']);
        $this->assertNull($audit->context['antes']['curp']);
        $this->assertSame('NOMBRE OFICIAL', $audit->context['despues']['first_name']);
        $this->assertSame('1956-04-27', $audit->context['despues']['birth_date']);
        $this->assertSame(self::CURP, $audit->context['despues']['curp']);
        Http::assertNothingSent();
    }

    public function test_los_valores_que_manda_el_navegador_se_ignoran(): void
    {
        $this->validacion($this->medicaA);

        // Forma que manda la pantalla hoy (objeto con valores) más llaves fuera de la lista blanca.
        $this->aplicar($this->medicaA, $this->camposInventados() + [
            'mobile_phone' => '5599999999', 'curp_verified_at' => '2000-01-01', 'organization_id' => $this->orgZ->id,
        ])->assertOk();

        $fresh = Patient::withoutGlobalScopes()->find($this->pacienteA->id);
        $this->assertSame('NOMBRE OFICIAL', $fresh->first_name);
        $this->assertSame('PATERNO OFICIAL', $fresh->paternal_last_name);
        $this->assertSame('F', $fresh->sex);
        $this->assertSame('1956-04-27', $fresh->birth_date->format('Y-m-d'));
        $this->assertSame('MEX', $fresh->nationality);
        $this->assertSame('Prueba', $fresh->maternal_last_name, 'Un campo que no se pidió no cambia.');
        $this->assertSame('5500000000', $fresh->mobile_phone, 'Un campo fuera de la lista no se escribe.');
        $this->assertSame($this->orgA->id, (int) $fresh->organization_id);
        $this->assertNotSame('2000-01-01', $fresh->curp_verified_at?->format('Y-m-d'));
        $this->assertStringNotContainsString('INVENTAD', json_encode(AuditLog::where('action', 'patient.renapo_applied')->sole()->context));
    }

    public function test_paciente_ajeno_responde_403_y_no_escribe(): void
    {
        // Médico de otro establecimiento, médico del mismo establecimiento sin relación con el paciente y
        // Administrador de otro establecimiento, cada uno con su propia validación válida y reciente. Antes los dos
        // primeros recibían 404 (el global scope de findOrFail los frenaba); el Administrador ajeno sí escribía,
        // porque DoctorPatientScope no filtra a los administradores.
        $adminZ = $this->usuario('renapo-admin-z', 'Administrador', $this->orgZ);
        foreach ([$adminZ, $this->medicoZ, $this->medicoB] as $ajeno) {
            $this->validacion($ajeno);
            $this->aplicar($ajeno, $this->camposInventados())->assertForbidden();
        }

        $this->assertPacienteSinCambios();
    }

    public function test_sin_acceso_clinico_responde_403_y_no_escribe(): void
    {
        // Cuenta de paciente del portal, miembro del mismo establecimiento: nunca entra al entorno clínico.
        $paciente = $this->usuario('renapo-paciente', 'Paciente', $this->orgA);
        $this->validacion($paciente);

        $this->aplicar($paciente, $this->camposInventados())->assertForbidden();

        $this->assertPacienteSinCambios();
    }

    public function test_sin_validacion_previa_valida_reciente_y_propia_no_escribe_nada(): void
    {
        $campos = $this->camposInventados();

        // Ninguna validación.
        $this->aplicar($this->medicaA, $campos)->assertStatus(422)->assertJsonValidationErrors('curp');
        // La validación es de otra persona.
        $this->validacion($this->medicoB);
        $this->aplicar($this->medicaA, $campos)->assertStatus(422);
        // Propia, pero RENAPO no la encontró.
        $this->validacion($this->medicaA, ['status' => 'invalid', 'response' => ['status' => false]]);
        $this->aplicar($this->medicaA, $campos)->assertStatus(422);
        // Propia y válida, pero de otra CURP.
        $this->validacion($this->medicaA, ['curp' => 'ZZZZ010101HDFZZZ01']);
        $this->aplicar($this->medicaA, $campos)->assertStatus(422);
        // Propia y válida, pero vencida.
        $vieja = $this->validacion($this->medicaA);
        $vieja->forceFill(['created_at' => now()->subMinutes(CurpValidation::VIGENCIA_MINUTOS + 5)])->save();
        $this->aplicar($this->medicaA, $campos)->assertStatus(422);
        // Propia, reciente y marcada válida, pero sin respuesta guardada de la que sacar datos.
        $this->validacion($this->medicaA, ['response' => null]);
        $this->aplicar($this->medicaA, $campos)->assertStatus(422);

        $this->assertPacienteSinCambios();
        Http::assertNothingSent();
    }

    public function test_user_id_ajeno_responde_403_y_el_propio_solo_sella_la_curp(): void
    {
        $this->validacion($this->medicaA);

        $this->aplicar($this->medicaA, ['first_name'], userId: $this->medicoB->id)->assertForbidden();
        $this->assertNull($this->medicoB->fresh()->curp);
        $this->assertNull($this->medicoB->fresh()->curp_verified_at);
        $this->assertSame(0, AuditLog::where('action', 'user.renapo_applied')->count());

        $this->aplicar($this->medicaA, ['first_name'], userId: $this->medicaA->id)->assertOk();
        $propia = $this->medicaA->fresh();
        $this->assertSame(self::CURP, $propia->curp);
        $this->assertNotNull($propia->curp_verified_at);
        $audit = AuditLog::where('action', 'user.renapo_applied')->sole();
        $this->assertSame($this->medicaA->id, $audit->actor_user_id);
        $this->assertSame($this->medicaA->id, (int) $audit->entity_id);
    }

    public function test_validar_curp_de_paciente_ajeno_o_sin_acceso_clinico_no_consulta_verificamex(): void
    {
        $paciente = $this->usuario('renapo-paciente-v', 'Paciente', $this->orgA);
        $cuerpo = ['curp' => self::CURP, 'patient_id' => $this->pacienteA->id];

        $this->actingAs($this->medicoZ)->postJson(route('v2.identity.validate-curp'), $cuerpo)->assertForbidden();
        $this->actingAs($this->medicoB)->postJson(route('v2.identity.validate-curp'), $cuerpo)->assertForbidden();
        $this->actingAs($paciente)->postJson(route('v2.identity.validate-curp'), ['curp' => self::CURP])->assertForbidden();
        $this->actingAs($this->medicoB)->postJson(route('v2.identity.validate-curp'), [
            'curp' => self::CURP, 'user_id' => $this->medicaA->id,
        ])->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(0, CurpValidation::count());
    }

    public function test_validar_y_aplicar_de_punta_a_punta_con_limite_por_minuto(): void
    {
        $this->actingAs($this->medicaA)->postJson(route('v2.identity.validate-curp'), [
            'curp' => self::CURP, 'patient_id' => $this->pacienteA->id,
        ])->assertOk()->assertJsonPath('status', 'valid')->assertJsonPath('diff.first_name.current', 'Capturado');

        $this->aplicar($this->medicaA, $this->camposInventados())->assertOk();
        $this->assertSame('NOMBRE OFICIAL', Patient::withoutGlobalScopes()->find($this->pacienteA->id)->first_name);

        // Cada consulta cobra: diez por minuto por cuenta.
        for ($i = 2; $i <= 10; $i++) {
            $this->actingAs($this->medicaA)->postJson(route('v2.identity.validate-curp'), ['curp' => self::CURP])->assertOk();
        }
        $this->actingAs($this->medicaA)->postJson(route('v2.identity.validate-curp'), ['curp' => self::CURP])->assertStatus(429);
        Http::assertSentCount(10);
    }
}
