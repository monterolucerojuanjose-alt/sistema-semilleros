<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import InputError from '@/Components/InputError.vue';
import PaginadorLocal from '@/Components/PaginadorLocal.vue';
import { normalizarBusqueda } from '@/utils/busqueda';
import { confirmarAccion } from '@/utils/confirmacion';
import { usePaginacionLocal } from '@/utils/paginacionLocal';
import { useDocentesActivos } from '@/utils/docentes';

const docentesActivos = useDocentesActivos();

const props = defineProps({
    semillero: Object,
    auth: Object,
    puedeEditar: Boolean,
    puedeGestionarMiembros: Boolean,
    puedeAmpliarBusqueda: Boolean,
    candidatos: { type: Array, default: () => [] },
});

const busqueda = ref('');
const busquedaCandidato = ref('');
const mostrarAgregar = ref(false);
const alcance = ref(props.semillero.programa ? 'programa' : 'facultad');
const formMiembro = useForm({ user_id: '', otra_facultad: false });

const cargo = (persona) => persona.pivot?.rol_en_semillero === 'docente' ? 'Docente' : 'Estudiante';
const coincide = (persona, consulta, rol) => {
    const texto = normalizarBusqueda(consulta);
    return [persona.name, persona.email, persona.programa, persona.facultad, rol]
        .some((valor) => normalizarBusqueda(valor).includes(texto));
};

const miembros = computed(() => props.semillero.miembros_aprobados ?? []);
const filtrados = computed(() => miembros.value.filter((persona) => coincide(persona, busqueda.value, cargo(persona))));
const candidatosFiltrados = computed(() => props.candidatos
    .filter((persona) => !props.puedeAmpliarBusqueda || alcance.value === 'todas' || (
        persona.facultad === props.semillero.facultad
        && (alcance.value !== 'programa' || persona.programa === props.semillero.programa)
    ))
    .filter((persona) => coincide(persona, busquedaCandidato.value, persona.rol)));

const POR_PAGINA = 8;
const { pagina, elementos, inicioLista } = usePaginacionLocal(filtrados, POR_PAGINA, [busqueda]);
const {
    pagina: paginaCandidatos,
    elementos: candidatosPagina,
    inicioLista: inicioCandidatos,
} = usePaginacionLocal(candidatosFiltrados, POR_PAGINA, [busquedaCandidato, alcance]);

const agregar = async (persona) => {
    const otraFacultad = persona.facultad !== props.semillero.facultad;
    if (otraFacultad && !await confirmarAccion({
        titulo: 'Agregar integrante de otra facultad',
        mensaje: `${persona.name} pertenece a ${persona.facultad || 'otra facultad'}.`,
        accion: 'Agregar integrante',
    })) return;

    formMiembro.user_id = persona.id;
    formMiembro.otra_facultad = otraFacultad;
    formMiembro.post(route('semilleros.miembros.agregar', props.semillero.id), {
        preserveScroll: true,
        onSuccess: () => formMiembro.reset(),
    });
};

const retirar = async (persona) => {
    if (!await confirmarAccion({
        titulo: 'Retirar integrante',
        mensaje: `¿Quieres retirar a ${persona.name} de «${props.semillero.nombre}»?`,
        accion: 'Retirar integrante',
        peligrosa: true,
    })) return;

    router.delete(route('semilleros.miembros.quitar', [props.semillero.id, persona.id]), {
        preserveScroll: true,
    });
};

const resolverSolicitud = async (persona, estado) => {
    const aprobado = estado === 'aprobado';
    const accion = aprobado ? 'Aprobar solicitud' : 'Rechazar solicitud';
    if (!await confirmarAccion({
        titulo: accion,
        mensaje: aprobado ? `${persona.name} quedará en el semillero.` : `Se rechazará la solicitud de ${persona.name}.`,
        accion,
        peligrosa: !aprobado,
    })) return;

    router.put(route('semilleros.approve-join', [props.semillero.id, persona.id]), { estado }, { preserveScroll: true });
};

