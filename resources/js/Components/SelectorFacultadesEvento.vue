<script setup>
import { computed } from 'vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps({
    facultades: { type: Array, required: true },
    errores: { type: Object, required: true },
});

const alcance = defineModel('alcance', { type: String, required: true });
const permitidas = defineModel('permitidas', { type: Array, required: true });

const errorFacultades = computed(() =>
    props.errores.facultades_permitidas
    || Object.entries(props.errores).find(([campo]) => campo.startsWith('facultades_permitidas.'))?.[1],
);
</script>

<template>
    <fieldset class="mt-6 rounded-lg border border-gray-200 p-4">
        <legend class="px-2 text-sm font-semibold text-gray-800">Facultades que pueden participar</legend>
        <div class="flex flex-wrap gap-x-6 gap-y-3 text-sm text-gray-700">
            <label class="flex items-center gap-2">
                <input v-model="alcance" type="radio" name="alcance_facultades" value="todas" class="text-blue-600 focus:ring-blue-500" />
                Todas las facultades
            </label>
            <label class="flex items-center gap-2">
                <input v-model="alcance" type="radio" name="alcance_facultades" value="seleccionadas" class="text-blue-600 focus:ring-blue-500" />
                Solo facultades seleccionadas
            </label>
        </div>
        <InputError class="mt-2" :message="errores.alcance_facultades" />

        <div v-if="alcance === 'seleccionadas'" class="mt-4 border-t border-gray-200 pt-4">
            <div class="grid gap-3 text-sm text-gray-700 sm:grid-cols-2">
                <label v-for="facultad in facultades" :key="facultad" class="flex items-center gap-2">
                    <input v-model="permitidas" type="checkbox" :value="facultad" class="rounded text-blue-600 focus:ring-blue-500" />
                    {{ facultad }}
                </label>
            </div>
            <InputError class="mt-2" :message="errorFacultades" />
        </div>
    </fieldset>
</template>
