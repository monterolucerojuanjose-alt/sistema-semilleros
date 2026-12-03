<template>
    <div class="mb-4">
        <label class="mb-2 block text-sm font-medium text-gray-700">Área de participación *</label>

        <!-- Asignada sola según la facultad del semillero del proyecto -->
        <div v-if="automatica" class="flex items-start gap-3 rounded-md border border-blue-100 bg-blue-50 px-3 py-2">
            <svg class="mt-0.5 h-4 w-4 shrink-0 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
            <div class="text-sm">
                <p class="font-semibold text-gray-900">{{ automatica }}</p>
                <p class="text-xs text-gray-600">
                    Asignada automáticamente según el semillero del proyecto<template v-if="version?.programa"> ({{ version.programa }})</template>.
                </p>
            </div>
        </div>

        <p v-else-if="!version" class="rounded-md border border-dashed border-gray-300 px-3 py-2 text-sm text-gray-500">
            Se asigna sola al elegir el proyecto.
        </p>

        <!-- Si el semillero no tiene facultad conocida, se elige a mano -->
        <select
            v-else
            v-model="area"
            required
            class="w-full rounded-md border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
        >
            <option value="">Selecciona el área</option>
            <option v-for="opcion in areas" :key="opcion" :value="opcion">{{ opcion }}</option>
        </select>

        <div v-if="error" class="mt-1 text-sm text-red-600">{{ error }}</div>
    </div>
</template>

<script setup>
/**
 * Área de participación de una propuesta (OCDE).
 *
 * Ya no la elige el estudiante: se toma de la facultad del semillero del
 * proyecto elegido (Ingeniería de Sistemas → Ingeniería). El servidor hace lo
 * mismo (CatalogosEvento::areaParaFacultad), así que esto solo la muestra.
 * Si el semillero no tiene facultad conocida, aparece la lista para elegirla.
 */
import { computed, watch } from 'vue';

const props = defineProps({
    versiones: { type: Array, default: () => [] },  // proyectos postulables, con area_participacion
    versionId: { type: [Number, String], default: '' },
    areas: { type: Array, default: () => [] },
    error: { type: String, default: '' },
});

const area = defineModel({ type: String, default: '' });

const version = computed(() => props.versiones.find((v) => v.id === Number(props.versionId)) ?? null);
const automatica = computed(() => version.value?.area_participacion ?? null);

watch(automatica, (valor) => {
    if (valor) area.value = valor;
}, { immediate: true });
</script>
