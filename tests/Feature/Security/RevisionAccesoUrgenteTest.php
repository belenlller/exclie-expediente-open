<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Events\PatientCreated;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Listeners\SharePatientWithTeamMembers;
use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\CreateConsultationTool;
use App\Mcp\Tools\Emr\GetPatientProfileTool;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión independiente (2026-11-28) del acceso urgente. Se versiona tal cual la escribió el revisor: b15 es
 * R1 y a05 es R2. Ojo: a04 comprueba que un pivote ajeno ya escrito SIGUE dando lectura por MCP (R3, fuera de este
 * arreglo); cuando se cierre R3 esa prueba debe invertirse. b10, a06 y b12 solo informan por STDERR.
 * Datos ficticios.
 */
class RevisionAccesoUrgenteTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private Organization $orgZ;
    private User $medicaA;
    private User $medicoA2;
    private User $asistA;
    private User $enfA;
    private User $medicoZ;
    private Doctor $docA;
    private Doctor $docA2;
    private Doctor $docZ;
    private Patient $pacA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Médico', 'Asistente', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        foreach (['crear consulta', 'ver consultas', 'editar consulta', 'aprobar consulta enfermeria'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        Role::findByName('Médico', 'web')->givePermissionTo(['crear consulta', 'ver consultas', 'editar consulta', 'aprobar consulta enfermeria']);
        Role::findByName('Asistente', 'web')->givePermissionTo(['crear consulta', 'ver consultas']);
        Role::findByName('Enfermería', 'web')->givePermissionTo(['crear consulta', 'ver consultas']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'rv-a-'.uniqid(), 'status' => 'active']);
        $this->orgB = Organization::create(['name' => 'Org B', 'slug' => 'rv-b-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z', 'slug' => 'rv-z-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuario('rv-medica-a', 'Médico', $this->orgA);
        $this->medicoA2 = $this->usuario('rv-medico-a2', 'Médico', $this->orgA);
        $this->asistA = $this->usuario('rv-asist-a', 'Asistente', $this->orgA);
        $this->enfA = $this->usuario('rv-enf-a', 'Enfermería', $this->orgA);
        $this->medicoZ = $this->usuario('rv-medico-z', 'Médico', $this->orgZ);

        $this->docA = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicaA->id]);
        $this->docA2 = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicoA2->id]);
        $this->docZ = Doctor::factory()->create(['organization_id' => $this->orgZ->id, 'user_id' => $this->medicoZ->id]);

        $this->pacA = $this->paciente($this->orgA, $this->medicaA);

        // Equipo existente dentro del mismo establecimiento: asistente y enfermera de la médica A.
        $this->vinculo($this->medicaA, $this->asistA, $this->orgA);
        $this->vinculo($this->medicaA, $this->enfA, $this->orgA);
    }

    // ── B: flujos legítimos ────────────────────────────────────────────────

    public function test_b01_medico_desde_expediente(): void
    {
        $r = $this->actingAs($this->medicaA)
            ->post(route('v2.patients.consultations.store', $this->pacA), $this->datos(['doctor_id' => $this->docA->id]));
        $this->reporta('b01', $r);
        $this->assertSame(1, $this->consultasDe($this->pacA));
    }

    public function test_b02_medico_desde_lista_general(): void
    {
        $r = $this->actingAs($this->medicaA)
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $this->pacA->id, 'doctor_id' => $this->docA->id]));
        $this->reporta('b02', $r);
        $this->assertSame(1, $this->consultasDe($this->pacA));
    }

    public function test_b03_agenda_iniciar_consulta_con_cita(): void
    {
        $cita = $this->cita($this->pacA, $this->medicaA, $this->docA);
        $this->actingAs($this->medicaA)
            ->get(route('v2.patients.consultations.create', ['patient' => $this->pacA->id, 'appointment_id' => $cita->id]))
            ->assertOk();
        $r = $this->actingAs($this->medicaA)
            ->post(route('v2.patients.consultations.store', $this->pacA), $this->datos(['appointment_id' => $cita->id]));
        $this->reporta('b03', $r);
        $this->assertSame(1, $this->consultasDe($this->pacA));
    }

    public function test_b04_asistente_del_equipo_sin_abrir_expediente(): void
    {
        // La asistente nunca abrió el expediente: no tiene fila propia en doctor_patient.
        $this->assertFalse($this->pivote($this->pacA, $this->asistA));
        $this->actingAs($this->asistA)
            ->get(route('v2.patients.consultations.create', $this->pacA))->assertOk();
        $r = $this->actingAs($this->asistA)
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $this->pacA->id, 'doctor_id' => $this->docA->id]));
        $this->reporta('b04', $r);
        $this->assertSame(1, $this->consultasDe($this->pacA));
    }

    public function test_b05_enfermeria_captura_y_la_medica_aprueba(): void
    {
        $r = $this->actingAs($this->enfA)
            ->post(route('v2.patients.consultations.store', $this->pacA), $this->datos(['doctor_id' => $this->docA->id]));
        $this->reporta('b05-captura', $r);
        $this->assertSame(1, $this->consultasDe($this->pacA));

        $c = Consultation::withoutGlobalScopes()->where('patient_id', $this->pacA->id)->firstOrFail();
        $r2 = $this->actingAs($this->medicaA)->post(route('v2.consultations.approve', $c), []);
        $this->reporta('b05-aprueba', $r2);
        $this->assertTrue((bool) $c->fresh()->is_approved);
    }

    public function test_b06_paciente_compartido_por_otro_medico_del_mismo_establecimiento(): void
    {
        $pac2 = $this->paciente($this->orgA, $this->medicoA2);
        $pac2->doctors()->attach($this->medicaA->id, ['role' => 'guest', 'access_granted_at' => now(), 'permissions' => json_encode(['view_all_consultations' => true])]);
        $r = $this->actingAs($this->medicaA)
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $pac2->id]));
        $this->reporta('b06', $r);
        $this->assertSame(1, $this->consultasDe($pac2));
    }

    public function test_b07_establecimiento_actual_nulo(): void
    {
        $this->medicaA->forceFill(['current_organization_id' => null])->save();
        $r = $this->actingAs($this->medicaA->fresh())
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $this->pacA->id]));
        $this->reporta('b07', $r);
        // Ya era 403 antes del arreglo (compuerta access-clinical / currentOrganizationId()).
        $this->assertSame(403, $r->status());
    }

    public function test_b08_medico_con_ficha_en_otro_establecimiento_que_trabaja_en_este(): void
    {
        $multi = $this->usuario('rv-multi', 'Médico', $this->orgA);
        $multi->organizations()->attach($this->orgB->id);
        Doctor::factory()->create(['organization_id' => $this->orgB->id, 'user_id' => $multi->id]);
        $pac = $this->paciente($this->orgA, $multi);

        // Sin doctor_id: el DTO toma la ficha propia (que está en B).
        $r = $this->actingAs($multi)->post(route('v2.consultations.store'), $this->datos(['patient_id' => $pac->id]));
        $this->reporta('b08', $r);
        $this->assertSame(1, $this->consultasDe($pac));
    }

    /**
     * Cambió con la revisión de acceso a la IA (2026-11-28, ClinicalAiAccess): los borradores del Residente son solo
     * del personal clínico. La médica sigue creando; la asistente ya no (403). En producción ninguna asistente lo
     * había usado: 0 confirmaciones en ai_provenance y 0 pláticas del Residente del expediente en toda la historia.
     */
    public function test_b09_residente_crea_a_nombre_de_la_medica_y_ya_no_de_la_asistente(): void
    {
        $r = $this->actingAs($this->medicaA)->postJson('/v2/residente/consultation/confirm', ['patient_id' => $this->pacA->id, 'reason' => 'Ficticia']);
        $this->reporta('b09-medica', $r);
        $r->assertOk();
        $r2 = $this->actingAs($this->asistA)->postJson('/v2/residente/consultation/confirm', ['patient_id' => $this->pacA->id, 'reason' => 'Ficticia']);
        $this->reporta('b09-asistente', $r2);
        $r2->assertForbidden();
        $this->assertSame(1, $this->consultasDe($this->pacA));
    }

    public function test_b10_mcp_crea_consulta(): void
    {
        $resp = EmrServer::actingAs($this->medicaA)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->pacA->id, 'reason' => 'Ficticia']);
        fwrite(STDERR, "\n[b10] mcp errores=".json_encode((fn () => $this->errors())->call($resp), JSON_UNESCAPED_UNICODE)."\n");
        fwrite(STDERR, "[b10] consultas=".$this->consultasDe($this->pacA)."\n");
        $this->assertTrue(true);
    }

    public function test_b11_action_sin_sesion_como_comando_o_trabajo(): void
    {
        $this->assertFalse(auth()->check());
        $c = app(CreateConsultationAction::class)->execute($this->dto($this->orgA->id, $this->pacA->id, $this->medicaA->id, $this->docA->id));
        $this->assertNotNull($c->id);
    }

    public function test_b12_quitar_y_volver_a_agregar_miembro(): void
    {
        $this->actingAs($this->medicaA)->post(route('v2.team.store'), ['email' => $this->medicoA2->email])->assertSessionHasNoErrors();
        // El invitado acepta antes de recibir acceso.
        $invitacion = DB::table('doctor_team_members')
            ->where('principal_user_id', $this->medicaA->id)->where('member_user_id', $this->medicoA2->id)->value('id');
        $this->actingAs($this->medicoA2)->post(route('v2.team.accept', $invitacion))->assertSessionHasNoErrors();
        $this->assertTrue($this->pivote($this->pacA, $this->medicoA2));
        $this->actingAs($this->medicaA)->delete(route('v2.team.destroy', $this->medicoA2))->assertSessionHasNoErrors();
        $r = $this->actingAs($this->medicaA)->post(route('v2.team.store'), ['email' => $this->medicoA2->email]);
        $this->reporta('b12-reagregar', $r);
        $this->assertTrue(in_array($r->status(), [302], true), 'Re-agregar devolvió '.$r->status());
    }

    public function test_b13_equipo_existente_mismo_establecimiento_sigue_propagando(): void
    {
        // Paciente nuevo de la médica → listener lo comparte con su asistente.
        $nuevo = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        app(SharePatientWithTeamMembers::class)->handle(new PatientCreated($nuevo, $this->medicaA));
        $this->assertTrue($this->pivote($nuevo, $this->asistA));

        // Paciente que crea la asistente → al abrirlo queda también con su médica.
        $deAsist = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->asistA->id]);
        $this->actingAs($this->asistA)->get(route('v2.patients.show', $deAsist))->assertOk();
        $this->assertTrue($this->pivote($deAsist, $this->medicaA));
    }

    public function test_b14_edicion_por_la_creadora_sin_mandar_medico(): void
    {
        $c = $this->consulta($this->orgA, $this->pacA, $this->medicaA, $this->docA->id);
        $r = $this->actingAs($this->medicaA)->put(route('v2.consultations.update', $c), ['reason' => 'Editada', 'consulted_at' => now()->format('Y-m-d H:i:s'), 'edit_reason' => 'Corrección ficticia']);
        $this->reporta('b14', $r);
        $this->assertSame('Editada', $c->fresh()->reason);
    }

    public function test_b15_asistente_paciente_huerfano_de_su_medica_sin_abrir_expediente(): void
    {
        // Paciente creado por la médica sin fila en doctor_patient (caso «huérfano»: ReasignarHuerfanosCommand existe por ellos).
        $huerfano = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);

        // La asistente lo ve por el global scope (created_by ∈ principales) y abre el formulario.
        $this->actingAs($this->asistA)->get(route('v2.patients.consultations.create', $huerfano))->assertOk();

        $r = $this->actingAs($this->asistA)
            ->post(route('v2.patients.consultations.store', $huerfano), $this->datos(['doctor_id' => $this->docA->id]));
        $this->reporta('b15-ruta', $r);
        $r2 = $this->actingAs($this->asistA)
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $huerfano->id, 'doctor_id' => $this->docA->id]));
        $this->reporta('b15-lista', $r2);
        fwrite(STDERR, "[b15] consultas=".$this->consultasDe($huerfano)."\n");
        $this->assertSame(2, $this->consultasDe($huerfano), 'La asistente no pudo guardar la consulta del paciente huérfano de su médica');
    }

    public function test_b16_la_medica_su_propio_paciente_huerfano(): void
    {
        $huerfano = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        $r = $this->actingAs($this->medicaA)->post(route('v2.consultations.store'), $this->datos(['patient_id' => $huerfano->id]));
        $this->reporta('b16', $r);
        $this->assertSame(1, $this->consultasDe($huerfano));
    }

    // ── A: intentos de saltarse la barrera ─────────────────────────────────

    public function test_a01_ruta_visible_y_cuerpo_ajeno(): void
    {
        $pacZ = $this->paciente($this->orgZ, $this->medicoZ);
        $r = $this->actingAs($this->medicaA)
            ->post(route('v2.patients.consultations.store', $this->pacA), $this->datos(['patient_id' => $pacZ->id]));
        $this->reporta('a01', $r);
        $this->assertSame(0, $this->consultasDe($pacZ));
    }

    public function test_a02_ruta_ajena_y_cuerpo_visible(): void
    {
        $r = $this->actingAs($this->medicoZ)
            ->post(route('v2.patients.consultations.store', $this->pacA), $this->datos(['patient_id' => $this->paciente($this->orgZ, $this->medicoZ)->id]));
        $this->reporta('a02', $r);
        $this->assertSame(0, $this->consultasDe($this->pacA));
    }

    public function test_a03_ids_raros(): void
    {
        foreach ([[$this->pacA->id], (string) $this->pacA->id.'abc', -1, '0x1', ' '.$this->pacA->id] as $i => $valor) {
            $r = $this->actingAs($this->medicoZ)->post(route('v2.consultations.store'), $this->datos(['patient_id' => $valor]));
            $this->reporta('a03-'.$i, $r);
        }
        $this->assertSame(0, $this->consultasDe($this->pacA));
    }

    public function test_a04_pivote_ajeno_ya_escrito_antes_del_arreglo_sigue_dando_lectura_por_mcp(): void
    {
        // Lo que el hueco 2 ya pudo haber escrito: el médico Z como dueño del paciente A (otro establecimiento).
        $this->pacA->doctors()->attach($this->medicoZ->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $resp = EmrServer::actingAs($this->medicoZ)->tool(GetPatientProfileTool::class, ['patient_id' => $this->pacA->id]);
        $errores = (fn () => $this->errors())->call($resp);
        fwrite(STDERR, "\n[a04] errores=".json_encode($errores, JSON_UNESCAPED_UNICODE)."\n");
        $this->assertSame([], $errores, 'Con el pivote heredado, Z ya no lee al paciente A');
    }

    public function test_a05_duplicar_receta_sobre_consulta_ajena_heredada(): void
    {
        // Consulta que el hueco 1 ya pudo haber dejado: org Z, paciente A, creada por Z.
        $c = $this->consulta($this->orgZ, $this->pacA, $this->medicoZ, $this->docZ->id);
        DB::table('consultation_prescriptions')->insert(['consultation_id' => $c->id, 'medication' => 'Ficticio', 'dosage' => '1', 'created_at' => now(), 'updated_at' => now()]);
        $antes = $this->consultasDe($this->pacA);
        $r = $this->actingAs($this->medicoZ)->postJson(route('v2.consultations.duplicate-prescription', $c));
        $this->reporta('a05', $r);
        fwrite(STDERR, "[a05] consultas antes={$antes} despues=".$this->consultasDe($this->pacA)."\n");
        $this->assertSame($antes, $this->consultasDe($this->pacA), 'Duplicar receta crea otra consulta en el paciente ajeno');
    }

    public function test_a06_admin_de_otro_establecimiento_via_action(): void
    {
        // Administrador de Z con current_organization_id apuntando a A sin pertenecer a A (si hubiera forma de lograrlo).
        Role::findOrCreate('Administrador', 'web');
        $adminZ = $this->usuario('rv-admin-z', 'Administrador', $this->orgZ);
        $adminZ->forceFill(['current_organization_id' => $this->orgA->id])->save();
        try {
            app(CreateConsultationAction::class)->execute($this->dto($this->orgA->id, $this->pacA->id, $adminZ->id, null));
            fwrite(STDERR, "\n[a06] la Action ACEPTÓ (no revisa pertenencia)\n");
        } catch (\Illuminate\Validation\ValidationException $e) {
            fwrite(STDERR, "\n[a06] la Action rechazó: ".json_encode($e->errors(), JSON_UNESCAPED_UNICODE)."\n");
        }
        $r = $this->actingAs($adminZ->fresh())->postJson('/v2/residente/consultation/confirm', ['patient_id' => $this->pacA->id, 'reason' => 'Ficticia']);
        $this->reporta('a06-residente', $r);
        $this->assertTrue(true);
    }

    // ── Ayudantes ──────────────────────────────────────────────────────────

    private function reporta(string $tag, $r): void
    {
        $errores = session('errors')?->getBag('default')?->toArray() ?? [];
        $json = in_array($r->status(), [200, 201, 403, 404, 422, 500], true) ? mb_substr((string) $r->getContent(), 0, 300) : '';
        fwrite(STDERR, "\n[{$tag}] status={$r->status()} errores=".json_encode($errores, JSON_UNESCAPED_UNICODE).($json && $r->status() !== 200 ? " body={$json}" : '')."\n");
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

    private function paciente(Organization $org, User $titular): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $titular->id]);
        $p->doctors()->attach($titular->id, ['role' => 'owner', 'access_granted_at' => now(), 'permissions' => json_encode(['view_all_consultations' => true])]);

        return $p;
    }

    private function vinculo(User $principal, User $miembro, Organization $org): void
    {
        DB::table('doctor_team_members')->insert([
            'organization_id' => $org->id, 'principal_user_id' => $principal->id, 'member_user_id' => $miembro->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function cita(Patient $p, User $u, Doctor $d): Appointment
    {
        return Appointment::withoutGlobalScopes()->create([
            'user_id' => $u->id, 'doctor_id' => $d->id, 'patient_id' => $p->id, 'title' => 'Control',
            'start' => now()->addHour(), 'end' => now()->addHours(2), 'status' => Appointment::STATUS_SCHEDULED,
        ]);
    }

    private function consulta(Organization $org, Patient $p, User $creador, ?int $doctorId): Consultation
    {
        return Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $org->id, 'patient_id' => $p->id, 'doctor_id' => $doctorId,
            'created_by_user_id' => $creador->id, 'consulted_at' => now(),
        ]));
    }

    private function pivote(Patient $p, User $u): bool
    {
        return DB::table('doctor_patient')->where('patient_id', $p->id)->where('user_id', $u->id)->exists();
    }

    private function consultasDe(Patient $p): int
    {
        return Consultation::withoutGlobalScopes()->where('patient_id', $p->id)->count();
    }

    private function datos(array $extra = []): array
    {
        return $extra + ['consulted_at' => now()->format('Y-m-d H:i:s'), 'reason' => 'Consulta ficticia'];
    }

    private function dto(int $orgId, int $patientId, int $userId, ?int $doctorId = null): ConsultationDTO
    {
        return new ConsultationDTO(
            organizationId: $orgId, patientId: $patientId, createdByUserId: $userId, doctorId: $doctorId,
            serviceId: null, consultedAt: now()->toDateTimeString(), visitKind: null, clinicOrHospital: null,
            consultCharge: null, pulse: null, bpSystolic: null, bpDiastolic: null, respiratoryRate: null,
            temperatureC: null, oxygenSaturation: null, glucoseMgDl: null, weightKg: null, heightM: null, bmi: null,
            reason: 'Ficticia', subjective: null, objective: null, assessment: null, plan: null, extraNotes: null,
            reviewOfSystems: null, physicalExam: null, specialtyCode: null, specialtyData: null,
            specialtyVisualData: null, medicalNotes: null,
        );
    }
}
