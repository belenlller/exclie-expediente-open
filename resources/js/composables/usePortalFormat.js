// resources/js/composables/usePortalFormat.js
//
// Formato "para paciente" compartido por las páginas del portal: fechas en el idioma del paciente (sin el desfase de
// un día que provoca new Date('AAAA-MM-DD') en México), etiquetas humanas para catálogos internos (PATOLOGICO,
// SUBSECUENTE…) y duraciones legibles. Solo presentación: no cambia qué datos llegan al paciente.

import { useT } from '@/i18n'

const LOCALES = { es: 'es-MX', en: 'en-US', fr: 'fr-FR', ja: 'ja-JP', ko: 'ko-KR' }

/**
 * Convierte lo que manda el backend a Date sin corrimientos:
 *  - 'AAAA-MM-DD'            → fecha local (no UTC)
 *  - 'AAAA-MM-DD HH:MM[:SS]' → hora de pared local (consulted_at se guarda sin zona)
 *  - ISO con zona / Date     → tal cual
 */
export function parsePortalDate(value) {
  if (!value) return null
  if (value instanceof Date) return Number.isNaN(value.getTime()) ? null : value
  const s = String(value)
  let m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/)
  if (m) return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))
  m = s.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/)
  if (m) return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4]), Number(m[5]), Number(m[6] || 0))
  const d = new Date(s)
  return Number.isNaN(d.getTime()) ? null : d
}

export function usePortalFormat() {
  const { t, lang } = useT()
  const locale = () => LOCALES[lang.value] || 'es-MX'

  function ti(key, params = {}) {
    let s = t(key)
    for (const [k, v] of Object.entries(params)) s = s.replace(`{${k}}`, v)
    return s
  }

  /** 19 oct 2026 */
  function fmtDate(value) {
    const d = parsePortalDate(value)
    return d ? d.toLocaleDateString(locale(), { year: 'numeric', month: 'short', day: 'numeric' }) : '—'
  }

  /** 19 de octubre de 2026 */
  function fmtDateLong(value) {
    const d = parsePortalDate(value)
    return d ? d.toLocaleDateString(locale(), { year: 'numeric', month: 'long', day: 'numeric' }) : '—'
  }

  /** 19 oct (para ejes de gráficas) */
  function fmtDayMonth(value) {
    const d = parsePortalDate(value)
    return d ? d.toLocaleDateString(locale(), { month: 'short', day: 'numeric' }) : ''
  }

  /** 06:26 p.m. */
  function fmtTime(value) {
    const d = parsePortalDate(value)
    return d ? d.toLocaleTimeString(locale(), { hour: '2-digit', minute: '2-digit' }) : ''
  }

  /** Bloque de fecha para listas: { day: '19', month: 'oct' } */
  function dateBlock(value) {
    const d = parsePortalDate(value)
    if (!d) return { day: '—', month: '' }
    return {
      day: String(d.getDate()),
      month: d.toLocaleDateString(locale(), { month: 'short' }).replace('.', ''),
    }
  }

  function humanVisitKind(kind) {
    if (!kind) return t('portal.visit_kind_default')
    const map = { PRIMERA_VEZ: t('portal.visit_kind_first'), SUBSECUENTE: t('portal.visit_kind_follow') }
    return map[kind] || humanEnum(kind)
  }

  /** PATOLOGICO → «Enfermedades previas»; desconocidos: «Algo raro» desde ALGO_RARO */
  function humanAntecedent(type) {
    if (!type) return ''
    const key = `portal.ant_${String(type).toUpperCase()}`
    const label = t(key)
    return label === key ? humanEnum(type) : label
  }

  function humanSeverity(severity) {
    if (!severity) return ''
    const s = String(severity).toLowerCase()
    if (['severe', 'severa', 'grave', 'high', 'alta'].includes(s)) return t('portal.sev_severe')
    if (['moderate', 'moderada', 'media', 'medium'].includes(s)) return t('portal.sev_moderate')
    if (['mild', 'leve', 'low', 'baja'].includes(s)) return t('portal.sev_mild')
    return humanEnum(severity)
  }

  function severityTone(severity) {
    const s = String(severity || '').toLowerCase()
    if (['severe', 'severa', 'grave', 'high', 'alta'].includes(s)) return 'err'
    if (['moderate', 'moderada', 'media', 'medium'].includes(s)) return 'warn'
    return 'gray'
  }

  /** 150 → «2 min 30 s» */
  function fmtDuration(seconds) {
    const n = Number(seconds)
    if (!n || n < 0) return ''
    const h = Math.floor(n / 3600)
    const m = Math.floor((n % 3600) / 60)
    const s = Math.round(n % 60)
    return [h ? `${h} h` : '', m ? `${m} min` : '', !h && s ? `${s} s` : ''].filter(Boolean).join(' ')
  }

  return { t, ti, lang, fmtDate, fmtDateLong, fmtDayMonth, fmtTime, dateBlock, humanVisitKind, humanAntecedent, humanSeverity, severityTone, fmtDuration }
}

/** ALGO_RARO → «Algo raro» (respaldo para catálogos sin traducción) */
export function humanEnum(value) {
  const s = String(value || '').replace(/_/g, ' ').toLowerCase().trim()
  return s ? s.charAt(0).toUpperCase() + s.slice(1) : ''
}
