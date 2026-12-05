// Pruebas del procesamiento de señal del visor de bioseñales. Correr con: node --test tests/js/biosignalDsp.test.mjs
import test from 'node:test'
import assert from 'node:assert/strict'
import { applyFilters, filterAvailable, minMaxDecimate, robustRange, niceNumber, formatClock } from '../../resources/js/Utils/biosignalDsp.js'

const FS = 256
const sine = (freq, amp = 1, seconds = 8, fs = FS) => Float64Array.from({ length: seconds * fs }, (_, i) => amp * Math.sin((2 * Math.PI * freq * i) / fs))
// Amplitud RMS en el tramo central (sin los bordes).
const rms = (x) => {
    const a = Math.floor(x.length * 0.2), b = Math.floor(x.length * 0.8)
    let s = 0
    for (let i = a; i < b; i++) s += x[i] * x[i]
    return Math.sqrt(s / (b - a))
}
const gain = (freq, filters, fs = FS) => rms(applyFilters(sine(freq, 1, 8, fs), fs, filters)) / rms(sine(freq, 1, 8, fs))

test('el notch de 60 Hz quita la interferencia de red y respeta el EEG', () => {
    assert.ok(gain(60, { notch: 60 }) < 0.02, 'a 60 Hz debe atenuar más de 34 dB')
    assert.ok(gain(10, { notch: 60 }) > 0.99, 'el alfa de 10 Hz no se toca')
    assert.ok(gain(40, { notch: 60 }) > 0.9)
})

test('pasa bajas de 40 Hz', () => {
    assert.ok(gain(10, { lowpass: 40 }) > 0.98)
    assert.ok(Math.abs(gain(40, { lowpass: 40 }) - 0.5) < 0.05, 'en el corte, −6 dB (ida y vuelta)')
    assert.ok(gain(100, { lowpass: 40 }) < 0.05)
})

test('pasa altas de 0.5 Hz quita la deriva y la línea de base', () => {
    assert.ok(gain(10, { highpass: 0.5 }) > 0.99)
    assert.ok(gain(0.05, { highpass: 0.5 }, 64) < 0.05)
    const conOffset = Float64Array.from(sine(10), (v) => v + 500)
    const out = applyFilters(conOffset, FS, { highpass: 0.5 })
    const media = out.reduce((a, b) => a + b, 0) / out.length
    assert.ok(Math.abs(media) < 1, 'el desplazamiento de 500 µV desaparece')
})

test('el filtrado es de fase cero: no mueve los picos', () => {
    const x = new Float64Array(FS * 4)
    x[FS * 2] = 100
    const y = applyFilters(x, FS, { lowpass: 30 })
    let imax = 0
    for (let i = 1; i < y.length; i++) if (y[i] > y[imax]) imax = i
    assert.equal(imax, FS * 2)
})

test('un filtro que no cabe en la frecuencia de muestreo no se aplica', () => {
    assert.equal(filterAvailable('notch', 42.67, 60), false)
    assert.equal(filterAvailable('notch', 256, 60), true)
    assert.equal(filterAvailable('lowpass', 100, 40), true)
    assert.equal(filterAvailable('lowpass', 80, 40), false)
    const x = sine(5, 1, 8, 42.67)
    assert.deepEqual(Array.from(applyFilters(x, 42.67, { notch: 60 })), Array.from(x))
})

test('la reducción mínimo/máximo conserva una punta aislada', () => {
    const x = new Float64Array(100000)
    x[54321] = 250
    x[54322] = -180
    const pts = minMaxDecimate(x, FS, 0, x.length, 800)
    assert.ok(pts.length <= 1600)
    assert.equal(Math.max(...pts.map((p) => p[1])), 250)
    assert.equal(Math.min(...pts.map((p) => p[1])), -180)
    for (let i = 1; i < pts.length; i++) assert.ok(pts[i][0] >= pts[i - 1][0], 'en orden temporal')
})

test('un tramo corto se entrega muestra por muestra y con su tiempo real', () => {
    const x = sine(10)
    const pts = minMaxDecimate(x, FS, FS * 2, FS * 3, 2000)
    assert.equal(pts.length, FS)
    assert.equal(pts[0][0], 2)
    assert.equal(pts[0][1], x[FS * 2])
})

test('el rango robusto ignora artefactos aislados', () => {
    const x = Float64Array.from(sine(10, 50))
    x[100] = 5000
    const r = robustRange(x)
    assert.ok(r.span > 90 && r.span < 110, `span ${r.span}`)
})

test('utilidades de rotulado', () => {
    assert.equal(niceNumber(137), 100)
    assert.equal(niceNumber(160), 200)
    assert.equal(niceNumber(0.72), 0.5)
    assert.equal(formatClock(75), '1:15')
    assert.equal(formatClock(3725), '1:02:05')
    assert.equal(formatClock(9.5, 1), '0:09.5')
})
