<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * El Residente: el chat exige sesión y rol clínico, el scope expediente
 * no puede cruzar a pacientes ajenos, y el recibo solo nace con
 * confirmación humana explícita (human-in-the-loop).
 */
class ResidenteTest extends TestCase
{
    use RefreshDatabase;

    private function makeDoctor(?int $orgId = null): User
    {
        Role::findOrCreate('Médico', 'web');
        $user = User::factory()->create([
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $orgId,
        ]);
        $user->assignRole('Médico');

        return $user;
    }

    public function test_chat_requiere_sesion(): void
    {
        $this->postJson(route('v2.residente.chat'), [
            'message' => 'hola', 'scope' => 'consultorio',
        ])->assertUnauthorized();
    }

    public function test_chat_rechaza_rol_paciente(): void
    {
        Role::findOrCreate('Paciente', 'web');
        $patient = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);
        $patient->assignRole('Paciente');

        $response = $this->actingAs($patient)->postJson(route('v2.residente.chat'), [
            'message' => 'hola', 'scope' => 'consultorio',
        ]);

        // El paciente ya no se rechaza por rol: habla con el MIP, pero SOLO
        // sobre su propio expediente. Sin expediente ligado → 404, nunca 200.
        $response->assertNotFound();
    }

    public function test_scope_expediente_no_cruza_a_paciente_ajeno(): void
    {
        $org = Organization::create(['name' => 'Org R', 'slug' => 'org-r', 'status' => 'active']);
        $doctorA = $this->makeDoctor($org->id);
        $doctorB = $this->makeDoctor($org->id);

        $patientOfB = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctorB->id,
        ]);

        $this->actingAs($doctorA)->postJson(route('v2.residente.chat'), [
            'message' => 'resume el caso',
            'scope' => 'expediente',
            'patient_id' => $patientOfB->id,
        ])->assertNotFound();
    }

    public function test_confirmacion_crea_recibo_real_con_folio_y_pdf(): void
    {
        $org = Organization::create(['name' => 'Org R2', 'slug' => 'org-r2', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $response = $this->actingAs($doctor)->postJson(route('v2.residente.receipt.confirm'), [
            'patient_id' => $patient->id,
            'payment_method' => 'Efectivo',
            'items' => [
                ['description' => 'Consulta Subsecuente', 'quantity' => 1, 'unit_price' => 800],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('folio', 'RH-0001');

        $this->assertDatabaseHas('receipts', [
            'user_id' => $doctor->id,
            'patient_id' => $patient->id,
            'folio' => 'RH-0001',
            'total_amount' => 800,
            'payment_method' => 'Efectivo',
        ]);

        $this->assertNotEmpty($response->json('pdf_url'));
    }

    public function test_confirmacion_no_permite_paciente_ajeno(): void
    {
        $org = Organization::create(['name' => 'Org R3', 'slug' => 'org-r3', 'status' => 'active']);
        $doctorA = $this->makeDoctor($org->id);
        $doctorB = $this->makeDoctor($org->id);
        $patientOfB = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctorB->id,
        ]);

        $this->actingAs($doctorA)->postJson(route('v2.residente.receipt.confirm'), [
            'patient_id' => $patientOfB->id,
            'payment_method' => 'Efectivo',
            'items' => [['description' => 'Consulta', 'quantity' => 1, 'unit_price' => 500]],
        ])->assertNotFound();
    }

    public function test_mip_requiere_expediente_ligado(): void
    {
        Role::findOrCreate('Paciente', 'web');
        $patientUser = User::factory()->create([
            'is_onboarding_complete' => true,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $patientUser->assignRole('Paciente');

        $this->actingAs($patientUser)->postJson(route('v2.residente.chat'), [
            'message' => 'hola', 'scope' => 'mip',
        ])->assertNotFound();
    }

    public function test_borrador_de_consulta_nace_sin_firmar_y_con_relaciones(): void
    {
        $org = Organization::create(['name' => 'Org R4', 'slug' => 'org-r4', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $response = $this->actingAs($doctor)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $patient->id,
            'reason' => 'Control de diabetes',
            'subjective' => 'Refiere buen apego al tratamiento.',
            'plan' => 'Continuar metformina, laboratorio de control.',
            'diagnoses' => [
                ['code_system' => 'icd11', 'code' => '5A11', 'description' => 'Diabetes mellitus tipo 2', 'is_primary' => true],
            ],
            'prescriptions' => [
                ['medication' => 'Metformina 850mg', 'dosage' => '1 tableta', 'frequency' => 'cada 12 h', 'duration' => '30 días', 'route' => 'oral'],
            ],
            'study_orders' => [
                ['study_name' => 'HbA1c', 'type' => 'laboratorio'],
            ],
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $cid = $response->json('consultation_id');
        $this->assertDatabaseHas('consultations', [
            'id' => $cid,
            'patient_id' => $patient->id,
            'is_approved' => false, // NOM-004: nace sin firmar
        ]);
        $this->assertDatabaseHas('consultation_diagnoses', ['consultation_id' => $cid, 'code' => '5A11']);
        $this->assertDatabaseHas('consultation_prescriptions', ['consultation_id' => $cid, 'medication' => 'Metformina 850mg']);
        $this->assertDatabaseHas('consultation_study_orders', ['consultation_id' => $cid, 'study_name' => 'HbA1c']);
        // Exactamente uno de cada uno: antes se guardaban dos veces (D-01, auditoría 2026-11-28).
        $this->assertSame(1, DB::table('consultation_diagnoses')->where('consultation_id', $cid)->count());
        $this->assertSame(1, DB::table('consultation_prescriptions')->where('consultation_id', $cid)->count());
        $this->assertSame(1, DB::table('consultation_study_orders')->where('consultation_id', $cid)->count());
    }

    public function test_borrador_de_consulta_no_permite_paciente_ajeno(): void
    {
        $org = Organization::create(['name' => 'Org R5', 'slug' => 'org-r5', 'status' => 'active']);
        $doctorA = $this->makeDoctor($org->id);
        $doctorB = $this->makeDoctor($org->id);
        $patientOfB = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctorB->id,
        ]);

        $this->actingAs($doctorA)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $patientOfB->id,
            'reason' => 'X',
        ])->assertNotFound();
    }

    public function test_antecedentes_se_guardan_con_confirmacion_sin_duplicar(): void
    {
        $org = Organization::create(['name' => 'Org R6', 'slug' => 'org-r6', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $payload = [
            'patient_id' => $patient->id,
            'antecedents' => [
                ['antecedent_type' => 'HEREDOFAMILIAR', 'description' => 'Diabetes mellitus tipo 2 (madre)', 'since_text' => 'hace 10 años'],
            ],
        ];

        $this->actingAs($doctor)->postJson(route('v2.residente.antecedent.confirm'), $payload)->assertOk();
        // Confirmar dos veces NO duplica (firstOrCreate)
        $this->actingAs($doctor)->postJson(route('v2.residente.antecedent.confirm'), $payload)->assertOk();

        $this->assertSame(1, \App\Models\PatientAntecedent::withoutGlobalScopes()->where('patient_id', $patient->id)
            ->where('description', 'Diabetes mellitus tipo 2 (madre)')->count());
    }

    private function makeConsultationFor(User $doctor, Patient $patient, ?\DateTimeInterface $createdAt = null): \App\Models\Consultation
    {
        $consultation = \App\Models\Consultation::factory()->create([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $doctor->id,
        ]);

        if ($createdAt !== null) {
            // Fuera del ciclo Eloquent para poder simular consultas viejas
            \Illuminate\Support\Facades\DB::table('consultations')
                ->where('id', $consultation->id)
                ->update(['created_at' => $createdAt]);
            $consultation->refresh();
        }

        return $consultation;
    }

    private function grantEditPermission(): void
    {
        \Spatie\Permission\Models\Permission::findOrCreate('editar consulta', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('editar consulta');
    }

    public function test_recetas_se_ligan_a_consulta_en_ventana_con_version_y_bitacora(): void
    {
        $org = Organization::create(['name' => 'Org R7', 'slug' => 'org-r7', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $this->grantEditPermission();
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);
        $consultation = $this->makeConsultationFor($doctor, $patient);

        $response = $this->actingAs($doctor)->postJson(route('v2.residente.prescription.confirm'), [
            'patient_id' => $patient->id,
            'consultation_id' => $consultation->id,
            'prescriptions' => [
                ['medication' => 'Losartán 50mg', 'dosage' => '1 tableta', 'frequency' => 'cada 24 h', 'duration' => '30 días', 'route' => 'oral'],
            ],
        ]);

        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('count', 1);

        $this->assertDatabaseHas('consultation_prescriptions', [
            'consultation_id' => $consultation->id,
            'medication' => 'Losartán 50mg',
        ]);
        // NOM-024: snapshot previo + bitácora
        $this->assertDatabaseHas('consultation_versions', [
            'consultation_id' => $consultation->id,
            'version' => 1,
            'edited_by_user_id' => $doctor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'consultation.updated',
            'entity_type' => 'Consultation',
            'entity_id' => $consultation->id,
            'actor_user_id' => $doctor->id,
        ]);
    }

    public function test_ordenes_se_ligan_a_consulta_en_ventana(): void
    {
        $org = Organization::create(['name' => 'Org R8', 'slug' => 'org-r8', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $this->grantEditPermission();
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);
        $consultation = $this->makeConsultationFor($doctor, $patient);

        $this->actingAs($doctor)->postJson(route('v2.residente.study-order.confirm'), [
            'patient_id' => $patient->id,
            'consultation_id' => $consultation->id,
            'study_orders' => [
                ['study_name' => 'Biometría hemática', 'type' => 'laboratorio', 'instructions' => 'Ayuno de 8 horas'],
            ],
        ])->assertOk()->assertJsonPath('count', 1);

        $this->assertDatabaseHas('consultation_study_orders', [
            'consultation_id' => $consultation->id,
            'study_name' => 'Biometría hemática',
        ]);
    }

    public function test_consulta_cerrada_rechaza_ligar_recetas(): void
    {
        $org = Organization::create(['name' => 'Org R9', 'slug' => 'org-r9', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $this->grantEditPermission();
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);
        // Consulta de hace 4 días: ventana de edición (3 días) vencida
        $consultation = $this->makeConsultationFor($doctor, $patient, now()->subDays(4));

        $this->actingAs($doctor)->postJson(route('v2.residente.prescription.confirm'), [
            'patient_id' => $patient->id,
            'consultation_id' => $consultation->id,
            'prescriptions' => [
                ['medication' => 'Paracetamol 500mg', 'dosage' => '1 tableta', 'frequency' => 'cada 8 h', 'duration' => '3 días'],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseMissing('consultation_prescriptions', [
            'consultation_id' => $consultation->id,
            'medication' => 'Paracetamol 500mg',
        ]);
    }

    public function test_ligar_recetas_no_cruza_a_paciente_ajeno(): void
    {
        $org = Organization::create(['name' => 'Org R10', 'slug' => 'org-r10', 'status' => 'active']);
        $doctorA = $this->makeDoctor($org->id);
        $doctorB = $this->makeDoctor($org->id);
        $this->grantEditPermission();
        $patientOfB = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctorB->id,
        ]);
        $consultation = $this->makeConsultationFor($doctorB, $patientOfB);

        $this->actingAs($doctorA)->postJson(route('v2.residente.prescription.confirm'), [
            'patient_id' => $patientOfB->id,
            'consultation_id' => $consultation->id,
            'prescriptions' => [
                ['medication' => 'X', 'dosage' => '1', 'frequency' => '1', 'duration' => '1'],
            ],
        ])->assertNotFound();
    }

    public function test_adjunto_dicom_se_rechaza_con_orientacion(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $org = Organization::create(['name' => 'Org R11', 'slug' => 'org-r11', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $this->actingAs($doctor)->postJson(route('v2.residente.attachment.upload'), [
            'patient_id' => $patient->id,
            'file' => \Illuminate\Http\UploadedFile::fake()->create('estudio.dcm', 100),
        ])->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Radiología'));
    }

    public function test_adjunto_imagen_va_a_multimedia_con_confirmacion(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $org = Organization::create(['name' => 'Org R12', 'slug' => 'org-r12', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $this->grantEditPermission(); // ligar el adjunto a la consulta es escribir en ella (H14, manageMedia)
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);
        $consultation = $this->makeConsultationFor($doctor, $patient);

        $upload = $this->actingAs($doctor)->postJson(route('v2.residente.attachment.upload'), [
            'patient_id' => $patient->id,
            'file' => \Illuminate\Http\UploadedFile::fake()->image('herida.jpg', 100, 100),
        ]);

        $upload->assertOk()->assertJsonPath('kind', 'media');

        $this->actingAs($doctor)->postJson(route('v2.residente.attachment.confirm'), [
            'token' => $upload->json('token'),
            'destination' => 'media',
            'consultation_id' => $consultation->id,
        ])->assertOk()->assertJsonPath('type', 'media');

        $this->assertDatabaseHas('clinical_media', [
            'patient_id' => $patient->id,
            'consultation_id' => $consultation->id,
            'media_type' => 'photo',
            'created_by_user_id' => $doctor->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'clinical_media.created',
            'actor_user_id' => $doctor->id,
        ]);
    }

    public function test_adjunto_pdf_va_a_resultados_con_archivo(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $org = Organization::create(['name' => 'Org R13', 'slug' => 'org-r13', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $upload = $this->actingAs($doctor)->postJson(route('v2.residente.attachment.upload'), [
            'patient_id' => $patient->id,
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('laboratorio.pdf', '%PDF-1.4 contenido de prueba'),
        ]);

        $upload->assertOk()
            ->assertJsonPath('kind', 'result')
            ->assertJsonPath('interpretable', true);

        $this->actingAs($doctor)->postJson(route('v2.residente.attachment.confirm'), [
            'token' => $upload->json('token'),
            'destination' => 'result',
            'title' => 'Química sanguínea',
        ])->assertOk()->assertJsonPath('type', 'result');

        $this->assertDatabaseHas('clinical_results', [
            'patient_id' => $patient->id,
            'title' => 'Química sanguínea',
            'created_by_user_id' => $doctor->id,
        ]);
        $this->assertDatabaseHas('stored_files', [
            'uploaded_by_user_id' => $doctor->id,
            'original_name' => 'laboratorio.pdf',
        ]);
    }

    public function test_adjunto_no_cruza_a_paciente_ajeno(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $org = Organization::create(['name' => 'Org R14', 'slug' => 'org-r14', 'status' => 'active']);
        $doctorA = $this->makeDoctor($org->id);
        $doctorB = $this->makeDoctor($org->id);
        $patientOfB = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctorB->id,
        ]);

        $this->actingAs($doctorA)->postJson(route('v2.residente.attachment.upload'), [
            'patient_id' => $patientOfB->id,
            'file' => \Illuminate\Http\UploadedFile::fake()->image('foto.jpg'),
        ])->assertNotFound();
    }

    public function test_interpretacion_cacheada_no_llama_ia(): void
    {
        $org = Organization::create(['name' => 'Org R15', 'slug' => 'org-r15', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $result = \App\Models\ClinicalResult::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'title' => 'Biometría',
            'observed_at' => now(),
            'created_by_user_id' => $doctor->id,
            'ai_summary_text' => '**Resumen previo de prueba**',
            'ai_summary_result_text_hash' => hash('sha256', ''),
        ]);

        $this->actingAs($doctor)->postJson(route('v2.residente.result.interpret'), [
            'result_id' => $result->id,
        ])->assertOk()
            ->assertJsonPath('cached', true)
            ->assertJsonPath('summary', '**Resumen previo de prueba**');
    }

    public function test_transcripcion_exige_audio(): void
    {
        $org = Organization::create(['name' => 'Org R16', 'slug' => 'org-r16', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);

        $this->actingAs($doctor)->postJson(route('v2.residente.transcribe'), [])
            ->assertStatus(422);
    }

    /**
     * Regla #12: la capacidad de cálculo nutricional (VCT + macros) está
     * registrada como tool en AMBOS scopes del Residente — el de consultorio
     * (módulo Dietas) y el del expediente (donde la bariatra arma el plan).
     */
    public function test_tool_de_nutricion_registrada_en_ambos_agentes(): void
    {
        $org = Organization::create(['name' => 'Org R17', 'slug' => 'org-r17', 'status' => 'active']);
        $doctor = $this->makeDoctor($org->id);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $consultorio = new \App\Ai\Agents\ResidenteConsultorio($doctor, 'dietas');
        $expediente = new \App\Ai\Agents\ResidenteExpediente($doctor, $patient);

        $classNames = fn (iterable $tools): array => array_map(
            fn ($t) => $t::class,
            is_array($tools) ? $tools : iterator_to_array($tools)
        );

        $this->assertContains(
            \App\Ai\Tools\NutritionPlanCalculatorTool::class,
            $classNames($consultorio->tools()),
        );
        $this->assertContains(
            \App\Ai\Tools\NutritionPlanCalculatorTool::class,
            $classNames($expediente->tools()),
        );
    }
}