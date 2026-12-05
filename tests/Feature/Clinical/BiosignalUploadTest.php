<?php

namespace Tests\Feature\Clinical;

use App\Jobs\ProcessBiosignalJob;
use App\Models\BiosignalStudy;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Subida y lectura de estudios de bioseñales con archivos SINTÉTICOS generados aquí mismo (revisión 2026-11-09).
 * El motor externo se simula caído: se prueba el lector local de EDF/BDF, que es el que responde cuando no está.
 */
class BiosignalUploadTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        Http::fake(['*' => Http::response('', 503)]);
    }

    protected function tearDown(): void
    {
        if (isset($this->patient)) {
            File::deleteDirectory(storage_path("app/public/biosignals/patients/{$this->patient->id}"));
        }
        parent::tearDown();
    }

    /**
     * EDF (16 bits) o BDF (24 bits) mínimo y válido. $channels: nombre => fn(int $muestra): float en µV.
     */
    private function syntheticFile(array $channels, int $seconds, int $rate, bool $bdf = false): string
    {
        $n = count($channels);
        [$dmin, $dmax, $pmin, $pmax] = $bdf ? [-8388608, 8388607, -1000, 1000] : [-32768, 32767, -1000, 1000];
        $f = fn ($v, int $w) => str_pad(substr((string) $v, 0, $w), $w);
        $col = fn (array $vals, int $w) => implode('', array_map(fn ($v) => $f($v, $w), $vals));

        $h = ($bdf ? "\xFFBIOSEMI" : $f('0', 8)).$f('X X X Sintetico', 80).$f('Startdate 09-NOV-2026 X X Prueba', 80)
            .$f('09.11.26', 8).$f('10.00.00', 8).$f(256 * ($n + 1), 8).$f('', 44).$f($seconds, 8).$f(1, 8).$f($n, 4);
        $h .= $col(array_keys($channels), 16).$col(array_fill(0, $n, ''), 80).$col(array_fill(0, $n, 'uV'), 8)
            .$col(array_fill(0, $n, $pmin), 8).$col(array_fill(0, $n, $pmax), 8).$col(array_fill(0, $n, $dmin), 8)
            .$col(array_fill(0, $n, $dmax), 8).$col(array_fill(0, $n, ''), 80).$col(array_fill(0, $n, $rate), 8)
            .$col(array_fill(0, $n, ''), 32);

        $scale = ($dmax - $dmin) / ($pmax - $pmin);
        $body = '';
        for ($r = 0; $r < $seconds; $r++) {
            foreach ($channels as $fn) {
                for ($s = 0; $s < $rate; $s++) {
                    $digital = (int) round(($fn($r * $rate + $s) - $pmin) * $scale + $dmin);
                    $digital = max($dmin, min($dmax, $digital));
                    $body .= $bdf ? substr(pack('V', $digital & 0xFFFFFF), 0, 3) : pack('v', $digital & 0xFFFF);
                }
            }
        }

        return $h.$body;
    }

    private function upload(string $name, string $bytes, array $extra = [], ?Patient $patient = null)
    {
        $patient ??= $this->patient;
        $base = "/clinical/patients/{$patient->id}/biosignals/upload";

        $init = $this->actingAs($this->doctor)->postJson("{$base}/init", [
            'file_name' => $name, 'size_bytes' => strlen($bytes), 'total_chunks' => 1,
        ] + $extra);
        if (! $init->isOk()) {
            return $init;
        }

        $this->actingAs($this->doctor)->post("{$base}/chunk", [
            'upload_uuid' => $init->json('upload_uuid'),
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('parte.bin', $bytes),
        ], ['Accept' => 'application/json'])->assertOk();

        return $this->actingAs($this->doctor)->postJson("{$base}/complete", [
            'upload_uuid' => $init->json('upload_uuid'), 'study_id' => $init->json('study_id'), 'total_chunks' => 1,
        ]);
    }

    public function test_un_edf_valido_queda_listo_con_sus_canales_y_su_muestreo(): void
    {
        $bytes = $this->syntheticFile([
            'Fp1' => fn (int $i) => 50 * sin(2 * M_PI * 10 * $i / 100),
            'O1' => fn (int $i) => -200.0,
        ], seconds: 4, rate: 100);

        $this->upload('EEG_sintetico.edf', $bytes)->assertOk()->assertJson(['status' => 'ready', 'error_message' => null]);

        $study = BiosignalStudy::firstOrFail();
        $this->assertSame('ready', $study->status);
        $this->assertSame('neurologia', $study->specialty, 'se detecta por los nombres de los canales');

        $data = $study->getDecodedData();
        $this->assertSame(['Fp1', 'O1'], array_column($data['channels'], 'name'));
        $this->assertCount(400, $data['channels'][0]['data']);
        $this->assertEqualsWithDelta(100.0, $data['channels'][0]['sampling_rate'], 0.001);
        $this->assertEqualsWithDelta(47.55, max($data['channels'][0]['data']), 0.1);
        $this->assertEqualsWithDelta(-200.0, $data['channels'][1]['data'][123], 0.1);
        $this->assertEqualsWithDelta(4.0, $data['duration_seconds'], 0.001);
        $this->assertEqualsWithDelta(100.0, $data['metadata']['sampling_rate_hz'], 0.001);
        $this->assertFalse($data['metadata']['downsampled']);

        // El visor lo recibe con los metadatos del estudio.
        $this->actingAs($this->doctor)
            ->getJson("/clinical/patients/{$this->patient->id}/biosignals/{$study->id}")
            ->assertOk()->assertJsonPath('processed_data.channels.1.name', 'O1')->assertJsonPath('status', 'ready');
    }

    public function test_un_bdf_de_24_bits_se_lee_con_su_signo(): void
    {
        $bytes = $this->syntheticFile(['II' => fn (int $i) => $i % 2 ? 300.0 : -300.0], seconds: 2, rate: 50, bdf: true);

        $this->upload('ECG_sintetico.bdf', $bytes)->assertOk()->assertJson(['status' => 'ready']);

        $study = BiosignalStudy::firstOrFail();
        $data = $study->getDecodedData();
        $this->assertSame('cardiologia', $study->specialty);
        $this->assertEqualsWithDelta(-300.0, $data['channels'][0]['data'][0], 0.1);
        $this->assertEqualsWithDelta(300.0, $data['channels'][0]['data'][1], 0.1);
    }

    public function test_un_archivo_ilegible_no_queda_como_listo(): void
    {
        $response = $this->upload('no_es_un_estudio.edf', str_repeat('esto no es un EDF ', 300));

        $response->assertOk()->assertJson(['status' => 'failed', 'error_message' => ProcessBiosignalJob::UNREADABLE_MESSAGE]);
        $study = BiosignalStudy::firstOrFail();
        $this->assertSame('failed', $study->status);
        $this->assertNull($study->processed_data);
        $this->assertNull($study->processed_at);
    }

    public function test_un_registro_largo_se_reduce_promediando_y_no_por_salto_de_muestras(): void
    {
        // 120 000 muestras (el tope ronda las 50 000 por canal) → se reduce a la mitad. La señal alterna +100/−100 en cada muestra:
        // tomar una de cada dos la convertiría en una línea falsa en +100; el promedio de bloque la deja en cero.
        $bytes = $this->syntheticFile(['C3' => fn (int $i) => $i % 2 ? -100.0 : 100.0], seconds: 120, rate: 1000);

        $this->upload('EEG_largo.edf', $bytes)->assertOk()->assertJson(['status' => 'ready']);

        $data = BiosignalStudy::firstOrFail()->getDecodedData();
        $channel = $data['channels'][0];
        $this->assertCount(60000, $channel['data']);
        $this->assertEqualsWithDelta(500.0, $channel['sampling_rate'], 0.001);
        $this->assertLessThan(1.0, max(array_map('abs', $channel['data'])));
        $this->assertTrue($data['metadata']['downsampled']);
        $this->assertEqualsWithDelta(1000.0, $data['metadata']['sampling_rate_hz'], 0.001);
        $this->assertEqualsWithDelta(500.0, $data['metadata']['effective_sampling_rate_hz'], 0.001);
        $this->assertEqualsWithDelta(120.0, $data['duration_seconds'], 0.001);
    }

    public function test_no_se_puede_ligar_el_estudio_a_la_consulta_de_otro_paciente(): void
    {
        $other = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $other->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $this->storeConsultation(['patient_id' => $other->id]);
        $foreign = Consultation::withoutGlobalScopes()->where('patient_id', $other->id)->firstOrFail();

        $this->actingAs($this->doctor)->postJson("/clinical/patients/{$this->patient->id}/biosignals/upload/init", [
            'file_name' => 'x.edf', 'size_bytes' => 10, 'total_chunks' => 1, 'consultation_id' => $foreign->id,
        ])->assertStatus(422)->assertJsonValidationErrors('consultation_id');

        $this->assertSame(0, BiosignalStudy::count());
    }

    public function test_un_estudio_ya_recibido_no_se_vuelve_a_ensamblar(): void
    {
        $bytes = $this->syntheticFile(['Cz' => fn (int $i) => 10.0], seconds: 1, rate: 50);
        $this->upload('EEG.edf', $bytes)->assertOk();
        $study = BiosignalStudy::firstOrFail();

        $this->actingAs($this->doctor)->postJson("/clinical/patients/{$this->patient->id}/biosignals/upload/complete", [
            'upload_uuid' => (string) Str::uuid(), 'study_id' => $study->id, 'total_chunks' => 1,
        ])->assertStatus(409);

        $this->assertSame('ready', $study->fresh()->status);
    }

    public function test_una_subida_abandonada_deja_de_listarse_en_el_expediente(): void
    {
        $base = [
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'file_type' => 'edf',
            'uploaded_by' => $this->doctor->id, 'storage_path' => '', 'size_bytes' => 1, 'disk' => 'public',
        ];
        BiosignalStudy::create($base + ['original_filename' => 'en_curso.edf', 'status' => 'uploading']);
        $stale = BiosignalStudy::create($base + ['original_filename' => 'abandonada.edf', 'status' => 'uploading']);
        BiosignalStudy::whereKey($stale->id)->update(['created_at' => now()->subHours(3)]);
        $failed = BiosignalStudy::create($base + ['original_filename' => 'ilegible.edf', 'status' => 'failed']);
        BiosignalStudy::whereKey($failed->id)->update(['created_at' => now()->subDays(3)]);

        $names = collect($this->actingAs($this->doctor)->get("/v2/patients/{$this->patient->id}")
            ->assertOk()->viewData('page')['props']['biosignalStudies'])->pluck('original_filename')->all();

        $this->assertEqualsCanonicalizing(['en_curso.edf', 'ilegible.edf'], $names);
    }
}
