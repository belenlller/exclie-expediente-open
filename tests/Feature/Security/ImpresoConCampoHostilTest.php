<?php

namespace Tests\Feature\Security;

use App\Models\Consultation;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\MedicalTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Verificación «HTML sin sanear» del 2026-11-28, impresos:
 * - la orden de estudios (study-order.blade.php) pintaba consultation_orders.content tal cual;
 * - la receta heredada de v1 metía dosis, frecuencia, duración y vía sin escapar;
 * - DomPDF tenía enable_javascript encendido: un <script type="text/javascript"> entraba al PDF.
 * Además, comprobado el 2026-11-28: DomPDF incrusta una imagen local (dentro de su chroot, la raíz del proyecto, que
 * incluye storage/) si el HTML trae <img src> o un style con background-image:url(). Con eso, quien captura una orden
 * podía meter en su PDF un archivo del disco. Las pruebas usan una imagen de sonda ficticia.
 */
class ImpresoConCampoHostilTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private Consultation $consultation;

    private string $sonda;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create(['current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($org->id);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $this->doctor->id]);
        $patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $doctorRow = Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $this->doctor->id]);
        $this->consultation = Consultation::factory()->create([
            'organization_id' => $org->id, 'patient_id' => $patient->id, 'doctor_id' => $doctorRow->id, 'created_by_user_id' => $this->doctor->id,
        ]);

        // Imagen de sonda dentro del chroot de DomPDF (la raíz del proyecto).
        $this->sonda = storage_path('framework/testing/sonda-impreso-'.uniqid().'.png');
        @mkdir(dirname($this->sonda), 0775, true);
        imagepng(imagecreatetruecolor(2, 2), $this->sonda);
    }

    protected function tearDown(): void
    {
        @unlink($this->sonda);
        parent::tearDown();
    }

    private function hostil(): string
    {
        return '<p>Biometría <strong>hemática</strong> completa</p><ol><li>Glucosa</li></ol>'
            .'<div style="background-image:url(\''.$this->sonda.'\');width:40px;height:40px">x</div>'
            .'<p style="background-image:url(\''.$this->sonda.'\');width:40px;height:40px">y</p>'
            .'<img src="'.$this->sonda.'">'
            .'<script type="text/javascript">app.alert(1)</script>'
            .'<a href="javascript:app.alert(2)">clic</a>';
    }

    private function assertPdfLimpio(string $pdf): void
    {
        $this->assertSame('%PDF', substr($pdf, 0, 4), 'la respuesta no es un PDF');
        $this->assertDoesNotMatchRegularExpression('#/Subtype\s*/Image#', $pdf, 'el PDF incrustó un archivo local');
        $this->assertDoesNotMatchRegularExpression('#/JavaScript|/JS\b#', $pdf, 'el PDF lleva JavaScript');
    }

    public function test_dompdf_no_mete_javascript_en_los_pdf(): void
    {
        $this->assertFalse(config('dompdf.options.enable_javascript'));
        $this->assertFalse(app('dompdf')->getOptions()->getIsJavascriptEnabled());
    }

    public function test_la_orden_de_estudios_no_incrusta_archivos_ni_javascript(): void
    {
        ConsultationOrder::create(['consultation_id' => $this->consultation->id, 'type' => 'Laboratorio', 'content' => $this->hostil()]);

        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation));

        $res->assertOk();
        $this->assertPdfLimpio($res->getContent());
    }

    public function test_la_vista_de_la_orden_conserva_el_formato_y_quita_lo_activo(): void
    {
        ConsultationOrder::create(['consultation_id' => $this->consultation->id, 'type' => 'Laboratorio',
            'content' => $this->hostil().'<p style="text-align: center; color: rgb(230, 0, 0); position: absolute">Ayuno de 8 horas</p>']);
        $c = $this->consultation->fresh()->load(['patient', 'doctor', 'diagnoses', 'orders', 'studyOrders']);

        $html = view('clinical.pdf.study-order', ['consultation' => $c, 'patient' => $c->patient, 'doctor' => $c->doctor,
            'age' => $c->patient?->age, 'issuer' => $this->doctor])->render();

        $this->assertStringContainsString('<p>Biometría <strong>hemática</strong> completa</p><ol><li>Glucosa</li></ol>', $html);
        $this->assertStringContainsString('<p style="text-align: center; color: rgb(230, 0, 0)">Ayuno de 8 horas</p>', $html);
        $this->assertStringNotContainsString('sonda-impreso', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('position: absolute', $html);
    }

    private function recetaLegacyHostil(): void
    {
        $this->doctor->forceFill(['legacy_id' => 12])->save();
        MedicalTemplate::create([
            'user_id' => $this->doctor->id, 'name' => 'Membrete v1', 'type' => 'Otro', 'legacy_tipo' => 1,
            'content' => '<div>NOMBRE DEL PACIENTE / FECHA DE LA RECETA<br>INDICACIONES Y MEDICAMENTOS</div>',
        ]);
        ConsultationPrescription::create([
            'consultation_id' => $this->consultation->id, 'medication' => 'MEDICAMENTO FICTICIO 500 MG',
            'dosage' => '<script type="text/javascript">app.alert(1)</script>',
            'frequency' => '<img src="'.$this->sonda.'">',
            'duration' => '<b>7</b> días',
            'route' => 'Oral & "otra"',
        ]);
    }

    public function test_la_receta_heredada_escapa_dosis_frecuencia_duracion_y_via(): void
    {
        $this->recetaLegacyHostil();
        $captured = new \stdClass;
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('stream')->andReturn(response('%PDF-1.4 mock', 200, ['Content-Type' => 'application/pdf']));
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $view, array $data) use ($captured, $pdf) {
            $captured->view = $view;
            $captured->html = $data['html'] ?? '';

            return $pdf;
        });

        $this->actingAs($this->doctor)->get(route('clinical.consultations.print-prescription', $this->consultation))->assertOk();

        $this->assertSame('clinical.pdf.prescription_legacy', $captured->view);
        $this->assertStringContainsString('Dosis: &lt;script type=&quot;text/javascript&quot;&gt;', $captured->html);
        $this->assertStringContainsString('Frecuencia: &lt;img', $captured->html);
        $this->assertStringContainsString('Duración: &lt;b&gt;7&lt;/b&gt; días', $captured->html);
        $this->assertStringContainsString('Vía: Oral &amp; &quot;otra&quot;', $captured->html);
        $this->assertStringNotContainsString('<script', $captured->html);
        $this->assertStringNotContainsString('<img', $captured->html);
    }

    public function test_la_receta_heredada_en_pdf_no_incrusta_archivos_ni_javascript(): void
    {
        $this->recetaLegacyHostil();

        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-prescription', $this->consultation));

        $res->assertOk();
        $this->assertPdfLimpio($res->getContent());
    }

    // ── Los otros dos impresos de órdenes (2026-11-28): usaban strip_tags, que conserva atributos ──────────────
    // prescription_template.blade.php (plantilla v2 con bloque de estudios) y la orden heredada de v1
    // (ConsultationController::sanitizeLegacyOrderHtml). Cada uno conserva el formato que ya mostraba.

    /** Orden con formato legítimo más lo hostil; "Glucosa <100 y >50" es texto plano como el de las órdenes de v1. */
    private function ordenMixta(): void
    {
        ConsultationOrder::create(['consultation_id' => $this->consultation->id, 'type' => 'Laboratorio',
            'content' => $this->hostil().'<p style="text-align: center; position: absolute">Ayuno de 8 horas</p><p>Glucosa <100 y >50</p>']);
    }

    private function plantillaV2DeOrden(): void
    {
        PrescriptionTemplate::create([
            'user_id' => $this->doctor->id, 'type' => 'study_order', 'name' => 'Plantilla estándar', 'is_active' => true,
            'layout_data' => ['studies_list' => ['x' => 40, 'y' => 200, 'width' => 520]],
        ]);
    }

    private function ordenHeredadaDeV1(): void
    {
        $this->doctor->forceFill(['legacy_id' => 12])->save();
        MedicalTemplate::create([
            'user_id' => $this->doctor->id, 'name' => 'Membrete v1', 'type' => 'Otro', 'legacy_tipo' => 2,
            'content' => '<div>NOMBRE DEL PACIENTE<br>INDICACIONES</div>',
        ]);
    }

    /** Espía DomPDF: guarda la vista y los datos que manda el controlador, para revisar el HTML que se imprimiría. */
    private function espiarPdf(): \stdClass
    {
        $captured = new \stdClass;
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('stream')->andReturn(response('%PDF-1.4 mock', 200, ['Content-Type' => 'application/pdf']));
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $view, array $data) use ($captured, $pdf) {
            $captured->view = $view;
            $captured->data = $data;

            return $pdf;
        });

        return $captured;
    }

    private function assertSinLoActivo(string $html): void
    {
        $this->assertStringNotContainsString('sonda-impreso', $html, 'quedó una ruta local en src o url()');
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('position: absolute', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_la_plantilla_v2_de_orden_no_incrusta_archivos_ni_javascript(): void
    {
        $this->plantillaV2DeOrden();
        $this->ordenMixta();

        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation));

        $res->assertOk();
        $this->assertPdfLimpio($res->getContent());
    }

    public function test_la_plantilla_v2_de_orden_conserva_su_formato(): void
    {
        $this->plantillaV2DeOrden();
        $this->ordenMixta();
        $spy = $this->espiarPdf();

        $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation))->assertOk();

        $this->assertSame('clinical.pdf.prescription_template', $spy->view);
        $html = view($spy->view, $spy->data)->render();
        // La plantilla trae su propio CSS (con position: absolute); lo de la orden se revisa en su bloque.
        $this->assertSame(1, preg_match('#<div style="margin-top: 2px;">(.*?)</div>#s', $html, $m), 'no encontré el bloque de la orden');
        $orden = $m[1];
        // Esta plantilla siempre imprimió solo párrafos y saltos de línea (strip_tags '<br><p>'): sigue igual.
        $this->assertStringContainsString('<p>Biometría hemática completa</p>Glucosa', $orden);
        $this->assertStringContainsString('<p style="text-align: center">Ayuno de 8 horas</p>', $orden);
        $this->assertStringContainsString('<p>Glucosa &lt;100 y >50</p>', $orden);
        $this->assertSinLoActivo($orden);
        $this->assertStringNotContainsString('sonda-impreso', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_la_orden_heredada_de_v1_no_incrusta_archivos_ni_javascript(): void
    {
        $this->ordenHeredadaDeV1();
        $this->ordenMixta();

        $res = $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation));

        $res->assertOk();
        $this->assertPdfLimpio($res->getContent());
    }

    public function test_la_orden_heredada_de_v1_conserva_su_formato(): void
    {
        $this->ordenHeredadaDeV1();
        $this->ordenMixta();
        $spy = $this->espiarPdf();

        $this->actingAs($this->doctor)->get(route('clinical.consultations.print-study-order', $this->consultation))->assertOk();

        $this->assertSame('clinical.pdf.prescription_legacy', $spy->view);
        $html = (string) $spy->data['html'];
        $this->assertStringContainsString('<p>Biometría <strong>hemática</strong> completa</p><ol><li>Glucosa</li></ol>', $html);
        $this->assertStringContainsString('<p style="text-align: center">Ayuno de 8 horas</p>', $html);
        $this->assertStringContainsString('<p>Glucosa &lt;100 y >50</p>', $html);
        $this->assertSinLoActivo($html);
    }
}
