<script setup>
/**
 * Mis evaluaciones.
 *  - Jurado / tutor: las propuestas de evento que se le ASIGNARON y ya
 *    calificó, con su nota y retroalimentación (plegable). El botón de la
 *    cabecera lleva a «Evaluar proyectos» (solo lo asignado y pendiente).
 *  - Administrador / coordinador: el registro de evaluaciones del sistema.
 */
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import Pagination from '@/Components/Pagination.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';
import { formatoNota, nivelNota } from '@/utils/notas';

const props = defineProps({
    evaluaciones: { type: Object, default: null },
    evaluacionesEventos: { type: Array, default: null },
    soloEventos: Boolean,
    pendientes: { type: Number, default: 0 },
    resumen: { type: Object, default: () => ({}) },
    rubricas: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    auth: Object,
});

const esEvaluador = computed(() => props.evaluacionesEventos !== null);

// ── Búsqueda (en el servidor) ────────────────────────────────────────
const search = ref(props.filters?.search ?? '');
let espera;
watch(search, () => {
    clearTimeout(espera);
    espera = setTimeout(() => router.get(route('evaluaciones.index'), { search: search.value || undefined }, { preserveState: true, preserveScroll: true, replace: true }), 350);
});

// ── Filtro aprobó / no aprobó y paginación local ─────────────────────
const resultado = ref('todas');
const aprobo = (ev) => Number(ev.nota_final) >= Number(ev.nota_aprobatoria ?? 60);
const filtradas = computed(() => (props.evaluacionesEventos ?? []).filter((ev) => ({
    todas: true, aprobadas: aprobo(ev), no_aprobadas: !aprobo(ev),
})[resultado.value]));
const POR_PAGINA = 8;
const pagina = ref(1);
const paginaActual = computed(() => filtradas.value.slice((pagina.value - 1) * POR_PAGINA, pagina.value * POR_PAGINA));
watch([resultado, () => props.evaluacionesEventos], () => { pagina.value = 1; });

