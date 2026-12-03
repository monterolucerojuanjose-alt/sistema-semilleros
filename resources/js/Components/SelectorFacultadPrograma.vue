<script setup>
/**
 * Selector de facultad y programa (correcciones 1 y 2 de los jurados).
 *
 * Dos listas encadenadas: primero se elige la facultad y la segunda lista
 * muestra solo los programas de esa facultad. Si se cambia de facultad, el
 * programa elegido se borra, porque ya no pertenecería a ella.
 *
 * El catálogo NO está escrito aquí: llega como prop «facultades» desde el
 * backend (app/Support/CatalogoAcademico.php), que es la única fuente.
 *
 * Uso:
 *   <SelectorFacultadPrograma
 *       v-model:facultad="form.facultad"
 *       v-model:programa="form.programa"
 *       :facultades="facultades"
 *       :errores="form.errors"
 *       :obligatorio="true"
 *       facultad-fija="Ingeniería"          (opcional: bloquea la facultad)
 *       :programa-obligatorio="false" />    (opcional: programa no obligatorio)
 */
import { computed, onMounted } from 'vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps({
    facultades: { type: Object, required: true },   // { 'Ingeniería': ['Ingeniería Civil', ...], ... }
    errores: { type: Object, default: () => ({}) },
    obligatorio: { type: Boolean, default: true },
    // null = igual que «obligatorio». Los semilleros usan false (corrección 2).
    programaObligatorio: { type: Boolean, default: null },
    // Si llega, la facultad queda fija y no se puede cambiar (coordinador).
    facultadFija: { type: String, default: null },
    // Si llega, el programa también queda fijo (coordinador de un programa).
    programaFijo: { type: String, default: null },
    // Si es true, ambos selectores quedan bloqueados (solo lectura).
    deshabilitado: { type: Boolean, default: false },
    mensajeBloqueo: { type: String, default: '' },
    textoFacultad: { type: String, default: 'Selecciona tu facultad' },
    textoPrograma: { type: String, default: 'Selecciona tu programa' },
    etiquetaPrograma: { type: String, default: 'Programa' },
    claseSelect: {
        type: String,
        default: 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed',
    },
    claseEtiqueta: { type: String, default: 'block text-sm font-medium text-gray-700' },
    // true = una lista debajo de la otra (formularios angostos, como el registro).
    apilado: { type: Boolean, default: false },
});

const facultad = defineModel('facultad', { default: '' });
const programa = defineModel('programa', { default: '' });

const programaRequerido = computed(() => props.programaObligatorio ?? props.obligatorio);
const nombresFacultades = computed(() => Object.keys(props.facultades));
const programas = computed(() => props.facultades[facultad.value] ?? []);

// Con facultad fija, el valor del formulario se pone solo.
onMounted(() => {
    if (props.facultadFija && facultad.value !== props.facultadFija) {
        facultad.value = props.facultadFija;
    }
    if (props.programaFijo && programa.value !== props.programaFijo) {
        programa.value = props.programaFijo;
    }
});

const cambiarFacultad = (evento) => {
    facultad.value = evento.target.value;
    programa.value = '';
};
</script>

<template>
    <div class="grid grid-cols-1 gap-3" :class="{ 'sm:grid-cols-2': !apilado }">
        <div>
            <label for="facultad" :class="claseEtiqueta">
                Facultad<span v-if="obligatorio" class="text-red-500"> *</span>
            </label>
            <select
                id="facultad"
                :class="claseSelect"
                :value="facultad ?? ''"
                :required="obligatorio"
                :disabled="deshabilitado || !!facultadFija"
                @change="cambiarFacultad"
            >
                <option value="">{{ deshabilitado ? 'Sin asignar' : textoFacultad }}</option>
                <option v-for="f in nombresFacultades" :key="f" :value="f">{{ f }}</option>
            </select>
            <p v-if="facultadFija" class="mt-1 text-xs text-gray-500">
                Solo puedes trabajar con tu facultad.
            </p>
            <InputError class="mt-1 text-xs" :message="errores.facultad" />
        </div>

        <div>
            <label for="programa" :class="claseEtiqueta">
                {{ etiquetaPrograma }}<span v-if="programaRequerido" class="text-red-500"> *</span>
                <span v-else class="font-normal text-gray-400"> (opcional)</span>
            </label>
            <select
                id="programa"
                v-model="programa"
                :class="claseSelect"
                :required="programaRequerido"
                :disabled="deshabilitado || !facultad || !!programaFijo"
            >
                <option value="">{{ deshabilitado ? 'Sin asignar' : (facultad ? textoPrograma : 'Primero elige la facultad') }}</option>
                <option v-for="p in programas" :key="p" :value="p">{{ p }}</option>
            </select>
            <p v-if="programaFijo" class="mt-1 text-xs text-gray-500">Solo puedes trabajar con tu programa.</p>
            <InputError class="mt-1 text-xs" :message="errores.programa" />
        </div>

        <p v-if="deshabilitado && mensajeBloqueo" class="col-span-full text-xs text-gray-500">
            {{ mensajeBloqueo }}
        </p>
    </div>
</template>
