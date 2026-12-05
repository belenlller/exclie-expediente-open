<?php

namespace Tests\Unit\Identity;

use App\Domain\Identity\Services\CurpValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Validación local de la CURP (estructura oficial, fecha y dígito verificador). Todas las claves son ficticias
 * (iniciales X, sin nombre ni apellidos reales) y su dígito se calculó con el mismo algoritmo.
 */
class CurpValidatorTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function validas(): array
    {
        return [
            'hombre, Chihuahua, siglo XX' => ['XAXX100707HCHXXX00'],
            'sexo X (no binario)' => ['XAXX100707XCHXXX04'],
            'mujer nacida en el extranjero' => ['XAXX050505MNEXXX00'],
            'nacida en 2000, 29 de febrero (bisiesto)' => ['XAXX000229MNEXXXA2'],
            'diferenciador con letra (desde 2000)' => ['XAXX100707HCHXXXB8'],
            'clave genérica de extranjero' => ['XEXX010101HNEXXXA4'],
        ];
    }

    #[DataProvider('validas')]
    public function test_acepta_claves_bien_formadas(string $curp): void
    {
        $this->assertNull(CurpValidator::problem($curp));
        $this->assertTrue(CurpValidator::isValid($curp));
    }

    /** @return array<string, array{string, string}> */
    public static function invalidas(): array
    {
        return [
            'dígito verificador equivocado' => ['XAXX100707HCHXXX09', CurpValidator::ERROR_DIGITO],
            'sexo fuera de H, M o X' => ['XAXX100707ZCHXXX04', CurpValidator::ERROR_FORMATO],
            'entidad que no existe' => ['XAXX050505HZZXXX07', CurpValidator::ERROR_FORMATO],
            'posición 2 sin vocal ni X' => ['XBXX050505HNEXXX03', CurpValidator::ERROR_FORMATO],
            'vocal en las consonantes internas' => ['XAXX050505HNEAXX00', CurpValidator::ERROR_FORMATO],
            '30 de febrero' => ['XAXX050230HNEXXX08', CurpValidator::ERROR_FECHA],
            '29 de febrero de 1900 (no bisiesto)' => ['XAXX000229MNEXXX02', CurpValidator::ERROR_FECHA],
            'longitud 17' => ['XAXX100707HCHXXX0', CurpValidator::ERROR_FORMATO],
            'minúsculas sin normalizar' => ['xaxx100707hchxxx00', CurpValidator::ERROR_FORMATO],
        ];
    }

    #[DataProvider('invalidas')]
    public function test_rechaza_lo_que_no_cumple_la_estructura(string $curp, string $esperado): void
    {
        $this->assertSame($esperado, CurpValidator::problem($curp));
        $this->assertFalse(CurpValidator::isValid($curp));
    }

    public function test_la_estructura_sin_digito_sirve_para_reconocer_una_curp(): void
    {
        $this->assertTrue(CurpValidator::hasValidStructure('XAXX100707HCHXXX09'));
        $this->assertFalse(CurpValidator::hasValidStructure('usuario.legado'));
    }

    public function test_reconoce_el_borrador_por_confirmar(): void
    {
        // Lo que arma la pantalla de alta: 16 posiciones válidas y «00».
        $this->assertTrue(CurpValidator::isDraft('FIDP900101HDFCMR00'));
        // 29 de febrero de 2000 con «0» en la posición 17 (siglo desconocido en un borrador).
        $this->assertTrue(CurpValidator::isDraft('XAXX000229MNEXXX00'));
        // Una CURP completa que termina en 00 y cuyo dígito cuadra no es borrador.
        $this->assertFalse(CurpValidator::isDraft('XAXX100707HCHXXX00'));
        // Ni el dígito malo, ni un borrador con estructura rota.
        $this->assertFalse(CurpValidator::isDraft('XAXX100707HCHXXX09'));
        $this->assertFalse(CurpValidator::isDraft('XBXX050505HNEXXX00'));
        $this->assertFalse(CurpValidator::isDraft('XAXX050230HNEXXX00'));
        $this->assertFalse(CurpValidator::isDraft('XAXX050505HZZXXX00'));
    }

    /** Segunda revisión, punto 2: el borrador nuevo termina en XX y nunca pasa por CURP completa. */
    public function test_el_borrador_nuevo_con_xx_es_inconfundible(): void
    {
        $this->assertSame('XX', CurpValidator::SUFIJO_BORRADOR);
        foreach (['FIDP900101HDFCMRXX', 'XAXX100707HCHXXXXX', 'XAXX000229MNEXXXXX'] as $borrador) {
            $this->assertTrue(CurpValidator::isDraft($borrador), $borrador);
            $this->assertFalse(CurpValidator::isValid($borrador), $borrador);
        }
        $this->assertFalse(CurpValidator::isDraft('XBXX050505HNEXXXXX')); // estructura rota
        $this->assertFalse(CurpValidator::isDraft('XAXX100707HCHXXX0X')); // ni 00 ni XX
    }

    public function test_normaliza_mayusculas_y_espacios(): void
    {
        $this->assertSame('XAXX100707HCHXXX00', CurpValidator::normalize(' xaxx 100707hchxxx00 '));
        $this->assertSame('', CurpValidator::normalize(null));
    }

    public function test_el_digito_cuenta_la_n_con_tilde_entre_n_y_o(): void
    {
        // Con Ñ en el diccionario, la O vale 25 (no 24): el dígito es 5; si la O se contara como 24, saldría 2.
        $this->assertSame(5, CurpValidator::checkDigit('XOXX100707HCHXXX0'));
    }
}
