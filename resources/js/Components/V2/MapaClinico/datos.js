// Lectura de la clave `mapa` de graph-data: índices, qué se enciende al elegir algo, textos de «qué cambió» y
// acomodo del modo Mapa. JavaScript puro (sin Vue ni DOM) para probarlo con `node --test`.
// Todo texto que sale de aquí se pinta con interpolación de Vue, nunca como HTML.

import { dia, fechaCorta, fechaLarga, MES } from './escala.js'
import { tr } from '../../../i18n/interfaz/index.js'

/** «mar 2026». */
export function mesAnio(iso) {
    const d = new Date(dia(iso))
    return isNaN(d) ? '' : `${MES[d.getMonth()]} ${d.getFullYear()}`
}

export const CARRILES_ESTUDIO = [
    { key: 'study:results', lane: 'results', nombre: 'Resultados' },
    { key: 'study:imaging', lane: 'imaging', nombre: 'Imagen' },
    { key: 'study:biosignals', lane: 'biosignals', nombre: 'Bioseñales' },
]
export const SIGNOS = [
    { key: 'vital:weight', serie: 'weight', nombre: 'Peso', unidad: 'kg' },
    { key: 'vital:bp', serie: 'bp', nombre: 'Presión', unidad: 'mmHg' },
]

/** Minúsculas y sin acentos, para buscar. */
export function normal(s) {
    return String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim()
}

/** 78.5 → «78.5»; 80 → «80». */
export function num(v) {
    if (v === null || v === undefined || isNaN(v)) return ''
    const r = Math.round(Number(v) * 10) / 10
    return Number.isInteger(r) ? String(r) : r.toFixed(1)
}

/**
 * Índices para buscar rápido por clave.
 * extras: textos de cada estudio que vienen en los nodos de antes (subtítulo y texto del resultado), por ref, para que
 * la búsqueda llegue también al texto de los resultados.
 */
export function indexar(mapa, extras = {}) {
    const m = mapa || {}
    const visitas = m.visits || []
    const idx = {
        mapa: m,
        extras,
        visitas,
        visitaPorId: new Map(visitas.map((v, i) => [v.id, { ...v, indice: i }])),
        dx: new Map((m.diagnoses || []).map((d) => [d.key, d])),
        tx: new Map((m.treatment || []).map((t) => [t.key, t])),
        estudios: new Map((m.studies || []).map((s) => [s.ref, s])),
        enlacesDesde: new Map(),
        enlacesHacia: new Map(),
    }
    for (const l of m.links || []) {
        if (!idx.enlacesDesde.has(l.from)) idx.enlacesDesde.set(l.from, [])
        if (!idx.enlacesHacia.has(l.to)) idx.enlacesHacia.set(l.to, [])
        idx.enlacesDesde.get(l.from).push(l)
        idx.enlacesHacia.get(l.to).push(l)
    }
    return idx
}

/** Nombre para mostrar de cualquier clave del mapa. */
export function nombreDe(key, idx) {
    if (idx.dx.has(key)) return idx.dx.get(key).label
    if (idx.tx.has(key)) return idx.tx.get(key).label
    const c = CARRILES_ESTUDIO.find((x) => x.key === key) || SIGNOS.find((x) => x.key === key)
    return c ? tr(c.nombre) : key
}

/**
 * Qué queda encendido al elegir algo. null = no se apaga nada.
 * Devuelve { claves: Set, visitas: Set(ids), estudios: Set(refs) }.
 */
