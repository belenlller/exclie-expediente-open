<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\VirtualDoctorAiService;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\ClinicalMedia;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationImage;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión independiente (Auditoría, 2026-11-28) de prog/consultas-acceso: casos que dependen de los datos reales.
 * Sin aserciones: escribe TSV en RCA_OUT. Datos ficticios; permisos del seeder real.
 */
class RcaRevisionDatosConsultasTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->out = getenv('RCA_OUT') ?: storage_path('framework/testing/rca_datos.tsv');
        Storage::fake('public');
        $this->mock(VirtualDoctorAiService::class, function ($m) {
            $m->shouldReceive('askForConsultation')->andReturn('RESPUESTA-RCA');
            $m->shouldReceive('getLastUsage')->andReturn(null);
            $m->shouldReceive('getLastUsedModel')->andReturn(null);
        });
        $this->orgA = Organization::create(['name' => 'Org A RCA', 'slug' => 'org-a-rcad-'.uniqid(), 'status' => 'active']);
        $this->orgB = Organization::create(['name' => 'Org B RCA', 'slug' => 'org-b-rcad-'.uniqid(), 'status' => 'active']);
    }

    private function usuario(string $alias, string $rol, ?Organization $org, bool $ficha = true): User
    {
        $u = User::factory()->create([
            'email' => strtolower($alias).'-'.uniqid().'@example.test', 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org?->id,
        ]);
        $u->assignRole($rol);
        if ($org) {
            $u->organizations()->attach($org->id);
        }
        if ($rol === 'Médico' && $ficha) {
            Doctor::factory()->create(['organization_id' => $org?->id ?? $this->orgA->id, 'user_id' => $u->id]);
        }

        return $u;
    }

    private function fila(string $caso, string $actor, string $accion, $r, string $efecto = ''): void
    {
        $st = is_object($r) ? $r->getStatusCode() : (string) $r;
        $msg = '';
        if (is_object($r) && $st >= 300) {
            $j = json_decode((string) $r->getContent(), true);
            $msg = is_array($j) ? (string) ($j['message'] ?? '') : ($r->exception ? class_basename($r->exception).': '.$r->exception->getMessage() : '');
            if ($st >= 300 && $st < 400) {
                $msg = 'redirect '.parse_url((string) $r->headers->get('location'), PHP_URL_PATH).(session('error') ? ' | flash: '.session('error') : '');
            }
        }
        file_put_contents($this->out, implode("\t", ['datos', $caso, $actor, $accion, (string) $st, $efecto, str_replace(["\t", "\n"], ' ', mb_substr($msg, 0, 160))])."\n", FILE_APPEND);
    }

    private function enSavepoint(\Closure $fn): void
    {
        DB::beginTransaction();
        try {
            $fn();
        } finally {
            DB::rollBack();
        }
    }

    private function pivote(Patient $p, User $u, string $role = 'owner', bool $all = true, $expira = null): void
    {
        DB::table('doctor_patient')->insert([
            'patient_id' => $p->id, 'user_id' => $u->id, 'role' => $role,
            'permissions' => json_encode(['view_all_consultations' => $all]), 'access_granted_at' => now(),
            'access_expires_at' => $expira, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** D1: una instalación donde el rol Médico no tiene «editar consulta». La médica trabaja sobre su propia consulta. */
    public function test_d1_medico_sin_permiso_editar_consulta(): void
    {
        $med = $this->usuario('med', 'Médico', $this->orgA);
        Role::findByName('Médico', 'web')->revokePermissionTo('editar consulta');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $p = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $med->id]);
        $this->pivote($p, $med);
        $c = Consultation::factory()->create(['organization_id' => $this->orgA->id, 'patient_id' => $p->id,
            'doctor_id' => Doctor::where('user_id', $med->id)->value('id'), 'created_by_user_id' => $med->id]);
        $dx = ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'J00', 'description' => 'Dx', 'is_primary' => true]);
        Storage::disk('public')->put("clinical_photos/{$p->id}/d1.jpg", 'x');
        $img = ConsultationImage::create(['consultation_id' => $c->id, 'path' => "clinical_photos/{$p->id}/d1.jpg"]);

        $casos = [
            'ed_rapido' => fn () => $this->actingAs($med)->put(route('v2.patients.consultations.update', [$p, $c]), ['plan' => 'X']),
            'ed_completa' => fn () => $this->actingAs($med)->put(route('v2.consultations.update', $c), ['patient_id' => $p->id, 'plan' => 'X']),
            'dx_agregar' => fn () => $this->actingAs($med)->postJson(route('consultations.diagnoses.store', $c), ['code_system' => 'icd10', 'code' => 'Z00', 'description' => 'D1']),
            'dx_quitar' => fn () => $this->actingAs($med)->deleteJson(route('consultations.diagnoses.destroy', [$c, $dx])),
            'foto_subir' => fn () => $this->actingAs($med)->postJson(route('clinical.consultations.photos.store', $c), ['image' => UploadedFile::fake()->image('d1.jpg')]),
            'foto_borrar' => fn () => $this->actingAs($med)->deleteJson(route('clinical.consultations.photos.destroy', [$c, $img])),
            'media_subir' => fn () => $this->actingAs($med)->postJson(route('consultations.media.store', $c), ['file' => UploadedFile::fake()->create('d1.pdf', 10, 'application/pdf')]),
            'vd_guarda' => fn () => $this->actingAs($med)->postJson(route('clinical.consultations.virtual-doctor', $c), ['question' => '¿Algo?']),
        ];
        foreach ($casos as $accion => $fn) {
            $this->enSavepoint(function () use ($fn, $accion, $c) {
                $r = $fn();
                $ef = $accion === 'vd_guarda'
                    ? 'guardada='.(str_contains((string) Consultation::withoutGlobalScopes()->find($c->id)->virtual_doctor_notes, 'RESPUESTA-RCA') ? 'si' : 'no')
                    : '';
                $this->fila('D1 rol Médico sin «editar consulta», consulta propia', 'medica-autora', $accion, $r, $ef);
            });
        }
        $this->assertTrue(true);
    }

    /** D2-D4: aprobación cuando el titular falta o no tiene usuario, y médico sin ficha Doctor. */
    public function test_d2_aprobar_sin_titular_util(): void
    {
        $medConFicha = $this->usuario('medficha', 'Médico', $this->orgA);
        $medSinFicha = $this->usuario('medsinficha', 'Médico', $this->orgA, false);
        $enf = $this->usuario('enf', 'Enfermería', $this->orgA);
        $super = $this->usuario('super', 'Super Admin', $this->orgA);
        $p = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $medConFicha->id]);
        foreach ([$medConFicha, $medSinFicha] as $m) {
            $this->pivote($p, $m);
        }
        $fichaSinUsuario = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => null]);
        $titulares = [
            'doctor_id nulo' => null,
            'doctor_id de ficha sin usuario' => $fichaSinUsuario->id,
            'doctor_id del médico con ficha' => Doctor::where('user_id', $medConFicha->id)->value('id'),
        ];
        foreach ($titulares as $caso => $docId) {
            $c = Consultation::factory()->create(['organization_id' => $this->orgA->id, 'patient_id' => $p->id, 'doctor_id' => $docId,
                'created_by_user_id' => $enf->id, 'created_by' => $enf->id, 'is_approved' => false]);
            foreach (['medico-con-ficha' => $medConFicha, 'medico-sin-ficha' => $medSinFicha, 'super-admin' => $super] as $alias => $u) {
                $this->enSavepoint(function () use ($u, $c, $caso, $alias) {
                    $lista = $this->actingAs($u)->get(route('v2.consultations.pending-approval'));
                    $ids = collect($lista->original?->getData()['page']['props']['pendingConsultations']['data'] ?? [])->pluck('id')->map(fn ($i) => (int) $i)->all();
                    $this->fila("D2 aprobar: {$caso}", $alias, 'pendientes', $lista, 'la_ve='.(in_array((int) $c->id, $ids, true) ? 'si' : 'no'));
                    $r = $this->actingAs($u)->post(route('v2.consultations.approve', $c));
                    $this->fila("D2 aprobar: {$caso}", $alias, 'aprobar_v2', $r, 'aprobada='.(Consultation::withoutGlobalScopes()->find($c->id)->is_approved ? 'si' : 'no'));
                });
            }
        }
        $this->assertTrue(true);
    }

    /** D5-D8: compuerta de lectura (readRecord) con datos atípicos. */
    public function test_d5_lecturas_con_datos_atipicos(): void
    {
        $med = $this->usuario('med', 'Médico', $this->orgA);
        $super = $this->usuario('super', 'Super Admin', $this->orgB);
        $sinOrg = $this->usuario('sinorg', 'Médico', null, false);
        $sinOrg->organizations()->attach($this->orgA->id);

        // D5: paciente de otro establecimiento con consulta en el establecimiento actual (paciente movido o heredado).
        $pB = Patient::factory()->create(['organization_id' => $this->orgB->id, 'created_by_user_id' => $med->id]);
        $this->pivote($pB, $med);
        $cMixta = Consultation::factory()->create(['organization_id' => $this->orgA->id, 'patient_id' => $pB->id, 'created_by_user_id' => $med->id,
            'doctor_id' => Doctor::where('user_id', $med->id)->value('id')]);
        // D6: el autor perdió el acceso temporal al paciente (pivote vencido).
        $pV = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => null]);
        $this->pivote($pV, $med, 'guest', true, now()->subDay());
        $cVencida = Consultation::factory()->create(['organization_id' => $this->orgA->id, 'patient_id' => $pV->id, 'created_by_user_id' => $med->id,
            'doctor_id' => Doctor::where('user_id', $med->id)->value('id')]);
        // D7 y D8: consulta normal del médico, leída por Super Admin con otro establecimiento actual y por un usuario sin establecimiento actual.
        $pA = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $med->id]);
        $this->pivote($pA, $med);
        $this->pivote($pA, $sinOrg);
        $cNormal = Consultation::factory()->create(['organization_id' => $this->orgA->id, 'patient_id' => $pA->id, 'created_by_user_id' => $med->id,
            'doctor_id' => Doctor::where('user_id', $med->id)->value('id')]);
        foreach ([$cMixta, $cVencida, $cNormal] as $c) {
            ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Medicamento RCA', 'dosage' => '1', 'frequency' => '8 h', 'duration' => '5 días']);
        }

        $casos = [
            ['D5 paciente de otro establecimiento, consulta del actual', 'medico-autor', $med, $cMixta],
            ['D6 autor con pivote vencido', 'medico-autor', $med, $cVencida],
            ['D7 Super Admin con otro establecimiento actual', 'super-admin', $super, $cNormal],
            ['D8 usuario con current_organization_id nulo', 'medico-sin-org-actual', $sinOrg, $cNormal],
        ];
        foreach ($casos as [$caso, $alias, $u, $c]) {
            $rutas = [
                'abrir' => fn () => $this->actingAs($u)->get(route('v2.consultations.show', $c)),
                'rx_v2' => fn () => $this->actingAs($u)->get(route('v2.consultations.print-prescription', $c)),
                'fotos_lista' => fn () => $this->actingAs($u)->getJson(route('clinical.consultations.photos.index', $c)),
                'aseg_formato' => fn () => $this->actingAs($u)->get(route('clinical.consultations.insurance-form', [$c, 'axa'])),
                'dx_lista' => fn () => $this->actingAs($u)->getJson(route('consultations.diagnoses.index', $c)),
                'foto_subir' => fn () => $this->actingAs($u)->postJson(route('clinical.consultations.photos.store', $c), ['image' => UploadedFile::fake()->image('d.jpg')]),
            ];
            foreach ($rutas as $accion => $fn) {
                $this->enSavepoint(function () use ($fn, $caso, $alias, $accion) {
                    $this->fila($caso, $alias, $accion, $fn());
                });
            }
        }
        $this->assertTrue(true);
    }
}
