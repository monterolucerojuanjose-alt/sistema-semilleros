<template>
    <Head :title="`Evaluar Proyecto - ${participante.titulo_proyecto}`" />

    <AppLayout :auth="auth">
        <div class="py-6">
            <div class="mx-auto max-w-6xl sm:px-6 lg:px-8">
                <!-- Header -->
                <div class="mb-8">
                    <div class="flex items-center mb-4">
                        <Link :href="route('proyectos.asignados')" class="text-gray-600 hover:text-gray-900 mr-4">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                        </Link>
                        <div>
                            <h1 class="text-3xl font-bold text-gray-900">
                                {{ calificacion ? 'Ver evaluación' : 'Evaluar proyecto' }}
                            </h1>
                            <p class="text-gray-600 mt-2">{{ participante.titulo_proyecto }}</p>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Información del Proyecto -->
                    <div class="lg:col-span-2 space-y-6">
                        <!-- Datos del Proyecto -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                            <h2 class="text-xl font-bold text-gray-900 mb-4">Información del Proyecto</h2>

                            <div class="space-y-3">
                                <div class="flex flex-wrap gap-2">
                                    <span v-if="participante.modalidad" class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-indigo-100 text-indigo-800">
                                        {{ participante.modalidad }}
                                    </span>
                                    <span v-if="participante.area_participacion" class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-gray-100 text-gray-700">
                                        {{ participante.area_participacion }}
                                    </span>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Título</p>
                                    <p class="text-gray-900">{{ participante.titulo_proyecto }}</p>
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-700">Descripción</p>
                                    <p class="text-gray-900 whitespace-pre-line">{{ participante.descripcion_proyecto }}</p>
                                </div>
                                <div v-if="participante.participantes && participante.participantes.length > 0">
                                    <p class="text-sm font-medium text-gray-700 mb-2">Participantes del Proyecto</p>
                                    <div class="space-y-2">
                                        <div v-for="(part, index) in participante.participantes" :key="index"
                                             class="flex items-center p-2 bg-gray-50 rounded">
                                            <svg class="w-4 h-4 text-gray-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                            </svg>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">{{ part.nombre }}</p>
                                                <p class="text-xs text-gray-500">{{ part.email }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Formato de inscripción: lo que el equipo presentó, para calificar con contexto -->
                        <FormatoInscripcionVista
                            v-if="participante.formato_inscripcion"
                            :formato="participante.formato_inscripcion"
                            :url-pdf="route('propuestas.formato', participante.id)"
                        />

                        <div v-if="!calificacion && ventanaEvaluacion !== 'abierta'" class="rounded-xl border border-amber-200 bg-amber-50 p-4 sm:p-6">
                            <h2 class="text-lg font-semibold text-amber-900">{{ ventanaEvaluacion === 'cerrada' ? 'Evaluación cerrada' : 'Evaluación aún no disponible' }}</h2>
                            <p v-if="ventanaEvaluacion === 'pendiente'" class="mt-2 text-sm text-amber-900">Podrás calificar desde el {{ formatDate(participante.evento?.fecha_inicio) }} hasta el {{ formatDate(participante.evento?.fecha_fin) }}.</p>
                            <p v-else-if="ventanaEvaluacion === 'sin_fecha_fin'" class="mt-2 text-sm text-amber-900">Coordinación debe registrar la fecha de cierre del evento para habilitar la calificación.</p>
                            <p v-else class="mt-2 text-sm text-amber-900">El evento ya no admite calificaciones.</p>
                            <button v-if="ventanaEvaluacion !== 'cerrada'" type="button" class="mt-3 rounded-lg border border-amber-300 px-3 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100" @click="router.reload()">Actualizar disponibilidad</button>
                        </div>

                        <!-- Sin rúbrica disponible -->
                        <div v-else-if="!calificacion && rubricas.length === 0" class="bg-amber-50 border border-amber-200 rounded-lg p-6">
                            <h2 class="text-lg font-bold text-amber-900 mb-2">No hay ninguna rúbrica para calificar esta propuesta</h2>
                            <p class="text-sm text-amber-800">
                                Coordinación debe configurar una rúbrica para este evento antes de recibir calificaciones.
                            </p>
                        </div>

                        <!-- Formulario de Evaluación -->
                        <div v-else-if="!calificacion" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                            <h2 class="text-xl font-bold text-gray-900 mb-4">Evaluación del Proyecto</h2>

                            <form @submit.prevent="submit">
                                <div class="space-y-6">
                                    <p v-if="form.errors.rubrica_id || form.errors.puntajes" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">
                                        {{ form.errors.rubrica_id || form.errors.puntajes }}
                                    </p>
                                    <div v-if="rubricaSeleccionada" class="rounded-lg border border-indigo-100 bg-indigo-50 p-4">
                                        <p class="text-xs font-semibold text-indigo-700">Rúbrica asignada para el evento</p>
                                        <h3 class="mt-1 font-semibold text-indigo-950 [overflow-wrap:anywhere]">{{ rubricaSeleccionada.nombre }}</h3>
                                        <p v-if="rubricaSeleccionada.descripcion" class="mt-2 whitespace-pre-line text-sm text-indigo-900 [overflow-wrap:anywhere]">{{ rubricaSeleccionada.descripcion }}</p>
                                    </div>

                                    <!-- Tabla de criterios -->
                                    <div v-if="rubricaSeleccionada">
                                        <!-- Celular: un bloque por criterio, para que el selector de puntaje
                                             quede siempre a la vista (en la tabla quedaba fuera de la
                                             pantalla y el botón Guardar seguía deshabilitado sin aviso). -->
                                        <div class="space-y-3 md:hidden">
                                            <div
                                                v-for="criterio in rubricaSeleccionada.criterios"
                                                :key="'movil-' + criterio.id"
                                                class="rounded-lg border p-3"
                                                :class="form.puntajes[criterio.id] ? 'border-gray-200' : 'border-amber-300 bg-amber-50'"
                                            >
                                                <div class="flex items-start justify-between gap-3">
                                                    <p class="text-sm font-medium text-gray-900">{{ criterio.criterio }}</p>
                                                    <span class="shrink-0 text-xs text-gray-500">Peso {{ criterio.peso }}%</span>
                                                </div>
                                                <select
                                                    v-model="form.puntajes[criterio.id]"
                                                    class="mt-2 w-full px-3 py-2 border border-gray-300 rounded-md bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    :class="{ 'border-red-500': form.errors[`puntajes.${criterio.id}`] }"
                                                >
                                                    <option value="">Selecciona puntaje</option>
                                                    <option v-for="puntaje in range(1, criterio.puntaje_maximo)" :key="puntaje" :value="puntaje">
                                                        {{ puntaje }} punto{{ puntaje !== 1 ? 's' : '' }}
                                                    </option>
                                                </select>
                                                <p class="mt-1 text-xs text-gray-500">Puntuación: {{ calcularPuntuacionCriterio(criterio) }}%</p>
                                            </div>
                                        </div>

                                        <div class="hidden md:block overflow-x-auto">
                                        <table class="min-w-full divide-y divide-gray-200">
                                            <thead class="bg-gray-50">
                                                <tr>
                                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Criterio</th>
                                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Peso</th>
                                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Puntaje</th>
                                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Puntuación</th>
                                                </tr>
                                            </thead>
                                            <tbody class="bg-white divide-y divide-gray-200">
                                                <tr v-for="criterio in rubricaSeleccionada.criterios" :key="criterio.id">
                                                    <td class="px-4 py-3 text-sm font-medium text-gray-900">
                                                        {{ criterio.criterio }}
                                                    </td>
                                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">{{ criterio.peso }}%</td>
                                                    <td class="px-4 py-3 whitespace-nowrap">
                                                        <select
                                                            v-model="form.puntajes[criterio.id]"
                                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                            :class="{ 'border-red-500': form.errors[`puntajes.${criterio.id}`] }"
                                                        >
                                                            <option value="">Selecciona puntaje</option>
                                                            <option v-for="puntaje in range(1, criterio.puntaje_maximo)" :key="puntaje" :value="puntaje">
                                                                {{ puntaje }} punto{{ puntaje !== 1 ? 's' : '' }}
                                                            </option>
                                                        </select>
                                                    </td>
                                                    <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900">
                                                        {{ calcularPuntuacionCriterio(criterio) }}%
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        </div>

                                        <!-- Resumen de la evaluación -->
                                        <div class="bg-gray-50 rounded-lg p-4 mt-4">
                                            <div class="flex items-center justify-between">
                                                <span class="text-sm text-gray-500">Nota Final (0 a 100):</span>
                                                <span class="text-2xl font-bold text-blue-600">{{ calcularNotaFinal().toFixed(2) }}</span>
                                            </div>
                                            <div class="mt-3">
                                                <div class="flex justify-between text-xs text-gray-500 mb-1">
                                                    <span>Progreso de evaluación</span>
                                                    <span>{{ criteriosEvaluados }}/{{ rubricaSeleccionada.criterios.length }}</span>
                                                </div>
                                                <div class="w-full bg-gray-200 rounded-full h-2">
                                                    <div
                                                        class="bg-blue-500 h-2 rounded-full transition-all duration-300"
                                                        :style="{ width: (criteriosEvaluados / rubricaSeleccionada.criterios.length) * 100 + '%' }"
                                                    ></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Análisis del Proyecto -->
                                    <div>
                                        <label for="analisis_proyecto" class="block text-sm font-medium text-gray-700 mb-2">
                                            Análisis General del Proyecto <span class="text-red-500">*</span>
                                        </label>
                                        <textarea
                                            v-model="form.analisis_proyecto"
                                            id="analisis_proyecto"
                                            required
                                            rows="5"
                                            maxlength="2000"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Describe tu análisis general del proyecto..."
                                        ></textarea>
                                        <p class="text-xs text-gray-500 mt-1">{{ form.analisis_proyecto.length }} / 2000 caracteres</p>
                                        <div v-if="form.errors.analisis_proyecto" class="text-red-600 text-sm mt-1">{{ form.errors.analisis_proyecto }}</div>
                                    </div>

                                    <!-- Fortalezas -->
                                    <div>
                                        <label for="fortalezas" class="block text-sm font-medium text-gray-700 mb-2">
                                            Fortalezas del Proyecto <span class="text-red-500">*</span>
                                        </label>
                                        <textarea
                                            v-model="form.fortalezas"
                                            id="fortalezas"
                                            required
                                            rows="4"
                                            maxlength="1000"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Indica los aspectos positivos y puntos fuertes del proyecto..."
                                        ></textarea>
                                        <p class="text-xs text-gray-500 mt-1">{{ form.fortalezas.length }} / 1000 caracteres</p>
                                        <div v-if="form.errors.fortalezas" class="text-red-600 text-sm mt-1">{{ form.errors.fortalezas }}</div>
                                    </div>

                                    <!-- Debilidades -->
                                    <div>
                                        <label for="debilidades" class="block text-sm font-medium text-gray-700 mb-2">
                                            Debilidades / Aspectos a Mejorar <span class="text-red-500">*</span>
                                        </label>
                                        <textarea
                                            v-model="form.debilidades"
                                            id="debilidades"
                                            required
                                            rows="4"
                                            maxlength="1000"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Indica los aspectos que necesitan mejorar..."
                                        ></textarea>
                                        <p class="text-xs text-gray-500 mt-1">{{ form.debilidades.length }} / 1000 caracteres</p>
                                        <div v-if="form.errors.debilidades" class="text-red-600 text-sm mt-1">{{ form.errors.debilidades }}</div>
                                    </div>

                                    <!-- Recomendaciones -->
                                    <div>
                                        <label for="recomendaciones" class="block text-sm font-medium text-gray-700 mb-2">
                                            Recomendaciones <span class="text-red-500">*</span>
                                        </label>
                                        <textarea
                                            v-model="form.recomendaciones"
                                            id="recomendaciones"
                                            required
                                            rows="4"
                                            maxlength="1000"
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Proporciona recomendaciones para que el estudiante mejore..."
                                        ></textarea>
                                        <p class="text-xs text-gray-500 mt-1">{{ form.recomendaciones.length }} / 1000 caracteres</p>
                                        <div v-if="form.errors.recomendaciones" class="text-red-600 text-sm mt-1">{{ form.errors.recomendaciones }}</div>
                                    </div>
                                </div>

                                <!-- Aviso: el botón Guardar sigue deshabilitado hasta calificar todos los criterios -->
                                <p v-if="!todosLosCriteriosEvaluados && rubricaSeleccionada" class="mt-6 rounded-md bg-amber-50 border border-amber-200 px-3 py-2 text-sm text-amber-800">
                                    Falta calificar {{ rubricaSeleccionada.criterios.length - criteriosEvaluados }} criterio(s) de la rúbrica para poder guardar.
                                </p>

                                <!-- Botones -->
                                <div class="mt-6 flex justify-end space-x-3">
                                    <Link
                                        :href="route('proyectos.asignados')"
                                        class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-6 py-2 rounded-md font-medium"
                                    >
                                        Cancelar
                                    </Link>
                                    <button
                                        type="submit"
                                        :disabled="form.processing || !todosLosCriteriosEvaluados"
                                        class="bg-green-600 hover:bg-green-700 text-white px-6 py-2 rounded-md font-medium disabled:opacity-50"
                                    >
                                        {{ form.processing ? 'Guardando...' : 'Guardar Evaluación' }}
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Mostrar evaluación (solo lectura) -->
                        <div v-else class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                            <h2 class="text-xl font-bold text-gray-900 mb-4">Evaluación Realizada</h2>

                            <div class="space-y-6">
                                <!-- Nota Final -->
                                <div class="bg-green-50 border border-green-200 rounded-lg p-4 text-center">
                                    <p class="text-sm text-gray-600 mb-1">Nota Final</p>
                                    <p class="text-4xl font-bold text-green-600">{{ calificacion.nota_final }} / 100</p>
                                    <p class="text-xs text-gray-500 mt-2">Evaluado el {{ formatDate(calificacion.fecha_evaluacion) }}</p>
                                </div>

                                <!-- Desglose por criterio, si quedó registrado con rúbrica -->
                                <div v-if="evaluacionExistente?.detalle_evaluaciones?.length">
                                    <p class="text-sm font-medium text-gray-700 mb-2">Desglose por criterio</p>
                                    <div class="space-y-1">
                                        <div
                                            v-for="detalle in evaluacionExistente.detalle_evaluaciones"
                                            :key="detalle.id"
                                            class="flex justify-between text-sm bg-gray-50 px-3 py-2 rounded"
                                        >
                                            <span class="text-gray-700">{{ detalle.criterio?.criterio }}</span>
                                            <span class="font-medium text-gray-900">{{ detalle.puntaje }} / {{ detalle.criterio?.puntaje_maximo }}</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Análisis -->
                                <div>
                                    <p class="text-sm font-medium text-gray-700 mb-2">Análisis General</p>
                                    <div class="bg-gray-50 p-4 rounded-md">
                                        <p class="text-gray-900 whitespace-pre-line">{{ calificacion.analisis_proyecto }}</p>
                                    </div>
                                </div>

                                <!-- Fortalezas -->
                                <div>
                                    <p class="text-sm font-medium text-gray-700 mb-2">Fortalezas</p>
                                    <div class="bg-green-50 p-4 rounded-md">
                                        <p class="text-gray-900 whitespace-pre-line">{{ calificacion.fortalezas }}</p>
                                    </div>
                                </div>

                                <!-- Debilidades -->
                                <div>
                                    <p class="text-sm font-medium text-gray-700 mb-2">Aspectos a Mejorar</p>
                                    <div class="bg-yellow-50 p-4 rounded-md">
                                        <p class="text-gray-900 whitespace-pre-line">{{ calificacion.debilidades }}</p>
                                    </div>
                                </div>

                                <!-- Recomendaciones -->
                                <div>
                                    <p class="text-sm font-medium text-gray-700 mb-2">Recomendaciones</p>
                                    <div class="bg-blue-50 p-4 rounded-md">
                                        <p class="text-gray-900 whitespace-pre-line">{{ calificacion.recomendaciones }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sidebar con Información -->
                    <div class="space-y-6">
                        <!-- Información del Evento -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Evento</h3>
                            <div class="space-y-2">
                                <p class="text-sm text-gray-600">
                                    <span class="font-medium">Nombre:</span><br />
                                    {{ participante.evento?.titulo }}
                                </p>
                                <p class="text-sm text-gray-600">
                                    <span class="font-medium">Fecha:</span><br />
                                    {{ formatDate(participante.evento?.fecha_inicio) }}
                                </p>
                            </div>
                        </div>

                        <!-- Información del Estudiante -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Estudiante</h3>
                            <div class="space-y-2">
                                <div class="flex items-center">
                                    <Avatar :usuario="participante.usuario" tamano="h-12 w-12" texto-tamano="text-lg" />
                                    <div class="ml-3 min-w-0">
                                        <p class="font-medium text-gray-900">{{ participante.usuario?.name }}</p>
                                        <p class="break-all text-sm text-gray-500">{{ participante.usuario?.email }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Programación -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Programación</h3>
                            <div class="space-y-2">
                                <p class="text-sm text-gray-600">
                                    <span class="font-medium">Aula:</span> {{ participante.aula }}
                                </p>
                                <p class="text-sm text-gray-600">
                                    <span class="font-medium">Horario:</span> {{ participante.horario }}
                                </p>
                                <p class="text-sm text-gray-600">
                                    <span class="font-medium">Programación:</span><br />
                                    {{ participante.programacion }}
                                </p>
                            </div>
                        </div>

                        <!-- Descargar Proyecto -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-4">Archivo del Proyecto</h3>
                            <a
                                v-if="participante.archivo_proyecto"
                                :href="`/storage/${participante.archivo_proyecto}`"
                                target="_blank"
                                download
                                class="block w-full bg-blue-600 hover:bg-blue-700 text-white px-4 py-3 rounded-md font-medium text-center transition-colors"
                            >
                                <svg class="w-5 h-5 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                Descargar Proyecto
                            </a>
                            <p v-else class="text-sm text-gray-500 text-center">No hay archivo disponible</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { confirmarAccion } from '@/utils/confirmacion';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onUnmounted, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import FormatoInscripcionVista from '@/Components/FormatoInscripcionVista.vue';

const props = defineProps({
    participante: Object,
    rubricas: { type: Array, default: () => [] },
    evaluacionExistente: { type: Object, default: null },
    calificacion: { type: Object, default: null },
    ventanaEvaluacion: String,
    evaluacionCambiaEnMs: { type: Number, default: null },
    auth: Object,
});

let temporizadorVentana;
watch(() => props.evaluacionCambiaEnMs, (demora) => {
    clearTimeout(temporizadorVentana);
    if (demora !== null) {
        temporizadorVentana = setTimeout(() => router.reload(), Math.min(demora + 250, 2_147_483_647));
    }
}, { immediate: true });
onUnmounted(() => clearTimeout(temporizadorVentana));

const form = useForm({
    rubrica_id: props.rubricas[0]?.id ?? null,
    puntajes: {},
    analisis_proyecto: '',
    fortalezas: '',
    debilidades: '',
    recomendaciones: '',
});

const rubricaSeleccionada = computed(() => props.rubricas[0] ?? null);
watch(() => rubricaSeleccionada.value?.criterios.map((criterio) => criterio.id).join(','), () => {
    form.rubrica_id = rubricaSeleccionada.value?.id ?? null;
    form.puntajes = {};
});

// Sólo cuenta los criterios de la rúbrica seleccionada: si quedara alguna
// clave de otra rúbrica en form.puntajes, no debe inflar el progreso.
const criteriosEvaluados = computed(() => {
    if (!rubricaSeleccionada.value?.criterios) return 0;

    return rubricaSeleccionada.value.criterios.filter((criterio) => {
        const puntaje = form.puntajes[criterio.id];
        return puntaje !== null && puntaje !== undefined && puntaje !== '';
    }).length;
});

const todosLosCriteriosEvaluados = computed(() => {
    if (!rubricaSeleccionada.value?.criterios?.length) return false;
    return criteriosEvaluados.value === rubricaSeleccionada.value.criterios.length;
});

const range = (start, end) => {
    const result = [];
    for (let i = start; i <= end; i++) {
        result.push(i);
    }
    return result;
};

const calcularPuntuacionCriterio = (criterio) => {
    const puntaje = form.puntajes[criterio.id];
    if (!puntaje) return 0;

    const puntuacionNormalizada = (puntaje / criterio.puntaje_maximo) * 100;
    return (puntuacionNormalizada * (criterio.peso / 100)).toFixed(2);
};

const calcularNotaFinal = () => {
    let notaFinal = 0;

    if (!rubricaSeleccionada.value?.criterios) return 0;

    rubricaSeleccionada.value.criterios.forEach((criterio) => {
        const puntaje = form.puntajes[criterio.id];
        if (puntaje) {
            const puntuacionNormalizada = (puntaje / criterio.puntaje_maximo) * 100;
            notaFinal += puntuacionNormalizada * (criterio.peso / 100);
        }
    });

    return notaFinal;
};

const submit = async () => {
    if (await confirmarAccion({
        titulo: 'Guardar evaluación',
        mensaje: '¿Quieres registrar la calificación y las observaciones de esta evaluación?',
        accion: 'Guardar evaluación',
    })) {
        form.post(route('proyectos.evaluar', props.participante.id));
    }
};

const formatDate = (date) => {
    if (!date) return 'N/A';
    return new Date(date).toLocaleDateString('es-ES', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
};
</script>
