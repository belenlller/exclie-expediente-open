<?php

namespace Tests\Unit\Dashboard;

use App\Domain\Clinical\Services\DashboardPeriodResolver;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Periodos del tablero de inicio: cuál se sugiere según la historia del médico, cuáles abre el selector y qué ventana,
 * barras y periodo anterior da cada uno. Todo en hora de pared del establecimiento.
 */
class DashboardPeriodResolverTest extends TestCase
{
    private DashboardPeriodResolver $r;

    private CarbonImmutable $ahora;

    protected function setUp(): void
    {
        parent::setUp();
        $this->r = new DashboardPeriodResolver;
        // Sábado 28 de noviembre de 2026, 11:00 en Chihuahua.
        $this->ahora = CarbonImmutable::parse('2026-11-28 11:00:00', 'America/Chihuahua');
    }

    /** @return array<string, array{0: ?int, 1: string}> */
    public static function sugeridos(): array
    {
        return [
            'sin consultas' => [null, '7d'], 'primer día' => [0, '7d'], '14 días' => [14, '7d'],
            '15 días' => [15, '15d'], '29 días' => [29, '15d'], '30 días' => [30, 'mes'], '89 días' => [89, 'mes'],
            '90 días' => [90, '3m'], '179 días' => [179, '3m'], '180 días' => [180, '6m'], '364 días' => [364, '6m'],
            'un año' => [365, '12m'], 'cinco años' => [1900, '12m'],
        ];
    }

    #[DataProvider('sugeridos')]
    public function test_el_periodo_sugerido_crece_con_la_historia(?int $dias, string $esperado): void
    {
        $this->assertSame($esperado, $this->r->suggested($dias));
    }

    public function test_el_selector_abre_cada_periodo_cuando_hay_historia_para_el(): void
    {
        $abiertos = fn (?int $d) => array_column(array_filter($this->r->options($d), fn ($o) => $o['enabled']), 'id');

        $this->assertSame(['7d'], $abiertos(null));
        $this->assertSame(['7d'], $abiertos(5));
        $this->assertSame(['7d', '15d'], $abiertos(8));
        $this->assertSame(['7d', '15d', 'mes'], $abiertos(20));
        $this->assertSame(['7d', '15d', 'mes', '3m'], $abiertos(40));
        $this->assertSame(['7d', '15d', 'mes', '3m', '6m'], $abiertos(100));
        $this->assertSame(DashboardPeriodResolver::PERIODS, $abiertos(200));
        $this->assertSame(['7 días', '15 días', 'Este mes', '3 meses', '6 meses', '12 meses'], array_column($this->r->options(200), 'label'));
    }

    public function test_se_respeta_lo_que_pide_el_medico_solo_si_esta_abierto_y_existe(): void
    {
        $this->assertSame('3m', $this->r->choose('3m', 400));
        $this->assertSame('12m', $this->r->choose(null, 400));
        $this->assertSame('7d', $this->r->choose('12m', 5));
        $this->assertSame('mes', $this->r->choose('anual', 40));
    }

    public function test_dias_de_historia_por_fecha_de_calendario(): void
    {
        $this->assertNull($this->r->historyDays(null, $this->ahora));
        $this->assertSame(5, $this->r->historyDays(CarbonImmutable::parse('2026-11-23 18:00:00', 'America/Chihuahua'), $this->ahora));
        $this->assertSame(0, $this->r->historyDays(CarbonImmutable::parse('2026-11-28 23:00:00', 'America/Chihuahua'), $this->ahora));
        $this->assertSame(0, $this->r->historyDays(CarbonImmutable::parse('2026-12-03 10:00:00', 'America/Chihuahua'), $this->ahora), 'fecha futura');

        // Con cambio de horario de por medio (Nueva York, 8 de marzo de 2026) siguen siendo dos días.
        $this->assertSame(2, $this->r->historyDays(
            CarbonImmutable::parse('2026-03-07 00:00:00', 'America/New_York'),
            CarbonImmutable::parse('2026-03-09 00:00:00', 'America/New_York'),
        ));
    }