export function encendidos(sel, idx) {
    if (!sel) return null
    const claves = new Set()
    const visitas = new Set()
    const estudios = new Set()
    const estudiosDeVisitas = () => {
        for (const s of idx.estudios.values()) if (s.visit_id !== null && visitas.has(s.visit_id)) estudios.add(s.ref)
    }

    if (sel.tipo === 'visita') {
        const v = idx.visitaPorId.get(sel.id)
        if (!v) return null
        visitas.add(v.id)
        v.diagnoses.forEach((k) => claves.add(k))
        v.medications.forEach((k) => claves.add(k))
        v.studies.forEach((r) => { estudios.add(r); const s = idx.estudios.get(r); if (s) claves.add('study:' + s.lane) })
        if (v.weight !== null && v.weight !== undefined) claves.add('vital:weight')
        if (v.bp) claves.add('vital:bp')
    } else if (sel.tipo === 'dx') {
        const d = idx.dx.get(sel.key)
        if (!d) return null
        claves.add(d.key)
        ;(idx.enlacesDesde.get(d.key) || []).forEach((l) => claves.add(l.to))
        d.visits.forEach((id) => visitas.add(id))
        estudiosDeVisitas()
    } else if (sel.tipo === 'tx') {
        const t = idx.tx.get(sel.key)
        if (!t) return null
        claves.add(t.key)
        ;(idx.enlacesHacia.get(t.key) || []).forEach((l) => claves.add(l.from))
        t.prescriptions.forEach((p) => visitas.add(p.visit_id))
    } else if (sel.tipo === 'seg') {
        claves.add(sel.key)
        ;(idx.enlacesHacia.get(sel.key) || []).forEach((l) => claves.add(l.from))
        const carril = CARRILES_ESTUDIO.find((c) => c.key === sel.key)
        if (carril) {
            for (const s of idx.estudios.values()) if (s.lane === carril.lane) { estudios.add(s.ref); if (s.visit_id !== null) visitas.add(s.visit_id) }
        }
        const signo = SIGNOS.find((c) => c.key === sel.key)
        if (signo) {
            for (const v of idx.visitas) if (signo.serie === 'weight' ? v.weight !== null && v.weight !== undefined : !!v.bp) visitas.add(v.id)
        }
    } else if (sel.tipo === 'estudio') {
        const s = idx.estudios.get(sel.ref)
        if (!s) return null
        estudios.add(s.ref)
        claves.add('study:' + s.lane)
        if (s.visit_id !== null) {
            visitas.add(s.visit_id)
            const v = idx.visitaPorId.get(s.visit_id)
            if (v) v.diagnoses.forEach((k) => claves.add(k))
        }
    } else {
        return null
    }
    return { claves, visitas, estudios }
}

/**
 * Relaciones de un diagnóstico o de un tratamiento, para el panel:
 * [{ key, nombre, firme, solas, juntas }]. `solas`: consultas en que ese diagnóstico fue el único; `juntas`: consultas
 * en que se anotaron juntos. La firmeza la decide el servidor (ClinicalMapBuilder::strength).
 */
export function relacionesDe(key, idx) {
    const lista = idx.dx.has(key)
        ? (idx.enlacesDesde.get(key) || []).map((l) => ({ key: l.to, l }))
        : (idx.enlacesHacia.get(key) || []).map((l) => ({ key: l.from, l }))
    return lista
        .map(({ key: k, l }) => ({
            key: k, nombre: nombreDe(k, idx), firme: l.strength === 'firm',
            solas: l.firm_visits ?? 0, juntas: l.visits.length, visitas: l.visits.length,
        }))
        .sort((a, b) => Number(b.firme) - Number(a.firme) || b.juntas - a.juntas || a.nombre.localeCompare(b.nombre))
}

/** En qué se basa una relación, en palabras: siempre dice cuántas consultas la sostienen. */
export function textoFirmeza(r) {
    const consultas = (n) => `${n} ${n === 1 ? 'consulta' : 'consultas'}`
    if (r.firme) return tr`firme: fue el único diagnóstico en ${r.solas} de ${consultas(r.juntas)} en que se anotaron juntos`
    if (!r.solas) return tr`dudosa: siempre junto con otros diagnósticos (${consultas(r.juntas)})`
    return tr`dudosa: fue el único diagnóstico solo en ${r.solas} de ${consultas(r.juntas)} en que se anotaron juntos`
}

/** Texto de un tramo o una marca de receta. */
export function textoTramo(seg, anioRef = null) {
    const de = fechaCorta(dia(seg.start), anioRef)
    if (seg.kind === 'duration') {
        const al = fechaCorta(dia(seg.end), anioRef)
        const n = seg.visits?.length || 1
        if (n > 1) return tr`Del ${de} al ${al}: ${n} recetas con duración escrita, unidas porque entre una y otra pasaron a lo más 7 días`
        return tr`Del ${de} al ${al}, según la duración escrita`
    }
    return tr`Recetado el ${de}; la duración escrita no se pudo leer`
}

