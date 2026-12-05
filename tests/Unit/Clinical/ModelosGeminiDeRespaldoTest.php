<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Services\LabResultAiService;
use App\Domain\Clinical\Services\MedGemaService;
use App\Domain\Clinical\Services\VirtualDoctorAiService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Seguimiento 3 de la revisión de seguridad (2026-11-25): `gemini-2.5-pro` y `gemini-2.5-flash` tienen fecha de retiro
 * oficial de Google (Vertex AI, «Model versions and lifecycle»: 20 de octubre de 2026; Gemini API, «Deprecations»:
 * 1 de diciembre de 2026). Salen de las listas de respaldo; el modelo principal (config) no se toca y no se agrega
 * ninguno. Se prueba la lista sin construir el servicio (el constructor exige Vertex AI configurado).
 */
class ModelosGeminiDeRespaldoTest extends TestCase
{
    private const RETIRADOS = ['gemini-2.5-pro', 'gemini-2.5-flash'];

    /** @return array<string, array{0: class-string, 1: list<string>}> */
    public static function servicios(): array
    {
        return [
            'VirtualDoctorAiService' => [VirtualDoctorAiService::class, ['gemini-3.8-flash', 'gemini-3.5-flash', 'gemini-pro-latest', 'gemini-flash-latest']],
            'MedGemaService' => [MedGemaService::class, ['gemini-3.8-flash', 'gemini-3.5-flash', 'gemini-pro-latest', 'gemini-flash-latest']],
            'LabResultAiService' => [LabResultAiService::class, ['gemini-3.8-flash', 'gemini-3.5-flash', 'gemini-3.1-flash-lite', 'gemini-flash-latest']],
        ];
    }

    /** @return list<string> */
    private function candidatos(string $clase, string $modeloConfigurado): array
    {
        $servicio = (new ReflectionClass($clase))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($clase, 'model'))->setValue($servicio, $modeloConfigurado);

        return (new \ReflectionMethod($clase, 'buildModelCandidates'))->invoke($servicio);
    }

    #[DataProvider('servicios')]
    public function test_la_lista_de_respaldo_ya_no_trae_los_modelos_2_5_retirados(string $clase, array $respaldo): void
    {
        $lista = $this->candidatos($clase, 'gemini-modelo-principal-ficticio');

        $this->assertSame('gemini-modelo-principal-ficticio', $lista[0], 'el primero sigue siendo el modelo configurado');
        $this->assertSame([], array_values(array_intersect($lista, self::RETIRADOS)));
        $this->assertSame(['gemini-modelo-principal-ficticio', ...$respaldo], $lista, 'el resto de la lista no cambia');
    }

    #[DataProvider('servicios')]
    public function test_con_el_principal_por_defecto_el_primero_no_cambia(string $clase, array $respaldo): void
    {
        $lista = $this->candidatos($clase, 'models/gemini-3.8-flash');

        $this->assertSame('gemini-3.8-flash', $lista[0]);
        $this->assertSame($respaldo, $lista, 'sin repetidos ni modelos nuevos');
    }

    #[DataProvider('servicios')]
    public function test_si_el_principal_configurado_es_un_2_5_se_respeta_y_solo_va_una_vez(string $clase, array $respaldo): void
    {
        // El modelo principal es decisión del dueño (config/.env): esta limpieza no lo cambia.
        $lista = $this->candidatos($clase, 'gemini-2.5-flash');

        $this->assertSame('gemini-2.5-flash', $lista[0]);
        $this->assertSame(['gemini-2.5-flash', ...$respaldo], $lista);
    }
}