    public function test_siete_dias_terminan_hoy_y_comparan_con_los_siete_anteriores(): void
    {
        $w = $this->r->window('7d', $this->ahora);

        $this->assertSame('2026-11-22 00:00:00', $w['start']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-29 00:00:00', $w['end']->format('Y-m-d H:i:s'));
        $this->assertSame('America/Chihuahua', $w['start']->getTimezone()->getName(), 'hora de pared, no UTC');
        $this->assertSame('2026-11-15', $w['previous_start']->toDateString());
        $this->assertSame('2026-11-22', $w['previous_end']->toDateString());
        $this->assertSame(['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'], array_column($w['buckets'], 'label'));
        $this->assertSame('sábado 28 de noviembre', end($w['buckets'])['title']);
        $this->assertNotContains(true, array_column($w['buckets'], 'partial'));
    }

    public function test_quince_dias(): void
    {
        $w = $this->r->window('15d', $this->ahora);

        $this->assertSame('2026-11-14', $w['start']->toDateString());
        $this->assertCount(15, $w['buckets']);
        $this->assertSame('14', $w['buckets'][0]['label']);
        $this->assertSame('2026-10-30', $w['previous_start']->toDateString());
        $this->assertSame('2026-11-14', $w['previous_end']->toDateString());
    }

    public function test_este_mes_en_tramos_de_siete_dias_contra_el_mismo_tramo_del_mes_anterior(): void
    {
        $w = $this->r->window('mes', $this->ahora);

        $this->assertSame('2026-11-01', $w['start']->toDateString());
        $this->assertSame(['1–7 nov', '8–14 nov', '15–21 nov', '22–28 nov'], array_column($w['buckets'], 'label'));
        $this->assertSame([false, false, false, true], array_column($w['buckets'], 'partial'));
        $this->assertSame('2026-10-01', $w['previous_start']->toDateString());
        $this->assertSame('2026-10-29', $w['previous_end']->toDateString());
        $this->assertSame('1–28 oct', $this->r->shortRange($w['previous_start'], $w['previous_end']));

        // El 30 de marzo: febrero completo, sin pasarse al 1 de marzo.
        $marzo = $this->r->window('mes', CarbonImmutable::parse('2026-03-30 09:00:00', 'America/Chihuahua'));
        $this->assertSame('2026-02-01', $marzo['previous_start']->toDateString());
        $this->assertSame('2026-03-01', $marzo['previous_end']->toDateString());
        $this->assertSame('29–30 mar', end($marzo['buckets'])['label']);

        // El día 1 hay una sola barra.
        $uno = $this->r->window('mes', CarbonImmutable::parse('2026-12-01 09:00:00', 'America/Chihuahua'));
        $this->assertSame(['1 dic'], array_column($uno['buckets'], 'label'));
    }

    public function test_tres_seis_y_doce_meses_por_mes_calendario(): void
    {
        $tres = $this->r->window('3m', $this->ahora);
        $this->assertSame('2026-09-01', $tres['start']->toDateString());
        $this->assertSame(['Sep', 'Oct', 'Nov'], array_column($tres['buckets'], 'label'));
        $this->assertSame([false, false, true], array_column($tres['buckets'], 'partial'));
        $this->assertSame('1 jun – 28 ago', $this->r->shortRange($tres['previous_start'], $tres['previous_end']));

        $seis = $this->r->window('6m', $this->ahora);
        $this->assertSame('2026-06-01', $seis['start']->toDateString());
        $this->assertSame('1 dic 2025 – 28 may 2026', $this->r->shortRange($seis['previous_start'], $seis['previous_end']));

        $doce = $this->r->window('12m', $this->ahora);
        $this->assertSame('2025-12-01', $doce['start']->toDateString());
        $this->assertCount(12, $doce['buckets']);
        $this->assertSame('diciembre de 2025', $doce['buckets'][0]['title']);
        $this->assertSame('2024-12-01', $doce['previous_start']->toDateString());
        $this->assertSame('2025-11-29', $doce['previous_end']->toDateString());
        $this->assertSame('2026-11-29', end($doce['buckets'])['end']->toDateString(), 'el mes en curso llega hasta hoy');
    }

    public function test_un_periodo_desconocido_no_tiene_ventana(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->r->window('anual', $this->ahora);
    }

    public function test_encabezado_del_dia(): void
    {
        $this->assertSame('Sábado 28 de noviembre', $this->r->dayLabel($this->ahora));
    }
}
