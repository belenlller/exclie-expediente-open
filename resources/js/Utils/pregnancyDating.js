/**
 * Fechado del embarazo (puro, sin dependencias).
 *
 * - Por FUM: regla de Naegele, FPP = FUM + 280 días; edad gestacional = (fecha de la consulta − FUM)
 *   en semanas completas + días (mismo cálculo que el expediente FileMaker de una médica usuaria).
 * - Por ultrasonido: con la fecha del USG y la edad gestacional medida ese día se proyecta la edad
 *   gestacional a la fecha de la consulta y la FPP = fecha USG + (280 − días de gestación al USG).
 *
 * Todas las fechas se manejan como días calendario (UTC) para que la zona horaria no mueva un día.
 */

const DAY_MS = 24 * 60 * 60 * 1000;
export const NAEGELE_DAYS = 280;
export const MAX_GESTATION_DAYS = 45 * 7;

function toDayNumber(value) {
    if (!value) return null;
    const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return null;
    return Math.floor(Date.UTC(+m[1], +m[2] - 1, +m[3]) / DAY_MS);
}

function dayNumberToIso(n) {
    return new Date(n * DAY_MS).toISOString().slice(0, 10);
}

function todayIso() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function trimesterFor(weeks) {
    if (weeks === null || weeks === undefined) return null;
    if (weeks <= 13) return 1;
    if (weeks <= 27) return 2;
    if (weeks <= 42) return 3;
    return null;
}

export function gestationText(totalDays) {
    if (totalDays === null || totalDays === undefined) return null;
    const w = Math.floor(totalDays / 7);
    const d = totalDays % 7;
    return `${w} ${w === 1 ? 'semana' : 'semanas'} y ${d} ${d === 1 ? 'día' : 'días'}`;
}

/** Diferencia en días entre dos fechas ISO (b − a), o null. */
export function daysBetween(a, b) {
    const x = toDayNumber(a);
    const y = toDayNumber(b);
    return x === null || y === null ? null : y - x;
}

/**
 * Fechado por FUM a la fecha de la consulta.
 * @returns {{fpp: string, totalDays: number, weeks: number, days: number, text: string, trimester: number|null, outOfRange: boolean}|null}
 */
export function datingByLmp(fum, consultedAt) {
    const fumDay = toDayNumber(fum);
    if (fumDay === null) return null;
    const atDay = toDayNumber(consultedAt) ?? toDayNumber(todayIso());
    const totalDays = atDay - fumDay;
    const fpp = dayNumberToIso(fumDay + NAEGELE_DAYS);
    if (totalDays < 0 || totalDays > MAX_GESTATION_DAYS) {
        return { fpp, totalDays, weeks: null, days: null, text: null, trimester: null, outOfRange: true };
    }
    const weeks = Math.floor(totalDays / 7);
    return {
        fpp,
        totalDays,
        weeks,
        days: totalDays % 7,
        text: gestationText(totalDays),
        trimester: trimesterFor(weeks),
        outOfRange: false,
    };
}

/**
 * Fechado por ultrasonido: edad gestacional medida en la fecha del USG, proyectada a la consulta.
 * @returns {{fpp: string, totalDays: number, weeks: number, days: number, text: string, trimester: number|null, outOfRange: boolean}|null}
 */
export function datingByUltrasound(usgDate, usgWeeks, usgDays, consultedAt) {
    const usgDay = toDayNumber(usgDate);
    const w = Number(usgWeeks);
    if (usgDay === null || usgWeeks === '' || usgWeeks === null || usgWeeks === undefined || Number.isNaN(w)) return null;
    const d = Number(usgDays) || 0;
    const gaAtUsg = w * 7 + d;
    const atDay = toDayNumber(consultedAt) ?? toDayNumber(todayIso());
    const totalDays = gaAtUsg + (atDay - usgDay);
    const fpp = dayNumberToIso(usgDay + (NAEGELE_DAYS - gaAtUsg));
    if (totalDays < 0 || totalDays > MAX_GESTATION_DAYS) {
        return { fpp, totalDays, weeks: null, days: null, text: null, trimester: null, outOfRange: true };
    }
    const weeks = Math.floor(totalDays / 7);
    return {
        fpp,
        totalDays,
        weeks,
        days: totalDays % 7,
        text: gestationText(totalDays),
        trimester: trimesterFor(weeks),
        outOfRange: false,
    };
}
