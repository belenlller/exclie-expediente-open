<?php

namespace Tests\Feature\Security;

use App\Domain\Privacy\Actions\SummarizeCspReportsAction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * SGSI A.8.16: el resumen de violaciones CSP agrega lo que deja el colector,
 * respeta la ventana de días, no muestra IPs y avisa sobre el umbral.
 * Sin BD ni red: escribe bitácoras sintéticas en una carpeta temporal.
 */
class CspReportSummaryCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/csp-resumen-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function line(string $directive, ?string $blocked, string $ip = '203.0.113.7', string $extra = '[]'): string
    {
        $context = json_encode([
            'document_uri' => 'https://emr.ejemplo.test',
            'directive' => $directive,
            'blocked_uri' => $blocked,
            'ip' => $ip,
            'mode' => 'report-only',
        ], JSON_UNESCAPED_SLASHES);

        return "[2026-11-24 09:00:00] production.WARNING: CSP violation reported (report-only) {$context} {$extra}\n";
    }

    private function write(string $date, string ...$lines): void
    {
        file_put_contents("{$this->dir}/csp-report-{$date}.log", implode('', $lines));
    }

    public function test_agrupa_por_directiva_y_origen_y_ordena_por_reportes(): void
    {
        $this->write('2026-11-24',
            $this->line('font-src', 'https://fonts.gstatic.com'),
            $this->line('font-src', 'https://fonts.gstatic.com'),
            $this->line('script-src-elem', 'inline'),
            "[2026-11-24 09:00:01] production.INFO: otra cosa {\"directive\":\"no-cuenta\"} []\n",
        );
        $this->write('2026-11-23',
            $this->line('font-src', 'https://fonts.gstatic.com', extra: '{"memory_usage":"12 MB"}'),
            $this->line('img-src', null),
        );

        $r = (new SummarizeCspReportsAction)->execute($this->dir, 7, CarbonImmutable::parse('2026-11-24'));

        $this->assertSame(5, $r['total']);
        $this->assertSame(2, $r['archivos']);
        $this->assertSame(0, $r['ilegibles']);
        $this->assertSame('font-src', $r['grupos'][0]['directive']);
        $this->assertSame('https://fonts.gstatic.com', $r['grupos'][0]['blocked_uri']);
        $this->assertSame(3, $r['grupos'][0]['reportes']);
        $this->assertContains('(vacío)', array_column($r['grupos'], 'blocked_uri'));
    }

    public function test_respeta_la_ventana_de_dias_por_nombre_de_archivo(): void
    {
        $this->write('2026-11-24', $this->line('font-src', 'https://a.example'));
        $this->write('2026-11-18', $this->line('font-src', 'https://b.example'));
        $this->write('2026-11-17', $this->line('font-src', 'https://c.example'));
        file_put_contents("{$this->dir}/laravel-2026-11-24.log", $this->line('font-src', 'https://d.example'));

        $r = (new SummarizeCspReportsAction)->execute($this->dir, 7, CarbonImmutable::parse('2026-11-24'));

        $this->assertSame('2026-11-18', $r['desde']);
        $this->assertSame(2, $r['total']);
        $this->assertEqualsCanonicalizing(['https://a.example', 'https://b.example'], array_column($r['grupos'], 'blocked_uri'));
    }

    public function test_cuenta_lineas_ilegibles_sin_romper(): void
    {
        $this->write('2026-11-24',
            "[2026-11-24 09:00:00] production.WARNING: CSP violation reported (report-only) {roto []\n",
            $this->line('font-src', 'https://a.example'),
        );

        $r = (new SummarizeCspReportsAction)->execute($this->dir, 1, CarbonImmutable::parse('2026-11-24'));

        $this->assertSame(1, $r['total']);
        $this->assertSame(1, $r['ilegibles']);
    }

    public function test_el_comando_no_imprime_ips(): void
    {
        $this->write('2026-11-24', $this->line('font-src', 'https://fonts.gstatic.com', ip: '198.51.100.23'));

        $this->artisan('exclie:seguridad:csp-resumen', ['--ruta' => $this->dir, '--json' => true])
            ->doesntExpectOutputToContain('198.51.100.23')
            ->expectsOutputToContain('fonts.gstatic.com')
            ->assertExitCode(0);

        $this->artisan('exclie:seguridad:csp-resumen', ['--ruta' => $this->dir])
            ->doesntExpectOutputToContain('198.51.100.23')
            ->expectsOutputToContain('1 reportes')
            ->assertExitCode(0);
    }

    public function test_sobre_el_umbral_avisa_y_sale_con_1(): void
    {
        Log::spy();
        $this->write('2026-11-24',
            $this->line('font-src', 'https://a.example'),
            $this->line('font-src', 'https://a.example'),
        );

        $this->artisan('exclie:seguridad:csp-resumen', ['--ruta' => $this->dir, '--umbral' => '1'])
            ->assertExitCode(1);
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $msg === 'CSP: violaciones sobre el umbral' && $ctx['total'] === 2)->once();

        $this->artisan('exclie:seguridad:csp-resumen', ['--ruta' => $this->dir, '--umbral' => '2'])
            ->assertExitCode(0);
    }

    public function test_opciones_invalidas(): void
    {
        $this->artisan('exclie:seguridad:csp-resumen', ['--ruta' => $this->dir, '--dias' => '0'])->assertExitCode(2);
        $this->artisan('exclie:seguridad:csp-resumen', ['--ruta' => $this->dir, '--umbral' => '-3'])->assertExitCode(2);
    }
}
