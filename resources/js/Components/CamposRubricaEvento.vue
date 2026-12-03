<script setup>
import { computed } from 'vue';
import InputError from '@/Components/InputError.vue';

defineProps({
    errores: { type: Object, default: () => ({}) },
    bloquearCriterios: Boolean,
    exigirContenido: { type: Boolean, default: true },
});

const rubrica = defineModel({ type: Object, required: true });
const totalPesos = computed(() => rubrica.value.criterios
    .reduce((total, criterio) => total + Math.round((Number(criterio.peso) || 0) * 100), 0) / 100);

const agregarCriterio = () => {
    rubrica.value.criterios.push({ criterio: '', peso: '', puntaje_maximo: 5 });
};
</script>

<template>
    <p v-if="bloquearCriterios" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Esta rúbrica ya tiene calificaciones. Puedes corregir el nombre y las instrucciones. Los criterios se conservan para proteger las notas registradas.
    </p>
    <div>
        <label for="nombre-rubrica" class="mb-1 block text-sm font-medium text-gray-700">Nombre de la rúbrica</label>
        <input id="nombre-rubrica" v-model="rubrica.nombre" type="text" :required="exigirContenido" maxlength="255" class="min-h-11 w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
        <InputError :message="errores['rubrica.nombre']" class="mt-1" />
    </div>
    <div>
        <label for="descripcion-rubrica" class="mb-1 block text-sm font-medium text-gray-700">Instrucciones de evaluación</label>
        <textarea id="descripcion-rubrica" v-model="rubrica.descripcion" :required="exigirContenido" maxlength="2000" rows="3" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
        <InputError :message="errores['rubrica.descripcion']" class="mt-1" />
    </div>
    <fieldset :disabled="bloquearCriterios" class="min-w-0 space-y-3 disabled:opacity-75">
        <legend class="text-sm font-semibold text-gray-900">Criterios</legend>
        <div v-for="(criterio, indice) in rubrica.criterios" :key="indice" class="grid gap-3 rounded-lg border border-gray-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_1fr_1fr_auto] lg:items-start">
            <div class="min-w-0 sm:col-span-2 lg:col-span-1">
                <label :for="`criterio-${indice}`" class="mb-1 block text-sm font-medium text-gray-700">Criterio {{ indice + 1 }}</label>
                <input :id="`criterio-${indice}`" v-model="criterio.criterio" :required="exigirContenido" maxlength="255" class="min-h-11 w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                <InputError :message="errores[`rubrica.criterios.${indice}.criterio`]" class="mt-1" />
            </div>
            <div>
                <label :for="`peso-criterio-${indice}`" class="mb-1 block text-sm font-medium text-gray-700">Peso (%)</label>
                <input :id="`peso-criterio-${indice}`" v-model.number="criterio.peso" type="number" min="0.01" max="100" step="0.01" :required="exigirContenido" class="min-h-11 w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                <InputError :message="errores[`rubrica.criterios.${indice}.peso`]" class="mt-1" />
            </div>
            <div>
                <label :for="`maximo-criterio-${indice}`" class="mb-1 block text-sm font-medium text-gray-700">Puntaje máximo</label>
                <input :id="`maximo-criterio-${indice}`" v-model.number="criterio.puntaje_maximo" type="number" min="1" max="10" step="1" :required="exigirContenido" class="min-h-11 w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                <InputError :message="errores[`rubrica.criterios.${indice}.puntaje_maximo`]" class="mt-1" />
            </div>
            <button v-if="!bloquearCriterios && rubrica.criterios.length > 1" type="button" :aria-label="`Quitar criterio ${indice + 1}`" class="min-h-11 rounded-lg px-3 text-sm font-medium text-red-700 hover:bg-red-50 lg:mt-6" @click="rubrica.criterios.splice(indice, 1)">Quitar</button>
        </div>
    </fieldset>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <button v-if="!bloquearCriterios" type="button" class="min-h-11 rounded-lg border border-indigo-200 bg-white px-4 text-sm font-semibold text-indigo-700 hover:bg-indigo-50" @click="agregarCriterio">Agregar criterio</button>
        <p :class="['text-sm font-semibold', totalPesos === 100 ? 'text-emerald-800' : 'text-amber-900']" aria-live="polite">Peso total · {{ totalPesos }} de 100 %</p>
    </div>
    <InputError :message="errores['rubrica.criterios']" />
</template>
