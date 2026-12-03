<script setup>
import InputError from '@/Components/InputError.vue';

defineProps({
    opciones: { type: Array, default: () => [] },
    error: String,
});

const seleccion = defineModel({ type: Array, required: true });
</script>

<template>
    <fieldset class="min-w-0 rounded-xl border border-gray-200 p-4">
        <legend class="px-1 text-sm font-semibold text-gray-900">Coautores (opcional)</legend>
        <p class="text-sm text-gray-600">Selecciona los integrantes del semillero que trabajarán con el autor de este proyecto.</p>
        <div v-if="opciones.length" class="mt-3 grid max-h-56 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
            <label v-for="estudiante in opciones" :key="estudiante.id" class="flex min-h-11 min-w-0 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-800">
                <input v-model="seleccion" :value="estudiante.id" type="checkbox" class="shrink-0 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
                <span class="[overflow-wrap:anywhere]">{{ estudiante.name }}</span>
            </label>
        </div>
        <p v-else class="mt-2 text-sm text-gray-600">No hay otros estudiantes disponibles en este semillero.</p>
        <InputError class="mt-2" :message="error" />
    </fieldset>
</template>
