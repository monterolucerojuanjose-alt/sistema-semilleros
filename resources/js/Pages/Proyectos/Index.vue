<template>
    <Head title="Proyectos" />

    <AppLayout :auth="auth">
        <div class="py-6">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="mb-8">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">Gestión de proyectos</h1>
                            <p v-if="isCoordinator && !isAdmin && auth.user.programa" class="mt-1 text-sm text-gray-600">Proyectos de {{ auth.user.programa }}</p>
                        </div>
                        <div class="flex space-x-3">
                            <Link
                                v-if="!isAdmin && !isCoordinator"
                                :href="route('proyectos.create')"
                                class="flex items-center rounded-md bg-green-600 px-4 py-2 text-sm font-medium text-white transition-colors duration-200 hover:bg-green-700"
                            >
                                <svg class="mr-2 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                Nuevo Proyecto
                            </Link>
                        </div>
                    </div>
                </div>

                <div v-if="feedbackMessage" role="status" class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                    {{ feedbackMessage }}
                </div>

                <div v-if="errorMessage" class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    {{ errorMessage }}
                </div>


                <!-- Panorama general: cuenta TODO lo visible, no solo esta
                     página, y cada tarjeta filtra por su estado al pulsarla. -->
                <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    <button
                        v-for="tarjeta in tarjetasResumen"
                        :key="tarjeta.titulo"
                        type="button"
                        @click="filtrarPorEstado(tarjeta.clave)"
                        :class="[
                            'tarjeta-interactiva animar-entrada rounded-xl border bg-white p-4 text-left',
                            filters.estado === tarjeta.clave ? 'border-blue-500 ring-2 ring-blue-200' : 'border-gray-200',
                        ]"
                    >
                        <span :class="['inline-flex rounded-lg px-2 py-0.5 text-xs font-medium', tarjeta.fondo, tarjeta.color]">
                            {{ tarjeta.titulo }}
                        </span>
                        <p :class="['mt-2 text-2xl font-bold', tarjeta.color]">{{ tarjeta.valor }}</p>
                    </button>
                </div>

                <p v-if="resumen?.autores" class="mb-4 text-sm text-gray-500">
                    {{ resumen.total }} {{ resumen.total === 1 ? 'proyecto' : 'proyectos' }} de {{ resumen.autores }}
                    {{ resumen.autores === 1 ? 'estudiante' : 'estudiantes' }}.
                </p>

                <div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
                    <form @submit.prevent="applyFilters" class="grid grid-cols-1 gap-4" :class="facultades ? 'md:grid-cols-3 xl:grid-cols-6' : 'md:grid-cols-4'">
                        <div>
                            <label for="buscar-proyecto" class="mb-2 block text-sm font-medium text-gray-700">Buscar proyecto</label>
                            <input
                                id="buscar-proyecto"
                                v-model="filters.search"
                                type="text"
                                placeholder="Buscar por título, código o integrante…"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                            />
                        </div>
                        <div>
                            <label for="estado-proyecto" class="mb-2 block text-sm font-medium text-gray-700">Estado del proyecto</label>
                            <select
                                id="estado-proyecto"
                                v-model="filters.estado"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                            >
                                <option value="">Todos los estados</option>
                                <option value="Inscrito">Inscrito</option>
                                <option value="En revisión">En revisión</option>
                                <option value="Aprobado">Aprobado</option>
                                <option value="Rechazado">Rechazado</option>
                            </select>
                        </div>
                        <div v-if="facultades">
                            <label for="facultad-proyecto" class="mb-2 block text-sm font-medium text-gray-700">Facultad</label>
                            <select id="facultad-proyecto" v-model="filters.facultad" @change="filters.programa = ''; filters.semillero = ''; applyFilters()"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Todas las facultades</option>
                                <option v-for="f in Object.keys(facultades)" :key="f" :value="f">{{ f }}</option>
                            </select>
                        </div>
                        <div v-if="facultades">
                            <label for="carrera-proyecto" class="mb-2 block text-sm font-medium text-gray-700">Carrera</label>
                            <select id="carrera-proyecto" v-model="filters.programa" @change="filters.semillero = ''; applyFilters()"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Todas las carreras</option>
                                <option v-for="c in carrerasDisponibles" :key="c" :value="c">{{ c }}</option>
                            </select>
                        </div>
                        <div v-if="semilleros.length">
                            <label for="semillero-proyecto" class="mb-2 block text-sm font-medium text-gray-700">Semillero</label>
                            <select
                                id="semillero-proyecto"
                                v-model="filters.semillero"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                            >
                                <option value="">Todos los semilleros</option>
                                <option v-for="semillero in semilleros" :key="semillero.id" :value="semillero.id">
                                    {{ semillero.nombre }}
                                </option>
                            </select>
                        </div>
                        <div class="flex items-end space-x-2">
                            <button
                                type="submit"
                                class="flex-1 rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white transition-colors duration-200 hover:bg-blue-700"
                            >
                                Buscar
                            </button>
                            <button
                                type="button"
                                @click="clearFilters"
                                class="flex-1 rounded-md bg-gray-500 px-4 py-2 text-sm font-medium text-white transition-colors duration-200 hover:bg-gray-600"
                            >
                                Limpiar
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Selector de forma de ver el listado -->
                <div v-if="filteredProyectos.length > 0" class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-gray-600">
                        Mostrando {{ filteredProyectos.length }}
                        {{ filteredProyectos.length === 1 ? 'proyecto' : 'proyectos' }}
                        <template v-if="proyectos?.total"> de {{ proyectos.total }}</template>
                    </p>
                    <div class="inline-flex rounded-lg border border-gray-200 bg-white p-1">
                        <button
                            type="button"
                            :aria-pressed="vista === 'tarjetas'"
                            @click="cambiarVista('tarjetas')"
                            :class="[
                                'rounded-md px-3 py-1.5 text-xs font-medium transition',
                                vista === 'tarjetas' ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100',
                            ]"
                        >
                            Tarjetas
                        </button>
                        <button
                            type="button"
                            :aria-pressed="vista === 'tabla'"
                            @click="cambiarVista('tabla')"
                            :class="[
                                'rounded-md px-3 py-1.5 text-xs font-medium transition',
                                vista === 'tabla' ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100',
                            ]"
                        >
                            Tabla
                        </button>
                    </div>
                </div>

                <!-- Vista de tabla: muchos más proyectos a la vista de una vez -->
                <div v-if="filteredProyectos.length > 0 && vista === 'tabla'" class="animar-entrada overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">Proyecto</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">Equipo</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">Semillero</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">Estado</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">Entregas</th>
                                    <th class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                <tr v-for="proyecto in filteredProyectos" :key="proyecto.id" class="transition-colors hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <Link :href="route('proyectos.show', proyecto.id)"
                                            class="block min-w-40 max-w-sm text-sm font-semibold text-gray-900 hover:text-indigo-700 hover:underline [overflow-wrap:anywhere]">
                                            {{ proyecto.titulo }}
                                        </Link>
                                        <p class="font-mono text-xs text-gray-400">{{ proyecto.codigo }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-700">
                                        <p>{{ proyecto.autor?.name || 'Sin autor' }}</p>
                                        <p v-if="proyecto.coautores?.length" class="mt-1 text-xs text-gray-600">+{{ proyecto.coautores.length }} {{ proyecto.coautores.length === 1 ? 'coautor' : 'coautores' }}</p>
                                    </td>
                                    <td class="max-w-[14rem] px-4 py-3 text-sm text-gray-700">
                                        <p class="[overflow-wrap:anywhere]">{{ proyecto.semillero?.nombre || 'Sin semillero' }}</p>
                                        <p v-if="proyecto.semillero?.programa" class="mt-1 text-xs text-gray-600">{{ proyecto.semillero.programa }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span :class="getEstadoBadgeClass(proyecto.estado)" class="inline-block rounded-full px-2.5 py-1 text-xs font-medium">
                                            {{ proyecto.estado }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-700">
                                        <p>{{ etiquetaEntrega(proyecto) }}</p>
                                        <p v-if="proyecto.ultima_version" class="mt-1 text-xs text-gray-600">{{ formatDate(proyecto.ultima_version.created_at) }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <Link
                                            :href="route('proyectos.show', proyecto.id)"
                                            class="text-sm font-medium text-blue-600 hover:text-blue-800"
                                        >
                                            Ver proyecto
                                        </Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-else-if="filteredProyectos.length > 0" class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
                    <div
                        v-for="proyecto in filteredProyectos"
                        :key="proyecto.id"
                        class="animar-entrada flex min-w-0 flex-col rounded-xl border border-gray-200 bg-white shadow-sm"
                    >
                        <div class="flex flex-1 flex-col p-4 sm:p-5">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-medium text-gray-600">{{ proyecto.codigo }}</p>
                                <span :class="getEstadoBadgeClass(proyecto.estado)" class="rounded-full px-2.5 py-1 text-xs font-medium">
                                    {{ proyecto.estado }}
                                </span>
                            </div>
                            <h3 class="mb-4 text-lg font-semibold leading-snug text-gray-900 [overflow-wrap:anywhere]">
                                <Link :href="route('proyectos.show', proyecto.id)" class="hover:text-indigo-700 hover:underline">{{ proyecto.titulo }}</Link>
                            </h3>

                            <div class="mb-4 space-y-2">
                                <div class="flex items-start text-sm text-gray-600">
                                    <svg aria-hidden="true" class="mr-2 mt-0.5 h-4 w-4 shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                    </svg>
                                    <div class="min-w-0 [overflow-wrap:anywhere]">
                                        <p>{{ proyecto.semillero?.nombre || 'Sin semillero' }}</p>
                                        <p v-if="proyecto.semillero?.programa" class="text-xs text-gray-600">{{ proyecto.semillero.programa }}</p>
                                    </div>
                                </div>
                                <div class="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">
                                    <p class="font-semibold">Equipo</p>
                                    <p class="mt-0.5 [overflow-wrap:anywhere]">
                                        {{ proyecto.autor?.name || 'Sin autor' }}<template v-for="coautor in proyecto.coautores?.slice(0, 2)" :key="coautor.id">, {{ coautor.name }}</template>
                                        <template v-if="proyecto.coautores?.length > 2"> +{{ proyecto.coautores.length - 2 }} más</template>
                                    </p>
                                </div>
                            </div>

                            <p class="line-clamp-3 mb-4 break-words text-sm text-gray-600">{{ proyecto.resumen }}</p>

                            <div class="mb-3 mt-auto flex flex-wrap justify-between gap-2 border-t border-gray-100 pt-3 text-sm text-gray-600">
                                <div class="flex items-center">
                                    <svg class="mr-1 h-4 w-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    {{ etiquetaEntrega(proyecto) }}
                                </div>
                                <div v-if="proyecto.ultima_version" class="flex items-center">
                                    <svg class="mr-1 h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    Última · {{ formatDate(proyecto.ultima_version.created_at) }}
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <Link
                                    :href="route('proyectos.show', proyecto.id)"
                                    class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg bg-indigo-600 px-3 text-center text-sm font-semibold text-white hover:bg-indigo-700"
                                >
                                    Ver proyecto
                                </Link>

                                <Link
                                    v-if="canEdit(proyecto)"
                                    :href="route('proyectos.edit', proyecto.id)"
                                    class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                >
                                    Editar
                                </Link>

                                <button
                                    v-if="canDelete(proyecto)"
                                    @click="confirmDeleteProject(proyecto.id, proyecto.titulo)"
                                    class="min-h-11 rounded-lg px-3 text-sm font-medium text-red-700 hover:bg-red-50"
                                >
                                    Eliminar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else class="rounded-xl border border-dashed border-gray-300 bg-white px-5 py-12 text-center shadow-sm">
                    <div class="text-gray-500">
                        <svg class="mx-auto mb-4 h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <h3 class="mb-2 text-lg font-medium text-gray-900">No hay proyectos disponibles</h3>
                        <p class="mb-4 text-gray-500">
                            {{ hasActiveFilters ? 'No se encontraron proyectos que coincidan con los filtros.' : 'No hay proyectos registrados en este momento.' }}
                        </p>
                        <button
                            v-if="hasActiveFilters"
                            @click="clearFilters"
                            class="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white transition-colors duration-200 hover:bg-blue-700"
                        >
                            Limpiar Filtros
                        </button>
                    </div>
                </div>

                <div v-if="proyectos?.last_page > 1" class="mt-8">
                    <nav class="flex items-center justify-between">
                        <div class="flex flex-1 justify-between sm:hidden">
                            <Link
                                v-if="proyectos.prev_page_url"
                                :href="proyectos.prev_page_url"
                                class="relative inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                            >
                                Anterior
                            </Link>
                            <Link
                                v-if="proyectos.next_page_url"
                                :href="proyectos.next_page_url"
                                class="ml-3 relative inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                            >
                                Siguiente
                            </Link>
                        </div>
                        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm text-gray-700">
                                    Mostrando
                                    <span class="font-medium">{{ proyectos.from || 0 }}</span>
                                    a
                                    <span class="font-medium">{{ proyectos.to || 0 }}</span>
                                    de
                                    <span class="font-medium">{{ proyectos.total || 0 }}</span>
                                    proyectos
                                </p>
                            </div>
                            <div>
                                <nav class="relative z-0 inline-flex -space-x-px rounded-md shadow-sm">
                                    <template v-for="(link, index) in proyectos.links" :key="index">
                                        <Link
                                            v-if="link.url"
                                            :href="link.url"
                                            v-html="link.label"
                                            :class="[
                                                link.active
                                                    ? 'z-10 border-blue-500 bg-blue-50 text-blue-600'
                                                    : 'border-gray-300 bg-white text-gray-500 hover:bg-gray-50',
                                                'relative inline-flex items-center border px-4 py-2 text-sm font-medium',
                                            ]"
                                        />
                                        <span
                                            v-else
                                            v-html="link.label"
                                            class="relative inline-flex items-center border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-500"
                                        />
                                    </template>
                                </nav>
                            </div>
                        </div>
                    </nav>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { confirmarAccion } from '@/utils/confirmacion';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    proyectos: Object,
    semilleros: Array,
    facultades: { type: Object, default: null },
    filters: Object,
    auth: Object,
    // Totales por estado de todo lo visible, no solo de la página actual.
    resumen: {
        type: Object,
        default: () => ({}),
    },
    flash: {
        type: Object,
        default: () => ({}),
    },
});

const filters = ref({});
watch(() => props.filters, (filtros) => {
    filters.value = {
        search: filtros?.search || '',
        estado: filtros?.estado || '',
        semillero: filtros?.semillero || '',
        facultad: filtros?.facultad || '',
        programa: filtros?.programa || '',
    };
}, { immediate: true });
const carrerasDisponibles = computed(() => (props.facultades
    ? (filters.value.facultad ? props.facultades[filters.value.facultad] ?? [] : Object.values(props.facultades).flat())
    : []));

const feedbackMessage = ref(props.flash?.success || '');
const errorMessage = ref('');

const isAdmin = computed(() => props.auth?.user?.roles?.some((role) => role.name === 'Administrador'));
const isCoordinator = computed(() => props.auth?.user?.roles?.some((role) => role.name === 'Coordinador'));
const hasActiveFilters = computed(() => Boolean(filters.value.search || filters.value.estado || filters.value.semillero || filters.value.facultad || filters.value.programa));

/**
 * Forma de ver el listado: tarjetas (3 por fila) o tabla compacta.
 *
 * Con muchos proyectos las tarjetas obligan a desplazarse mucho y cuesta
 * comparar; la tabla muestra bastantes más de una sola vez. La preferencia se
 * recuerda en el navegador, envuelta en try/catch porque en ventanas privadas
 * el almacenamiento puede estar bloqueado y lanzar excepción.
 */
const vista = ref('tarjetas');

try {
    const guardada = localStorage.getItem('proyectos.vista');
    if (guardada === 'tabla' || guardada === 'tarjetas') vista.value = guardada;
} catch {
    // Sin preferencia guardada se usa la vista por defecto.
}

const cambiarVista = (nueva) => {
    vista.value = nueva;
    try {
        localStorage.setItem('proyectos.vista', nueva);
    } catch {
        // Que no se pueda recordar no impide usarla en esta sesión.
    }
};

// Tarjetas del resumen. Al pulsar una se filtra por ese estado, que es el
// gesto natural después de ver el número.
const tarjetasResumen = computed(() => [
    { clave: '', titulo: 'Total', valor: props.resumen?.total ?? 0, color: 'text-gray-900', fondo: 'bg-gray-100' },
    { clave: 'Inscrito', titulo: 'Inscritos', valor: props.resumen?.inscritos ?? 0, color: 'text-blue-700', fondo: 'bg-blue-100' },
    { clave: 'En revisión', titulo: 'En revisión', valor: props.resumen?.en_revision ?? 0, color: 'text-amber-700', fondo: 'bg-amber-100' },
    { clave: 'Aprobado', titulo: 'Aprobados', valor: props.resumen?.aprobados ?? 0, color: 'text-emerald-700', fondo: 'bg-emerald-100' },
    { clave: 'Rechazado', titulo: 'Rechazados', valor: props.resumen?.rechazados ?? 0, color: 'text-red-700', fondo: 'bg-red-100' },
]);

const filtrarPorEstado = (estado) => {
    filters.value.estado = estado;
    applyFilters();
};

const filteredProyectos = computed(() => props.proyectos?.data ?? []);

const etiquetaEntrega = ({ versiones_count: total }) => {
    if (total === 0) return 'Sin entregas';
    return total === 1 ? '1 entrega' : `${total} entregas`;
};

const applyFilters = () => {
    router.get(route('proyectos.index'), filters.value, {
        preserveState: true,
        replace: true,
    });
};

const getEstadoBadgeClass = (estado) => {
    const classes = {
        Inscrito: 'bg-blue-100 text-blue-800',
        'En revisión': 'bg-yellow-100 text-yellow-800',
        Aprobado: 'bg-green-100 text-green-800',
        Rechazado: 'bg-red-100 text-red-800',
    };

    return classes[estado] || 'bg-gray-100 text-gray-800';
};

const canEdit = (proyecto) => {
    const user = props.auth?.user;
    if (!user) return false;

    if (user.roles?.some((role) => ['Administrador', 'Coordinador'].includes(role.name))) {
        return true;
    }

    return proyecto.autor_id === user.id;
};

const canDelete = (proyecto) => {
    const user = props.auth?.user;
    if (!user) return false;

    if (user.roles?.some((role) => ['Administrador', 'Coordinador'].includes(role.name))) {
        return true;
    }

    return proyecto.autor_id === user.id;
};

const confirmDeleteProject = async (proyectoId, titulo) => {
    if (await confirmarAccion({
        titulo: 'Eliminar proyecto',
        mensaje: `Se eliminará «${titulo}» junto con todas sus versiones. Esta acción no se puede deshacer.`,
        accion: 'Eliminar proyecto',
        peligrosa: true,
    })) {
        deleteProject(proyectoId);
    }
};

const deleteProject = (proyectoId) => {
    feedbackMessage.value = '';
    errorMessage.value = '';

    router.delete(route('proyectos.destroy', proyectoId), {
        preserveScroll: true,
        onSuccess: (page) => {
            feedbackMessage.value = page.props.flash?.success || 'Proyecto eliminado exitosamente.';
        },
        onError: () => {
            errorMessage.value = 'No se pudo eliminar el proyecto.';
        },
    });
};

const formatDate = (date) => new Date(date).toLocaleDateString('es-ES', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
});

const clearFilters = () => {
    filters.value = {
        search: '',
        estado: '',
        semillero: '',
        facultad: '',
        programa: '',
    };
    applyFilters();
};
</script>

<style scoped>
.line-clamp-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.line-clamp-3 {
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
</style>
