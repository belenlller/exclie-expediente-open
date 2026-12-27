import { ref } from 'vue';
import axios from 'axios';
import { tr } from '@/i18n/interfaz/index.js';

/**
 * Médico Virtual dentro de la captura, igual que la pestaña «Asistente IA» de ConsultationFormV2: pregunta por
 * clinical.patients.virtual-doctor y antepone la respuesta en form.virtual_doctor_notes, que viaja al guardar.
 */
export function useMedicoVirtual(form, patientId) {
    const pregunta = ref('');
    const cargando = ref(false);
    const respuesta = ref('');
    const error = ref(null);

    async function consultar() {
        const question = String(pregunta.value || '').trim();
        if (!question) {
            error.value = tr('Escribe una pregunta para el Médico Virtual.');
            respuesta.value = '';
            return;
        }
        cargando.value = true;
        error.value = null;
        respuesta.value = '';
        try {
            const res = await axios.post(route('clinical.patients.virtual-doctor', patientId()), {
                question,
                include_context: true,
            });
            if (res?.data?.success) {
                respuesta.value = res.data.answer || '';
                if (respuesta.value) {
                    const now = new Date();
                    const p2 = (n) => String(n).padStart(2, '0');
                    const ts = `${p2(now.getDate())}/${p2(now.getMonth() + 1)}/${now.getFullYear()} ${p2(now.getHours())}:${p2(now.getMinutes())}`;
                    const entry = `--- Consulta IA (${ts}) ---\n**Pregunta:** ${question}\n\n${respuesta.value}\n\n`;
                    form.virtual_doctor_notes = entry + (form.virtual_doctor_notes || '');
                }
            } else {
                error.value = res?.data?.error || tr('No se pudo obtener respuesta del Médico Virtual.');
            }
        } catch (e) {
            error.value = e?.response?.data?.error || 'Error al comunicarse con el Médico Virtual.';
        } finally {
            cargando.value = false;
        }
    }

    function limpiar() {
        pregunta.value = '';
        respuesta.value = '';
        error.value = null;
    }

    return { pregunta, cargando, respuesta, error, consultar, limpiar };
}
