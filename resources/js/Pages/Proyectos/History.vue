<template>
    <Head :title="`Historial - ${proyecto.titulo}`" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-5xl space-y-6 py-6">
            <header>
                <Link :href="route('proyectos.show', proyecto.id)" class="mb-3 inline-flex min-h-11 items-center text-sm font-medium text-indigo-700 hover:underline">
                    ← Volver al proyecto
                </Link>
                <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">Historial de versiones</h1>
                <p class="mt-1 text-sm text-gray-600 [overflow-wrap:anywhere]">{{ proyecto.titulo }} · {{ proyecto.codigo }}</p>
            </header>

            <p v-if="feedbackMessage" role="status" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ feedbackMessage }}</p>
            <p v-if="errorMessage" role="alert" class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ errorMessage }}</p>

            <section aria-label="Entregas del proyecto" class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <div v-if="versiones.length" class="border-b border-gray-200 p-4 sm:p-6">
                    <label for="buscar-version" class="mb-2 block text-sm font-medium text-gray-800">Buscar una versión</label>
                    <div class="flex flex-wrap gap-2">
                        <input
                            id="buscar-version"
                            v-model="busqueda"
                            type="search"
                            placeholder="Nombre del archivo, número de versión o fecha"
                            class="min-h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 sm:flex-1"
                        />
                        <button v-if="busqueda" type="button" @click="busqueda = ''" class="min-h-11 rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">
                            Limpiar búsqueda
                        </button>
                    </div>
                    <p role="status" class="mt-3 text-sm text-gray-600">{{ resultados.length }} de {{ versiones.length }} {{ versiones.length === 1 ? 'versión' : 'versiones' }}</p>
                </div>

                <div v-if="resultados.length" class="divide-y divide-gray-200">
                    <article v-for="{ version, numero, reciente } in resultados" :key="version.id" class="space-y-4 p-4 sm:p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm text-gray-600">Versión {{ numero }}<template v-if="reciente"> · Más reciente</template></p>
                                <h2 class="mt-1 font-semibold text-gray-900 [overflow-wrap:anywhere]">{{ version.nombre_archivo }}</h2>
                            </div>
                        </div>

                        <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-600">
                            <span>{{ formatDate(version.created_at) }}</span>
                            <span v-if="version.creador?.name">{{ version.creador.name }}</span>
                            <span>{{ version.tamaño_archivo }}</span>
                        </p>
                        <p v-if="version.comentario" class="whitespace-pre-line break-words text-sm text-gray-700">{{ version.comentario }}</p>
                        <p v-if="version.observaciones_tutor" class="whitespace-pre-line break-words rounded-lg bg-indigo-50 p-3 text-sm text-indigo-950">
                            <strong>Observaciones anteriores</strong><br>{{ version.observaciones_tutor }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="route('proyectos.show', { proyecto: proyecto.id, version: version.id })"
                                class="inline-flex min-h-11 items-center rounded-lg bg-indigo-50 px-3 text-sm font-semibold text-indigo-800 hover:bg-indigo-100"
                            >
                                Ver entrega
                            </Link>
                            <a :href="route('versiones.download', version.id)" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                Descargar entrega
                            </a>
                            <button v-if="!version.inscrita_en_evento_vigente" type="button" @click="confirmDeleteVersion(version.id, version.nombre_archivo)" class="min-h-11 rounded-lg px-3 text-sm font-medium text-red-700 hover:bg-red-50">
                                Eliminar entrega
                            </button>
                        </div>
                        <p v-if="version.inscrita_en_evento_vigente" class="text-sm text-amber-900">Esta entrega está en una inscripción vigente.</p>
                        <a
                            v-if="version.nombre_retroalimentacion"
                            :href="route('versiones.retroalimentacion', version.id)"
                            class="inline-flex min-h-11 items-center text-sm font-medium text-indigo-700 underline [overflow-wrap:anywhere]"
                        >
                            Retroalimentación anterior · {{ version.nombre_retroalimentacion }}
                        </a>
                    </article>
                </div>

                <div v-else class="px-4 py-10 text-center">
                    <h2 class="font-semibold text-gray-900">{{ versiones.length ? 'No se encontraron versiones' : 'Todavía no hay entregas' }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ versiones.length ? 'Prueba con otro nombre, número o fecha.' : 'Las versiones que se suban al proyecto aparecerán aquí.' }}</p>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<script setup>
import { confirmarAccion } from '@/utils/confirmacion';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    proyecto: Object,
    versiones: Array,
    auth: Object,
    flash: {
        type: Object,
        default: () => ({}),
    },
});

const feedbackMessage = ref(props.flash?.success || '');
const errorMessage = ref('');
const busqueda = ref('');

const formatDate = (date) => new Date(date).toLocaleDateString('es-ES', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const normalizar = (texto) => texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const entregas = computed(() => props.versiones.map((version, indice) => ({
    version,
    numero: props.versiones.length - indice,
    reciente: indice === 0,
})));

const resultados = computed(() => {
    const consulta = normalizar(busqueda.value.trim());
    if (!consulta) return entregas.value;

    const numeroBuscado = /^(?:version\s+)?(\d+)$/.exec(consulta);
    if (numeroBuscado) return entregas.value.filter(({ numero }) => numero === Number(numeroBuscado[1]));

    const palabras = consulta.split(/\s+/);
    return entregas.value.filter(({ version, numero }) => {
        const contenido = normalizar([
            version.nombre_archivo,
            `versión ${numero}`,
            formatDate(version.created_at),
            new Date(version.created_at).toLocaleDateString('es-CO'),
            version.created_at?.slice(0, 10),
            version.creador?.name,
        ].join(' '));
        return palabras.every((palabra) => contenido.includes(palabra));
    });
});

const confirmDeleteVersion = async (versionId, fileName) => {
    if (await confirmarAccion({
        titulo: 'Eliminar versión',
        mensaje: `Se eliminará «${fileName}». Esta acción no se puede deshacer.`,
        accion: 'Eliminar versión',
        peligrosa: true,
    })) {
        deleteVersion(versionId);
    }
};

const deleteVersion = (versionId) => {
    feedbackMessage.value = '';
    errorMessage.value = '';

    router.delete(route('versiones.delete', versionId), {
        preserveScroll: true,
        onSuccess: () => {
            feedbackMessage.value = 'Versión eliminada correctamente.';
            router.reload({ only: ['versiones', 'flash'] });
        },
        onError: () => {
            errorMessage.value = 'No se pudo eliminar la versión.';
        },
    });
};
</script>
