<script setup>
/**
 * Mi Semillero (estudiante): el semillero y SU proyecto en un solo lugar.
 *
 *  - Arriba, el coordinador del semillero y el equipo de este proyecto.
 *  - Izquierda, la información del proyecto. A la derecha, las entregas.
 *  - Editar el proyecto y subir entregas se hacen en ventanas, sin salir de
 *    esta pantalla. La postulación a eventos va por el menú «Eventos».
 */
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';
import { normalizarBusqueda } from '@/utils/busqueda';

const props = defineProps({
    semilleros: { type: Array, default: () => [] },
    semillero: { type: Object, default: null },
    auth: Object,
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const proyecto = computed(() => props.semillero?.proyecto ?? null);
const versiones = computed(() => proyecto.value?.versiones ?? []);
const ultima = computed(() => versiones.value[0] ?? null);
const limiteMb = computed(() => page.props.limiteArchivoMb ?? 50);

// Entregas de a 4 por página (la más reciente primero).
const POR_PAGINA = 4;
const paginaEntregas = ref(1);
const entregasPagina = computed(() => versiones.value
    .map((v, i) => ({ ...v, numero: versiones.value.length - i }))
    .slice((paginaEntregas.value - 1) * POR_PAGINA, paginaEntregas.value * POR_PAGINA));
const equipo = computed(() => (proyecto.value ? [proyecto.value.autor, ...(proyecto.value.coautores ?? [])].filter(Boolean) : []));

const verIntegrantes = ref(false);
const verSubir = ref(false);
const verEditar = ref(false);
const buscarIntegrante = ref('');
const integrantesFiltrados = computed(() => {
    const q = normalizarBusqueda(buscarIntegrante.value);
    return equipo.value.filter((m) => normalizarBusqueda(m.name).includes(q));
});

// ── Crear el proyecto ────────────────────────────────────────────────
const crear = useForm({ titulo: '', resumen: '', semillero_id: props.semillero?.id });
const crearProyecto = () => crear.post(route('proyectos.store'), { preserveScroll: true });

// ── Editar el proyecto (solo el autor) ───────────────────────────────
const edicion = useForm({ titulo: '', resumen: '' });
const abrirEdicion = () => {
    edicion.defaults({
        titulo: proyecto.value.titulo,
        resumen: proyecto.value.resumen,
    });
    edicion.reset();
    edicion.clearErrors();
    verEditar.value = true;
};
const guardarEdicion = () => edicion.put(route('proyectos.update', proyecto.value.id), {
    preserveScroll: true,
    onSuccess: () => { verEditar.value = false; },
});

// ── Subir una entrega ────────────────────────────────────────────────
const entrega = useForm({ archivo: null, comentario: '' });
const archivoInput = ref(null);
const elegirArchivo = (e) => {
    const archivo = e.target.files[0] ?? null;
    entrega.clearErrors('archivo');
    if (archivo?.name.startsWith('~$')) {
        entrega.archivo = null;
        e.target.value = '';
        entrega.setError('archivo', `«${archivo.name}» es un archivo temporal que crea Word mientras el documento está abierto (no tiene el contenido). Elige el documento original, el que no empieza por «~$».`);
        return;
    }
    if (archivo && archivo.size > limiteMb.value * 1024 * 1024) {
        entrega.archivo = null;
        e.target.value = '';
        entrega.setError('archivo', `El archivo pesa más de ${limiteMb.value} MB. Comprímelo o divídelo e inténtalo de nuevo.`);
        return;
    }
    entrega.archivo = archivo;
};
const subirEntrega = () => entrega.post(route('proyectos.upload-version', proyecto.value.id), {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => { entrega.reset(); verSubir.value = false; paginaEntregas.value = 1; },
});


const fecha = (d) => (d ? new Date(d).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const cambiarSemillero = (id) => router.get(route('mi-semillero'), { semillero: id });
</script>

<template>
    <Head title="Mi Semillero" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-6xl space-y-4 py-1 sm:px-6 sm:py-6">
            <!-- Sin semillero -->
            <div v-if="!semillero" class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center">
                <h1 class="text-lg font-semibold text-gray-900">Todavía no perteneces a un semillero</h1>
                <p class="mx-auto mt-1 max-w-md text-sm text-gray-600">
                    Cuando el coordinador te agregue a un semillero, aquí podrás crear tu proyecto y trabajar con tu equipo.
                </p>
            </div>

            <template v-else>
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
                        <span class="inline-flex items-center gap-2 rounded-full bg-gray-50 py-1 pl-1 pr-3 text-gray-700 ring-1 ring-gray-200">
                            <Avatar v-if="semillero.coordinador" :usuario="semillero.coordinador" tamano="h-6 w-6" />
                            <span><span class="text-gray-500">Coordinador:</span> {{ semillero.coordinador?.name || 'Sin asignar' }}</span>
                        </span>
                        <button v-if="proyecto" type="button" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-medium text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="verIntegrantes = true">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                            Integrantes ({{ equipo.length }})
                        </button>
                        <select v-if="semilleros.length > 1" :value="semillero.id" aria-label="Cambiar de semillero"
                            class="rounded-full border-gray-200 py-1 text-sm focus:border-indigo-500 focus:ring-indigo-500" @change="cambiarSemillero($event.target.value)">
                            <option v-for="s in semilleros" :key="s.id" :value="s.id">{{ s.nombre }}</option>
                        </select>
                    </div>
                </header>

                <div v-if="flash.success" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">{{ flash.success }}</div>
                <div v-if="flash.error" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-800">{{ flash.error }}</div>

                <!-- ── Sin proyecto: crearlo ── -->
                <section v-if="!proyecto" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-semibold text-gray-900">Crea el proyecto de tu equipo</h2>
                    <p class="mt-0.5 text-sm text-gray-600">
                        Registra el título y el resumen de tu proyecto. El coordinador puede asignar a otros estudiantes al equipo después de crearlo.
                    </p>

                    <form class="mt-4 grid max-w-3xl gap-4" @submit.prevent="crearProyecto">
                        <div>
                            <label for="titulo" class="mb-1 block text-sm font-medium text-gray-700">Título</label>
                            <input id="titulo" v-model="crear.titulo" required maxlength="255" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                            <InputError :message="crear.errors.titulo" class="mt-1" />
                        </div>
                        <div>
                            <label for="resumen" class="mb-1 flex justify-between text-sm font-medium text-gray-700">
                                Resumen <span :class="crear.resumen.length >= 50 ? 'text-emerald-600' : 'text-gray-400'" class="text-xs font-normal">{{ crear.resumen.length }}/50 mín.</span>
                            </label>
                            <textarea id="resumen" v-model="crear.resumen" required rows="5" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                            <InputError :message="crear.errors.resumen" class="mt-1" />
                        </div>
                        <div>
                            <button type="submit" :disabled="crear.processing" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60">
                                {{ crear.processing ? 'Creando…' : 'Crear proyecto' }}
                            </button>
                        </div>
                    </form>
                </section>

                <!-- ── Con proyecto ── -->
                <div v-else class="grid grid-cols-1 gap-4 lg:grid-cols-5">
                    <!-- Proyecto -->
                    <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm lg:col-span-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-gray-500">Mi proyecto · {{ proyecto.codigo }}</p>
                                <h2 class="mt-0.5 text-lg font-bold leading-snug text-gray-900">{{ proyecto.titulo }}</h2>
                            </div>
                            <button v-if="semillero.esAutor" type="button" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50" @click="abrirEdicion">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                Editar
                            </button>
                        </div>

                        <p class="mt-3 whitespace-pre-line break-words text-sm leading-relaxed text-gray-700">{{ proyecto.resumen }}</p>

                        <div class="mt-4">
                            <p class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500">Equipo</p>
                            <ul class="flex flex-wrap gap-2">
                                <li v-for="m in equipo" :key="m.id" class="inline-flex items-center gap-2 rounded-full bg-gray-50 py-1 pl-1 pr-3 text-sm text-gray-800 ring-1 ring-gray-200">
                                    <Avatar :usuario="m" tamano="h-6 w-6" />
                                    {{ m.name }}
                                    <span v-if="m.id === proyecto.autor_id" class="text-xs text-gray-500">· autor</span>
                                </li>
                            </ul>
                        </div>

                    </section>

                    <!-- Entregas -->
                    <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm lg:col-span-2">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-base font-semibold text-gray-900">Entregas <span class="font-normal text-gray-400">({{ versiones.length }})</span></h2>
                            <button type="button" class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700" @click="verSubir = true">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" /></svg>
                                Subir
                            </button>
                        </div>

                        <p v-if="ultima" class="mt-3 rounded-lg bg-indigo-50 px-3 py-2 text-xs text-indigo-800">
                            Al postular el proyecto en «Eventos» se adjunta automáticamente la entrega más reciente.
                        </p>
                        <ul v-if="versiones.length" class="mt-3 space-y-2">
                            <li v-for="v in entregasPagina" :key="v.id" class="rounded-xl border border-gray-200 p-3" :class="{ 'bg-gray-50/60': v.numero !== versiones.length }">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-md bg-gray-100 px-1.5 py-0.5 text-xs font-bold text-gray-700">v{{ v.numero }}</span>
                                    <span class="min-w-0 flex-1 truncate text-sm text-gray-800" :title="v.nombre_archivo">{{ v.nombre_archivo }}</span>
                                    <span v-if="v.id === ultima.id" class="shrink-0 rounded-full bg-indigo-100 px-2 py-0.5 text-[11px] font-semibold text-indigo-800">Más reciente</span>
                                </div>
                                <div class="mt-1.5 flex items-center justify-between text-xs text-gray-500">
                                    <span>{{ fecha(v.created_at) }}</span>
                                    <span class="flex gap-3">
                                        <a v-if="v.nombre_retroalimentacion" :href="route('versiones.retroalimentacion', v.id)" class="font-medium text-indigo-700 hover:underline">Retroalimentación anterior</a>
                                        <a :href="route('versiones.download', v.id)" class="font-medium text-indigo-700 hover:underline">Descargar</a>
                                    </span>
                                </div>
                                <p v-if="v.observaciones_tutor" class="mt-2 rounded-lg bg-white px-3 py-2 text-xs text-gray-700 ring-1 ring-gray-100">
                                    <strong>Observaciones anteriores:</strong> {{ v.observaciones_tutor }}
                                </p>
                            </li>
                        </ul>
                        <PaginadorLocal v-if="versiones.length" v-model="paginaEntregas" :total="versiones.length" :por-pagina="POR_PAGINA" etiqueta="entregas" class="mt-3" />
                        <p v-else class="mt-3 rounded-xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">
                            Sube un documento para poder postular tu proyecto en «Eventos».
                        </p>
                    </section>
                </div>
            </template>
        </div>

        <!-- Ventana: editar proyecto -->
        <Modal :show="verEditar" max-width="lg" @close="verEditar = false">
            <form class="space-y-4 p-6" @submit.prevent="guardarEdicion">
                <h3 class="text-base font-semibold text-gray-900">Editar proyecto</h3>
                <div>
                    <label for="ed-titulo" class="mb-1 block text-sm font-medium text-gray-700">Título</label>
                    <input id="ed-titulo" v-model="edicion.titulo" required maxlength="255" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    <InputError :message="edicion.errors.titulo" class="mt-1" />
                </div>
                <div>
                    <label for="ed-resumen" class="mb-1 flex justify-between text-sm font-medium text-gray-700">
                        Resumen <span :class="edicion.resumen.length >= 50 ? 'text-emerald-600' : 'text-gray-400'" class="text-xs font-normal">{{ edicion.resumen.length }}/50 mín.</span>
                    </label>
                    <textarea id="ed-resumen" v-model="edicion.resumen" required rows="5" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    <InputError :message="edicion.errors.resumen" class="mt-1" />
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100" @click="verEditar = false">Cancelar</button>
                    <button type="submit" :disabled="edicion.processing" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                        {{ edicion.processing ? 'Guardando…' : 'Guardar cambios' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Ventana: subir entrega -->
        <Modal :show="verSubir" max-width="md" @close="verSubir = false">
            <form class="space-y-4 p-6" @submit.prevent="subirEntrega">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">{{ ultima ? 'Subir nueva versión' : 'Subir el documento' }}</h3>
                    <p class="text-xs text-gray-500">PDF, DOC o DOCX de hasta {{ limiteMb }} MB.</p>
                </div>
                <input ref="archivoInput" type="file" accept=".pdf,.doc,.docx" required
                    class="block w-full rounded-lg border border-gray-300 p-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-indigo-800"
                    @change="elegirArchivo" />
                <InputError :message="entrega.errors.archivo" />
                <div v-if="entrega.progress" class="space-y-1">
                    <div class="h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-indigo-600 transition-all" :style="{ width: entrega.progress.percentage + '%' }"></div></div>
                    <p class="text-xs text-gray-500">Subiendo… {{ entrega.progress.percentage }} %</p>
                </div>
                <textarea v-model="entrega.comentario" rows="2" maxlength="500" placeholder="¿Qué cambió en esta versión? (opcional)"
                    class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100" @click="verSubir = false">Cancelar</button>
                    <button type="submit" :disabled="entrega.processing || !entrega.archivo" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                        {{ entrega.processing ? 'Subiendo…' : 'Subir' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Ventana: integrantes -->
        <Modal :show="verIntegrantes" max-width="md" @close="verIntegrantes = false">
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-gray-900">Integrantes del proyecto ({{ equipo.length }})</h3>
                    <button type="button" class="rounded-md p-1 text-gray-400 hover:bg-gray-100" aria-label="Cerrar" @click="verIntegrantes = false">✕</button>
                </div>
                <input v-model="buscarIntegrante" type="search" placeholder="Buscar por nombre…" class="mt-3 w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                <ul class="mt-3 max-h-80 space-y-1 overflow-y-auto">
                    <li v-for="m in integrantesFiltrados" :key="m.id" class="flex items-center gap-3 rounded-lg p-2 hover:bg-gray-50">
                        <Avatar :usuario="m" tamano="h-8 w-8" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-gray-900">{{ m.name }}</p>
                            <p class="truncate text-xs text-gray-500">{{ m.programa }}</p>
                        </div>
                        <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">{{ m.id === proyecto?.autor_id ? 'Autor' : 'Coautor' }}</span>
                    </li>
                    <li v-if="!integrantesFiltrados.length" class="px-2 py-4 text-sm text-gray-600">No hay integrantes que coincidan con la búsqueda.</li>
                </ul>
            </div>
        </Modal>
    </AppLayout>
</template>
