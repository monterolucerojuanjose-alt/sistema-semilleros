<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';
import NotaCircular from '@/Components/NotaCircular.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';
import { normalizarBusqueda } from '@/utils/busqueda';
import { ESCALA, formatoNota, nivelNota } from '@/utils/notas';
import { usePaginacionLocal } from '@/utils/paginacionLocal';

const props = defineProps({
    evaluadas: { type: Array, default: () => [] },
    pendientes: { type: Array, default: () => [] },
    resumen: { type: Object, default: () => ({}) },
    notaAprobatoria: { type: Number, default: 60 },
});

const busqueda = ref('');
const campoBusqueda = ref(null);
const limpiarBusqueda = () => {
    busqueda.value = '';
    campoBusqueda.value?.focus();
};

const evaluadasFiltradas = computed(() => {
    const termino = normalizarBusqueda(busqueda.value);
    return termino ? props.evaluadas.filter((nota) => normalizarBusqueda(nota.titulo).includes(termino)) : props.evaluadas;
});
const NOTAS_POR_PAGINA = 6;
const PENDIENTES_POR_PAGINA = 5;
const { pagina: paginaNotas, elementos: notasPagina, inicioLista: inicioNotas } =
    usePaginacionLocal(evaluadasFiltradas, NOTAS_POR_PAGINA, [busqueda]);
const { pagina: paginaPendientes, elementos: pendientesPagina, inicioLista: inicioPendientes } =
    usePaginacionLocal(computed(() => props.pendientes), PENDIENTES_POR_PAGINA);

const indicadores = computed(() => [
    {
        etiqueta: 'Promedio general',
        valor: formatoNota(props.resumen.promedio),
        pie: props.resumen.promedio === null || props.resumen.promedio === undefined ? 'aún sin notas' : nivelNota(props.resumen.promedio).texto,
        color: nivelNota(props.resumen.promedio).texto_color,
        icono: 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
    },
    {
        etiqueta: 'Mejor nota',
        valor: formatoNota(props.resumen.mejor_nota),
        pie: 'tu puntaje más alto',
        color: nivelNota(props.resumen.mejor_nota).texto_color,
        icono: 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z',
    },
    {
        etiqueta: 'Aprobadas',
        valor: `${props.resumen.aprobadas ?? 0} de ${props.resumen.total ?? 0}`,
        // Cada evento fija su propia nota mínima.
        pie: 'según la nota mínima de cada evento',
        color: 'text-gray-900',
        icono: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
    },
    {
        etiqueta: 'Por calificar',
        valor: props.resumen.pendientes ?? 0,
        pie: (props.resumen.pendientes ?? 0) === 1 ? 'trabajo en espera' : 'trabajos en espera',
        color: (props.resumen.pendientes ?? 0) > 0 ? 'text-amber-700' : 'text-gray-900',
        icono: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
    },
]);

const fechaLarga = (fecha) => {
    if (!fecha) return 'Sin fecha';
    return new Date(fecha).toLocaleDateString('es-CO', { day: 'numeric', month: 'long', year: 'numeric' });
};
</script>

