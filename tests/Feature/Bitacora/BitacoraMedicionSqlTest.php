<?php

namespace Tests\Feature\Bitacora;

use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Costo de la bitácora en dos pantallas frecuentes: abrir el expediente y guardar una consulta.
 *
 * Cuenta todas las consultas SQL de la petición y, aparte, las que escriben en las tablas de bitácora
 * (audit_logs, patient_record_views, consultation_versions): cada acción inserta un renglón y lo sella después del
 * commit (un UPDATE de chain_seq/prev_hash/chain_hash, de NULL a su huella); ningún otro UPDATE ni DELETE sobre la
 * bitácora. Mide con la cadena del establecimiento ya creada (como en producción); con BITACORA_MEDIR=1 imprime los
 * números.
 * Datos ficticios.
 */
class BitacoraMedicionSqlTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    private const TABLAS = ['audit_logs', 'patient_record_views', 'consultation_versions'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        \Spatie\Permission\Models\Permission::findOrCreate('ver consultas', 'web');
        \Spatie\Permission\Models\Role::findByName('Médico', 'web')->givePermissionTo('ver consultas');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** La cadena de cada tabla para este establecimiento ya existe en producción tras la primera escritura. */
    private function calentarCadenas(): void
    {
        foreach (array_keys(\App\Domain\Clinical\Services\CadenaDeHuellas::COLUMNAS) as $t) {
            \App\Domain\Clinical\Services\CadenaDeHuellas::sellar($t, (int) $this->org->id);
        }
    }

    private function consulta(string $at): Consultation
    {
        $c = Consultation::withoutGlobalScopes()->create(array_merge(Consultation::factory()->raw(), [
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'consulted_at' => $at,
            'plan' => 'Plan ficticio',
        ]));
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'E11',
            'description' => 'Diagnóstico ficticio', 'is_primary' => true]);

        return $c;
    }

    /** @return array{total: int, escrituras_bitacora: list<string>, sellos: list<string>, cambios_bitacora: list<string>} */
    private function medir(callable $peticion): array
    {
        $total = 0;
        $escrituras = [];
        $sellos = [];
        $cambios = [];
        DB::listen(function (QueryExecuted $q) use (&$total, &$escrituras, &$sellos, &$cambios) {
            $total++;
            $sql = strtolower($q->sql);
            foreach (self::TABLAS as $t) {
                if (preg_match('/^\s*insert\s+into\s+[`"]?'.$t.'[`"]?\s/', $sql)) {
                    $escrituras[] = $t;
                }
                if (preg_match('/^\s*update\s+[`"]?'.$t.'[`"]?\s+set\s+[`"]?chain_seq[`"]?\s*=/', $sql)) {
                    $sellos[] = $t;
                } elseif (preg_match('/^\s*(update\s+[`"]?'.$t.'[`"]?\s|delete\s+from\s+[`"]?'.$t.'[`"]?)/', $sql)) {
                    $cambios[] = $t;
                }
            }
        });
        $peticion();

        return ['total' => $total, 'escrituras_bitacora' => $escrituras, 'sellos' => $sellos, 'cambios_bitacora' => $cambios];
    }

    private function reportar(string $pantalla, array $m): void
    {
        if (getenv('BITACORA_MEDIR')) {
            fwrite(STDERR, sprintf("\n[bitácora] %s: %d consultas SQL; renglones nuevos: %s; sellos: %s\n",
                $pantalla, $m['total'], implode(', ', $m['escrituras_bitacora']) ?: 'ninguno', implode(', ', $m['sellos']) ?: 'ninguno'));
        }
    }

    public function test_abrir_el_expediente_escribe_una_sola_lectura_y_no_cambia_la_bitacora(): void
    {
        $this->consulta('2026-10-14 10:05:00');
        $this->consulta('2026-11-26 19:20:00');
        $this->calentarCadenas();

        $m = $this->medir(fn () => $this->actingAs($this->doctor)
            ->get(route('v2.patients.show', $this->patient->id))->assertOk());
        $this->reportar('expediente (v2.patients.show)', $m);

        $this->assertSame(['patient_record_views'], $m['escrituras_bitacora']);
        $this->assertSame(['patient_record_views'], $m['sellos']);
        $this->assertSame([], $m['cambios_bitacora']);
    }

    public function test_guardar_una_consulta_escribe_su_version_y_un_renglon_de_bitacora(): void
    {
        $c = $this->consulta(now()->subHour()->format('Y-m-d H:i:s'));
        $this->calentarCadenas();

        $m = $this->medir(fn () => $this->actingAs($this->doctor)->put(route('v2.consultations.update', $c), [
            'patient_id' => $c->patient_id,
            'consulted_at' => $c->consulted_at?->format('Y-m-d H:i:s'),
            'plan' => 'Plan ficticio corregido',
        ])->assertRedirect());
        $this->reportar('guardar consulta (v2.consultations.update)', $m);

        sort($m['escrituras_bitacora']);
        sort($m['sellos']);
        $this->assertSame(['audit_logs', 'consultation_versions'], $m['escrituras_bitacora']);
        $this->assertSame(['audit_logs', 'consultation_versions'], $m['sellos']);
        $this->assertSame([], $m['cambios_bitacora']);
    }
}
