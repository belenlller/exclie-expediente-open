<script setup>
import { computed } from 'vue';
import { optionsFor, suggestedStart, groupByDomain } from '@/composables/useQuestionnaireScale';
import { tFor } from '@/i18n';

/**
 * Render data-driven de los ítems de un instrumento de cuestionario (presentacional).
 *
 * Recibe el árbol del instrumento YA CARGADO (no hace fetch) + el estado de respuestas/
 * puntos de inicio, y emite cambios vía v-model. Compartido por el form de la doctora
 * (con recomendaciones) y por la página pública del magic link (sin recomendaciones).
 *
 * El PUNTAJE BRUTO lo calcula el servidor. Frontera de licencia: aquí solo captura.
 */
const props = defineProps({
    instrument: { type: Object, required: true },
    responses: { type: Object, default: () => ({}) },
    startItems: { type: Object, default: () => ({}) },
    subjectAge: { type: [Number, null], default: null },
    showRecommendations: { type: Boolean, default: false },
    recommendations: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:responses', 'update:startItems', 'update:recommendations']);

const domains = computed(() => groupByDomain(props.instrument));
// Auto-reporte (PHQ-9/GAD-7/K6...): sin ítem de inicio ni basal — siempre desde el 1.
const isSelf = computed(() => props.instrument.form === 'self');
const qt = tFor(props.instrument.language || 'es');

function startOf(sub) {
    if (isSelf.value) return 1;
    return props.startItems?.[sub.code] ?? suggestedStart(sub, props.subjectAge);
}
function setStart(subCode, value) {
    emit('update:startItems', { ...(props.startItems ?? {}), [subCode]: Number(value) });
}
function responseOf(subCode, number) {
    const v = props.responses?.[subCode]?.[number];
    return v === undefined ? null : v;
}
function setResponse(subCode, number, value) {
    const sub = { ...(props.responses?.[subCode] ?? {}) };
    if (value === null || value === undefined) {
        delete sub[number];
    } else {
        sub[number] = Number(value);
    }
    emit('update:responses', { ...(props.responses ?? {}), [subCode]: sub });
}
function recOf(subCode) {
    return props.recommendations?.[subCode] ?? '';
}
function setRec(subCode, value) {
    emit('update:recommendations', { ...(props.recommendations ?? {}), [subCode]: value });
}

// Progreso: respondidos / total administrable (desde el ítem de inicio).
function progress(sub) {
    const start = startOf(sub);
    const administrable = sub.items.filter(it => it.number >= start);
    const answered = administrable.filter(it => responseOf(sub.code, it.number) !== null).length;
    return { answered, total: administrable.length };
}
</script>

<template>
    <v-expansion-panels variant="accordion" multiple>
        <template v-for="domain in domains" :key="domain.code">
            <v-expansion-panel v-for="sub in domain.subdomains" :key="sub.code">
                <v-expansion-panel-title>
                    <div class="d-flex flex-column">
                        <span class="font-weight-medium">
                            {{ domain.name }} · {{ sub.name }}
                            <span v-if="sub.label" class="text-medium-emphasis">— {{ sub.label }}</span>
                        </span>
                        <span class="text-caption text-medium-emphasis">
                            <template v-if="sub.is_problem_behavior">
                                Conducta problemática (índice separado · puntaje más alto = más problemático)
                            </template>
                            <template v-else>
                                {{ progress(sub).answered }}/{{ progress(sub).total }} {{ qt('q.answered') }}
                            </template>
                        </span>
                    </div>
                </v-expansion-panel-title>
                <v-expansion-panel-text>
                    <!-- Punto de inicio (solo adaptativos) -->
                    <div v-if="!sub.is_problem_behavior && !isSelf" class="d-flex align-center ga-3 mb-3">
                        <v-select
                            :model-value="startOf(sub)"
                            @update:model-value="setStart(sub.code, $event)"
                            :items="sub.items.map(i => i.number)"
                            label="Ítem de inicio"
                            variant="outlined" density="compact" hide-details
                            style="max-width: 160px"
                        />
                        <span class="text-caption text-medium-emphasis">
                            Ítems anteriores al inicio se acreditan automáticamente (basal). El servidor calcula el bruto.
                        </span>
                    </div>

                    <v-table density="compact">
                        <tbody>
                            <tr
                                v-for="item in sub.items"
                                :key="item.number"
                                :class="{ 'text-disabled': !sub.is_problem_behavior && item.number < startOf(sub) }"
                            >
                                <td style="width: 42px" class="text-medium-emphasis">{{ item.number }}</td>
                                <td>
                                    <div>{{ item.text }}</div>
                                    <div v-if="item.help" class="text-caption text-medium-emphasis">{{ item.help }}</div>
                                </td>
                                <td style="width: 220px" class="text-right">
                                    <v-btn-toggle
                                        :model-value="responseOf(sub.code, item.number)"
                                        @update:model-value="setResponse(sub.code, item.number, $event)"
                                        density="compact" variant="outlined" divided
                                    >
                                        <v-btn
                                            v-for="opt in optionsFor(item.scale, instrument.language)"
                                            :key="opt.v"
                                            :value="opt.v"
                                            size="small"
                                        >
                                            {{ opt.v }} · {{ opt.label }}
                                        </v-btn>
                                    </v-btn-toggle>
                                </td>
                            </tr>
                        </tbody>
                    </v-table>

                    <v-textarea
                        v-if="showRecommendations"
                        :model-value="recOf(sub.code)"
                        @update:model-value="setRec(sub.code, $event)"
                        label="Recomendaciones educativas y terapéuticas"
                        variant="outlined" density="compact" rows="2" auto-grow
                        hide-details="auto" class="mt-3"
                    />
                </v-expansion-panel-text>
            </v-expansion-panel>
        </template>
    </v-expansion-panels>
</template>