/**
 * «Qué cambió en esta visita»: [{ texto, aviso }]. Solo lo que el sistema registró; nada de «suspendido» ni de
 * «nuevo» en sentido clínico.
 */
export function cambiosDeVisita(v, idx) {
    if (!v) return []
    const c = v.changes || {}
    const anio = dia(idx.mapa.today) ? new Date(dia(idx.mapa.today)).getFullYear() : null
    const nombres = (keys) => keys.map((k) => nombreDe(k, idx)).join(', ')
    const out = []

    // La receta anterior es la del último día anterior en que el mismo médico, en la misma especialidad, dejó receta
    // (nunca otra consulta del mismo día): así una consulta de otro médico no hace que algo «deje de estar».
    const cuandoAntes = c.previous_rx_date ? fechaCorta(dia(c.previous_rx_date), anio) : ''

    if (c.dx_new?.length) out.push({ texto: tr`Primera vez que se anota: ${nombres(c.dx_new)}` })
    if (v.surgical_note) {
        const p = v.surgical_note.procedure || v.surgical_note.diagnosis
        out.push({ texto: p ? tr`Nota quirúrgica: ${p}` : tr('Nota quirúrgica') })
    }
    if (c.no_prescription) {
        out.push({ texto: tr('Sin receta en esta visita') })
    } else {
        if (c.rx_new?.length) out.push({ texto: tr`Primera vez en la receta: ${nombres(c.rx_new)}` })
        if (c.rx_seen?.length) out.push({ texto: tr`Ya se había recetado antes: ${nombres(c.rx_seen)}` })
        if (c.rx_back?.length) out.push({ texto: tr`Otra vez en la receta: ${nombres(c.rx_back)} (no estaba en la del ${cuandoAntes})` })
        for (const ch of c.rx_changed || []) {
            out.push({ texto: tr`Cambia la dosis o la frecuencia: ${nombreDe(ch.key, idx)} (antes ${ch.before}; ahora ${ch.after})` })
        }
        if (c.rx_same?.length) out.push({ texto: tr`Sigue igual en la receta: ${nombres(c.rx_same)}` })
        if (c.rx_gone?.length) {
            out.push({ texto: tr`No está en esta receta: ${nombres(c.rx_gone)} (sí estaba en la del ${cuandoAntes})` })
            out.push({ texto: tr('Que no esté en la receta no quiere decir que se suspendió: el sistema no registra suspensiones.'), nota: true })
        }
    }
    if (v.orders?.length) out.push({ texto: tr`Se pidió: ${v.orders.join(', ')}` })
    for (const ref of v.studies || []) {
        const s = idx.estudios.get(ref)
        if (!s) continue
        const fuera = s.out_of_range ? ` · valor fuera de rango (${s.out_of_range})` : ''
        out.push({ texto: tr`Estudio ligado: ${s.title}${fuera}`, aviso: !!s.out_of_range, ref })
    }
    const w = c.weight
    if (w) {
        if (w.previous === null || w.previous === undefined) {
            out.push({ texto: tr`Peso ${num(w.value)} kg` })
        } else {
            const d = Math.round(w.delta * 10) / 10
            const cuando = fechaCorta(dia(w.previous_date), anio)
            const rel = d === 0 ? tr`igual que el ${cuando}` : tr`${num(Math.abs(d))} kg ${d < 0 ? tr('menos') : tr('más')} que el ${cuando}`
            out.push({ texto: tr`Peso ${num(w.value)} kg: ${rel}` })
        }
    }
    if (!out.length) out.push({ texto: tr('No se registró nada nuevo en esta visita') })
    return out
}

