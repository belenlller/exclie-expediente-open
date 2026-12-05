// Día local (zona del navegador) como «AAAA-MM-DD», para campos de fecha y para FullCalendar, que trabaja en la zona
// local. `toISOString().slice(0, 10)` da el día en UTC: en México, de noche ya es «mañana» (agenda, 28-nov-2026).
export function fechaLocalIso(fecha = new Date()) {
    const dos = (n) => String(n).padStart(2, '0')

    return `${fecha.getFullYear()}-${dos(fecha.getMonth() + 1)}-${dos(fecha.getDate())}`
}
