<script setup>
/**
 * Selector de estudiantes del semillero (corrección 2 de los jurados).
 *
 * El coordinador marca a los estudiantes al crear o editar el semillero y
 * quedan inscritos de una vez: el estudiante ya no tiene que buscar el
 * semillero ni pedir ingreso.
 *
 * Regla: se listan los estudiantes de la FACULTAD del semillero; los de la
 * misma carrera aparecen primero. Excepción: con «Incluir otras facultades»
 * se pueden marcar estudiantes de otras facultades (por ejemplo, alguien de
 * Salud que se necesita en un proyecto de Ingeniería); quedan señalados en
 * ámbar. El servidor vuelve a validar todo (SemilleroController::validarEstudiantes).
 *
 * Uso:
 *   <SelectorEstudiantes v-model="form.estudiantes"
 *       v-model:otras-facultades="form.permitir_otras_facultades"
 *       :estudiantes="estudiantes" :facultad="form.facultad"
 *       :programa="form.programa" :error="form.errors.estudiantes" />
 */
import { computed, ref, watch } from 'vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps({
    estudiantes: { type: Array, default: () => [] }, // [{ id, name, email, facultad, programa }]
    facultad: { type: String, default: '' },
    programa: { type: String, default: '' },
    restringirPrograma: Boolean,
    error: { type: String, default: '' },
});

const seleccionados = defineModel({ type: Array, default: () => [] });
const otrasFacultades = defineModel('otrasFacultades', { type: Boolean, default: false });
const busqueda = ref('');

const iniciales = (nombre) => nombre.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase();
const esDeOtra = (e) => e.facultad !== props.facultad;

// Orden: misma carrera → misma facultad → otras facultades (si se incluyen).
const candidatos = computed(() =>
    props.estudiantes
        .filter((e) => props.restringirPrograma
            ? (!esDeOtra(e) && e.programa === props.programa) || seleccionados.value.includes(e.id)
            : otrasFacultades.value || !esDeOtra(e))
        .map((e) => ({ ...e, _orden: esDeOtra(e) ? 2 : (e.programa === props.programa ? 0 : 1) }))
        .sort((a, b) => a._orden - b._orden || a.name.localeCompare(b.name)),
);

const visibles = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    if (!q) return candidatos.value;
    return candidatos.value.filter((e) =>
        [e.name, e.email, e.programa ?? '', e.facultad ?? ''].some((t) => t.toLowerCase().includes(q)),
    );
});

const deLaFacultad = computed(() => props.estudiantes.filter((e) => !esDeOtra(e)));
const delPrograma = computed(() => deLaFacultad.value.filter((e) => e.programa === props.programa));
const marcadosDeOtra = computed(() =>
    props.estudiantes.filter((e) => esDeOtra(e) && seleccionados.value.includes(e.id)).length,
);

// Al editar: si ya hay inscritos de otra facultad, la excepción arranca activa.
if (!props.restringirPrograma && marcadosDeOtra.value > 0) {
    otrasFacultades.value = true;
}

// Sin la excepción no puede quedar marcado nadie de otra facultad.
const limpiarAjenos = () => {
    if (props.restringirPrograma || otrasFacultades.value) return;
    const ids = new Set(deLaFacultad.value.map((e) => e.id));
    seleccionados.value = seleccionados.value.filter((id) => ids.has(id));
};
watch(() => props.facultad, limpiarAjenos);
watch(otrasFacultades, limpiarAjenos);

const marcado = (id) => seleccionados.value.includes(id);
const alternar = (id) => {
    seleccionados.value = marcado(id)
        ? seleccionados.value.filter((x) => x !== id)
        : [...seleccionados.value, id];
};
const marcarPrograma = () => {
    seleccionados.value = [...new Set([...seleccionados.value, ...delPrograma.value.map((e) => e.id)])];
};
</script>

<template>
    <div>
        <p v-if="!facultad" class="rounded-lg border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
            Primero elige la facultad del semillero.
        </p>

        <template v-else>
            <!-- Barra: buscador, acciones y contador -->
            <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                    </svg>
                    <input
                        v-model="busqueda"
                        type="text"
                        placeholder="Buscar por nombre, correo o carrera…"
                        class="block w-full rounded-lg border-gray-300 pl-9 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                    />
                </div>
                <button
                    v-if="programa && delPrograma.length"
                    type="button"
                    @click="marcarPrograma"
                    class="whitespace-nowrap rounded-lg border border-blue-200 bg-white px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50"
                >
                    Marcar los de {{ programa }} ({{ delPrograma.length }})
                </button>
                <button
                    v-if="seleccionados.length"
                    type="button"
                    @click="seleccionados = []"
                    class="whitespace-nowrap rounded-lg px-3 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100"
                >
                    Desmarcar todos
                </button>
            </div>

            <!-- Excepción: otras facultades -->
            <label v-if="!restringirPrograma" class="mt-3 flex cursor-pointer items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
                <input v-model="otrasFacultades" type="checkbox" class="mt-0.5 rounded border-amber-300 text-amber-600 focus:ring-amber-500" />
                <span>
                    <strong>Incluir estudiantes de otras facultades.</strong>
                    Úsalo solo como excepción, por ejemplo cuando un proyecto necesita a alguien de otra área.
                </span>
            </label>

            <p v-if="candidatos.length === 0" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                No hay estudiantes disponibles en {{ restringirPrograma ? 'tu programa académico' : facultad }}.
            </p>

            <ul v-else class="mt-3 max-h-80 divide-y divide-gray-100 overflow-y-auto rounded-lg border border-gray-200 bg-white">
                <li v-for="e in visibles" :key="e.id">
                    <label
                        class="flex cursor-pointer items-center gap-3 px-4 py-2.5 transition-colors"
                        :class="marcado(e.id) ? 'bg-blue-50' : 'hover:bg-gray-50'"
                    >
                        <input
                            type="checkbox"
                            :checked="marcado(e.id)"
                            @change="alternar(e.id)"
                            class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                        />
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                              :class="esDeOtra(e) ? 'bg-amber-100 text-amber-800' : 'bg-gray-200 text-gray-700'">
                            {{ iniciales(e.name) }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-gray-900">{{ e.name }}</span>
                            <span class="block truncate text-xs text-gray-500">{{ e.email }}</span>
                        </span>
                        <span v-if="esDeOtra(e)" class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800" :title="e.facultad">
                            Otra facultad · {{ e.programa || e.facultad }}
                        </span>
                        <span v-else class="shrink-0 rounded-full px-2 py-0.5 text-xs"
                              :class="e.programa === programa ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600'">
                            {{ e.programa || 'Sin carrera' }}
                        </span>
                    </label>
                </li>
                <li v-if="visibles.length === 0" class="px-4 py-3 text-sm text-gray-500">Ningún estudiante coincide con «{{ busqueda }}».</li>
            </ul>

            <p class="mt-2 text-xs text-gray-500">
                <strong class="text-gray-700">{{ seleccionados.length }}</strong> seleccionado(s)<template v-if="marcadosDeOtra">, {{ marcadosDeOtra }} de otra facultad</template>.
                Quedan inscritos al guardar, sin que tengan que solicitarlo.
            </p>
        </template>

        <InputError :message="error" class="mt-2" />
    </div>
</template>