<template>
    <AppLayout title="Mis notas">
        <div class="mx-auto max-w-7xl space-y-6">
            <div class="animar-entrada">
                <h1 class="text-2xl font-bold text-gray-900">Mis notas</h1>
                <p class="mt-1 text-sm text-gray-500">Calificaciones de tus proyectos de semillero y de tus propuestas en eventos, sobre 100.</p>
            </div>

            <AvisoFlash />

            <!-- Indicadores -->
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div
                    v-for="(indicador, i) in indicadores"
                    :key="indicador.etiqueta"
                    :class="['animar-entrada flex items-start gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm', `retraso-${i + 1}`]"
                >
                    <span class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 sm:flex lg:hidden xl:flex">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" :d="indicador.icono" /></svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ indicador.etiqueta }}</p>
                        <p :class="['mt-0.5 text-2xl font-bold tabular-nums', indicador.color]">{{ indicador.valor }}</p>
                        <p class="text-xs leading-snug text-gray-500">{{ indicador.pie }}</p>
                    </div>
                </div>
            </div>

            <!-- En espera de calificación -->
            <section v-if="pendientes.length" class="animar-entrada rounded-xl border border-amber-200 bg-amber-50/70 p-5">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-amber-900">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    Esperando calificación ({{ pendientes.length }})
                </h2>
                <ul ref="inicioPendientes" tabindex="-1" aria-label="Trabajos por calificar" class="mt-3 scroll-mt-24 space-y-2 focus:outline-none">
                    <li v-for="item in pendientesPagina" :key="item.id" class="flex flex-col gap-2 rounded-lg bg-white px-4 py-3 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="break-words text-sm font-medium text-gray-900">{{ item.titulo }}</p>
                            <p class="text-xs text-gray-500">
                                {{ item.tipo_texto }} · {{ item.contexto }}<template v-if="item.evaluador"> · Jurado: {{ item.evaluador }}</template>
                            </p>
                        </div>
                        <span class="w-fit shrink-0 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">{{ item.estado_texto }}</span>
                    </li>
                </ul>
                <PaginadorLocal v-model="paginaPendientes" :total="pendientes.length" :por-pagina="PENDIENTES_POR_PAGINA"
                    etiqueta="trabajos por calificar" class="mt-3 border-t border-amber-200 pt-2" />
            </section>

            <!-- Calificaciones -->
            <section class="space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-lg font-semibold text-gray-900">Calificaciones recibidas</h2>
                    <div v-if="evaluadas.length" class="relative w-full sm:max-w-xs">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16Z" />
                        </svg>
                        <label for="buscar-notas" class="sr-only">Buscar por nombre del proyecto</label>
                        <input
                            id="buscar-notas"
                            ref="campoBusqueda"
                            v-model="busqueda"
                            type="search"
                            placeholder="Nombre del proyecto"
                            class="min-h-11 w-full rounded-lg border-gray-300 pl-9 pr-20 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 [&::-webkit-search-cancel-button]:hidden"
                        />
                        <button
                            v-if="busqueda"
                            type="button"
                            class="absolute inset-y-0 right-0 rounded-r-lg px-3 text-xs font-semibold text-indigo-600 hover:bg-indigo-50"
                            @click="limpiarBusqueda"
                        >
                            Limpiar
                        </button>
                    </div>
                </div>

                <!-- Sin notas -->
                <div v-if="!evaluadas.length" class="animar-entrada rounded-xl border border-dashed border-gray-300 bg-white px-6 py-14 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-indigo-50">
                        <svg class="h-7 w-7 text-indigo-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    </span>
                    <h3 class="mt-4 text-base font-semibold text-gray-900">Aún no tienes notas</h3>
                    <p class="mx-auto mt-1 max-w-sm text-sm text-gray-500">Cuando un jurado califique tus proyectos o tus propuestas de evento, las verás aquí con su retroalimentación.</p>
                </div>

                <div v-else-if="!evaluadasFiltradas.length" role="status" class="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
                    No hay calificaciones que coincidan con ese nombre de proyecto.
                </div>

                <div v-else ref="inicioNotas" tabindex="-1" aria-label="Listado de calificaciones"
                    class="grid scroll-mt-24 grid-cols-1 gap-4 focus:outline-none lg:grid-cols-2">
                    <article
                        v-for="(nota, i) in notasPagina"
                        :key="nota.id"
                        :class="['animar-entrada flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition-shadow hover:shadow-md', `retraso-${(i % 6) + 1}`]"
                    >
                        <div class="flex items-start gap-4">
                            <NotaCircular :nota="nota.nota" tamano="md" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span :class="['rounded-full px-2.5 py-0.5 text-[11px] font-semibold', nota.tipo === 'evento' ? 'bg-violet-100 text-violet-700' : 'bg-teal-100 text-teal-700']">
                                        {{ nota.tipo_texto }}
                                    </span>
                                    <span :class="['rounded-full px-2.5 py-0.5 text-[11px] font-semibold', nivelNota(nota.nota).insignia]">
                                        {{ nivelNota(nota.nota).texto }}
                                    </span>
                                </div>
                                <h3 class="mt-2 line-clamp-2 break-words text-base font-semibold leading-snug text-gray-900">{{ nota.titulo }}</h3>
                                <p class="mt-0.5 line-clamp-1 break-words text-sm text-gray-500">{{ nota.contexto }}</p>
                            </div>
                        </div>

                        <p v-if="nota.observaciones" class="mt-4 line-clamp-3 break-words rounded-lg bg-gray-50 px-3 py-2.5 text-sm italic text-gray-600">
                            «{{ nota.observaciones }}»
                        </p>

                        <div class="mt-auto flex flex-col gap-3 border-t border-gray-100 pt-4 sm:flex-row sm:items-center sm:justify-between" :class="nota.observaciones ? 'mt-4' : 'mt-5'">
                            <p class="text-xs text-gray-500">
                                <template v-if="nota.evaluador">Jurado: <span class="font-medium text-gray-700">{{ nota.evaluador }}</span> · </template>{{ fechaLarga(nota.fecha) }}
                            </p>
                            <Link
                                v-if="nota.detalle_url"
                                :href="nota.detalle_url"
                                class="inline-flex shrink-0 items-center justify-center gap-1 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                            >
                                Ver detalle
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                            </Link>
                        </div>
                    </article>
                </div>

                <PaginadorLocal v-model="paginaNotas" :total="evaluadasFiltradas.length" :por-pagina="NOTAS_POR_PAGINA"
                    etiqueta="calificaciones" class="rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-sm sm:px-5" />

                <!-- Leyenda de la escala -->
                <div v-if="evaluadas.length" class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-xs text-gray-600">
                    <span class="font-semibold text-gray-700">Escala:</span>
                    <span v-for="nivel in ESCALA" :key="nivel.texto" class="inline-flex items-center gap-1.5">
                        <span :class="['rounded-full px-2 py-0.5 font-semibold', nivel.insignia]">{{ nivel.texto }}</span>
                        {{ nivel.rango }}
                    </span>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