const abiertas = reactive({});
const fecha = (d) => (d ? new Date(d).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const notaClase = (n) => `${nivelNota(n).fondo} ${nivelNota(n).texto_color}`;
</script>

<template>
    <Head title="Mis evaluaciones" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-5xl space-y-4 py-1 sm:px-6 sm:py-6">
            <!-- Encabezado -->
            <header class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white" aria-hidden="true">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" /></svg>
                    </span>
                    <div class="min-w-[10rem] flex-1">
                        <h1 class="text-lg font-bold text-gray-900">Mis evaluaciones</h1>
                        <p class="text-xs text-gray-500">{{ esEvaluador ? 'Las propuestas que te asignaron y ya calificaste.' : 'Evaluaciones registradas en el sistema.' }}</p>
                    </div>
                    <Link v-if="esEvaluador" :href="route('proyectos.asignados')"
                        :class="pendientes ? 'bg-indigo-600 text-white hover:bg-indigo-700' : 'text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50'"
                        class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold">
                        {{ pendientes ? 'Calificar pendientes' : 'Mis asignadas' }}
                        <span v-if="pendientes" class="rounded-full bg-white/20 px-2 py-0.5 text-xs">{{ pendientes }}</span>
                    </Link>
                </div>
                <dl class="mt-4 grid grid-cols-3 gap-2 border-t border-gray-100 pt-4">
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Calificadas</dt><dd class="text-xl font-bold text-gray-900">{{ resumen.total ?? 0 }}</dd></div>
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Promedio</dt><dd class="text-xl font-bold text-indigo-700">{{ resumen.promedio !== null && resumen.promedio !== undefined ? formatoNota(resumen.promedio) : '—' }}</dd></div>
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Mejor nota</dt><dd class="text-xl font-bold text-emerald-700">{{ resumen.mejor_nota !== null && resumen.mejor_nota !== undefined ? formatoNota(resumen.mejor_nota) : '—' }}</dd></div>
                </dl>
            </header>

            <!-- Buscador -->
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                    <label for="buscar" class="sr-only">Buscar</label>
                    <input id="buscar" v-model="search" type="search" :placeholder="esEvaluador ? 'Buscar por propuesta, estudiante o evento…' : 'Buscar por proyecto o jurado…'"
                        class="w-full rounded-xl border-gray-300 py-2 pl-9 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
                <div v-if="esEvaluador" class="flex gap-1 rounded-xl bg-white p-1 ring-1 ring-gray-200">
                    <button v-for="[clave, texto] in [['todas', 'Todas'], ['aprobadas', 'Aprobaron'], ['no_aprobadas', 'No aprobaron']]" :key="clave" type="button"
                        :class="resultado === clave ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium" @click="resultado = clave">{{ texto }}</button>
                </div>
            </div>

            <!-- ── Jurado / tutor: propuestas calificadas ── -->
            <section v-if="esEvaluador" class="rounded-2xl border border-gray-200 bg-white shadow-sm">
                <ul v-if="filtradas.length" class="divide-y divide-gray-100">
                    <li v-for="ev in paginaActual" :key="ev.id" class="p-4">
                        <div class="flex items-start gap-3">
                            <span :class="notaClase(ev.nota_final)" class="flex h-12 w-14 shrink-0 flex-col items-center justify-center rounded-xl">
                                <span class="text-lg font-bold leading-none">{{ formatoNota(ev.nota_final) }}</span>
                                <span class="mt-0.5 text-[10px] font-medium opacity-80">/ 100</span>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="font-semibold text-gray-900">{{ ev.titulo }}</h2>
                                    <span :class="aprobo(ev) ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'" class="rounded-full px-2 py-0.5 text-[11px] font-semibold">
                                        {{ aprobo(ev) ? 'Aprobó' : 'No aprobó' }}
                                    </span>
                                </div>
                                <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500">
                                    <span v-if="ev.usuario" class="inline-flex items-center gap-1"><Avatar :usuario="ev.usuario" tamano="h-4 w-4" />{{ ev.estudiante }}</span>
                                    <span v-if="ev.evento">· {{ ev.evento }}</span>
                                    <span v-if="ev.modalidad">· {{ ev.modalidad }}</span>
                                    <span v-if="ev.fecha_evaluacion">· {{ fecha(ev.fecha_evaluacion) }}</span>
                                </p>
                                <div class="-mx-2 mt-1 flex flex-wrap gap-1 text-sm">
                                    <button v-if="ev.fortalezas || ev.debilidades || ev.recomendaciones || ev.analisis_proyecto" type="button"
                                        class="rounded-md px-2 py-1.5 font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900" @click="abiertas[ev.id] = !abiertas[ev.id]">
                                        {{ abiertas[ev.id] ? 'Ocultar' : 'Ver' }} retroalimentación
                                    </button>
                                    <Link v-if="ev.evaluacion_id" :href="route('evaluaciones.show', ev.evaluacion_id)" class="rounded-md px-2 py-1.5 font-medium text-indigo-700 hover:bg-indigo-50">Ver detalle</Link>
                                </div>
                                <div v-if="abiertas[ev.id]" class="mt-3 space-y-2">
                                    <p v-if="ev.analisis_proyecto" class="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-700"><strong>Análisis:</strong> {{ ev.analisis_proyecto }}</p>
                                    <dl class="grid gap-2 sm:grid-cols-3">
                                        <div v-if="ev.fortalezas" class="rounded-lg bg-emerald-50 px-3 py-2"><dt class="text-[11px] font-semibold text-emerald-800">Fortalezas</dt><dd class="text-xs text-emerald-700">{{ ev.fortalezas }}</dd></div>
                                        <div v-if="ev.debilidades" class="rounded-lg bg-amber-50 px-3 py-2"><dt class="text-[11px] font-semibold text-amber-800">Debilidades</dt><dd class="text-xs text-amber-700">{{ ev.debilidades }}</dd></div>
                                        <div v-if="ev.recomendaciones" class="rounded-lg bg-sky-50 px-3 py-2"><dt class="text-[11px] font-semibold text-sky-800">Recomendaciones</dt><dd class="text-xs text-sky-700">{{ ev.recomendaciones }}</dd></div>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
                <div v-else class="px-6 py-14 text-center text-sm text-gray-500">
                    {{ search || resultado !== 'todas' ? 'Ninguna evaluación coincide.' : 'Todavía no has calificado propuestas.' }}
                    <Link v-if="pendientes" :href="route('proyectos.asignados')" class="ml-1 font-semibold text-indigo-700 hover:underline">Tienes {{ pendientes }} por calificar →</Link>
                </div>
                <div v-if="filtradas.length > POR_PAGINA" class="border-t border-gray-100 px-4 py-3">
                    <PaginadorLocal v-model="pagina" :total="filtradas.length" :por-pagina="POR_PAGINA" etiqueta="evaluaciones" />
                </div>
            </section>

            <!-- ── Administrador / coordinador: registro del sistema ── -->
            <section v-else-if="evaluaciones" class="rounded-2xl border border-gray-200 bg-white shadow-sm">
                <ul v-if="evaluaciones.data.length" class="divide-y divide-gray-100">
                    <li v-for="e in evaluaciones.data" :key="e.id">
                        <Link :href="route('evaluaciones.show', e.id)" class="flex items-center gap-3 p-4 hover:bg-gray-50">
                            <Avatar :usuario="e.jurado" tamano="h-9 w-9" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-gray-900">{{ e.proyecto?.titulo ?? 'Proyecto eliminado' }}</p>
                                <p class="truncate text-xs text-gray-500">{{ e.jurado?.name }} · {{ e.rubrica?.nombre }} · {{ fecha(e.created_at) }}</p>
                            </div>
                            <span :class="notaClase(e.nota_final)" class="rounded-lg px-3 py-1 text-sm font-bold">{{ formatoNota(e.nota_final) }}</span>
                        </Link>
                    </li>
                </ul>
                <p v-else class="px-6 py-14 text-center text-sm text-gray-500">Todavía no hay evaluaciones.</p>
                <div v-if="evaluaciones.last_page > 1" class="border-t border-gray-100 px-4 py-3">
                    <Pagination :links="evaluaciones.links" :from="evaluaciones.from" :to="evaluaciones.to" :total="evaluaciones.total" />
                </div>
            </section>
        </div>
    </AppLayout>
</template>
