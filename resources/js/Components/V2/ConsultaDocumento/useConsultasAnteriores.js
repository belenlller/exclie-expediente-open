import { ref, watch } from 'vue';
import axios from 'axios';

/**
 * Consultas anteriores del paciente por la misma ruta que usa PreviousConsultationsCard
 * (clinical.patients.consultations.recent: respeta ConsultationPolicy y no registra lectura de nota).
 * Una sola llamada por paciente alimenta los valores anteriores de los signos, la última toma y la última consulta.
 *
 * `comprobar()` sirve además para reintentar un guardado: si la sesión sigue abierta responde 200 y, de paso,
 * el servidor renueva la cookie XSRF-TOKEN, que es la que axios e Inertia mandan en cada envío.
 */
export function useConsultasAnteriores(patientId) {
    const lista = ref([]);
    const cargando = ref(false);
    const fallo = ref(false);

    async function pedir(id) {
        const res = await axios.get(route('clinical.patients.consultations.recent', id), {
            headers: { Accept: 'application/json' },
        });
        const ok = String(res.headers?.['content-type'] || '').includes('json') && Array.isArray(res.data?.consultations);
        return { ok, status: res.status, consultas: ok ? res.data.consultations : [] };
    }

    async function cargar() {
        const id = patientId();
        if (!id) { lista.value = []; return; }
        cargando.value = true;
        fallo.value = false;
        try {
            const r = await pedir(id);
            if (r.ok) lista.value = r.consultas;
            else fallo.value = true;
        } catch {
            fallo.value = true;
        } finally {
            cargando.value = false;
        }
    }

    /**
     * `ok`: llegó la lista. `sesionViva`: el servidor contestó con la sesión abierta, aunque esta lectura en
     * particular se negara (403/404/500); solo el 401, una redirección que llega como HTML o la falta de red
     * cuentan como sesión cerrada o sin conexión.
     * @returns {Promise<{ok: boolean, sesionViva: boolean, status: number, consultas: array}>}
     */
    async function comprobar() {
        const id = patientId();
        if (!id) return { ok: false, sesionViva: false, status: 0, consultas: [] };
        try {
            const r = await pedir(id);
            if (r.ok) lista.value = r.consultas;
            // Una redirección al inicio de sesión llega como HTML con 200: también es sesión cerrada.
            return r.ok ? { ...r, sesionViva: true } : { ok: false, sesionViva: false, status: 401, consultas: [] };
        } catch (e) {
            const status = e?.response?.status ?? 0;
            return { ok: false, sesionViva: status !== 0 && status !== 401 && status !== 419, status, consultas: [] };
        }
    }

    watch(patientId, cargar, { immediate: true });

    return { lista, cargando, fallo, cargar, comprobar };
}