/** Textos en que busca cada cosa del mapa (lo que buscaba el mapa de antes y un poco más). */
export function textosDeDx(d) {
    return [d.label, d.code || '', ...(d.variants || [])]
}
export function textosDeTx(t) {
    const out = [t.label, ...(t.variants || [])]
    for (const p of t.prescriptions || []) out.push(p.dosage || '', p.frequency || '', p.duration || '', p.route || '')
    return out
}
export function textosDeEstudio(s, idx) {
    return [s.title, ...((idx.extras && idx.extras[s.ref]) || [])]
}
export function textosDeVisita(v) {
    return [
        v.title || '', v.reason || '', v.doctor || '', ...(v.orders || []),
        v.surgical_note?.procedure || '', v.surgical_note?.diagnosis || '',
    ]
}

/**
 * Coincidencias de la búsqueda en orden cronológico, para recorrerlas con Enter:
 * [{ sel, fecha, nombre }]. Una visita coincide por su motivo, médico, órdenes o nota quirúrgica; un diagnóstico,
 * un tratamiento o un estudio por sus propios textos (dosis, frecuencia y duración en los tratamientos; texto del
 * resultado en los estudios).
 */
export function coincidencias(q, idx) {
    if (normal(q).length < 2) return []
    const out = []
    for (const v of idx.visitas) if (coincide(textosDeVisita(v), q)) out.push({ sel: { tipo: 'visita', id: v.id }, fecha: v.date, nombre: v.title || tr('Visita') })
    for (const d of idx.dx.values()) if (coincide(textosDeDx(d), q)) out.push({ sel: { tipo: 'dx', key: d.key }, fecha: d.end, nombre: d.label })
    for (const t of idx.tx.values()) if (coincide(textosDeTx(t), q)) out.push({ sel: { tipo: 'tx', key: t.key }, fecha: t.last_prescribed, nombre: t.label })
    for (const s of idx.estudios.values()) if (coincide(textosDeEstudio(s, idx), q)) out.push({ sel: { tipo: 'estudio', ref: s.ref }, fecha: s.date, nombre: s.title })
    return out.sort((a, b) => (a.fecha < b.fecha ? -1 : a.fecha > b.fecha ? 1 : 0))
}

/** ¿La visita coincide por sí misma o por algo que se anotó en ella? */
export function visitaCoincide(v, q, idx) {
    if (coincide(textosDeVisita(v), q)) return true
    if (v.diagnoses.some((k) => idx.dx.has(k) && coincide(textosDeDx(idx.dx.get(k)), q))) return true
    if (v.medications.some((k) => idx.tx.has(k) && coincide(textosDeTx(idx.tx.get(k)), q))) return true
    return v.studies.some((r) => idx.estudios.has(r) && coincide(textosDeEstudio(idx.estudios.get(r), idx), q))
}

/**
 * ¿Coincide un renglón con la búsqueda? textos: lista de cadenas del renglón.
 * Una sola palabra coincide por el inicio de cualquier palabra («ator» encuentra Atorvastatina y no «respiratorias»);
 * con espacios o signos se busca el texto tal cual.
 */
export function coincide(textos, q) {
    const n = normal(q)
    if (n.length < 2) return true
    if (/[^a-z0-9]/.test(n)) return textos.some((t) => normal(t).includes(n))
    return textos.some((t) => normal(t).split(/[^a-z0-9]+/).some((w) => w.startsWith(n)))
}

// ---------------------------------------------------------------------------
// Modo Mapa: columnas fijas y líneas curvas
// ---------------------------------------------------------------------------

