<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\MedicalTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

/**
 * Tamaño real del PDF de recetas y órdenes.
 * Bug 2026-10-02: sin config/dompdf.php el default era A4 y descuadraba la impresión en México.
 */
class PrintPaperSizeTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private Consultation $consultation;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $org = Organization::create(['name' => 'Org', 'slug' => 'org', 'status' => 'active']);
        $this->doctor = User::factory()->create([
            'current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true,
        ]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($org->id);

        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $this->doctor->id]);
        $patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $doctorRow = Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $this->doctor->id]);

        $this->consultation = Consultation::factory()->create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctorRow->id,
            'created_by_user_id' => $this->doctor->id,
        ]);
        ConsultationPrescription::create([
            'consultation_id' => $this->consultation->id, 'medication' => 'PARACETAMOL 500 MG', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas',
        ]);
    }

    /** @return array{0: float, 1: float} */
    private function mediaBox(string $pdf): array
    {
        $this->assertSame('%PDF', substr($pdf, 0, 4), 'La respuesta no es un PDF');
        preg_match('/\/MediaBox \[\s*[\d.]+ [\d.]+ ([\d.]+) ([\d.]+)\s*\]/', $pdf, $m);

        return [round((float) $m[1], 1), round((float) $m[2], 1)];
    }

    private function overlayTemplate(string $type, string $name, string $preset): PrescriptionTemplate
    {
        $p = PrescriptionTemplate::PAPER_PRESETS[$preset];

        return PrescriptionTemplate::create([
            'user_id' => $this->doctor->id, 'type' => $type, 'name' => $name, 'is_active' => true,
            'paper_preset' => $preset, 'paper_width_pt' => $p['width'], 'paper_height_pt' => $p['height'],
            'print_background' => false,
            'layout_data' => [
                'patient_name' => ['x' => 82, 'y' => 118, 'width' => 300, 'fontSize' => 11],
                'prescriptions' => ['x' => 40, 'y' => 146, 'width' => 520, 'height' => 184, 'fontSize' => 11],
                'studies_list' => ['x' => 40, 'y' => 200, 'width' => 520, 'height' => 100, 'fontSize' => 11],
            ],
        ]);
    }

    public function test_receta_sin_plantilla_sale_en_carta_no_a4(): void
    {
        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-prescription', $this->consultation));

        $res->assertOk();
        $this->assertSame([612.0, 792.0], $this->mediaBox($res->getContent()));
    }

    public function test_orden_sin_plantilla_sale_en_carta_no_a4(): void
    {
        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation));

        $res->assertOk();
        $this->assertSame([612.0, 792.0], $this->mediaBox($res->getContent()));
    }

    public function test_receta_media_carta_horizontal_mide_exacto(): void
    {
        $t = $this->overlayTemplate('prescription', 'Media carta', 'half_letter_landscape');
        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-prescription', $this->consultation).'?template_id='.$t->id);

        $res->assertOk();
        $this->assertSame([612.0, 396.0], $this->mediaBox($res->getContent()));
    }

    public function test_orden_c10_usa_el_tamano_del_formato(): void
    {
        $t = $this->overlayTemplate('study_order', 'Lab 22x15', 'lab_22x15');
        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation).'?template_id='.$t->id);

        $res->assertOk();
        $this->assertSame([623.6, 425.2], $this->mediaBox($res->getContent()));
    }

    public function test_hoja_de_calibracion_se_genera(): void
    {
        $t = $this->overlayTemplate('study_order', 'Lab 22x14', 'lab_22x14');
        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation).'?calibration=1&template_id='.$t->id);

        $res->assertOk();
        $this->assertSame([629.3, 408.2], $this->mediaBox($res->getContent()));
    }

    public function test_plantilla_de_otro_medico_no_se_usa(): void
    {
        $other = User::factory()->create(['current_organization_id' => $this->doctor->current_organization_id]);
        $p = PrescriptionTemplate::PAPER_PRESETS['lab_22x15'];
        $foreign = PrescriptionTemplate::create([
            'user_id' => $other->id, 'type' => 'prescription', 'name' => 'Ajena', 'is_active' => true,
            'paper_preset' => 'lab_22x15', 'paper_width_pt' => $p['width'], 'paper_height_pt' => $p['height'], 'layout_data' => [],
        ]);

        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-prescription', $this->consultation).'?template_id='.$foreign->id);

        $res->assertOk();
        $this->assertSame([612.0, 792.0], $this->mediaBox($res->getContent()));
    }

    public function test_selector_de_hoja_lista_solo_plantillas_propias_con_su_tamano(): void
    {
        $this->overlayTemplate('prescription', 'Media carta', 'half_letter_landscape');
        $other = User::factory()->create(['current_organization_id' => $this->doctor->current_organization_id]);
        PrescriptionTemplate::create(['user_id' => $other->id, 'type' => 'prescription', 'name' => 'Ajena', 'layout_data' => [], 'is_active' => true]);

        $res = $this->actingAs($this->doctor)->getJson(route('v2.admin.templates.options', 'prescription'));

        $res->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Media carta')->assertJsonPath('0.paper_label', 'Media carta (horizontal)');
        $this->actingAs($this->doctor)->getJson(route('v2.admin.templates.options', 'receipt'))->assertNotFound();
    }

    // ── Giro para la impresora (una médica usuaria, 2026-10-20: la media carta salía atravesada) ────────

    public function test_media_carta_girada_sale_de_pie_para_la_impresora(): void
    {
        $t = $this->overlayTemplate('prescription', 'Media carta', 'half_letter_landscape');
        $t->update(['print_rotation' => 270]);
        $url = route('clinical.consultations.print-prescription', $this->consultation).'?template_id='.$t->id;

        $res = $this->actingAs($this->doctor)->get($url);
        $res->assertOk();
        $this->assertSame([396.0, 612.0], $this->mediaBox($res->getContent()), 'la página va de pie, como entra la hoja');

        $this->assertSame([396.0, 612.0], $this->mediaBox($this->get($url.'&download=1')->getContent()));
        $this->assertSame([396.0, 612.0], $this->mediaBox($this->get(route('v2.admin.templates.calibration', $t))->getContent()));

        $this->actingAs($this->doctor)->getJson(route('v2.admin.templates.options', 'prescription'))
            ->assertJsonPath('0.paper_label', 'Media carta (horizontal) · girada para la impresora');
    }

    public function test_el_giro_se_guarda_desde_el_disenador_solo_en_hoja_preimpresa(): void
    {
        $t = $this->overlayTemplate('prescription', 'Media carta', 'half_letter_landscape');
        $payload = ['name' => 'Media carta', 'type' => 'prescription', 'layout_data' => $t->layout_data, 'paper_preset' => 'half_letter_landscape'];

        $this->actingAs($this->doctor)->put(route('v2.admin.templates.update', $t), $payload + ['print_rotation' => 90])->assertSessionHasNoErrors();
        $this->assertSame(90, $t->fresh()->print_rotation);

        $this->put(route('v2.admin.templates.update', $t), $payload + ['print_rotation' => 45])->assertSessionHasErrors('print_rotation');
        $this->assertSame(90, $t->fresh()->print_rotation);

        // Plantilla clásica (carta con fondo): no se gira.
        $this->put(route('v2.admin.templates.update', $t), ['paper_preset' => '', 'print_rotation' => 270] + $payload)->assertSessionHasNoErrors();
        $this->assertSame(0, $t->fresh()->print_rotation);
        $this->assertSame([0, 0, 612.0, 792.0], $t->fresh()->paperBox());
    }

    // ── Médicos migrados de v1: su membrete (medical_templates.legacy_tipo 1/2) manda ────────────
    // Regresión 2026-10-02: "la plantilla elegida gana sobre legacy" dejó sin membrete a un médico usuario:
    // el selector manda template_id aun con una sola plantilla (la del seeder), y eso apagaba el
    // layout v1. Solo una hoja pre-impresa (plantilla con tamaño de papel) elegida a propósito lo sustituye.

    private function makeLegacyDoctor(int $tipo): void
    {
        $this->doctor->forceFill(['legacy_id' => 12])->save();
        MedicalTemplate::create([
            'user_id' => $this->doctor->id, 'name' => 'Membrete v1', 'type' => 'Otro', 'legacy_tipo' => $tipo,
            'content' => '<div class="membrete-v1">NOMBRE DEL PACIENTE / FECHA DE LA RECETA<br>MEDICAMENTOS</div>',
        ]);
    }

    private function plainTemplate(string $type): PrescriptionTemplate
    {
        return PrescriptionTemplate::create([
            'user_id' => $this->doctor->id, 'type' => $type, 'name' => 'Plantilla estándar', 'is_active' => true,
            'layout_data' => ['patient_name' => ['x' => 50, 'y' => 100]],
        ]);
    }

    /** Espía DomPDF y devuelve un callable con la vista que se le mandó. */
    private function spyPdfView(): \Closure
    {
        $captured = new \stdClass();
        $captured->view = null;
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('stream')->andReturn(response('%PDF-1.4 mock', 200, ['Content-Type' => 'application/pdf']));
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $view) use ($captured, $pdf) {
            $captured->view = $view;

            return $pdf;
        });

        return fn () => $captured->view;
    }

    public function test_medico_legacy_imprime_receta_con_su_membrete_aunque_el_selector_mande_template_id(): void
    {
        $this->makeLegacyDoctor(1);
        $v2 = $this->plainTemplate('prescription');
        $view = $this->spyPdfView();

        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-prescription', $this->consultation).'?template_id='.$v2->id)
            ->assertOk();

        $this->assertSame('clinical.pdf.prescription_legacy', $view());
    }

    public function test_medico_legacy_imprime_orden_con_su_membrete_aunque_el_selector_mande_template_id(): void
    {
        $this->makeLegacyDoctor(2);
        $v2 = $this->plainTemplate('study_order');
        $view = $this->spyPdfView();

        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-study-order', $this->consultation).'?template_id='.$v2->id)
            ->assertOk();

        $this->assertSame('clinical.pdf.prescription_legacy', $view());
    }

    public function test_medico_legacy_sin_template_id_sigue_con_su_membrete(): void
    {
        $this->makeLegacyDoctor(1);
        $this->plainTemplate('prescription');
        $view = $this->spyPdfView();

        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-prescription', $this->consultation))
            ->assertOk();

        $this->assertSame('clinical.pdf.prescription_legacy', $view());
    }

    public function test_medico_legacy_que_elige_una_hoja_preimpresa_imprime_en_esa_hoja(): void
    {
        $this->makeLegacyDoctor(1);
        $overlay = $this->overlayTemplate('prescription', 'Media carta', array_key_first(PrescriptionTemplate::PAPER_PRESETS));
        $view = $this->spyPdfView();

        $this->actingAs($this->doctor)
            ->get(route('clinical.consultations.print-prescription', $this->consultation).'?template_id='.$overlay->id)
            ->assertOk();

        $this->assertSame('clinical.pdf.overlay', $view());
    }
}
