<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';
import { usePaginacionLocal } from '@/utils/paginacionLocal';

const props = defineProps({
    propuestas: { type: Array, default: () => [] },
    facultades: { type: [Object, Array], default: () => ({}) },
    esAdministrador: Boolean,
    programaCoordinador: String,
    vistaInicial: { type: String, default: 'pendientes' },
});

const vista = ref(props.vistaInicial);
const busqueda = ref('');
const facultad = ref('');
const carrera = ref('');
const evento = ref('');
const soloCorregidas = ref(false);

const carrerasDisponibles = computed(() => (facultad.value ? props.facultades[facultad.value] ?? [] : Object.values(props.facultades).flat()));
watch(facultad, () => {
    if (carrera.value && !carrerasDisponibles.value.includes(carrera.value)) carrera.value = '';
});

const eventos = computed(() => [...new Map(props.propuestas.filter((p) => p.evento).map((p) => [p.evento.id, p.evento.titulo])).entries()]);

const bandeja = (p) => ({ pendiente: 'pendientes', rechazado: 'rechazadas' }[p.estado] ?? 'aceptadas');
const grupos = computed(() => [
    { id: 'pendientes', nombre: 'Pendientes', color: 'bg-amber-500' },
    { id: 'aceptadas', nombre: 'Aceptadas', color: 'bg-emerald-500' },
    { id: 'rechazadas', nombre: 'Rechazadas', color: 'bg-rose-500' },
].map((grupo) => ({ ...grupo, total: props.propuestas.filter((p) => bandeja(p) === grupo.id).length })));
const grupoActual = computed(() => grupos.value.find((grupo) => grupo.id === vista.value));
watch(vista, () => { soloCorregidas.value = false; });

const normalizar = (t) => (t ?? '').toString().trim().toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '');
const esCorregida = (p) => (p.intentos_envio ?? 1) > 1;
const diasEsperando = (p) => Math.max(0, Math.floor((Date.now() - new Date(p.created_at)) / 86400000));

const filtradas = computed(() => {
    const q = normalizar(busqueda.value);
    return props.propuestas
        .filter((p) => bandeja(p) === vista.value)
        .filter((p) => !facultad.value || p.sector?.facultad === facultad.value)
        .filter((p) => !carrera.value || p.sector?.programa === carrera.value)
        .filter((p) => !evento.value || p.evento?.id === evento.value)
        .filter((p) => !soloCorregidas.value || esCorregida(p))
        .filter((p) => {
            if (!q) return true;
            const integrantes = (p.participantes ?? []).flatMap((i) => [i.nombre, i.email]);
            return [p.titulo_proyecto, p.usuario?.name, p.usuario?.email, p.sector?.programa, p.sector?.facultad, p.evento?.titulo, p.modalidad, ...integrantes]
                .some((v) => normalizar(v).includes(q));
        })
        .sort((a, b) => vista.value === 'pendientes'
            ? (esCorregida(b) - esCorregida(a)) || new Date(a.created_at) - new Date(b.created_at)
            : new Date(b.fecha_revision ?? b.created_at) - new Date(a.fecha_revision ?? a.created_at));
});
const PROPUESTAS_POR_PAGINA = 6;
const { pagina, elementos: propuestasPagina, inicioLista } = usePaginacionLocal(
    filtradas, PROPUESTAS_POR_PAGINA, [vista, busqueda, facultad, carrera, evento, soloCorregidas],
);

const hayFiltros = computed(() => busqueda.value || facultad.value || carrera.value || evento.value || soloCorregidas.value);
const limpiar = () => {
    busqueda.value = '';
    facultad.value = '';
    carrera.value = '';
    evento.value = '';
    soloCorregidas.value = false;
};

