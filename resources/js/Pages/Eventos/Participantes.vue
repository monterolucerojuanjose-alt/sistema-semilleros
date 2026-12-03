<script setup>
/**
 * Inscritos de un evento (solo Administrador y Coordinador).
 * Muestra cada propuesta con TODOS sus estudiantes (autor e integrantes) y su
 * facultad y carrera. Se puede buscar por nombre, correo, proyecto, facultad o
 * carrera, y filtrar por facultad, carrera y estado.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';
import { usePaginacionLocal } from '@/utils/paginacionLocal';

const props = defineProps({
    evento: Object,
    participantes: { type: Array, default: () => [] },
    facultades: { type: Object, default: () => ({}) },
    auth: Object,
});

const search = ref('');
const facultad = ref('');
const programa = ref('');
const estado = ref('');

const estados = {
    pendiente: 'Pendiente de revisión',
    aprobado: 'Aprobado',
    rechazado: 'Rechazado',
    inscrito: 'Inscrito',
    asistio: 'Asistió',
    no_asistio: 'No asistió',
    cancelado: 'Cancelado',
};

const programasDisponibles = computed(() => (facultad.value ? props.facultades[facultad.value] ?? [] : Object.values(props.facultades).flat()));
watch(facultad, () => {
    if (programa.value && !programasDisponibles.value.includes(programa.value)) programa.value = '';
});

const normalizar = (t) => (t ?? '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

// Un estudiante coincide si cumple TODOS los filtros activos.
const coincide = (e, p) => {
    if (facultad.value && e.facultad !== facultad.value) return false;
    if (programa.value && e.programa !== programa.value) return false;
    if (!search.value) return true;
    const q = normalizar(search.value);
    return [e.name, e.email, e.facultad, e.programa, p.titulo_proyecto].some((v) => normalizar(v).includes(q));
};

const filtrados = computed(() =>
    props.participantes
        .filter((p) => !estado.value || p.estado === estado.value)
        .map((p) => ({ ...p, visibles: p.estudiantes.filter((e) => coincide(e, p)) }))
        .filter((p) => p.visibles.length > 0),
);
const PROPUESTAS_POR_PAGINA = 6;
const { pagina, elementos: propuestasPagina, inicioLista } = usePaginacionLocal(
    filtrados, PROPUESTAS_POR_PAGINA, [search, facultad, programa, estado],
);

const totalEstudiantes = computed(() => new Set(props.participantes.flatMap((p) => p.estudiantes.map((e) => e.email))).size);
const estudiantesFiltrados = computed(() => new Set(filtrados.value.flatMap((p) => p.visibles.map((e) => e.email))).size);
const hayFiltros = computed(() => search.value || facultad.value || programa.value || estado.value);

const limpiar = () => {
    search.value = '';
    facultad.value = '';
    programa.value = '';
    estado.value = '';
};

const formatDate = (date) =>
    new Date(date).toLocaleDateString('es-CO', { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' });

const badgeEstado = (e) =>
    ({
        pendiente: 'bg-yellow-100 text-yellow-800',
        aprobado: 'bg-green-100 text-green-800',
        rechazado: 'bg-red-100 text-red-800',
        asistio: 'bg-emerald-100 text-emerald-800',
        no_asistio: 'bg-red-100 text-red-800',
        cancelado: 'bg-gray-100 text-gray-700',
    })[e] ?? 'bg-gray-100 text-gray-700';

const etiquetaPago = { pendiente: ['Pago pendiente', 'bg-amber-100 text-amber-800'], pagado: ['Pagado', 'bg-emerald-100 text-emerald-800'], pagado_sin_cupo: ['Pagado sin cupo', 'bg-red-100 text-red-800'] };
</script>

<template>
    <Head :title="`Inscritos - ${evento.titulo}`" />

    <AppLayout :auth="auth">
        <div class="py-6">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="mb-6 flex items-start gap-4">
                    <Link :href="route('eventos.index')" class="mt-1 text-gray-600 hover:text-gray-900" aria-label="Volver a eventos">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
                    </Link>
                    <div class="flex-1">
                        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">Inscritos del evento</h1>
                        <p class="mt-1 text-gray-600">{{ evento.titulo }}</p>
                    </div>
                    <Link :href="route('eventos.show', evento.id)" class="hidden rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 sm:block">
                        Ver detalles del evento
                    </Link>
                </div>

                <!-- Resumen -->
                <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
                    <div class="rounded-xl border border-gray-200 bg-white p-4">
                        <p class="text-sm text-gray-500">Propuestas</p>
                        <p class="text-2xl font-bold text-gray-900">{{ participantes.length }}</p>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4">
                        <p class="text-sm text-gray-500">Estudiantes</p>
                        <p class="text-2xl font-bold text-gray-900">{{ totalEstudiantes }}</p>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4">
                        <p class="text-sm text-gray-500">Fecha del evento</p>
                        <p class="text-sm font-semibold text-gray-900">{{ formatDate(evento.fecha_inicio) }}</p>
                    </div>
                    <div v-if="evento.cupo_maximo" class="rounded-xl border border-gray-200 bg-white p-4">
                        <p class="text-sm text-gray-500">Cupos disponibles</p>
                        <p class="text-2xl font-bold text-gray-900">{{ Math.max(evento.cupo_maximo - participantes.length, 0) }}</p>
                    </div>
                </div>

                <!-- Buscador y filtros -->
                <div class="mb-6 rounded-xl border border-gray-200 bg-white p-4">
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
                        <div class="md:col-span-4">
                            <label for="buscar" class="mb-1 block text-sm font-medium text-gray-700">Buscar</label>
                            <input id="buscar" v-model="search" type="search" placeholder="Nombre, correo, proyecto, facultad o carrera…"
                                class="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500" />
                        </div>
                        <div class="md:col-span-3">
                            <label for="facultad" class="mb-1 block text-sm font-medium text-gray-700">Facultad</label>
                            <select id="facultad" v-model="facultad" class="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Todas las facultades</option>
                                <option v-for="f in Object.keys(facultades)" :key="f" :value="f">{{ f }}</option>
                            </select>
                        </div>
                        <div class="md:col-span-3">
                            <label for="programa" class="mb-1 block text-sm font-medium text-gray-700">Carrera</label>
                            <select id="programa" v-model="programa" class="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Todas las carreras</option>
                                <option v-for="c in programasDisponibles" :key="c" :value="c">{{ c }}</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label for="estado" class="mb-1 block text-sm font-medium text-gray-700">Estado</label>
                            <select id="estado" v-model="estado" class="w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                                <option value="">Todos</option>
                                <option v-for="(texto, valor) in estados" :key="valor" :value="valor">{{ texto }}</option>
                            </select>
                        </div>
                    </div>
                    <div v-if="hayFiltros" class="mt-3 flex items-center justify-between text-sm text-gray-600">
                        <span>{{ estudiantesFiltrados }} estudiante(s) en {{ filtrados.length }} propuesta(s)</span>
                        <button type="button" @click="limpiar" class="font-medium text-blue-600 hover:text-blue-800">Limpiar filtros</button>
                    </div>
                </div>

                <!-- Propuestas con sus estudiantes -->
                <div v-if="filtrados.length" ref="inicioLista" tabindex="-1" aria-label="Equipos inscritos"
                    class="scroll-mt-24 space-y-4 focus:outline-none">
                    <article v-for="p in propuestasPagina" :key="p.id" class="overflow-hidden rounded-xl border border-gray-200 bg-white">
                        <header class="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50 px-4 py-3">
                            <h2 class="mr-auto font-semibold text-gray-900">{{ p.titulo_proyecto }}</h2>
                            <span v-if="p.modalidad" class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700">{{ p.modalidad }}</span>
                            <span v-if="etiquetaPago[p.estado_pago]" :class="etiquetaPago[p.estado_pago][1]" class="rounded-full px-2.5 py-0.5 text-xs font-medium">{{ etiquetaPago[p.estado_pago][0] }}</span>
                            <span :class="badgeEstado(p.estado)" class="rounded-full px-2.5 py-0.5 text-xs font-medium">{{ p.estado_texto || p.estado }}</span>
                            <Link :href="route('propuestas.ver', p.id)" class="text-sm font-medium text-blue-600 hover:text-blue-800">Ver propuesta</Link>
                        </header>

                        <ul class="divide-y divide-gray-100">
                            <li v-for="e in p.visibles" :key="e.email" class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center">
                                <div class="flex min-w-0 flex-1 items-center gap-3">
                                    <Avatar :usuario="e" tamano="h-9 w-9" />
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-medium text-gray-900">
                                            {{ e.name }}
                                            <span v-if="e.es_autor" class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold text-blue-700">Autor</span>
                                        </p>
                                        <p class="truncate text-xs text-gray-500">{{ e.email }}</p>
                                    </div>
                                </div>
                                <div class="text-sm sm:w-80 sm:text-right">
                                    <p class="text-gray-900">{{ e.programa || 'Sin carrera registrada' }}</p>
                                    <p class="text-xs text-gray-500">{{ e.facultad || 'Sin facultad' }}</p>
                                </div>
                            </li>
                        </ul>

                        <footer class="px-4 py-2 text-xs text-gray-500">
                            Inscrita el {{ formatDate(p.created_at) }}<template v-if="p.area_participacion"> · Área: {{ p.area_participacion }}</template>
                        </footer>
                    </article>
                </div>

                <div v-else class="rounded-xl border border-gray-200 bg-white p-12 text-center">
                    <h3 class="text-sm font-medium text-gray-900">No hay inscritos</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ hayFiltros ? 'Ningún estudiante coincide con la búsqueda o los filtros.' : 'Aún no hay estudiantes inscritos en este evento.' }}
                    </p>
                </div>
                <PaginadorLocal v-model="pagina" :total="filtrados.length" :por-pagina="PROPUESTAS_POR_PAGINA"
                    etiqueta="propuestas" class="mt-4 rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-sm sm:px-5" />
            </div>
        </div>
    </AppLayout>
</template>
