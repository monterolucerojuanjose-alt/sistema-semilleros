<template>
    <div class="mb-4">
        <label for="modalidad-propuesta" class="mb-2 block text-sm font-medium text-gray-700">Modalidad de participación *</label>
        <select
            id="modalidad-propuesta"
            v-model="modalidad"
            required
            class="w-full rounded-md border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
            :aria-invalid="!!error"
        >
            <option value="">Selecciona la modalidad</option>
            <option v-for="opcion in opciones" :key="opcion.modalidad" :value="opcion.modalidad">
                {{ opcion.modalidad }} · {{ formatearTarifa(opcion.precio) }}
            </option>
        </select>
        <p v-if="error" class="mt-1 text-sm text-red-600">{{ error }}</p>
        <TarifaModalidadEvento
            v-if="seleccion"
            :opcion="seleccion"
            class="mt-3 rounded-md border border-indigo-100 bg-indigo-50/50 px-3 py-2"
            aria-live="polite"
        />
    </div>
</template>

<script setup>
import { computed } from 'vue';
import TarifaModalidadEvento from '@/Components/TarifaModalidadEvento.vue';
import { formatearTarifa } from '@/utils/tarifasEvento';

const props = defineProps({ opciones: { type: Array, required: true }, error: String });
const modalidad = defineModel({ type: String, required: true });
const seleccion = computed(() => props.opciones.find((opcion) => opcion.modalidad === modalidad.value));
</script>
