/**
 * Procesamiento de señal del visor de bioseñales, en el navegador y sin dependencias.
 *
 * Los filtros son de visualización: no modifican el estudio guardado. Se aplican ida y vuelta (fase cero), así que
 * no desplazan los grafoelementos en el tiempo; cada pasada es un Butterworth de 2.º orden (equivale a 4.º orden en
 * magnitud, la misma respuesta que el motor de bioseñales con `sosfiltfilt`).
 */

/** Coeficientes de un bicuadrático (RBJ) normalizados: [b0, b1, b2, a1, a2]. */
export function biquad(type, sampleRate, freq, q = Math.SQRT1_2) {
    const w0 = (2 * Math.PI * freq) / sampleRate
    const cos = Math.cos(w0)
    const alpha = Math.sin(w0) / (2 * q)
    let b0, b1, b2
    if (type === 'lowpass') {
        b0 = (1 - cos) / 2; b1 = 1 - cos; b2 = (1 - cos) / 2
    } else if (type === 'highpass') {
        b0 = (1 + cos) / 2; b1 = -(1 + cos); b2 = (1 + cos) / 2
    } else if (type === 'notch') {
        b0 = 1; b1 = -2 * cos; b2 = 1
    } else {
        throw new Error(`Filtro desconocido: ${type}`)
    }
    const a0 = 1 + alpha
    return [b0 / a0, b1 / a0, b2 / a0, (-2 * cos) / a0, (1 - alpha) / a0]
}

function pass(x, c, initial) {
    const [b0, b1, b2, a1, a2] = c
    const y = new Float64Array(x.length)
    // Estado inicial en régimen permanente para el primer valor: evita el transitorio al inicio del registro.
    let x1 = initial, x2 = initial
    const dc = (b0 + b1 + b2) / (1 + a1 + a2)
    let y1 = initial * dc, y2 = initial * dc
    for (let i = 0; i < x.length; i++) {
        const xi = x[i]
        const yi = b0 * xi + b1 * x1 + b2 * x2 - a1 * y1 - a2 * y2
        x2 = x1; x1 = xi; y2 = y1; y1 = yi
        y[i] = yi
    }
    return y
}

/** Filtrado de fase cero: una pasada hacia adelante y otra hacia atrás. */
export function filtfilt(data, coeffs) {
    if (data.length < 3) return Float64Array.from(data)
    const fwd = pass(data, coeffs, data[0])
    fwd.reverse()
    const back = pass(fwd, coeffs, fwd[0])
    back.reverse()
    return back
}

/**
 * ¿Se puede aplicar el filtro a esta frecuencia de muestreo? El corte debe quedar por debajo de Nyquist con margen;
 * un estudio largo guardado a 40 Hz no puede mostrar (ni quitar) 60 Hz.
 */
export function filterAvailable(type, sampleRate, freq) {
    if (!(sampleRate > 0) || !(freq > 0)) return false
    return freq < (sampleRate / 2) * 0.9
}

/**
 * Aplica en cadena los filtros activos. `filters`: { lowpass, highpass, notch } con la frecuencia en Hz o null.
 * Los que no caben en la frecuencia de muestreo se omiten (el visor lo avisa aparte).
 */
export function applyFilters(data, sampleRate, filters = {}) {
    let out = data
    if (filters.highpass && filterAvailable('highpass', sampleRate, filters.highpass)) {
        out = filtfilt(out, biquad('highpass', sampleRate, filters.highpass))
    }
    if (filters.lowpass && filterAvailable('lowpass', sampleRate, filters.lowpass)) {
        out = filtfilt(out, biquad('lowpass', sampleRate, filters.lowpass))
    }
    if (filters.notch && filterAvailable('notch', sampleRate, filters.notch)) {
        out = filtfilt(out, biquad('notch', sampleRate, filters.notch, 30))
    }
    return out
}

/**
 * Reduce el tramo [from, to) a lo sumo a `buckets` pares mínimo/máximo, en orden temporal. A diferencia de tomar una
 * muestra de cada N, conserva los picos (una punta de 20 ms no desaparece al ver 20 minutos en una pantalla).
 * Devuelve pares [tiempo_s, valor].
 */
export function minMaxDecimate(data, sampleRate, from, to, buckets) {
    from = Math.max(0, Math.floor(from))
    to = Math.min(data.length, Math.ceil(to))
    const n = to - from
    const out = []
    if (n <= 0) return out
    if (n <= buckets * 2) {
        for (let i = from; i < to; i++) out.push([i / sampleRate, data[i]])
        return out
    }
    const size = n / buckets
    for (let b = 0; b < buckets; b++) {
        const s = from + Math.floor(b * size)
        const e = Math.min(to, from + Math.floor((b + 1) * size))
        let lo = s, hi = s
        for (let i = s + 1; i < e; i++) {
            if (data[i] < data[lo]) lo = i
            if (data[i] > data[hi]) hi = i
        }
        if (lo === hi) {
            out.push([lo / sampleRate, data[lo]])
        } else if (lo < hi) {
            out.push([lo / sampleRate, data[lo]], [hi / sampleRate, data[hi]])
        } else {
            out.push([hi / sampleRate, data[hi]], [lo / sampleRate, data[lo]])
        }
    }
    return out
}

/** Percentil aproximado sobre una muestra del arreglo (suficiente para escalar pistas). */
export function robustRange(data, lowP = 0.01, highP = 0.99, maxSamples = 4000) {
    const n = data.length
    if (!n) return { low: 0, high: 0, center: 0, span: 0 }
    const step = Math.max(1, Math.floor(n / maxSamples))
    const sample = []
    for (let i = 0; i < n; i += step) {
        if (Number.isFinite(data[i])) sample.push(data[i])
    }
    if (!sample.length) return { low: 0, high: 0, center: 0, span: 0 }
    sample.sort((a, b) => a - b)
    const at = (p) => sample[Math.min(sample.length - 1, Math.max(0, Math.round(p * (sample.length - 1))))]
    const low = at(lowP), high = at(highP)
    return { low, high, center: at(0.5), span: high - low }
}

/** Redondea a un valor "bonito" (1, 2, 5 × 10^n) para rotular la escala. */
export function niceNumber(value) {
    if (!(value > 0)) return 0
    const exp = Math.floor(Math.log10(value))
    const f = value / 10 ** exp
    const nice = f < 1.5 ? 1 : f < 3.5 ? 2 : f < 7.5 ? 5 : 10
    return nice * 10 ** exp
}

/** Segundos → "m:ss" o "h:mm:ss" (con décimas si se piden). */
export function formatClock(seconds, decimals = 0) {
    const s = Math.max(0, seconds || 0)
    const h = Math.floor(s / 3600)
    const m = Math.floor((s % 3600) / 60)
    const rest = s - h * 3600 - m * 60
    const secs = decimals ? rest.toFixed(decimals).padStart(3 + decimals, '0') : String(Math.floor(rest)).padStart(2, '0')
    return h ? `${h}:${String(m).padStart(2, '0')}:${secs}` : `${m}:${secs}`
}
