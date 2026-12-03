<script setup>
/**
 * Semilleros (Administrador y Coordinador), con el mismo estilo de
 * «Mis Semilleros» del tutor.
 *  - Administrador: todas las facultades (puede filtrar por facultad).
 *  - Coordinador: todos los semilleros de SU facultad (todos sus programas).
 * Buscador (nombre, línea, programa o tutor), filtros y 9 por página.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import Pagination from '@/Components/Pagination.vue';
import { confirmarAccion } from '@/utils/confirmacion';

const props = defineProps({
    semilleros: Object,
    resumen: { type: Object, default: () => ({}) },
    facultades: { type: Object, default: () => ({}) },
    filtros: { type: Object, default: () => ({}) },
    facultadFija: { type: String, default: null },
    programaFijo: { type: String, default: null },
    puedeCrear: Boolean,
    auth: Object,
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});

const q = ref(props.filtros.q ?? '');
const facultad = ref(props.filtros.facultad ?? '');
const programa = ref(props.filtros.programa ?? '');
const estado = ref(props.filtros.estado ?? '');

const programasDisponibles = computed(() => {
    const f = props.facultadFija || facultad.value;
    return f ? props.facultades[f] ?? [] : Object.values(props.facultades).flat();
});
const hayFiltros = computed(() => q.value || (!props.facultadFija && facultad.value) || (!props.programaFijo && programa.value) || estado.value);

const aplicar = () => router.get(route('semilleros.index'), {
    q: q.value || undefined,
    facultad: !props.facultadFija && facultad.value ? facultad.value : undefined,
    programa: !props.programaFijo && programa.value ? programa.value : undefined,
    estado: estado.value || undefined,
}, { preserveState: true, preserveScroll: true, replace: true });

let espera;
watch(q, () => { clearTimeout(espera); espera = setTimeout(aplicar, 350); });
watch(facultad, () => {
    if (programa.value && !programasDisponibles.value.includes(programa.value)) programa.value = '';
});
watch([facultad, programa, estado], aplicar);

const limpiar = () => {
    q.value = '';
    facultad.value = '';
    programa.value = '';
    estado.value = '';
};

const eliminar = async (s) => {
    if (await confirmarAccion({
        titulo: 'Eliminar semillero',
        mensaje: `Se eliminará «${s.nombre}» y sus integrantes quedarán libres para unirse a otro semillero. Esta acción no se puede deshacer.`,
        accion: 'Eliminar semillero',
        peligrosa: true,
    })) {
        router.delete(route('semilleros.destroy', s.id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Semilleros" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-7xl space-y-4 py-1 sm:px-6 sm:py-6">
            <!-- Encabezado y cifras -->
            <header class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white" aria-hidden="true">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" /></svg>
                    </span>
                    <div class="min-w-[10rem] flex-1">
                        <h1 class="text-lg font-bold text-gray-900">Semilleros</h1>
                        <p class="text-xs text-gray-500">
                            {{ programaFijo ? `Semilleros del programa ${programaFijo} (Facultad de ${facultadFija}).` : facultadFija ? `Todos los semilleros de la Facultad de ${facultadFija}.` : 'Semilleros de todas las facultades.' }}
                        </p>
                    </div>
                    <Link v-if="puedeCrear" :href="route('semilleros.create')" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" /></svg>
                        Nuevo semillero
                    </Link>
                </div>
                <dl class="mt-4 grid grid-cols-3 gap-2 border-t border-gray-100 pt-4">
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Semilleros</dt><dd class="text-xl font-bold text-gray-900">{{ resumen.semilleros }}</dd></div>
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Estudiantes</dt><dd class="text-xl font-bold text-gray-900">{{ resumen.estudiantes }}</dd></div>
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Proyectos</dt><dd class="text-xl font-bold text-gray-900">{{ resumen.proyectos }}</dd></div>
                </dl>
            </header>

            <div v-if="flash.success" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">{{ flash.success }}</div>
            <div v-if="flash.error" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-800">{{ flash.error }}</div>

            <!-- Buscador y filtros -->
            <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                    <label for="buscar" class="sr-only">Buscar semillero</label>
                    <input id="buscar" v-model="q" type="search" placeholder="Buscar por nombre, línea, programa o coordinador…"
                        class="w-full rounded-xl border-gray-300 py-2 pl-9 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
                <div class="grid grid-cols-2 gap-2 sm:flex">
                    <select v-if="!facultadFija" v-model="facultad" aria-label="Facultad" class="rounded-xl border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todas las facultades</option>
                        <option v-for="f in Object.keys(facultades)" :key="f" :value="f">{{ f }}</option>
                    </select>
                    <select v-if="!programaFijo" v-model="programa" aria-label="Programa" class="rounded-xl border-gray-300 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los programas</option>
                        <option v-for="p in programasDisponibles" :key="p" :value="p">{{ p }}</option>
                    </select>
                    <button v-if="hayFiltros" type="button" class="rounded-xl px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50" @click="limpiar">Limpiar</button>
                </div>
            </div>

            <!-- Semilleros -->
            <div v-if="semilleros.data.length" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article v-for="s in semilleros.data" :key="s.id" class="group flex min-w-0 flex-col rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <Link :href="route('semilleros.show', s.id)" class="block truncate text-base font-semibold text-gray-900 group-hover:text-indigo-700" :title="s.nombre">{{ s.nombre }}</Link>
                            <p class="truncate text-xs text-gray-500">{{ s.linea_tematica }}</p>
                        </div>
                    </div>

                    <span class="mt-2 inline-flex w-fit max-w-full truncate rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700" :title="`${s.facultad} · ${s.programa}`">
                        {{ facultadFija ? s.programa || s.facultad : `${s.facultad}${s.programa ? ' · ' + s.programa : ''}` }}
                    </span>

                    <div v-if="s.tutor" class="mt-3 flex items-center gap-2 text-sm text-gray-700">
                        <Avatar :usuario="s.tutor" tamano="h-6 w-6" />
                        <span class="truncate"><span class="text-gray-500">Coordinador:</span> {{ s.tutor.name }}</span>
                    </div>
                    <p v-else class="mt-3 text-sm text-amber-700">Sin coordinador asignado</p>

                    <div class="mt-auto pt-4">
                        <div class="flex items-center justify-between border-t border-gray-100 pt-3 text-sm text-gray-600">
                            <span class="flex gap-4">
                                <span><strong class="text-gray-900">{{ s.integrantes }}</strong> estudiantes</span>
                                <span><strong class="text-gray-900">{{ s.proyectos }}</strong> proyectos</span>
                            </span>
                            <span v-if="s.solicitudes" class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">{{ s.solicitudes }} solicitud(es)</span>
                        </div>
                        <div class="mt-3 flex gap-2">
                            <Link :href="route('semilleros.show', s.id)" class="flex-1 rounded-lg bg-indigo-600 px-3 py-2 text-center text-sm font-semibold text-white hover:bg-indigo-700">Abrir</Link>
                            <Link v-if="s.puede_editar" :href="route('semilleros.edit', s.id)" class="rounded-lg px-3 py-2 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">Editar</Link>
                            <button v-if="s.puede_eliminar" type="button" class="rounded-lg px-3 py-2 text-sm font-medium text-red-600 ring-1 ring-red-200 hover:bg-red-50" :aria-label="`Eliminar ${s.nombre}`" @click="eliminar(s)">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <div v-else class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-14 text-center text-sm text-gray-500">
                {{ hayFiltros ? 'Ningún semillero coincide con la búsqueda.' : 'Aún no hay semilleros.' }}
                <button v-if="hayFiltros" type="button" class="ml-1 font-semibold text-indigo-700 hover:underline" @click="limpiar">Limpiar filtros</button>
            </div>

            <Pagination v-if="semilleros.last_page > 1" :links="semilleros.links" :from="semilleros.from" :to="semilleros.to" :total="semilleros.total" />
        </div>
    </AppLayout>
</template>
