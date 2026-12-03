<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import Modal from '@/Components/Modal.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';

const props = defineProps({
    semillero: Object,
    integrantes: { type: Array, default: () => [] },
    proyectos: { type: Array, default: () => [] },
    puedeEditar: Boolean,
    auth: Object,
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});

// Cada entrega lleva su número de versión (v1 la más antigua).
const proyectosConNumero = computed(() => props.proyectos.map((p) => ({
    ...p,
    versiones: p.versiones.map((v, i) => ({ ...v, numero: p.versiones.length - i, reciente: i === 0 })),
})));

// ── Filtros ──────────────────────────────────────────────────────────
const FILTROS = [
    ['todos', 'Todos'],
    ['sin_entrega', 'Sin entrega'],
    ['con_entrega', 'Con entrega'],
];
const filtro = ref('todos');
const busqueda = ref('');
const normalizar = (t) => (t ?? '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

const cuenta = (clave) => clave === 'todos' ? proyectosConNumero.value.length : proyectosConNumero.value.filter((p) => p.estado === clave).length;
const visibles = computed(() => {
    const q = normalizar(busqueda.value);
    return proyectosConNumero.value
        .filter((p) => filtro.value === 'todos' || p.estado === filtro.value)
        .filter((p) => !q || [p.titulo, p.codigo, ...p.equipo.map((m) => m.name)].some((v) => normalizar(v).includes(q)));
});

// ── Paginación ───────────────────────────────────────────────────────
const POR_PAGINA_PROYECTOS = 5;
const POR_PAGINA_ENTREGAS = 5;
const paginaProyectos = ref(1);
const paginasEntregas = reactive({});
const proyectosPagina = computed(() => visibles.value.slice((paginaProyectos.value - 1) * POR_PAGINA_PROYECTOS, paginaProyectos.value * POR_PAGINA_PROYECTOS));
const entregasPagina = (p) => {
    const pagina = paginasEntregas[p.id] ?? 1;
    return p.versiones.slice((pagina - 1) * POR_PAGINA_ENTREGAS, pagina * POR_PAGINA_ENTREGAS);
};
watch([filtro, busqueda], () => {
    paginaProyectos.value = 1;
    Object.keys(paginasEntregas).forEach((k) => delete paginasEntregas[k]);
});

const ESTADOS = {
    con_entrega: ['Con entrega', 'bg-emerald-100 text-emerald-800'],
    sin_entrega: ['Sin entrega', 'bg-gray-100 text-gray-600'],
};
const verIntegrantes = ref(false);
const fecha = (d) => (d ? new Date(d).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' }) : '');

</script>

<template>
    <Head :title="semillero.nombre" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-6xl space-y-4 py-1 sm:px-6 sm:py-6">
            <Link :href="route('mis-semilleros')" class="inline-flex items-center gap-1 text-sm font-medium text-indigo-700 hover:underline">← Mis Semilleros</Link>

            <!-- ── Semillero ── -->
            <header class="flex flex-wrap items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white" aria-hidden="true">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" /></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-lg font-bold text-gray-900" :title="semillero.nombre">{{ semillero.nombre }}</h1>
                    <p class="truncate text-xs text-gray-500">{{ semillero.linea_tematica }} · {{ semillero.programa || semillero.facultad }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span :class="semillero.estado === 'activo' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-gray-50 text-gray-600 ring-gray-200'" class="rounded-full px-3 py-1 text-xs font-semibold capitalize ring-1">{{ semillero.estado }}</span>
                    <button type="button" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-medium text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="verIntegrantes = true">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                        Integrantes ({{ integrantes.length }})
                    </button>
                    <Link v-if="puedeEditar" :href="route('semilleros.edit', semillero.id)" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-medium text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                        Editar
                    </Link>
                </div>
            </header>

            <div v-if="flash.success" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">{{ flash.success }}</div>
            <div v-if="flash.error" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-800">{{ flash.error }}</div>

            <!-- ── Proyectos ── -->
            <section class="rounded-2xl border border-gray-200 bg-white shadow-sm">
                <div class="flex flex-col gap-3 border-b border-gray-100 p-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-wrap items-center gap-1" role="tablist" aria-label="Filtrar">
                        <button v-for="[clave, texto] in FILTROS" :key="clave" type="button" role="tab" :aria-selected="filtro === clave"
                            :class="filtro === clave ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100'"
                            class="rounded-full px-3 py-1.5 text-sm font-medium" @click="filtro = clave">
                            {{ texto }}
                            <span :class="filtro === clave ? 'text-indigo-100' : 'text-gray-400'">{{ cuenta(clave) }}</span>
                        </button>
                    </div>
                    <div class="relative lg:w-72">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                        <label for="buscar-proyecto" class="sr-only">Buscar proyecto</label>
                        <input id="buscar-proyecto" v-model="busqueda" type="search" placeholder="Buscar proyecto o estudiante…" class="w-full rounded-lg border-gray-300 py-1.5 pl-9 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </div>
                </div>
                <ul v-if="visibles.length" class="divide-y divide-gray-100">
                    <li v-for="p in proyectosPagina" :key="p.id" class="p-4">
                        <!-- Encabezado del proyecto -->
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-semibold text-gray-900">{{ p.titulo }}</h3>
                            <span :class="ESTADOS[p.estado][1]" class="rounded-full px-2 py-0.5 text-[11px] font-semibold">{{ ESTADOS[p.estado][0] }}</span>
                        </div>
                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                            <span class="text-xs text-gray-400">{{ p.codigo }} · {{ p.versiones.length }} entrega(s)</span>
                            <span v-for="m in p.equipo" :key="m.id" class="inline-flex items-center gap-1 rounded-full bg-gray-50 py-0.5 pl-0.5 pr-2 text-xs text-gray-700 ring-1 ring-gray-200">
                                <Avatar :usuario="m" tamano="h-5 w-5" />{{ m.name }}
                            </span>
                        </div>

                        <!-- Entregas (avance del proyecto) -->
                        <ol v-if="p.versiones.length" class="relative mt-3 space-y-2 border-l-2 border-gray-100 pl-4">
                            <li v-for="v in entregasPagina(p)" :key="v.id" class="relative">
                                <span :class="v.reciente ? 'bg-indigo-500' : 'bg-gray-300'"
                                    class="absolute -left-[1.4rem] top-3.5 h-2.5 w-2.5 rounded-full ring-4 ring-white" aria-hidden="true"></span>
                                <div class="rounded-xl bg-gray-50 p-3">
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                        <span class="rounded-md bg-white px-1.5 py-0.5 text-xs font-bold text-gray-700 ring-1 ring-gray-200">v{{ v.numero }}</span>
                                        <span class="min-w-0 flex-1 truncate text-gray-800" :title="v.nombre_archivo">{{ v.nombre_archivo }}</span>
                                        <span class="text-xs text-gray-500">{{ fecha(v.created_at) }}</span>
                                        <a :href="route('versiones.download', v.id)" class="text-sm font-medium text-indigo-700 hover:underline">Descargar</a>
                                    </div>
                                    <p v-if="v.comentario" class="mt-2 text-xs text-gray-600"><strong>Estudiante:</strong> {{ v.comentario }}</p>
                                    <p v-if="v.observaciones_tutor" class="mt-1 line-clamp-3 text-xs text-gray-600" :title="v.observaciones_tutor"><strong>Observaciones anteriores:</strong> {{ v.observaciones_tutor }}</p>
                                    <a v-if="v.nombre_retroalimentacion" :href="route('versiones.retroalimentacion', v.id)" class="mt-1 inline-block text-xs font-medium text-indigo-700 hover:underline">Retroalimentación anterior: {{ v.nombre_retroalimentacion }}</a>
                                </div>
                            </li>
                        </ol>
                        <p v-else class="mt-3 rounded-xl border border-dashed border-gray-300 px-3 py-2 text-xs text-gray-500">El equipo aún no ha subido el documento.</p>

                        <PaginadorLocal v-if="p.versiones.length > POR_PAGINA_ENTREGAS" :model-value="paginasEntregas[p.id] ?? 1" :total="p.versiones.length"
                            :por-pagina="POR_PAGINA_ENTREGAS" etiqueta="entregas" class="mt-2 pl-4" @update:model-value="paginasEntregas[p.id] = $event" />
                    </li>
                </ul>
                <p v-else class="p-10 text-center text-sm text-gray-500">
                    {{ !proyectos.length ? 'Los estudiantes aún no han creado proyectos en este semillero.' : 'Ningún proyecto coincide.' }}
                </p>

                <div v-if="visibles.length > POR_PAGINA_PROYECTOS" class="border-t border-gray-100 px-4 py-3">
                    <PaginadorLocal v-model="paginaProyectos" :total="visibles.length" :por-pagina="POR_PAGINA_PROYECTOS" etiqueta="proyectos" />
                </div>
            </section>
        </div>

        <!-- Ventana: integrantes -->
        <Modal :show="verIntegrantes" max-width="md" @close="verIntegrantes = false">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-gray-900">Integrantes ({{ integrantes.length }})</h3>
                    <button type="button" class="rounded-md p-1 text-gray-400 hover:bg-gray-100" aria-label="Cerrar" @click="verIntegrantes = false">✕</button>
                </div>
                <ul class="mt-3 max-h-96 space-y-1 overflow-y-auto">
                    <li v-for="m in integrantes" :key="m.id" class="flex items-center gap-3 rounded-lg p-2 hover:bg-gray-50">
                        <Avatar :usuario="m" tamano="h-8 w-8" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-gray-900">{{ m.name }}</p>
                            <p class="truncate text-xs text-gray-500">{{ m.email }}</p>
                        </div>
                    </li>
                    <li v-if="!integrantes.length" class="py-6 text-center text-sm text-gray-500">Aún no hay estudiantes en este semillero.</li>
                </ul>
            </div>
        </Modal>
    </AppLayout>
</template>
