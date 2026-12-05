<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\VirtualDoctorAiService;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\AddDiagnosisTool;
use App\Mcp\Tools\Emr\CreatePrescriptionTool;
use App\Mcp\Tools\Emr\UpdateConsultationTool;
use App\Models\ClinicalMedia;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationImage;
use App\Models\ConsultationInsuranceReport;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\MedicalReport;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientShare;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Revisión independiente (Auditoría, 2026-11-28) de prog/consultas-acceso. Matriz usuario × acción, sin aserciones:
 * cada celda corre dentro de un savepoint que se revierte y escribe una línea TSV en RCA_OUT
 * (variante, consulta, actor, acción, estado HTTP o MCP, efecto, mensaje). Se corre igual contra el código de antes
 * (a87eccb2) y el de después (f3123ff0). Datos ficticios; permisos del RolesAndPermissionsSeeder real.
 *
 * Variantes de paciente: P1a (todos con fila propia en doctor_patient, el equipo como invitado con vista completa,
 * como lo deja DoctorTeamService::addMember), P1b (igual, pero el equipo sin fila propia: ve por su principal),
 * P0 (creado por la médica principal, sin ninguna fila en doctor_patient), Pleg (heredado: sin creador ni filas).
 * Consultas por paciente: Cmed (autora y titular medA), Cdual (autor medX, titular medA), Cenf (capturó enfermería
 * del equipo, titular medA, sin aprobar), Crec (capturó recepción del equipo, titular medA, sin aprobar).
 */
class RcaRevisionMatrizConsultasTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgZ;

    /** @var array<string, User> */
    private array $u = [];

    /** @var array<string, Doctor> */
    private array $doc = [];

    private string $out;

    private const ACTORES = ['medA', 'medX', 'colega', 'invitado', 'asistMed', 'recep', 'enf', 'adminA', 'adminZ', 'superA'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->out = getenv('RCA_OUT') ?: storage_path('framework/testing/rca_matriz.tsv');
        Storage::fake('public');
        Storage::fake('legacy_v1');
        $this->mock(VirtualDoctorAiService::class, function ($m) {
            $m->shouldReceive('askForConsultation')->andReturn('RESPUESTA-RCA');
            $m->shouldReceive('getLastUsage')->andReturn(null);
            $m->shouldReceive('getLastUsedModel')->andReturn(null);
        });

        $this->orgA = Organization::create(['name' => 'Org A RCA', 'slug' => 'org-a-rca-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z RCA', 'slug' => 'org-z-rca-'.uniqid(), 'status' => 'active']);

        $roles = [
            'medA' => 'Médico', 'medX' => 'Médico', 'colega' => 'Médico', 'invitado' => 'Médico', 'asistMed' => 'Médico',
            'recep' => 'Asistente', 'enf' => 'Enfermería', 'adminA' => 'Administrador', 'adminZ' => 'Administrador',
            'superA' => 'Super Admin',
        ];
        foreach ($roles as $alias => $rol) {
            $org = $alias === 'adminZ' ? $this->orgZ : $this->orgA;
            $user = User::factory()->create([
                'email' => strtolower($alias).'-'.uniqid().'@example.test', 'is_onboarding_complete' => true,
                'is_active' => true, 'current_organization_id' => $org->id,
            ]);
            $user->assignRole($rol);
            $user->organizations()->attach($org->id);
            $this->u[$alias] = $user;
            if ($rol === 'Médico') {
                $this->doc[$alias] = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $user->id]);
            }
        }
        foreach (['asistMed', 'recep', 'enf'] as $m) {
            DB::table('doctor_team_members')->insert([
                'organization_id' => $this->orgA->id, 'principal_user_id' => $this->u['medA']->id,
                'member_user_id' => $this->u[$m]->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/informes-test/rca-*.pdf')) ?: [] as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    public function test_variante_P1a(): void
    {
        $this->correr('P1a');
        $this->assertTrue(true);
    }

    public function test_variante_P1b(): void
    {
        $this->correr('P1b');
        $this->assertTrue(true);
    }

    public function test_variante_P0(): void
    {
        $this->correr('P0');
        $this->assertTrue(true);
    }

    public function test_variante_Pleg(): void
    {
        $this->correr('Pleg');
        $this->assertTrue(true);
    }

    // ---------------------------------------------------------------- escenario

    private function paciente(string $v): Patient
    {
        $p = Patient::factory()->create([
            'organization_id' => $this->orgA->id,
            'created_by_user_id' => $v === 'Pleg' ? null : $this->u['medA']->id,
        ]);
        $piv = fn (string $a, string $role, bool $all) => DB::table('doctor_patient')->insert([
            'patient_id' => $p->id, 'user_id' => $this->u[$a]->id, 'role' => $role,
            'permissions' => json_encode(['view_all_consultations' => $all]), 'access_granted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if (in_array($v, ['P1a', 'P1b'], true)) {
            $piv('medA', 'owner', true);
            $piv('medX', 'guest', true);
            $piv('colega', 'guest', true);
            $piv('invitado', 'guest', false);
        }
        if ($v === 'P1a') {
            foreach (['asistMed', 'recep', 'enf'] as $m) {
                $piv($m, 'guest', true);
            }
        }

        return $p;
    }

    /** @return array<string, array{c: Consultation, f: array}> */
    private function consultas(Patient $p): array
    {
        $plantilla = PrescriptionTemplate::create([
            'user_id' => $this->u['medA']->id, 'type' => 'insurance_report', 'name' => 'Plantilla RCA', 'is_active' => false, 'layout_data' => [],
        ]);
        $defs = [
            'Cmed' => ['autor' => 'medA', 'created_by' => null, 'aprobada' => false],
            'Cdual' => ['autor' => 'medX', 'created_by' => null, 'aprobada' => false],
            'Cenf' => ['autor' => 'enf', 'created_by' => 'enf', 'aprobada' => false],
            'Crec' => ['autor' => 'recep', 'created_by' => 'recep', 'aprobada' => false],
        ];
        $res = [];
        foreach ($defs as $k => $d) {
            $c = Consultation::factory()->create([
                'organization_id' => $p->organization_id, 'patient_id' => $p->id, 'doctor_id' => $this->doc['medA']->id,
                'created_by_user_id' => $this->u[$d['autor']]->id,
                'created_by' => $d['created_by'] ? $this->u[$d['created_by']]->id : null,
                'is_approved' => $d['aprobada'], 'plan' => 'PLAN-ORIGINAL',
            ]);
            ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Medicamento RCA', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '5 días']);
            ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => 'Biometría hemática']);
            $dx = ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'J00', 'description' => 'Dx RCA', 'is_primary' => true]);
            $fotoPath = "clinical_photos/{$p->id}/rca-{$c->id}.jpg";
            Storage::disk('public')->put($fotoPath, 'jpeg-ficticio');
            $img = ConsultationImage::create(['consultation_id' => $c->id, 'path' => $fotoPath]);
            $legacyFile = "RCA{$c->id}.jpg";
            Storage::disk('legacy_v1')->put("driveg/{$legacyFile}", 'jpeg-ficticio');
            ConsultationImage::create(['consultation_id' => $c->id, 'path' => "legacy/RCA{$c->id}", 'legacy_drive_filename' => $legacyFile]);
            $rel = 'informes-test/rca-'.uniqid().'.pdf';
            $rep = ConsultationInsuranceReport::create([
                'consultation_id' => $c->id, 'user_id' => $this->u['medA']->id,
                'aseguradora_key' => 'demo', 'aseguradora_name' => 'Demo', 'pdf_path' => $rel, 'pdf_filename' => 'informe.pdf',
            ]);
            $mr = MedicalReport::create(['consultation_id' => $c->id, 'template_id' => $plantilla->id, 'external_data' => [], 'generated_at' => now()]);
            $res[$k] = ['c' => $c, 'f' => ['dx' => $dx, 'img' => $img, 'legacy' => $legacyFile, 'rep' => $rep, 'mr' => $mr]];
        }

        return $res;
    }

    private function correr(string $v): void
    {
        $p = $this->paciente($v);
        $cs = $this->consultas($p);
        $acciones = $this->acciones();

        foreach ($cs as $ck => $item) {
            foreach (self::ACTORES as $a) {
                foreach ($acciones as $nombre => [$fn, $solo]) {
                    if ($solo !== null && ! in_array($ck, $solo, true)) {
                        continue;
                    }
                    $this->celda($v, $ck, $a, $nombre, fn () => $fn($this->u[$a], $item['c'], $p, $item['f']));
                }
            }
        }

        // Por actor (no por consulta): lista de pendientes y enlace compartido del paciente.
        foreach (self::ACTORES as $a) {
            $this->celda($v, '-', $a, 'pendientes', function () use ($a, $cs) {
                $r = $this->actingAs($this->u[$a])->get(route('v2.consultations.pending-approval'));
                $ids = [];
                if ($r->status() === 200 && isset($r->original) && method_exists($r->original, 'getData')) {
                    $page = $r->original->getData()['page'] ?? [];
                    foreach (($page['props']['pendingConsultations']['data'] ?? []) as $row) {
                        $ids[] = (int) ($row['id'] ?? 0);
                    }
                }
                $mapa = [];
                foreach ($cs as $k => $it) {
                    if (in_array((int) $it['c']->id, $ids, true)) {
                        $mapa[] = $k;
                    }
                }

                return [$r->getStatusCode(), 'filas='.implode(',', $mapa), $this->msg($r)];
            });
            $this->celda($v, '-', $a, 'compartir', function () use ($a, $p) {
                $antes = PatientShare::withoutGlobalScopes()->count();
                $r = $this->actingAs($this->u[$a])->postJson(route('portal.patient-shares.store', $p), [
                    'doctor_email' => 'externo-rca@example.test', 'shared_categories' => ['diagnoses'],
                ]);

                return [$r->status(), 'creados='.(PatientShare::withoutGlobalScopes()->count() - $antes), $this->msg($r)];
            });
        }
    }

    /** @return array<string, array{0: \Closure, 1: ?array}> */
    private function acciones(): array
    {
        $pdf = ['Cmed', 'Crec'];
        $pend = ['Cenf', 'Crec'];
        $plan = fn (Consultation $c) => Consultation::withoutGlobalScopes()->find($c->id)?->plan;

        return [
            'abrir' => [fn ($u, $c) => $this->http($this->actingAs($u)->get(route('v2.consultations.show', $c))), null],
            'ed_rapido' => [function ($u, $c, $p) use ($plan) {
                $r = $this->actingAs($u)->put(route('v2.patients.consultations.update', [$p, $c]), ['plan' => 'PLAN-RCA', 'doctor_id' => $this->doc['medA']->id]);

                return [$r->status(), 'plan='.($plan($c) === 'PLAN-RCA' ? 'cambia' : 'igual'), $this->msg($r)];
            }, null],
            'ed_completa' => [function ($u, $c, $p) use ($plan) {
                $r = $this->actingAs($u)->put(route('v2.consultations.update', $c), ['patient_id' => $p->id, 'doctor_id' => $this->doc['medA']->id, 'plan' => 'PLAN-RCA']);

                return [$r->status(), 'plan='.($plan($c) === 'PLAN-RCA' ? 'cambia' : 'igual'), $this->msg($r)];
            }, null],
            'dx_agregar' => [function ($u, $c) {
                $antes = ConsultationDiagnosis::where('consultation_id', $c->id)->count();
                $r = $this->actingAs($u)->postJson(route('consultations.diagnoses.store', $c), ['code_system' => 'icd10', 'code' => 'Z00', 'description' => 'Agregado RCA']);

                return [$r->status(), 'dx+'.(ConsultationDiagnosis::where('consultation_id', $c->id)->count() - $antes), $this->msg($r)];
            }, null],
            'dx_cambiar' => [function ($u, $c, $p, $f) {
                $r = $this->actingAs($u)->putJson(route('consultations.diagnoses.update', [$c, $f['dx']]), ['code_system' => 'icd10', 'code' => 'Z01', 'description' => 'Cambiado RCA']);

                return [$r->status(), 'code='.ConsultationDiagnosis::find($f['dx']->id)?->code, $this->msg($r)];
            }, null],
            'dx_quitar' => [function ($u, $c, $p, $f) {
                $r = $this->actingAs($u)->deleteJson(route('consultations.diagnoses.destroy', [$c, $f['dx']]));

                return [$r->status(), 'existe='.(ConsultationDiagnosis::find($f['dx']->id) ? 'si' : 'no'), $this->msg($r)];
            }, null],
            'foto_subir' => [function ($u, $c) {
                $antes = ConsultationImage::where('consultation_id', $c->id)->count();
                $r = $this->actingAs($u)->postJson(route('clinical.consultations.photos.store', $c), ['image' => UploadedFile::fake()->image('rca.jpg')]);

                return [$r->status(), 'fotos+'.(ConsultationImage::where('consultation_id', $c->id)->count() - $antes), $this->msg($r)];
            }, null],
            'foto_borrar' => [function ($u, $c, $p, $f) {
                Storage::disk('public')->put($f['img']->path, 'jpeg-ficticio');
                $r = $this->actingAs($u)->deleteJson(route('clinical.consultations.photos.destroy', [$c, $f['img']]));

                return [$r->status(), 'existe='.(ConsultationImage::find($f['img']->id) ? 'si' : 'no'), $this->msg($r)];
            }, null],
            'media_subir' => [function ($u, $c) {
                $antes = ClinicalMedia::withoutGlobalScopes()->where('consultation_id', $c->id)->count();
                $r = $this->actingAs($u)->postJson(route('consultations.media.store', $c), ['file' => UploadedFile::fake()->create('rca.pdf', 10, 'application/pdf')]);

                return [$r->status(), 'media+'.(ClinicalMedia::withoutGlobalScopes()->where('consultation_id', $c->id)->count() - $antes), $this->msg($r)];
            }, null],
            'res_adjunto' => [function ($u, $c, $p) {
                $token = (string) Str::uuid();
                Storage::disk('public')->put("residente-staging/{$token}.pdf", '%PDF-1.4 rca');
                cache()->put("residente.attach.{$token}", [
                    'user_id' => $u->id, 'patient_id' => $p->id, 'disk' => 'public', 'path' => "residente-staging/{$token}.pdf",
                    'mime' => 'application/pdf', 'size' => 12, 'original_name' => 'adjunto.pdf', 'kind' => 'media', 'media_type' => 'document',
                ], now()->addHours(2));
                $antes = ClinicalMedia::withoutGlobalScopes()->where('consultation_id', $c->id)->count();
                $r = $this->actingAs($u)->postJson(route('v2.residente.attachment.confirm'), ['token' => $token, 'destination' => 'media', 'consultation_id' => $c->id]);

                return [$r->status(), 'media+'.(ClinicalMedia::withoutGlobalScopes()->where('consultation_id', $c->id)->count() - $antes), $this->msg($r)];
            }, null],
            'rx_v1' => [fn ($u, $c) => $this->http($this->actingAs($u)->get(route('clinical.consultations.print-prescription', $c))), $pdf],
            'rx_v2' => [fn ($u, $c) => $this->http($this->actingAs($u)->get(route('v2.consultations.print-prescription', $c))), $pdf],
            'orden_pdf' => [fn ($u, $c) => $this->http($this->actingAs($u)->get(route('clinical.consultations.print-study-order', $c))), $pdf],
            'aseg_pdf(302=pasa)' => [fn ($u, $c) => $this->http($this->actingAs($u)->get(route('clinical.consultations.print-insurance-report', $c))), null],
            'aseg_formato' => [fn ($u, $c) => $this->http($this->actingAs($u)->get(route('clinical.consultations.insurance-form', [$c, 'axa']))), $pdf],
            'inf_lista' => [fn ($u, $c) => $this->http($this->actingAs($u)->getJson(route('clinical.consultations.informes.index', $c))), null],
            'inf_descarga' => [function ($u, $c, $p, $f) {
                $this->pdfInforme($f['rep']);

                return $this->http($this->actingAs($u)->get(route('clinical.consultations.informes.download', $f['rep'])));
            }, null],
            'inf_borrar' => [function ($u, $c, $p, $f) {
                $this->pdfInforme($f['rep']);
                $r = $this->actingAs($u)->deleteJson(route('clinical.consultations.informes.destroy', $f['rep']));

                return [$r->status(), 'existe='.(ConsultationInsuranceReport::find($f['rep']->id) ? 'si' : 'no'), $this->msg($r)];
            }, null],
            'mr_generar(422=pasa)' => [fn ($u, $c) => $this->http($this->actingAs($u)->postJson(route('clinical.consultations.medical-reports.store', $c), [])), null],
            'mr_lista' => [fn ($u, $c) => $this->http($this->actingAs($u)->getJson(route('clinical.consultations.medical-reports.index', $c))), null],
            'mr_regenerar' => [fn ($u, $c, $p, $f) => $this->http($this->actingAs($u)->get(route('clinical.medical-reports.regenerate', $f['mr']))), $pdf],
            'dx_lista' => [fn ($u, $c) => $this->http($this->actingAs($u)->getJson(route('consultations.diagnoses.index', $c))), null],
            'media_lista' => [fn ($u, $c) => $this->http($this->actingAs($u)->getJson(route('consultations.media.index', $c))), null],
            'fotos_lista' => [fn ($u, $c) => $this->http($this->actingAs($u)->getJson(route('clinical.consultations.photos.index', $c))), null],
            'legacy_img' => [fn ($u, $c, $p, $f) => $this->http($this->actingAs($u)->get(route('clinical.consultations.legacy-image', [$c, $f['legacy']]))), null],
            'vd_guarda' => [function ($u, $c) {
                $r = $this->actingAs($u)->postJson(route('clinical.consultations.virtual-doctor', $c), ['question' => '¿Algo que vigilar?']);
                $notas = (string) Consultation::withoutGlobalScopes()->find($c->id)?->virtual_doctor_notes;

                return [$r->status(), 'guardada='.(str_contains($notas, 'RESPUESTA-RCA') ? 'si' : 'no'), $this->msg($r)];
            }, null],
            'aprobar_v2' => [function ($u, $c) {
                $r = $this->actingAs($u)->post(route('v2.consultations.approve', $c));

                return [$r->status(), 'aprobada='.(Consultation::withoutGlobalScopes()->find($c->id)?->is_approved ? 'si' : 'no'), $this->msg($r)];
            }, $pend],
            'aprobar_v1' => [function ($u, $c) {
                $r = $this->actingAs($u)->post(route('clinical.consultations.approve', $c));

                return [$r->status(), 'aprobada='.(Consultation::withoutGlobalScopes()->find($c->id)?->is_approved ? 'si' : 'no'), $this->msg($r)];
            }, $pend],
            'mcp_editar' => [function ($u, $c) use ($plan) {
                $resp = EmrServer::actingAs($u)->tool(UpdateConsultationTool::class, ['consultation_id' => $c->id, 'plan' => 'PLAN-RCA']);

                return $this->mcp($resp, 'plan='.($plan($c) === 'PLAN-RCA' ? 'cambia' : 'igual'));
            }, null],
            'mcp_dx' => [function ($u, $c) {
                $antes = ConsultationDiagnosis::where('consultation_id', $c->id)->count();
                $resp = EmrServer::actingAs($u)->tool(AddDiagnosisTool::class, ['consultation_id' => $c->id, 'code' => 'Z00', 'description' => 'MCP RCA']);

                return $this->mcp($resp, 'dx+'.(ConsultationDiagnosis::where('consultation_id', $c->id)->count() - $antes));
            }, null],
            'mcp_receta' => [function ($u, $c) {
                $antes = ConsultationPrescription::where('consultation_id', $c->id)->count();
                $resp = EmrServer::actingAs($u)->tool(CreatePrescriptionTool::class, [
                    'consultation_id' => $c->id, 'medication' => 'Medicamento MCP', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '5 días',
                ]);

                return $this->mcp($resp, 'rx+'.(ConsultationPrescription::where('consultation_id', $c->id)->count() - $antes));
            }, null],
        ];
    }

    // ---------------------------------------------------------------- utilidades

    private function pdfInforme(ConsultationInsuranceReport $rep): void
    {
        $full = storage_path('app/'.$rep->pdf_path);
        @mkdir(dirname($full), 0775, true);
        file_put_contents($full, '%PDF-1.4 sintetico');
    }

    private function celda(string $v, string $ck, string $actor, string $accion, \Closure $fn): void
    {
        DB::beginTransaction();
        try {
            [$status, $efecto, $msg] = $fn();
        } catch (\Throwable $e) {
            [$status, $efecto, $msg] = ['EXC', '', class_basename($e).': '.$e->getMessage()];
        } finally {
            try {
                DB::rollBack();
            } catch (\Throwable) {
            }
        }
        $msg = mb_substr(str_replace(["\t", "\n", "\r"], ' ', (string) $msg), 0, 160);
        file_put_contents($this->out, implode("\t", [$v, $ck, $actor, $accion, (string) $status, (string) $efecto, $msg])."\n", FILE_APPEND);
    }

    private function http($r): array
    {
        return [$r->getStatusCode(), '', $this->msg($r)];
    }

    private function msg($r): string
    {
        $st = $r->getStatusCode();
        if ($st < 300) {
            return '';
        }
        $ct = (string) $r->headers->get('content-type');
        if (str_contains($ct, 'json')) {
            $j = json_decode((string) $r->getContent(), true);
            if (is_array($j)) {
                if (isset($j['errors']) && is_array($j['errors'])) {
                    return 'errors: '.implode('; ', array_map(fn ($e) => is_array($e) ? implode(',', $e) : (string) $e, $j['errors']));
                }

                return (string) ($j['message'] ?? $j['error'] ?? '');
            }
        }
        if ($st >= 300 && $st < 400) {
            $s = $r->baseResponse->headers->get('location');
            $errs = session('errors');
            $flash = session('error');

            return 'redirect '.parse_url((string) $s, PHP_URL_PATH).($flash ? ' | flash: '.$flash : '').($errs ? ' | errors: '.implode('; ', $errs->all()) : '');
        }
        if ($r->exception) {
            return class_basename($r->exception).': '.$r->exception->getMessage();
        }

        return '';
    }

    private function mcp($resp, string $efecto): array
    {
        $errs = (fn () => $this->errors())->call($resp);

        return [empty($errs) ? 'ok' : 'error', $efecto, implode(' | ', $errs)];
    }
}
