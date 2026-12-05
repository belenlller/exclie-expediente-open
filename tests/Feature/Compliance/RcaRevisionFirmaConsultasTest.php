<?php

namespace Tests\Feature\Compliance;

use App\Models\Consultation;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\IssuedDocument;
use App\Models\User;
use App\Models\UserCustomization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Revisión independiente (Auditoría, 2026-11-28) de prog/consultas-acceso, H12. Sin aserciones: escribe TSV en RCA_OUT.
 * 1) Compuerta de firma sin desbloquear la e.firma: 423 = pasó la compuerta (firmaría si desbloquea); 403/404 = no.
 * 2) Sustitución entre autor y titular (los dos legítimos) con la e.firma de prueba del SAT.
 * 3) Quién ve el PDF de un documento firmado (R65).
 */
class RcaRevisionFirmaConsultasTest extends TestCase
{
    use EfirmaTestContext;
    use RefreshDatabase;

    private string $out;

    /** @var array<string, User> */
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEfirma();
        Role::findOrCreate('Super Admin', 'web');
        $this->out = getenv('RCA_OUT') ?: storage_path('framework/testing/rca_firma.tsv');
        $this->u['firmante'] = $this->doctor;
        foreach (['otro' => 'Médico', 'colega' => 'Médico', 'invitado' => 'Médico', 'superA' => 'Super Admin'] as $a => $rol) {
            $x = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
            $x->assignRole($rol);
            $x->organizations()->attach($this->org->id);
            UserCustomization::create(['user_id' => $x->id, 'ux_overrides' => ['compliance_2026' => true]]);
            $this->u[$a] = $x;
        }
        $this->patient->doctors()->attach($this->u['otro']->id, ['role' => 'owner', 'permissions' => json_encode(['view_all_consultations' => true]), 'access_granted_at' => now()]);
        $this->patient->doctors()->attach($this->u['colega']->id, ['role' => 'guest', 'permissions' => json_encode(['view_all_consultations' => true]), 'access_granted_at' => now()]);
        $this->patient->doctors()->attach($this->u['invitado']->id, ['role' => 'guest', 'permissions' => json_encode(['view_all_consultations' => false]), 'access_granted_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fila(string ...$campos): void
    {
        file_put_contents($this->out, implode("\t", array_map(fn ($c) => str_replace(["\t", "\n"], ' ', $c), $campos))."\n", FILE_APPEND);
    }

    private function consulta(string $autor, ?string $titular): Consultation
    {
        $doc = $titular ? Doctor::firstOrCreate(['user_id' => $this->u[$titular]->id], ['organization_id' => $this->org->id, 'first_name' => 'Dr', 'paternal_last_name' => 'Ficticio']) : null;
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'doctor_id' => $doc?->id, 'created_by_user_id' => $this->u[$autor]->id, 'consulted_at' => '2019-06-01 09:30:00']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => 'Biometría hemática']);
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Medicamento ficticio', 'dosage' => '500 mg',
            'frequency' => 'cada 8 horas', 'duration' => '5 días', 'route' => 'Oral']);

        return $c;
    }

    public function test_compuerta_de_firma(): void
    {
        $consultas = [
            'C-autor=firmante,titular=firmante' => ['firmante', 'firmante'],
            'C-autor=otro,titular=firmante' => ['otro', 'firmante'],
            'C-autor=firmante,titular=otro' => ['firmante', 'otro'],
            'C-autor=otro,titular=otro' => ['otro', 'otro'],
            'C-autor=otro,titular=nulo' => ['otro', null],
        ];
        foreach ($consultas as $ck => [$autor, $titular]) {
            $c = $this->consulta($autor, $titular);
            foreach (array_keys($this->u) as $a) {
                $rutas = [
                    'receta' => fn () => $this->actingAs($this->u[$a])->postJson(route('issued-documents.prescription', $c)),
                    'orden' => fn () => $this->actingAs($this->u[$a])->postJson(route('issued-documents.study-order', $c)),
                    'nota' => fn () => $this->actingAs($this->u[$a])->postJson(route('issued-documents.consultation-note', $c)),
                    'constancia' => fn () => $this->actingAs($this->u[$a])->postJson(route('issued-documents.narrative', [$c, 'constancia']), ['cuerpo' => 'Se hace constar que acudió a consulta.']),
                    'informe' => fn () => $this->actingAs($this->u[$a])->postJson(route('issued-documents.narrative', [$c, 'informe']), ['cuerpo' => 'Informe médico ficticio.']),
                    'referencia' => fn () => $this->actingAs($this->u[$a])->postJson(route('issued-documents.narrative', [$c, 'referencia']), ['cuerpo' => 'Referencia ficticia.', 'destino' => 'Especialista ficticio']),
                ];
                foreach ($rutas as $accion => $fn) {
                    $r = $fn();
                    $this->fila('firma', $ck, $a, $accion, (string) $r->status(), '', (string) ($r->json('message') ?? ''));
                }
            }
        }
        $this->assertTrue(true);
    }

    /** Autor y titular firman la orden sobre la misma consulta: la segunda firma sustituye a la primera. */
    public function test_sustitucion_entre_autor_y_titular(): void
    {
        $cookie = $this->unlockEfirma();
        foreach (['orden' => 'issued-documents.study-order', 'nota' => 'issued-documents.consultation-note'] as $accion => $ruta) {
            // Consulta escrita por el firmante; el titular es «otro», que firmó primero la versión vigente.
            $c = $this->consulta('firmante', 'otro');
            $primera = $this->signing($cookie)->postJson(route($ruta, $c));
            $previa = IssuedDocument::where('source_id', $c->id)->latest('id')->first();
            if ($previa) {
                DB::table('issued_documents')->where('id', $previa->id)->update(['issuer_user_id' => $this->u['otro']->id]);
            }
            ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => 'Radiografía de tórax PA']);
            Consultation::withoutGlobalScopes()->whereKey($c->id)->update(['plan' => 'PLAN CORREGIDO POR EL AUTOR']);
            $r = $this->signing($cookie)->postJson(route($ruta, $c));
            $canceladas = IssuedDocument::where('source_id', $c->id)->where('status', IssuedDocument::STATUS_CANCELLED)->count();
            $msg = (string) ($r->json('message') ?? '').' '.json_encode($r->json('errors') ?? []);
            $this->fila('sustitucion', 'autor=firmante,titular=otro(firmó primero)', 'firmante', $accion, $primera->status().'->'.$r->status(), 'canceladas='.$canceladas, $msg);
        }
        $this->assertTrue(true);
    }

    /** R65: quién abre el PDF de la nota firmada por el firmante sobre su propia consulta. */
    public function test_quien_ve_el_pdf_firmado(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consulta('firmante', 'firmante');
        $uuid = $this->signing($cookie)->postJson(route('issued-documents.consultation-note', $c))->json('documents.0.uuid');
        $doc = IssuedDocument::where('uuid', $uuid)->first();
        foreach (array_keys($this->u) as $a) {
            $r = $doc ? $this->actingAs($this->u[$a])->get(route('issued-documents.pdf', $doc)) : null;
            $this->fila('pdf', 'nota de C-autor=firmante', $a, 'ver_pdf', (string) ($r?->status() ?? 'sin-doc'), '', '');
        }
        $this->assertTrue(true);
    }
}
