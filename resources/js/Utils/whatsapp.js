/**
 * Celular → número para un enlace wa.me (solo dígitos, con lada de país).
 *
 * 10 dígitos se toman como celular de México (52 + número). Quita +, espacios, guiones, paréntesis y los prefijos
 * nacionales viejos 044/045/01; deja tal cual lo que ya trae 52 o 521. Otros números con lada de país pasan sin
 * cambio. Mismo criterio que AppointmentReminderService::normalizeMxPhone en el servidor.
 * Antes la tarjeta del paciente anteponía 52 sin revisar y un "+52 614…" quedaba en wa.me/5252614… (2026-11-09).
 */
export function normalizePhoneForWhatsApp(phone) {
    let digits = String(phone ?? '').replace(/\D/g, '');
    if (!digits) return null;
    digits = digits.replace(/^(044|045|01)(?=\d{10}$)/, '');
    if (digits.startsWith('52') && digits.length >= 12) return digits;
    if (digits.length === 10) return `52${digits}`;
    if (digits.length === 11 && digits.startsWith('1')) return `52${digits.slice(1)}`;
    return digits;
}