const claseBusqueda = 'mt-1 w-full min-w-0 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head :title="semillero.nombre" />

    <AppLayout :auth="auth">
        <div class="mx-auto max-w-7xl space-y-5 py-4 sm:px-4 sm:py-7 lg:px-8">
            <Link :href="route('semilleros.index')" class="inline-flex min-h-11 items-center text-sm font-semibold text-indigo-700 hover:underline">
                ← Volver a semilleros
            </Link>

            <header class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="mb-2 flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-800">
                                {{ semillero.programa || semillero.facultad }}
                            </span>
                        </div>
                        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl [overflow-wrap:anywhere]">{{ semillero.nombre }}</h1>
                    </div>
                    <Link v-if="puedeEditar" :href="route('semilleros.edit', semillero.id)"
                        class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Editar semillero
                    </Link>
                </div>

                <div class="mt-5 grid gap-5 border-t border-gray-100 pt-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <div class="space-y-2">
                        <p v-if="semillero.linea_tematica" class="text-sm font-semibold text-gray-900 [overflow-wrap:anywhere]">{{ semillero.linea_tematica }}</p>
                        <p class="whitespace-pre-line text-sm leading-6 text-gray-600 [overflow-wrap:anywhere]">{{ semillero.descripcion }}</p>
                    </div>
                    <div class="flex min-w-0 items-start gap-3 rounded-xl bg-gray-50 px-4 py-3">
                        <Avatar :usuario="semillero.tutor" />
                        <div class="min-w-0 text-sm [overflow-wrap:anywhere]">
                            <p class="text-xs font-medium text-gray-600">Responsable del semillero</p>
                            <p class="font-semibold text-gray-900">{{ semillero.tutor?.name || 'Sin asignar' }}</p>
                            <p v-if="semillero.tutor?.email" class="text-gray-600">{{ semillero.tutor.email }}</p>
                        </div>
                    </div>
                </div>
            </header>

            <p v-if="$page.props.flash?.success" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ $page.props.flash.success }}</p>
            <p v-if="$page.props.flash?.error" role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{{ $page.props.flash.error }}</p>

            <section aria-labelledby="titulo-directorio" class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="titulo-directorio" class="text-lg font-semibold text-gray-900">Integrantes del semillero</h2>
                        <p class="mt-1 text-sm text-gray-600">{{ miembros.length }} {{ miembros.length === 1 ? 'integrante inscrito' : 'integrantes inscritos' }}</p>
                    </div>
                    <button v-if="puedeGestionarMiembros" type="button" aria-controls="agregar-integrantes" :aria-expanded="mostrarAgregar"
                        class="min-h-11 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700"
                        @click="mostrarAgregar = !mostrarAgregar">
                        {{ mostrarAgregar ? 'Cerrar búsqueda de candidatos' : 'Agregar integrantes' }}
                    </button>
                </div>

                <div v-if="puedeGestionarMiembros" v-show="mostrarAgregar" id="agregar-integrantes" class="mt-4 rounded-xl border border-indigo-100 bg-indigo-50/50 p-3 sm:p-4">
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="min-w-0 flex-1">
                            <label for="buscar-candidatos" class="text-sm font-medium text-gray-800">Buscar candidatos</label>
                            <input id="buscar-candidatos" v-model="busquedaCandidato" :class="claseBusqueda" type="search" placeholder="Nombre, correo o carrera">
                        </div>
                        <div v-if="puedeAmpliarBusqueda" class="w-full sm:w-auto">
                            <label for="alcance-candidatos" class="text-sm font-medium text-gray-800">Buscar en</label>
                            <select id="alcance-candidatos" v-model="alcance" :class="claseBusqueda">
                                <option v-if="semillero.programa" value="programa">Programa del semillero</option>
                                <option value="facultad">Facultad del semillero</option>
                                <option value="todas">Todas las facultades</option>
                            </select>
                        </div>
                    </div>
                    <p v-if="!puedeAmpliarBusqueda" class="mt-2 text-sm text-indigo-800">
                        {{ semillero.programa ? `Puedes incorporar ${docentesActivos ? 'estudiantes y docentes' : 'estudiantes'} de ${semillero.programa}.` : 'Consulta con administración la asignación de tu programa académico para incorporar integrantes.' }}
                    </p>
                    <InputError class="mt-2" :message="formMiembro.errors.user_id" />
                    <ul v-if="candidatosPagina.length" ref="inicioCandidatos" tabindex="-1"
                        class="mt-3 scroll-mt-24 divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white">
                        <li v-for="persona in candidatosPagina" :key="persona.id" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                            <div class="min-w-0 text-sm [overflow-wrap:anywhere]">
                                <p class="font-medium text-gray-900">{{ persona.name }}</p>
                                <p class="text-gray-600">{{ persona.rol }} · {{ persona.programa || persona.facultad || persona.email }}</p>
                                <p v-if="persona.programa || persona.facultad" class="text-gray-500">{{ persona.email }}</p>
                            </div>
                            <button type="button" :disabled="formMiembro.processing" :aria-label="`Agregar a ${persona.name}`"
                                class="min-h-11 rounded-lg border border-indigo-200 px-3 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 disabled:opacity-50"
                                @click="agregar(persona)">Agregar</button>
                        </li>
                    </ul>
                    <p v-else class="mt-3 rounded-lg bg-white px-3 py-4 text-sm text-gray-600">No hay candidatos que coincidan con la búsqueda.</p>
                    <PaginadorLocal v-model="paginaCandidatos" class="mt-3" :total="candidatosFiltrados.length" :por-pagina="POR_PAGINA" etiqueta="candidatos" />
                </div>

                <div v-if="miembros.length" class="mt-5">
                    <label for="buscar-integrantes" class="text-sm font-medium text-gray-800">Buscar integrantes inscritos</label>
                    <input id="buscar-integrantes" v-model="busqueda" :class="claseBusqueda" type="search" placeholder="Nombre, correo o carrera">
                </div>

                <ul v-if="elementos.length" ref="inicioLista" tabindex="-1" class="mt-4 scroll-mt-24 divide-y divide-gray-100 rounded-xl border border-gray-200">
                    <li v-for="persona in elementos" :key="persona.id" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-3 sm:px-4">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <Avatar :usuario="persona" />
                            <div class="min-w-0 text-sm [overflow-wrap:anywhere]">
                                <p class="font-semibold text-gray-900">{{ persona.name }}</p>
                                <p class="text-gray-600">{{ persona.email }}</p>
                                <p v-if="persona.programa || persona.facultad" class="text-xs text-gray-600">{{ persona.programa || persona.facultad }}</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-800">{{ cargo(persona) }}</span>
                            <span v-if="!persona.email_verified_at" class="rounded-full bg-amber-50 px-2.5 py-1 text-xs text-amber-900">Correo sin verificar</span>
                            <button v-if="puedeGestionarMiembros" type="button" :aria-label="`Retirar a ${persona.name}`"
                                class="min-h-11 rounded-lg px-2 text-sm font-semibold text-red-700 hover:bg-red-50" @click="retirar(persona)">Retirar</button>
                        </div>
                    </li>
                </ul>
                <p v-else class="mt-4 rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-8 text-center text-sm text-gray-600">
                    {{ miembros.length ? 'No hay integrantes que coincidan con la búsqueda.' : 'Este semillero aún no tiene integrantes inscritos.' }}
                </p>
                <PaginadorLocal v-model="pagina" class="mt-4" :total="filtrados.length" :por-pagina="POR_PAGINA" etiqueta="integrantes" />
            </section>

            <section v-if="puedeGestionarMiembros && semillero.solicitudes_pendientes?.length" class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold text-gray-900">Solicitudes pendientes</h2>
                <ul class="mt-3 divide-y divide-gray-100">
                    <li v-for="persona in semillero.solicitudes_pendientes" :key="persona.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0 text-sm [overflow-wrap:anywhere]">
                            <p class="font-semibold text-gray-900">{{ persona.name }}</p>
                            <p class="text-gray-600">{{ persona.email }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="min-h-11 rounded-lg bg-emerald-50 px-3 text-sm font-semibold text-emerald-800 hover:bg-emerald-100" @click="resolverSolicitud(persona, 'aprobado')">Aprobar</button>
                            <button type="button" class="min-h-11 rounded-lg bg-red-50 px-3 text-sm font-semibold text-red-800 hover:bg-red-100" @click="resolverSolicitud(persona, 'rechazado')">Rechazar</button>
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>

