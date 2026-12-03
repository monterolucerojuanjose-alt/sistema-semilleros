<script setup>
/**
 * Historial de inscripciones (Administrador y Coordinador): todas las
 * propuestas enviadas a los eventos, con resumen, buscador (estudiante,
 * correo, carrera, proyecto) y filtros por estado, evento, facultad y carrera.
 * Los filtros se aplican solos al cambiarlos.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    inscripciones: Object,
    eventos: Array,
    estadisticas: Object,
    facultades: { type: Object, default: () => ({}) },
    filters: Object,
});

const search = ref(props.filters.search || '');
const estado = ref(props.filters.estado || '');
const evento = ref(props.filters.evento || '');
const facultad = ref(props.filters.facultad || '');
const programa = ref(props.filters.programa || '');

const carrerasDisponibles = computed(() => (facultad.value ? props.facultades[facultad.value] ?? [] : Object.values(props.facultades).flat()));
const hayFiltros = computed(() => Boolean(search.value || estado.value || evento.value || facultad.value || programa.value));

const aplicar = () => {
    router.get(route('historial-inscripciones.index'), {
        search: search.value || undefined,
        estado: estado.value || undefined,
        evento: evento.value || undefined,
        facultad: facultad.value || undefined,
        programa: programa.value || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
};

let espera;
watch(search, () => { clearTimeout(espera); espera = setTimeout(aplicar, 400); });
watch(facultad, () => {
    if (programa.value && !carrerasDisponibles.value.includes(programa.value)) programa.value = '';
});
watch([estado, evento, facultad, programa], aplicar);

const limpiar = () => {
    search.value = '';
    estado.value = '';
    evento.value = '';
    facultad.value = '';
    programa.value = '';
};

const ESTADOS = {
    pendiente: ['Pendiente', 'bg-amber-100 text-amber-800', 'bg-amber-400'],
    aprobado: ['Aprobada', 'bg-emerald-100 text-emerald-800', 'bg-emerald-500'],
    rechazado: ['Rechazada', 'bg-red-100 text-red-800', 'bg-red-500'],
    inscrito: ['Inscrita', 'bg-sky-100 text-sky-800', 'bg-sky-500'],
    asistio: ['Asistió', 'bg-teal-100 text-teal-800', 'bg-teal-500'],
    no_asistio: ['No asistió', 'bg-orange-100 text-orange-800', 'bg-orange-500'],
    cancelado: ['Cancelada', 'bg-gray-100 text-gray-700', 'bg-gray-400'],
};
const estadoDe = (e) => ESTADOS[e] ?? [e, 'bg-gray-100 text-gray-700', 'bg-gray-400'];

const PAGO = {
    pendiente: ['Pago pendiente', 'text-amber-700'],
    pagado: ['Pagado', 'text-emerald-700'],
    pagado_sin_cupo: ['Pagó sin cupo', 'text-red-700'],
};

const tarjetas = computed(() => [
    { clave: '', etiqueta: 'Total', valor: props.estadisticas.total, color: 'from-indigo-500 to-violet-500' },
    { clave: 'pendiente', etiqueta: 'Pendientes', valor: props.estadisticas.pendientes, color: 'from-amber-400 to-orange-500' },
    { clave: 'aprobado', etiqueta: 'Aprobadas', valor: props.estadisticas.aprobados, color: 'from-emerald-500 to-teal-500' },
    { clave: 'rechazado', etiqueta: 'Rechazadas', valor: props.estadisticas.rechazados, color: 'from-rose-500 to-red-500' },
    { clave: 'cancelado', etiqueta: 'Canceladas', valor: props.estadisticas.cancelados, color: 'from-slate-400 to-slate-500' },
]);

const fecha = (d) => (d ? new Date(d).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
</script>

<template>
    <AppLayout>
        <Head title="Historial de inscripciones" />

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <!-- Encabezado -->
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">Historial de inscripciones</h1>
                <p class="text-sm text-gray-600">Todas las propuestas que los estudiantes enviaron a los eventos y en qué quedó cada una.</p>
            </div>

            <!-- Resumen: cada tarjeta filtra por su estado -->
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <button
                    v-for="t in tarjetas"
                    :key="t.etiqueta"
                    type="button"
                    @click="estado = t.clave"
                    :class="[estado === t.clave ? 'ring-2 ring-indigo-500 ring-offset-2' : 'hover:-translate-y-0.5 hover:shadow-md']"
                    class="relative overflow-hidden rounded-2xl bg-white p-4 text-left shadow-sm ring-1 ring-gray-200 transition"
                >
                    <span :class="['absolute inset-x-0 top-0 h-1 bg-gradient-to-r', t.color]" aria-hidden="true"></span>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ t.etiqueta }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-gray-900">{{ t.valor }}</p>
                </button>
            </div>

            <!-- Buscador y filtros -->
            <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" />
                    </svg>
                    <label for="buscar-historial" class="sr-only">Buscar</label>
                    <input id="buscar-historial" v-model="search" type="search" placeholder="Buscar por estudiante, correo, carrera o proyecto…"
                        class="w-full rounded-xl border-gray-300 py-2.5 pl-10 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <select v-model="estado" aria-label="Estado" class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los estados</option>
                        <option v-for="(e, clave) in ESTADOS" :key="clave" :value="clave">{{ e[0] }}</option>
                    </select>
                    <select v-model="evento" aria-label="Evento" class="truncate rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los eventos</option>
                        <option v-for="e in eventos" :key="e.id" :value="e.id">{{ e.titulo }}</option>
                    </select>
                    <select v-model="facultad" aria-label="Facultad" class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todas las facultades</option>
                        <option v-for="f in Object.keys(facultades)" :key="f" :value="f">{{ f }}</option>
                    </select>
                    <select v-model="programa" aria-label="Carrera" class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todas las carreras</option>
                        <option v-for="c in carrerasDisponibles" :key="c" :value="c">{{ c }}</option>
                    </select>
                </div>
                <div v-if="hayFiltros" class="mt-3 flex items-center justify-between text-sm text-gray-600">
                    <span>{{ inscripciones.total }} {{ inscripciones.total === 1 ? 'inscripción' : 'inscripciones' }}</span>
                    <button type="button" class="font-medium text-indigo-600 hover:text-indigo-800" @click="limpiar">Limpiar filtros</button>
                </div>
            </div>

            <!-- Listado -->
            <div v-if="inscripciones.data.length" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                <ul class="divide-y divide-gray-100">
                    <li v-for="i in inscripciones.data" :key="i.id">
                        <Link :href="route('historial-inscripciones.show', i.id)" class="group relative flex flex-col gap-3 p-4 pl-5 transition hover:bg-indigo-50/40 sm:flex-row sm:items-center">
                            <span :class="['absolute inset-y-0 left-0 w-1', estadoDe(i.estado)[2]]" aria-hidden="true"></span>

                            <div class="flex min-w-0 items-center gap-3 sm:w-72">
                                <Avatar :usuario="i.usuario" tamano="h-10 w-10" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-gray-900">{{ i.usuario?.name }}</p>
                                    <p class="truncate text-xs text-gray-500">{{ i.usuario?.programa || 'Sin carrera' }}</p>
                                    <p class="truncate text-xs text-gray-400">{{ i.usuario?.facultad }}</p>
                                </div>
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-gray-900 group-hover:text-indigo-700">{{ i.titulo_proyecto || 'Sin título' }}</p>
                                <p class="mt-0.5 truncate text-xs text-gray-500">
                                    {{ i.evento?.titulo ?? 'Evento eliminado' }}<template v-if="i.evento?.fecha_inicio"> · {{ fecha(i.evento.fecha_inicio) }}</template>
                                </p>
                                <p class="mt-1 flex flex-wrap gap-x-3 text-xs text-gray-500">
                                    <span v-if="i.modalidad">{{ i.modalidad }}</span>
                                    <span v-if="PAGO[i.estado_pago]" :class="PAGO[i.estado_pago][1]" class="font-medium">{{ PAGO[i.estado_pago][0] }}</span>
                                    <span>Evaluador: {{ i.evaluador?.name || 'sin asignar' }}</span>
                                </p>
                            </div>

                            <div class="flex items-center gap-3 sm:flex-col sm:items-end sm:gap-1">
                                <span :class="['rounded-full px-2.5 py-0.5 text-xs font-semibold', estadoDe(i.estado)[1]]">{{ estadoDe(i.estado)[0] }}</span>
                                <span class="text-xs text-gray-500">Enviada el {{ fecha(i.created_at) }}</span>
                            </div>

                            <svg class="hidden h-5 w-5 shrink-0 text-gray-300 group-hover:text-indigo-500 sm:block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </Link>
                    </li>
                </ul>
            </div>

            <div v-else class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-14 text-center">
                <h3 class="text-sm font-semibold text-gray-900">{{ hayFiltros ? 'Ninguna inscripción coincide' : 'Todavía no hay inscripciones' }}</h3>
                <p class="mt-1 text-sm text-gray-500">{{ hayFiltros ? 'Prueba con otra búsqueda o limpia los filtros.' : 'Aparecerán cuando los estudiantes envíen propuestas a los eventos.' }}</p>
                <button v-if="hayFiltros" type="button" class="mt-4 text-sm font-medium text-indigo-600" @click="limpiar">Limpiar filtros</button>
            </div>

            <Pagination
                v-if="inscripciones.last_page > 1"
                :links="inscripciones.links"
                :from="inscripciones.from"
                :to="inscripciones.to"
                :total="inscripciones.total"
            />
        </div>
    </AppLayout>
</template>
