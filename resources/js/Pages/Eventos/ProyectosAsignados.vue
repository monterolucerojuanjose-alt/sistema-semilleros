<script setup>
/**
 * Evaluar proyectos (jurado / tutor): SOLO las propuestas de evento que le
 * asignaron y aún no ha calificado. Se agrupan por lo que puede hacer ahora:
 *  - Para calificar: el evento está en curso (ventana abierta).
 *  - Próximas: el evento aún no empieza.
 *  - Cerradas: el plazo terminó o al evento le falta la fecha de cierre.
 */
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';
import { usePaginacionLocal } from '@/utils/paginacionLocal';

const props = defineProps({
    proyectos: { type: Array, default: () => [] },
    totalEvaluados: { type: Number, default: 0 },
    auth: Object,
});

const grupo = (p) => (p.ventana_evaluacion === 'abierta' ? 'abiertas' : p.ventana_evaluacion === 'pendiente' ? 'proximas' : 'cerradas');
const cuenta = (g) => props.proyectos.filter((p) => grupo(p) === g).length;

const pestana = ref(cuenta('abiertas') || !props.proyectos.length ? 'abiertas' : cuenta('proximas') ? 'proximas' : 'cerradas');
const busqueda = ref('');
const normalizar = (t) => (t ?? '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

const filtradas = computed(() => {
    const q = normalizar(busqueda.value);
    return props.proyectos
        .filter((p) => grupo(p) === pestana.value)
        .filter((p) => !q || [p.titulo_proyecto, p.usuario?.name, p.evento?.titulo].some((v) => normalizar(v).includes(q)));
});
const POR_PAGINA = 6;
const { pagina, elementos, inicioLista } = usePaginacionLocal(filtradas, POR_PAGINA, [pestana, busqueda]);

const PESTANAS = [
    ['abiertas', 'Para calificar'],
    ['proximas', 'Próximas'],
    ['cerradas', 'Cerradas'],
];
const fechaHora = (d) => (d ? new Date(d).toLocaleString('es-CO', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '');
const avisoVentana = (p) => ({
    pendiente: `Podrás calificar desde el ${fechaHora(p.evento?.fecha_inicio)}.`,
    sin_fecha_fin: 'El evento aún necesita una fecha de cierre.',
    cerrada: 'El plazo de calificación terminó.',
})[p.ventana_evaluacion] ?? '';
</script>

<template>
    <Head title="Evaluar proyectos" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-5xl space-y-4 py-1 sm:px-6 sm:py-6">
            <!-- Encabezado -->
            <header class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white" aria-hidden="true">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
                    </span>
                    <div class="min-w-[10rem] flex-1">
                        <h1 class="text-lg font-bold text-gray-900">Evaluar proyectos</h1>
                        <p class="text-xs text-gray-500">Solo las propuestas que te asignaron y aún no has calificado.</p>
                    </div>
                    <Link :href="route('evaluaciones.index')" class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">
                        Mis evaluaciones <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-700">{{ totalEvaluados }}</span>
                    </Link>
                </div>
            </header>

            <!-- Pestañas y buscador -->
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="flex gap-1 rounded-xl bg-white p-1 ring-1 ring-gray-200" role="tablist">
                    <button v-for="[clave, texto] in PESTANAS" :key="clave" type="button" role="tab" :aria-selected="pestana === clave"
                        :class="pestana === clave ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium" @click="pestana = clave">
                        {{ texto }}
                        <span :class="pestana === clave ? 'text-indigo-100' : clave === 'abiertas' && cuenta(clave) ? 'font-bold text-indigo-600' : 'text-gray-400'">{{ cuenta(clave) }}</span>
                    </button>
                </div>
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                    <label for="buscar" class="sr-only">Buscar propuesta</label>
                    <input id="buscar" v-model="busqueda" type="search" placeholder="Buscar por propuesta, estudiante o evento…"
                        class="w-full rounded-xl border-gray-300 py-2 pl-9 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
            </div>

            <!-- Propuestas -->
            <section class="rounded-2xl border border-gray-200 bg-white shadow-sm">
                <ul v-if="filtradas.length" ref="inicioLista" tabindex="-1" class="divide-y divide-gray-100 focus:outline-none">
                    <li v-for="p in elementos" :key="p.id" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium text-gray-500">{{ p.evento?.titulo }}</p>
                            <h2 class="mt-0.5 font-semibold text-gray-900">{{ p.titulo_proyecto }}</h2>
                            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-600">
                                <span class="inline-flex items-center gap-1"><Avatar :usuario="p.usuario" tamano="h-5 w-5" />{{ p.usuario?.name }}</span>
                                <span v-if="p.modalidad" class="rounded-full bg-indigo-50 px-2 py-0.5 font-medium text-indigo-700">{{ p.modalidad }}</span>
                                <span v-if="p.aula || p.horario">{{ p.aula }}<template v-if="p.aula && p.horario"> · </template>{{ p.horario }}</span>
                                <span v-if="p.estado_evaluacion === 'en_revision'" class="rounded-full bg-sky-50 px-2 py-0.5 font-medium text-sky-700">Falta tu nota</span>
                            </div>
                            <p v-if="p.ventana_evaluacion !== 'abierta'" class="mt-1.5 text-xs text-amber-700">{{ avisoVentana(p) }}</p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <a v-if="p.archivo_proyecto" :href="`/storage/${p.archivo_proyecto}`" target="_blank" class="rounded-lg px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Documento</a>
                            <Link :href="route('proyectos.formulario-evaluacion', p.id)"
                                :class="p.ventana_evaluacion === 'abierta' ? 'bg-indigo-600 text-white hover:bg-indigo-700' : 'text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50'"
                                class="rounded-lg px-4 py-2 text-sm font-semibold">
                                {{ p.ventana_evaluacion === 'abierta' ? 'Calificar' : 'Ver' }}
                            </Link>
                        </div>
                    </li>
                </ul>
                <div v-else class="px-6 py-14 text-center">
                    <p class="text-sm font-medium text-gray-900">
                        {{ busqueda ? 'Ninguna propuesta coincide.' : pestana === 'abiertas' ? (proyectos.length ? 'No hay propuestas para calificar en este momento.' : '¡Estás al día! No tienes propuestas pendientes.') : 'No hay propuestas aquí.' }}
                    </p>
                    <p class="mt-1 text-xs text-gray-500">Solo aparecen las propuestas que el coordinador te asigna.</p>
                </div>
                <div v-if="filtradas.length > POR_PAGINA" class="border-t border-gray-100 px-4 py-3">
                    <PaginadorLocal v-model="pagina" :total="filtradas.length" :por-pagina="POR_PAGINA" etiqueta="propuestas" />
                </div>
            </section>
        </div>
    </AppLayout>
</template>
