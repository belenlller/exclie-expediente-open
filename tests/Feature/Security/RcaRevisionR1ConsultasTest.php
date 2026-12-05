<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserCustomization;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Revisión independiente (Auditoría, 2026-11-28), antecedente R1: compuertas con Patient::visibleTo que ya existían.
 * Paciente creado por la médica principal sin ninguna fila en doctor_patient; miembros de su equipo. Sin aserciones:
 * TSV en RCA_OUT. 404 = la compuerta visibleTo lo bloqueó; cualquier otro código = pasó la compuerta.
 */
class RcaRevisionR1ConsultasTest extends TestCase
{
    use RefreshDatabase;

    public function test_compuertas_visible_to_con_paciente_sin_pivotes(): void
    {
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('public');
        $out = getenv('RCA_OUT') ?: storage_path('framework/testing/rca_r1.tsv');
        $org = Organization::create(['name' => 'Org R1', 'slug' => 'org-r1-'.uniqid(), 'status' => 'active']);
        $mk = function (string $alias, string $rol) use ($org) {
            $u = User::factory()->create(['email' => $alias.'-'.uniqid().'@example.test', 'is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $org->id]);
            $u->assignRole($rol);
            $u->organizations()->attach($org->id);
            UserCustomization::create(['user_id' => $u->id, 'ux_overrides' => ['compliance_2026' => true]]);

            return $u;
        };
        $medA = $mk('meda', 'Médico');
        $docA = Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $medA->id]);
        $miembros = ['asistMed' => $mk('asistmed', 'Médico'), 'recep' => $mk('recep', 'Asistente'), 'enf' => $mk('enf', 'Enfermería')];
        Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $miembros['asistMed']->id]);
        foreach ($miembros as $m) {
            DB::table('doctor_team_members')->insert(['organization_id' => $org->id, 'principal_user_id' => $medA->id,
                'member_user_id' => $m->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
        $p = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $medA->id]);
        $actores = ['medA' => $medA] + $miembros;

        foreach ($actores as $a => $u) {
            // Consulta escrita por el propio actor (autor) en el paciente sin pivotes, titular la médica principal.
            $c = Consultation::factory()->create(['organization_id' => $org->id, 'patient_id' => $p->id, 'doctor_id' => $docA->id, 'created_by_user_id' => $u->id]);
            ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Medicamento R1', 'dosage' => '1', 'frequency' => '8 h', 'duration' => '5 días']);
            $rutas = [
                'ResidenteController:78 chat expediente' => fn () => $this->actingAs($u)->postJson(route('v2.residente.chat'), ['message' => 'hola', 'scope' => 'expediente', 'patient_id' => $p->id]),
                'ResidenteController:596 confirmConsultation' => fn () => $this->actingAs($u)->postJson(route('v2.residente.consultation.confirm'), ['patient_id' => $p->id, 'reason' => 'Control R1']),
                'ResidenteController:675 confirmAntecedents' => fn () => $this->actingAs($u)->postJson(route('v2.residente.antecedent.confirm'), ['patient_id' => $p->id, 'antecedents' => [['antecedent_type' => 'PATOLOGICO', 'description' => 'Antecedente R1']]]),
                'ResidenteController:851 uploadAttachment' => fn () => $this->actingAs($u)->postJson(route('v2.residente.attachment.upload'), ['patient_id' => $p->id, 'file' => UploadedFile::fake()->create('r1.pdf', 10, 'application/pdf')]),
                'IssuedDocumentController:25 firmar receta' => fn () => $this->actingAs($u)->postJson(route('issued-documents.prescription', $c)),
                'SignedDocumentController:72 bySource' => fn () => $this->actingAs($u)->getJson(route('issued-documents.by-source', ['consulta', $c->id])),
                'SignedDocumentController:82 firmar orden (issue)' => fn () => $this->actingAs($u)->postJson(route('issued-documents.study-order', $c)),
                'ConsultationController print-prescription (readRecord)' => fn () => $this->actingAs($u)->get(route('v2.consultations.print-prescription', $c)),
                'PatientController::show (expediente)' => fn () => $this->actingAs($u)->get(route('v2.patients.show', $p)),
            ];
            foreach ($rutas as $accion => $fn) {
                DB::beginTransaction();
                try {
                    $r = $fn();
                    $msg = '';
                    if ($r->getStatusCode() >= 300) {
                        $j = json_decode((string) $r->getContent(), true);
                        $msg = is_array($j) ? (string) ($j['message'] ?? '') : ($r->exception ? class_basename($r->exception).': '.$r->exception->getMessage() : '');
                    }
                    file_put_contents($out, implode("\t", ['r1', 'P0 (autor el actor)', $a, $accion, (string) $r->getStatusCode(), '', str_replace(["\t", "\n"], ' ', mb_substr($msg, 0, 140))])."\n", FILE_APPEND);
                } catch (\Throwable $e) {
                    file_put_contents($out, implode("\t", ['r1', 'P0 (autor el actor)', $a, $accion, 'EXC', '', mb_substr($e->getMessage(), 0, 140)])."\n", FILE_APPEND);
                } finally {
                    DB::rollBack();
                }
            }
        }
        $this->assertTrue(true);
    }
}