const fecha = (d) => new Date(d).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' });
const textoEspera = (p) => {
    const d = diasEsperando(p);
    return d === 0 ? 'Hoy' : d === 1 ? 'Hace 1 día' : `Hace ${d} días`;
};
const colorEspera = (p) => {
    const d = diasEsperando(p);
    return d >= 7 ? 'bg-red-50 text-red-700 ring-red-200' : d >= 3 ? 'bg-amber-50 text-amber-700 ring-amber-200' : 'bg-slate-50 text-slate-600 ring-slate-200';
};
const pago = {
    pagado: ['Pago confirmado', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
    pendiente: ['Pago pendiente', 'bg-amber-50 text-amber-700 ring-amber-200'],
    pagado_sin_cupo: ['Pagó sin cupo · reembolsar', 'bg-red-50 text-red-700 ring-red-200'],
};
</script>

<template>
    <Head title="Propuestas" />

    <AppLayout title="Propuestas">
        <div class="mx-auto max-w-6xl space-y-5">
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">Propuestas</h1>
                    <p class="mt-1 text-sm text-gray-600">Revisa las postulaciones a eventos y consulta las decisiones registradas.</p>
                </div>
                <span v-if="programaCoordinador" class="rounded-lg bg-indigo-50 px-3 py-2 text-sm font-medium text-indigo-800">
                    {{ programaCoordinador }}
                </span>
            </header>

            <p v-if="!esAdministrador && !programaCoordinador" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                Solicita al administrador que asigne tu carrera para poder consultar las propuestas.
            </p>

            <div class="grid grid-cols-3 gap-1 rounded-xl border border-gray-200 bg-white p-1 shadow-sm sm:gap-2" role="group" aria-label="Estado de las propuestas">
                <button v-for="grupo in grupos" :key="grupo.id" type="button" :aria-pressed="vista === grupo.id"
                    class="flex min-h-11 flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-lg px-1.5 py-2.5 text-xs font-semibold sm:px-3 sm:text-sm"
                    :class="vista === grupo.id ? 'bg-indigo-50 text-indigo-900 ring-1 ring-inset ring-indigo-200' : 'text-gray-600 hover:bg-gray-50'"
                    @click="vista = grupo.id">
                    <span :class="grupo.color" class="hidden h-2 w-2 shrink-0 rounded-full sm:inline-block" aria-hidden="true"></span>
                    {{ grupo.nombre }}
                    <span class="rounded-full bg-white px-1.5 text-xs tabular-nums ring-1 ring-gray-200">{{ grupo.total }}</span>
                </button>
            </div>

            <!-- Buscador y filtros -->
            <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" />
                    </svg>
                    <label for="buscar-propuesta" class="sr-only">Buscar propuesta</label>
                    <input id="buscar-propuesta" v-model="busqueda" type="search"
                        placeholder="Buscar por proyecto, estudiante, correo, carrera o evento…"
                        class="w-full rounded-xl border-gray-300 py-2.5 pl-10 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <select v-if="esAdministrador" v-model="facultad" aria-label="Facultad" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todas las facultades</option>
                        <option v-for="f in Object.keys(facultades)" :key="f" :value="f">{{ f }}</option>
                    </select>
                    <select v-if="esAdministrador" v-model="carrera" aria-label="Carrera" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todas las carreras</option>
                        <option v-for="c in carrerasDisponibles" :key="c" :value="c">{{ c }}</option>
                    </select>
                    <select v-model="evento" aria-label="Evento" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los eventos</option>
                        <option v-for="[id, titulo] in eventos" :key="id" :value="id">{{ titulo }}</option>
                    </select>
                    <label v-if="vista === 'pendientes'" class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700">
                        <input v-model="soloCorregidas" type="checkbox" class="rounded border-gray-300 text-violet-600 focus:ring-violet-500" />
                        Solo corregidas
                    </label>
                </div>
                <div v-if="hayFiltros" class="mt-3 flex items-center justify-between text-sm text-gray-600">
                    <span>{{ filtradas.length }} de {{ grupoActual.total }} propuestas</span>
                    <button type="button" class="font-medium text-indigo-600 hover:text-indigo-800" @click="limpiar">Limpiar filtros</button>
                </div>
            </div>

            <!-- Listado -->
            <div v-if="filtradas.length" ref="inicioLista" tabindex="-1" :aria-label="`Propuestas ${grupoActual.nombre.toLowerCase()}`"
                class="grid scroll-mt-24 gap-4 focus:outline-none lg:grid-cols-2">
                <Link
                    v-for="p in propuestasPagina"
                    :key="p.id"
                    :href="route('propuestas.ver', p.id)"
                    class="group relative flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md"
                >
                    <span :class="grupoActual.color" class="absolute inset-y-0 left-0 w-1" aria-hidden="true"></span>

                    <div class="flex-1 p-5 pl-6">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-700">{{ p.estado_texto }}</span>
                            <span v-if="esCorregida(p)" class="rounded-full bg-violet-100 px-2.5 py-0.5 text-xs font-semibold text-violet-700">Corregida · envío {{ p.intentos_envio }}</span>
                            <span v-if="vista === 'pendientes'" :class="colorEspera(p)" class="ml-auto rounded-full px-2.5 py-0.5 text-xs font-medium ring-1">{{ textoEspera(p) }}</span>
                        </div>

                        <h2 class="mt-3 line-clamp-2 break-words text-base font-semibold text-gray-900 group-hover:text-indigo-700">{{ p.titulo_proyecto }}</h2>
                        <p class="mt-1 line-clamp-2 text-sm text-gray-600">{{ p.descripcion_proyecto }}</p>

                        <div class="mt-4 flex items-center gap-3 rounded-xl bg-gray-50 p-3">
                            <Avatar :usuario="p.usuario" tamano="h-10 w-10" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-gray-900">{{ p.usuario?.name }}</p>
                                <p class="break-words text-xs text-gray-600">{{ p.sector?.programa || 'Sin carrera' }} · {{ p.sector?.facultad || 'Sin facultad' }}</p>
                            </div>
                            <span v-if="p.participantes?.length" class="ml-auto shrink-0 rounded-full bg-white px-2 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-gray-200">
                                +{{ p.participantes.length }} integrante(s)
                            </span>
                        </div>
                        <p v-if="vista === 'aceptadas' && (p.aula || p.horario)" class="mt-3 break-words text-sm text-gray-700">
                            {{ [p.horario, p.aula].filter(Boolean).join(' · ') }}
                        </p>
                        <p v-if="vista === 'rechazadas' && p.motivo_rechazo" class="mt-3 line-clamp-2 break-words rounded-md bg-rose-50 px-3 py-2 text-sm text-rose-900">
                            {{ p.motivo_rechazo }}
                        </p>

                        <div class="mt-3 flex flex-wrap gap-2 text-xs">
                            <span class="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-1 font-medium text-indigo-700">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                {{ p.evento?.titulo ?? 'Evento eliminado' }}
                            </span>
                            <span v-if="p.modalidad" class="rounded-full bg-sky-50 px-2.5 py-1 font-medium text-sky-700">{{ p.modalidad }}</span>
                            <span v-if="pago[p.estado_pago]" :class="pago[p.estado_pago][1]" class="rounded-full px-2.5 py-1 font-medium ring-1">{{ pago[p.estado_pago][0] }}</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 px-6 py-3 text-sm">
                        <span class="text-gray-500">{{ p.fecha_revision && vista !== 'pendientes' ? `Revisada el ${fecha(p.fecha_revision)}` : `Enviada el ${fecha(p.created_at)}` }}</span>
                        <span class="inline-flex items-center gap-1 font-semibold text-indigo-600 group-hover:gap-2 transition-all">
                            {{ vista === 'pendientes' ? 'Revisar' : 'Ver detalle' }}
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </span>
                    </div>
                </Link>
            </div>

            <!-- Vacío -->
            <div v-else class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center">
                <span class="mx-auto inline-flex h-12 w-12 items-center justify-center rounded-full bg-emerald-50">
                    <svg class="h-6 w-6 text-emerald-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
                <h2 class="mt-3 text-sm font-semibold text-gray-900">{{ hayFiltros ? 'Ninguna propuesta coincide' : `No hay propuestas ${grupoActual.nombre.toLowerCase()}` }}</h2>
                <p v-if="hayFiltros" class="mt-1 text-sm text-gray-500">Prueba con otra búsqueda o limpia los filtros.</p>
                <button v-if="hayFiltros" type="button" class="mt-4 text-sm font-medium text-indigo-600" @click="limpiar">Limpiar filtros</button>
            </div>
            <PaginadorLocal v-model="pagina" :total="filtradas.length" :por-pagina="PROPUESTAS_POR_PAGINA"
                etiqueta="propuestas" class="rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-sm sm:px-5" />
        </div>
    </AppLayout>
</template>
