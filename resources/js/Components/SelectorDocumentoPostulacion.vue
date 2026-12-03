<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps({
    opciones: { type: Array, required: true },
    error: String,
    correccion: Boolean,
});

const seleccionado = defineModel({ type: [Number, String], required: true });
const emit = defineEmits(['seleccionar']);
const documento = computed(() => props.opciones.find((opcion) => opcion.id === Number(seleccionado.value)));
const participantes = computed(() => documento.value?.participantes ?? []);

const cambiar = (event) => {
    emit('seleccionar', props.opciones.find((opcion) => opcion.id === Number(event.target.value)));
};
</script>

<template>
    <div class="mb-5">
        <div v-if="opciones.length">
            <div v-if="opciones.length > 1" class="mb-3">
                <label for="documento-postulacion" class="mb-2 block text-sm font-medium text-gray-700">Proyecto</label>
                <select id="documento-postulacion" v-model="seleccionado"
                    class="w-full rounded-md border-gray-300 py-2 pl-3 pr-10 focus:border-indigo-500 focus:ring-indigo-500"
                    @change="cambiar">
                    <option v-for="opcion in opciones" :key="opcion.id" :value="opcion.id">{{ opcion.titulo }}</option>
                </select>
            </div>
            <section v-if="documento" class="rounded-xl border border-indigo-100 bg-indigo-50 p-4 text-sm [overflow-wrap:anywhere]" aria-label="Documento que se adjuntará">
                <p class="font-semibold text-indigo-950">{{ documento.titulo }}</p>
                <p class="mt-1 text-indigo-900">Última entrega · {{ documento.nombre_archivo }}</p>
            </section>
            <section v-if="participantes.length" class="mt-4 rounded-xl border border-gray-200 bg-gray-50 p-4" aria-label="Participantes del proyecto">
                <h3 class="text-sm font-semibold text-gray-900">Participantes del proyecto</h3>
                <ul class="mt-2 divide-y divide-gray-200">
                    <li v-for="(participante, index) in participantes" :key="participante.email" class="py-2">
                        <p class="text-sm font-medium text-gray-900 [overflow-wrap:anywhere]">{{ participante.nombre }}</p>
                        <p class="text-xs text-gray-600 [overflow-wrap:anywhere]">{{ participante.email }}</p>
                        <p class="mt-1 text-xs text-indigo-700">{{ index === 0 ? 'Responsable de la inscripción' : 'Coautor' }}</p>
                    </li>
                </ul>
                <p class="mt-1 text-xs text-gray-600">Los datos se completan automáticamente con el equipo del proyecto.</p>
            </section>
        </div>
        <div v-else class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p>
                {{ correccion
                    ? 'Sube el documento corregido en tu proyecto para reenviar la propuesta.'
                    : 'Sube un archivo en «Mi Semillero» para postular. El autor envía una sola propuesta con todos los integrantes del proyecto.' }}
            </p>
            <Link :href="route('mi-semillero')" class="mt-2 inline-block font-semibold underline">
                Ir a Mi Semillero
            </Link>
        </div>
        <InputError class="mt-2" :message="error" />
    </div>
</template>
