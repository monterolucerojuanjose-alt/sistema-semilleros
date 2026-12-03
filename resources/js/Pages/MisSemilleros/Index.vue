<script setup>
/**
 * Mis Semilleros (docente tutor): los semilleros a su cargo y sus proyectos.
 */
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    semilleros: { type: Array, default: () => [] },
    auth: Object,
});

const busqueda = ref('');

const normalizar = (t) => (t ?? '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
const filtrados = computed(() => {
    const q = normalizar(busqueda.value);
    return props.semilleros
        .filter((s) => !q || [s.nombre, s.linea_tematica, s.programa, s.facultad].some((v) => normalizar(v).includes(q)));
});

const totales = computed(() => ({
    semilleros: props.semilleros.length,
    integrantes: props.semilleros.reduce((t, s) => t + s.integrantes, 0),
    proyectos: props.semilleros.reduce((t, s) => t + s.proyectos, 0),
}));
</script>

<template>
    <Head title="Mis Semilleros" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-6xl space-y-4 py-1 sm:px-6 sm:py-6">
            <!-- Encabezado y cifras -->
            <header class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white" aria-hidden="true">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" /></svg>
                    </span>
                    <div class="min-w-[10rem] flex-1">
                        <h1 class="text-lg font-bold text-gray-900">Mis Semilleros</h1>
                        <p class="text-xs text-gray-500">Consulta los semilleros a tu cargo y sus proyectos.</p>
                    </div>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-2 border-t border-gray-100 pt-4 sm:grid-cols-3">
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Semilleros</dt><dd class="text-xl font-bold text-gray-900">{{ totales.semilleros }}</dd></div>
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Estudiantes</dt><dd class="text-xl font-bold text-gray-900">{{ totales.integrantes }}</dd></div>
                    <div class="rounded-xl bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">Proyectos</dt><dd class="text-xl font-bold text-gray-900">{{ totales.proyectos }}</dd></div>
                </dl>
            </header>

            <!-- Buscador -->
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                    <label for="buscar" class="sr-only">Buscar semillero</label>
                    <input id="buscar" v-model="busqueda" type="search" placeholder="Buscar por nombre, línea o programa…"
                        class="w-full rounded-xl border-gray-300 py-2 pl-9 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                </div>
            </div>

            <!-- Semilleros -->
            <div v-if="filtrados.length" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <Link v-for="s in filtrados" :key="s.id" :href="route('mis-semilleros.show', s.id)"
                    class="group flex min-w-0 flex-col rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate text-base font-semibold text-gray-900 group-hover:text-indigo-700" :title="s.nombre">{{ s.nombre }}</h2>
                            <p class="truncate text-xs text-gray-500">{{ s.linea_tematica }} · {{ s.programa || s.facultad }}</p>
                        </div>
                    </div>
                    <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-3 text-sm text-gray-600">
                        <span class="flex gap-4">
                            <span><strong class="text-gray-900">{{ s.integrantes }}</strong> estudiantes</span>
                            <span><strong class="text-gray-900">{{ s.proyectos }}</strong> proyectos</span>
                        </span>
                        <span class="font-semibold text-indigo-600">Abrir →</span>
                    </div>
                </Link>
            </div>

            <div v-else class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-14 text-center text-sm text-gray-500">
                {{ semilleros.length ? 'Ningún semillero coincide con la búsqueda.' : 'Aún no tienes semilleros asignados. El coordinador te los asigna al crear el semillero.' }}
            </div>
        </div>
    </AppLayout>
</template>