/** Nodos por columna: diagnósticos, tratamiento y seguimiento (estudios y signos). */
export function nodosMapa(idx) {
    const anio = dia(idx.mapa.today) ? new Date(dia(idx.mapa.today)).getFullYear() : null
    const dx = [...idx.dx.values()].map((d) => ({
        key: d.key,
        tipo: 'dx',
        titulo: d.label,
        codigo: d.code,
        meta: d.visits.length === 1
            ? tr`1 consulta · ${fechaCorta(dia(d.start), anio)}`
            : tr`${d.visits.length} consultas · última ${fechaCorta(dia(d.end), anio)}`,
        textos: textosDeDx(d),
    }))

    // Tratamiento ordenado por el lugar de sus diagnósticos (baricentro) para que se crucen menos líneas.
    const lugarDx = new Map(dx.map((n, i) => [n.key, i]))
    const tx = [...idx.tx.values()].map((t, orden) => {
        let suma = 0
        let peso = 0
        for (const l of idx.enlacesHacia.get(t.key) || []) {
            const w = l.strength === 'firm' ? 2 : 1
            suma += (lugarDx.get(l.from) ?? 0) * w
            peso += w
        }
        const veces = t.prescriptions.length
        return {
            key: t.key,
            tipo: 'tx',
            titulo: t.label,
            meta: veces === 1 ? tr`1 receta · ${fechaCorta(dia(t.last_prescribed), anio)}` : tr`${veces} recetas · última ${fechaCorta(dia(t.last_prescribed), anio)}`,
            textos: textosDeTx(t),
            orden: peso ? suma / peso : 1e6 + orden,
        }
    }).sort((a, b) => a.orden - b.orden)

    const seg = []
    for (const c of CARRILES_ESTUDIO) {
        const lista = [...idx.estudios.values()].filter((s) => s.lane === c.lane)
        if (!lista.length) continue
        const fuera = lista.filter((s) => s.out_of_range).length
        const ultimo = lista[lista.length - 1]
        seg.push({
            key: c.key,
            tipo: 'seg',
            titulo: tr(c.nombre),
            meta: fuera
                ? tr`${lista.length} ${lista.length === 1 ? tr('estudio') : tr('estudios')} · ${fuera} fuera de rango`
                : tr`${lista.length} ${lista.length === 1 ? tr('estudio') : tr('estudios')} · último ${fechaCorta(dia(ultimo.date), anio)}`,
            alerta: fuera > 0,
            textos: [c.nombre, ...lista.flatMap((s) => textosDeEstudio(s, idx))],
        })
    }
    for (const sg of SIGNOS) {
        const serie = idx.mapa.vitals?.[sg.serie] || []
        if (!serie.length) continue
        const f = serie[0]
        const u = serie[serie.length - 1]
        const val = (p) => (sg.serie === 'bp' ? `${num(p.value)}/${num(p.value2)}` : num(p.value))
        seg.push({
            key: sg.key,
            tipo: 'seg',
            titulo: tr(sg.nombre),
            meta: serie.length === 1
                ? `${val(u)} ${sg.unidad} · ${fechaCorta(dia(u.date), anio)}`
                : tr`${val(f)} a ${val(u)} ${sg.unidad} desde ${mesAnio(f.date)}`,
            textos: [sg.nombre],
        })
    }
    return { dx, tx, seg }
}

/** Acomodo del modo Mapa para un ancho dado (px). */
export function acomodoMapa(columnas, ancho, alto = 60, sep = 10, cabeza = 30) {
    const gap = Math.max(40, Math.min(96, ancho * 0.07))
    const w = Math.max(168, Math.min(280, (ancho - 2 * gap) / 3))
    const xs = [0, w + gap, 2 * (w + gap)]
    const pos = new Map()
    let filas = 0
    ;[columnas.dx, columnas.tx, columnas.seg].forEach((lista, col) => {
        lista.forEach((n, i) => pos.set(n.key, { x: xs[col], y: cabeza + i * (alto + sep), w, h: alto, col }))
        filas = Math.max(filas, lista.length)
    })
    return { pos, xs, w, ancho: 3 * w + 2 * gap, alto: cabeza + Math.max(1, filas) * (alto + sep), gap }
}

/** Curva de la orilla derecha de un nodo a la orilla izquierda de otro. */
export function curva(a, b) {
    const x1 = a.x + a.w
    const y1 = a.y + a.h / 2
    const x2 = b.x
    const y2 = b.y + b.h / 2
    const dx = (x2 - x1) / 2
    return `M ${x1.toFixed(1)} ${y1.toFixed(1)} C ${(x1 + dx).toFixed(1)} ${y1.toFixed(1)}, ${(x2 - dx).toFixed(1)} ${y2.toFixed(1)}, ${x2.toFixed(1)} ${y2.toFixed(1)}`
}

export { fechaLarga }
