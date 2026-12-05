// Ayudantes de la pantalla de vulneraciones: colores del tema (nunca hex) y fechas en español de México.
export const STATUS_COLOR = { open: 'error', contained: 'warning', notifying: 'info', closed: 'success' }
export const SIGNIFICANCE_COLOR = { pending: 'warning', yes: 'error', no: 'success' }

export function fmtDate(iso, withTime = false) {
  if (!iso) return '—'
  const d = new Date(iso)
  const opts = { year: 'numeric', month: 'short', day: 'numeric' }
  if (withTime) Object.assign(opts, { hour: '2-digit', minute: '2-digit' })
  return d.toLocaleString('es-MX', opts)
}
