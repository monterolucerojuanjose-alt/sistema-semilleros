<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import AvisoFlash from '@/Components/AvisoFlash.vue';

const props = defineProps({
    proyecto: { type: Object, required: true },
    puedeEditar: Boolean,
    versionInicial: Number,
    auth: Object,
});

const equipo = computed(() => [
    props.proyecto.autor,
    ...(props.proyecto.coautores ?? []),
].filter(Boolean));

const versiones = computed(() => props.proyecto.versiones ?? []);
const posicion = computed(() => Math.max(0, versiones.value.findIndex((version) => version.id === props.versionInicial)));
const entrega = computed(() => versiones.value[posicion.value]);
const numeroVersion = computed(() => versiones.value.length - posicion.value);

const clasesEstado = {
    Inscrito: 'bg-blue-50 text-blue-800',
    'En revisión': 'bg-amber-50 text-amber-900',
    Aprobado: 'bg-emerald-50 text-emerald-800',
    Rechazado: 'bg-red-50 text-red-800',
};

const formateador = new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium' });
const fecha = (valor) => valor ? formateador.format(new Date(valor)) : '—';
</script>

<template>
    <Head :title="proyecto.titulo" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-7xl space-y-5 py-4 sm:py-7">
            <Link :href="route('proyectos.index')" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline">
                <span aria-hidden="true">←</span> Volver a proyectos
            </Link>

            <header class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0 flex-1 basis-64">
                        <div class="mb-2 flex flex-wrap items-center gap-2 text-xs font-medium">
                            <span class="text-gray-600">{{ proyecto.codigo }}</span>
                            <span class="rounded-full px-2.5 py-1" :class="clasesEstado[proyecto.estado] || 'bg-gray-100 text-gray-700'">{{ proyecto.estado }}</span>
                        </div>
                        <h1 class="text-2xl font-bold leading-tight text-gray-900 sm:text-3xl [overflow-wrap:anywhere]">{{ proyecto.titulo }}</h1>
                    </div>
                    <Link v-if="puedeEditar" :href="route('proyectos.edit', proyecto.id)"
                        class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Editar proyecto
                    </Link>
                </div>
                <dl class="mt-5 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-gray-100 pt-4 text-sm sm:grid-cols-[minmax(0,2fr)_1fr_1fr]">
                    <div class="col-span-2 min-w-0 sm:col-span-1">
                        <dt class="text-xs font-medium text-gray-600">Semillero</dt>
                        <dd class="font-semibold text-gray-900 [overflow-wrap:anywhere]">{{ proyecto.semillero?.nombre || 'Sin semillero' }}</dd>
                        <dd v-if="proyecto.semillero?.programa" class="text-xs text-gray-600">{{ proyecto.semillero.programa }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-gray-600">Creación</dt>
                        <dd class="font-medium text-gray-900">{{ fecha(proyecto.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-gray-600">Última actualización</dt>
                        <dd class="font-medium text-gray-900">{{ fecha(proyecto.updated_at) }}</dd>
                    </div>
                </dl>
            </header>

            <AvisoFlash />

            <div class="grid min-w-0 items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(17rem,2fr)]">
                <section aria-labelledby="titulo-informacion" class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
                    <h2 id="titulo-informacion" class="text-lg font-semibold text-gray-900">Información del proyecto</h2>
                    <div class="mt-4 rounded-xl border border-gray-200 bg-gray-50 p-3 sm:p-4">
                        <h3 class="text-sm font-semibold text-gray-900">Equipo del proyecto</h3>
                        <ul v-if="equipo.length" class="mt-2 flex flex-wrap gap-2">
                            <li v-for="persona in equipo" :key="persona.id" class="inline-flex min-w-0 max-w-full items-center gap-2 rounded-xl border border-gray-200 bg-white px-2.5 py-1.5">
                                <Avatar :usuario="persona" tamano="h-7 w-7" texto-tamano="text-xs" />
                                <div class="min-w-0 [overflow-wrap:anywhere]">
                                    <p class="text-sm font-medium text-gray-900">{{ persona.name }}</p>
                                    <p class="text-xs text-gray-600">{{ persona.id === proyecto.autor_id ? 'Autor' : 'Coautor' }}</p>
                                </div>
                            </li>
                        </ul>
                        <p v-else class="mt-2 text-sm text-gray-600">Sin integrantes registrados.</p>
                    </div>
                    <h3 class="mt-5 text-sm font-semibold text-gray-900">Resumen</h3>
                    <p class="mt-2 whitespace-pre-line text-sm leading-7 text-gray-700 [overflow-wrap:anywhere]">{{ proyecto.resumen }}</p>
                </section>

                <section id="entregas-proyecto" aria-labelledby="titulo-entregas" class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="titulo-entregas" class="text-lg font-semibold text-gray-900">Entregas <span class="ml-1 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">{{ versiones.length }}</span></h2>
                        <Link v-if="entrega" :href="route('proyectos.history', proyecto.id)" class="inline-flex min-h-11 items-center text-sm font-semibold text-indigo-700 hover:underline">
                            Ver historial
                        </Link>
                    </div>
                    <article v-if="entrega" class="mt-3 rounded-xl border border-indigo-100 bg-indigo-50/50 p-4">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-semibold text-indigo-900">Versión {{ numeroVersion }}</span>
                            <span v-if="posicion === 0" class="rounded-full bg-indigo-100 px-2 py-0.5 font-medium text-indigo-900">Más reciente</span>
                        </div>
                        <h3 class="mt-2 font-semibold leading-snug text-gray-900 [overflow-wrap:anywhere]">{{ entrega.nombre_archivo }}</h3>
                        <p class="mt-1 text-sm text-gray-600">{{ fecha(entrega.created_at) }}<template v-if="entrega.creador"> · {{ entrega.creador.name }}</template></p>
                        <p v-if="entrega.comentario" class="mt-2 whitespace-pre-line text-sm text-gray-700 [overflow-wrap:anywhere]">{{ entrega.comentario }}</p>

                        <a :href="route('versiones.download', entrega.id)" class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-indigo-600 px-4 text-center text-sm font-semibold text-white hover:bg-indigo-700">
                            Descargar entrega
                        </a>
                        <details v-if="entrega.observaciones_tutor || entrega.nombre_retroalimentacion" class="mt-3 rounded-lg border border-indigo-100 bg-white text-sm">
                            <summary class="cursor-pointer px-3 py-2 font-medium text-indigo-900">Retroalimentación anterior</summary>
                            <div class="space-y-2 px-3 pb-3 [overflow-wrap:anywhere]">
                                <p v-if="entrega.observaciones_tutor" class="whitespace-pre-line text-gray-700">{{ entrega.observaciones_tutor }}</p>
                                <a v-if="entrega.nombre_retroalimentacion" :href="route('versiones.retroalimentacion', entrega.id)" class="font-medium text-indigo-700 underline">{{ entrega.nombre_retroalimentacion }}</a>
                            </div>
                        </details>
                        <p v-if="entrega.inscrita_en_evento_vigente" class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">Esta entrega está asociada a una inscripción vigente.</p>
                    </article>
                    <p v-else class="mt-3 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-6 text-sm text-gray-600">El equipo aún no ha subido un documento.</p>
                </section>
            </div>
        </div>
    </AppLayout>
</template>

