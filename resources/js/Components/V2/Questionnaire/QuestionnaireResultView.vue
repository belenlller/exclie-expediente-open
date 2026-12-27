<script setup>
import { computed } from 'vue';
import { useLocale } from '@/composables/useLocale';

const { tr } = useLocale();

/**
 * Vista de resultados (read-only) de una aplicación de cuestionario.
 * Muestra SOLO el puntaje BRUTO por subdominio/dominio + conducta problemática (índice
 * separado) + recomendaciones. Frontera de licencia: ninguna conversión a normas.
 */
const props = defineProps({
    application: { type: Object, default: null },
});

const raw = computed(() => props.application?.raw_scores ?? null);
const labels = computed(() => raw.value?._labels ?? {});

function nameOf(code) {
    return labels.value[code]?.name ?? code;
}
function domainNameOf(code) {
    return labels.value[code]?.domain_name ?? '';
}

// Subdominios adaptativos agrupados por dominio
const adaptiveByDomain = computed(() => {
    const subs = raw.value?.adaptive_subdomains ?? {};
    const groups = new Map();
    for (const [code, result] of Object.entries(subs)) {
        const dom = domainNameOf(code) || tr('Dominio');
        if (!groups.has(dom)) groups.set(dom, []);
        groups.get(dom).push({ code, name: nameOf(code), ...result });
    }
    return [...groups.entries()].map(([domain, rows]) => ({
        domain,
        rows,
        total: rows.reduce((s, r) => s + (r.raw ?? 0), 0),
    }));
});

const problemRows = computed(() => {
    const pb = raw.value?.problem_behavior ?? {};
    return Object.entries(pb).map(([code, r]) => ({ code, name: nameOf(code), raw: r.raw ?? 0 }));
});

const recommendations = computed(() => props.application?.recommendations ?? {});
const recRows = computed(() =>
    Object.entries(recommendations.value)
        .filter(([, v]) => v && String(v).trim() !== '')
        .map(([code, text]) => ({
            label: code === 'global' ? tr('Generales') : nameOf(code),
            text,
        }))
);
</script>

<template>
    <div v-if="!application" class="v2-empty-tab">
        No hay aplicación de cuestionario registrada.
    </div>
    <div v-else>
        <v-alert
            type="info" variant="tonal" density="compact" class="mb-4"
            text="Puntaje BRUTO únicamente. La conversión a puntaje estándar/percentil/edad-equivalente la realiza la especialista con su material licenciado."
        />

        <div class="d-flex flex-wrap ga-4 mb-4 text-body-2">
            <div v-if="application.instrument">
                <span class="text-medium-emphasis">Instrumento:</span>
                {{ application.instrument.short_name || application.instrument.name }}
                <span v-if="application.instrument.version">v{{ application.instrument.version }}</span>
            </div>
            <div v-if="application.informant_name">
                <span class="text-medium-emphasis">Informante:</span>
                {{ application.informant_name }}
                <span v-if="application.informant_relationship">({{ application.informant_relationship }})</span>
            </div>
            <div v-if="application.subject_age_years">
                <span class="text-medium-emphasis">Edad:</span> {{ application.subject_age_years }} años
            </div>
        </div>

        <!-- Adaptativos -->
        <div v-for="group in adaptiveByDomain" :key="group.domain" class="mb-4">
            <h4 class="text-subtitle-2 font-weight-bold mb-1">
                {{ group.domain }}
                <v-chip size="x-small" color="primary" variant="tonal" class="ml-2">Bruto dominio: {{ group.total }}</v-chip>
            </h4>
            <v-table density="compact">
                <thead>
                    <tr>
                        <th class="text-left">Subdominio</th>
                        <th class="text-right">Bruto</th>
                        <th class="text-right">Basal</th>
                        <th class="text-right">Administrado</th>
                        <th class="text-right">Techo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in group.rows" :key="r.code">
                        <td>{{ r.name }}</td>
                        <td class="text-right font-weight-bold">{{ r.raw }}</td>
                        <td class="text-right text-medium-emphasis">{{ r.basal_points ?? 0 }}</td>
                        <td class="text-right text-medium-emphasis">{{ r.administered_sum ?? 0 }}</td>
                        <td class="text-right text-medium-emphasis">{{ r.reached_ceiling ? ('ítem ' + r.ceiling_item) : '—' }}</td>
                    </tr>
                </tbody>
            </v-table>
        </div>

        <!-- Conducta problemática (índice separado) -->
        <div v-if="problemRows.length" class="mb-4">
            <h4 class="text-subtitle-2 font-weight-bold mb-1">
                Problemas de Conducta
                <span class="text-caption text-medium-emphasis">— índice separado · puntaje más alto = más problemático · NO suma al adaptativo/ABC</span>
            </h4>
            <v-table density="compact">
                <thead>
                    <tr><th class="text-left">Sección</th><th class="text-right">Bruto</th></tr>
                </thead>
                <tbody>
                    <tr v-for="r in problemRows" :key="r.code">
                        <td>{{ r.name }}</td>
                        <td class="text-right font-weight-bold">{{ r.raw }}</td>
                    </tr>
                </tbody>
            </v-table>
        </div>

        <!-- Recomendaciones -->
        <div v-if="recRows.length" class="mb-2">
            <h4 class="text-subtitle-2 font-weight-bold mb-1">Recomendaciones educativas y terapéuticas</h4>
            <div v-for="(r, idx) in recRows" :key="idx" class="mb-2">
                <div class="text-caption text-medium-emphasis">{{ r.label }}</div>
                <div class="text-body-2" style="white-space: pre-line">{{ r.text }}</div>
            </div>
        </div>
    </div>
</template>
