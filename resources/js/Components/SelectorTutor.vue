<script setup>
/**
 * Selector de tutor con buscador (corrección 2 de los jurados).
 *
 * Con muchos docentes una lista desplegable se vuelve imposible de usar, así
 * que el tutor se elige escribiendo parte del nombre, el correo o la carrera.
 * Solo se ofrecen docentes y coordinadores de la FACULTAD del semillero; el
 * servidor lo vuelve a comprobar (SemilleroController::validarTutor).
 *
 * Uso:
 *   <SelectorTutor v-model="form.tutor_id" :tutores="tutores"
 *       :facultad="form.facultad" :error="form.errors.tutor_id" />
 */
import { computed, ref, watch } from 'vue';
import InputError from '@/Components/InputError.vue';
import { useDocentesActivos } from '@/utils/docentes';

const docentesActivos = useDocentesActivos();

const props = defineProps({
    tutores: { type: Array, default: () => [] }, // [{ id, name, email, facultad, programa, roles:[{name}] }]
    facultad: { type: String, default: '' },
    error: { type: String, default: '' },
});

const tutorId = defineModel({ type: [Number, String], default: '' });
const busqueda = ref('');

const rolDe = (t) => t.roles?.[0]?.name ?? '';
const iniciales = (nombre) => nombre.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase();

const deLaFacultad = computed(() => props.tutores.filter((t) => t.facultad === props.facultad));

const visibles = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    if (!q) return deLaFacultad.value;
    return deLaFacultad.value.filter((t) =>
        [t.name, t.email, t.programa ?? '', rolDe(t)].some((x) => x.toLowerCase().includes(q)),
    );
});

const elegido = computed(() => props.tutores.find((t) => t.id === Number(tutorId.value)) ?? null);

// Si cambia la facultad y el tutor elegido ya no pertenece a ella, se borra.
watch(() => props.facultad, () => {
    if (elegido.value && elegido.value.facultad !== props.facultad) {
        tutorId.value = '';
    }
    busqueda.value = '';
});
</script>

<template>
    <div>
        <p v-if="!facultad" class="rounded-lg border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
            Primero elige la facultad del semillero.
        </p>

        <p v-else-if="deLaFacultad.length === 0" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            No hay {{ docentesActivos ? 'docentes ni coordinadores' : 'coordinadores' }} registrados en {{ facultad }}. Créalos primero en «Usuarios».
        </p>

        <template v-else>
            <!-- Tutor elegido -->
            <div v-if="elegido" class="mb-3 flex items-center gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-600 text-sm font-semibold text-white">
                    {{ iniciales(elegido.name) }}
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold text-gray-900">{{ elegido.name }}</span>
                    <span class="block truncate text-xs text-gray-600">{{ elegido.email }} · {{ rolDe(elegido) }}<template v-if="elegido.programa"> · {{ elegido.programa }}</template></span>
                </span>
                <button type="button" @click="tutorId = ''" class="-my-1 rounded-md px-3 py-2 text-xs font-medium text-blue-700 hover:bg-blue-50 hover:text-blue-900">Cambiar</button>
            </div>

            <!-- Buscador y resultados -->
            <div v-else>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                    </svg>
                    <input
                        v-model="busqueda"
                        type="text"
                        :placeholder="`Buscar entre ${deLaFacultad.length} ${docentesActivos ? 'coordinador(es) y docente(s)' : 'coordinador(es)'} por nombre, correo o carrera…`"
                        class="block w-full rounded-lg border-gray-300 pl-9 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500"
                    />
                </div>
                <ul class="mt-2 max-h-60 divide-y divide-gray-100 overflow-y-auto rounded-lg border border-gray-200 bg-white">
                    <li v-for="t in visibles" :key="t.id">
                        <button
                            type="button"
                            @click="tutorId = t.id"
                            class="flex w-full items-center gap-3 px-4 py-2.5 text-left hover:bg-blue-50"
                        >
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-200 text-xs font-semibold text-gray-700">
                                {{ iniciales(t.name) }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-gray-900">{{ t.name }}</span>
                                <span class="block truncate text-xs text-gray-500">{{ t.email }}</span>
                            </span>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-xs"
                                  :class="rolDe(t) === 'Coordinador' ? 'bg-indigo-100 text-indigo-800' : 'bg-green-100 text-green-800'">
                                {{ rolDe(t) }}
                            </span>
                        </button>
                    </li>
                    <li v-if="visibles.length === 0" class="px-4 py-3 text-sm text-gray-500">Ningún {{ docentesActivos ? 'docente ni coordinador' : 'coordinador' }} coincide con «{{ busqueda }}».</li>
                </ul>
            </div>
        </template>

        <InputError :message="error" class="mt-2" />
    </div>
</template>
