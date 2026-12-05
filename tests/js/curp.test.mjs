// CURP en el navegador (resources/js/Utils/curp.js), con las mismas claves ficticias que la prueba de PHP.
// Correr con: node --test tests/js/curp.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { SUFIJO_BORRADOR, curpCompletaValida, curpPorConfirmar, digitoVerificador, normalizarCurp } from '../../resources/js/Utils/curp.js'

test('claves completas válidas (ficticias)', () => {
    for (const c of ['XAXX100707HCHXXX00', 'XAXX100707XCHXXX04', 'XAXX050505MNEXXX00', 'XAXX000229MNEXXXA2', 'XAXX100707HCHXXXB8', 'XEXX010101HNEXXXA4']) {
        assert.equal(curpCompletaValida(c), true, c)
        assert.equal(curpPorConfirmar(c), false, c)
    }
})

test('el dígito cuenta la Ñ entre N y O', () => {
    assert.equal(digitoVerificador('XOXX100707HCHXXX0'), 5)
})

test('el borrador de la pantalla de alta queda por confirmar', () => {
    assert.equal(curpPorConfirmar('FIDP900101HDFCMR00'), true)
    assert.equal(curpPorConfirmar(' fidp900101hdfcmr00 '), true)
    assert.equal(curpPorConfirmar('XAXX000229MNEXXX00'), true) // 29 de febrero: el siglo del borrador no se conoce
})

test('el borrador nuevo termina en XX y nunca pasa por completa', () => {
    assert.equal(SUFIJO_BORRADOR, 'XX')
    for (const c of ['FIDP900101HDFCMRXX', 'XAXX100707HCHXXXXX']) {
        assert.equal(curpPorConfirmar(c), true, c)
        assert.equal(curpCompletaValida(c), false, c)
    }
    assert.equal(curpPorConfirmar('XAXX100707HCHXXX0X'), false)
})

test('lo que no es borrador ni CURP completa', () => {
    assert.equal(curpPorConfirmar('XAXX100707HCHXXX09'), false) // completa con dígito malo
    assert.equal(curpCompletaValida('XAXX100707HCHXXX09'), false)
    assert.equal(curpPorConfirmar('XBXX050505HNEXXX00'), false) // posición 2 sin vocal ni X
    assert.equal(curpPorConfirmar('XAXX050230HNEXXX00'), false) // 30 de febrero
    assert.equal(curpPorConfirmar('XAXX050505HZZXXX00'), false) // entidad que no existe
    assert.equal(normalizarCurp(null), '')
})
