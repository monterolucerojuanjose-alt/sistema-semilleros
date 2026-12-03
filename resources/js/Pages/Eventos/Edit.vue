<template>
    <Head title="Editar Evento" />

    <AppLayout :auth="auth">
        <div class="py-6">
            <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
                <!-- Header -->
                <div class="mb-8">
                    <div class="flex items-center mb-4">
                        <Link :href="route('eventos.index')" class="text-gray-600 hover:text-gray-900 mr-4">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                        </Link>
                        <div>
                            <h1 class="text-3xl font-bold text-gray-900">Editar Evento</h1>
                            <p class="text-gray-600 mt-2">Modifica la información del evento</p>
                        </div>
                    </div>
                </div>

                <!-- Formulario -->
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <form @submit.prevent="submit">
                        <div class="space-y-6">
                            <!-- Título -->
                            <div>
                                <label for="titulo" class="block text-sm font-medium text-gray-700 mb-2">
                                    Título del Evento <span class="text-red-500">*</span>
                                </label>
                                <input
                                    v-model="form.titulo"
                                    type="text"
                                    id="titulo"
                                    required
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                />
                                <div v-if="form.errors.titulo" class="text-red-600 text-sm mt-1">{{ form.errors.titulo }}</div>
                            </div>

                            <!-- Descripción -->
                            <div>
                                <label for="descripcion" class="block text-sm font-medium text-gray-700 mb-2">
                                    Descripción <span class="text-red-500">*</span>
                                </label>
                                <textarea
                                    v-model="form.descripcion"
                                    id="descripcion"
                                    required
                                    rows="5"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                ></textarea>
                                <div v-if="form.errors.descripcion" class="text-red-600 text-sm mt-1">{{ form.errors.descripcion }}</div>
                            </div>

                            <!-- Imagen Actual -->
                            <div v-if="evento.imagen && !imagePreview">
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Imagen Actual
                                </label>
                                <img :src="`/storage/${evento.imagen}`" alt="Imagen actual" class="max-w-xs rounded-lg shadow-sm">
                            </div>

                            <!-- Nueva Imagen -->
                            <div>
                                <label for="imagen" class="block text-sm font-medium text-gray-700 mb-2">
                                    {{ evento.imagen ? 'Cambiar Imagen' : 'Imagen del Evento' }}
                                </label>
                                <input
                                    type="file"
                                    id="imagen"
                                    accept="image/*"
                                    @change="handleImageChange"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                />
                                <p class="text-sm text-gray-500 mt-1">Formatos: JPG, PNG o WEBP. Máximo 5 MB.</p>
                                <div v-if="form.errors.imagen" class="text-red-600 text-sm mt-1">{{ form.errors.imagen }}</div>

                                <!-- Preview de la nueva imagen -->
                                <div v-if="imagePreview" class="mt-4">
                                    <img :src="imagePreview" alt="Preview" class="max-w-xs rounded-lg shadow-sm">
                                </div>
                            </div>

                            <!-- Fechas -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label for="fecha_inicio" class="block text-sm font-medium text-gray-700 mb-2">
                                        Fecha y Hora de Inicio <span class="text-red-500">*</span>
                                    </label>
                                    <input
                                        v-model="form.fecha_inicio"
                                        type="datetime-local"
                                        id="fecha_inicio"
                                        :min="minFechaInicio"
                                        required
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                    />
                                    <p class="mt-1 text-xs text-gray-500">Si cambias el horario, elige una hora igual o posterior a la actual ({{ zonaHoraria }}).</p>
                                    <div v-if="form.errors.fecha_inicio" class="text-red-600 text-sm mt-1">{{ form.errors.fecha_inicio }}</div>
                                </div>

                                <div>
                                    <label for="fecha_fin" class="block text-sm font-medium text-gray-700 mb-2">
                                        Fecha y Hora de Fin
                                    </label>
                                    <input
                                        v-model="form.fecha_fin"
                                        type="datetime-local"
                                        id="fecha_fin"
                                        :min="minFechaFin"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                    />
                                    <div v-if="form.errors.fecha_fin" class="text-red-600 text-sm mt-1">{{ form.errors.fecha_fin }}</div>
                                </div>
                            </div>

                            <!-- Ubicación -->
                            <div>
                                <label for="ubicacion" class="block text-sm font-medium text-gray-700 mb-2">
                                    Ubicación
                                </label>
                                <input
                                    v-model="form.ubicacion"
                                    type="text"
                                    id="ubicacion"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                />
                                <div v-if="form.errors.ubicacion" class="text-red-600 text-sm mt-1">{{ form.errors.ubicacion }}</div>
                            </div>

                            <!-- Cupo Máximo -->
                            <div>
                                <label for="cupo_maximo" class="block text-sm font-medium text-gray-700 mb-2">
                                    Cupo Máximo
                                </label>
                                <input
                                    v-model.number="form.cupo_maximo"
                                    type="number"
                                    id="cupo_maximo"
                                    min="1"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                />
                                <p class="text-sm text-gray-500 mt-1">Deja vacío si no hay límite de participantes</p>
                                <div v-if="form.errors.cupo_maximo" class="text-red-600 text-sm mt-1">{{ form.errors.cupo_maximo }}</div>
                            </div>
                        </div>

                        <SelectorFacultadesEvento
                            v-model:alcance="form.alcance_facultades"
                            v-model:permitidas="form.facultades_permitidas"
                            :facultades="facultades"
                            :errores="form.errors"
                        />

                        <ConfiguracionModalidadesEvento
                            v-model="form.modalidades_participacion"
                            :modalidades="modalidades"
                            :errores="form.errors"
                        />

                        <!-- Nota con la que se aprueba el proyecto en este evento -->
                        <div class="mt-6 rounded-xl border border-indigo-100 bg-indigo-50/40 p-4 sm:p-6">
                            <label for="nota-aprobatoria" class="block text-sm font-semibold text-gray-900">Nota mínima para aprobar</label>
                            <p class="mt-0.5 text-xs text-gray-600">Sobre 100. El proyecto aprueba si su nota final es igual o mayor.</p>
                            <div class="mt-2 flex items-center gap-2">
                                <input id="nota-aprobatoria" v-model.number="form.nota_aprobatoria" type="number" min="1" max="100" step="0.01" required class="w-28 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                                <span class="text-sm text-gray-600">/ 100</span>
                            </div>
                            <div v-if="form.errors.nota_aprobatoria" class="mt-1 text-sm text-red-600">{{ form.errors.nota_aprobatoria }}</div>
                        </div>

                        <section aria-labelledby="rubrica-evento" class="mt-6 space-y-4 rounded-xl border border-indigo-100 bg-indigo-50/40 p-4 sm:p-6">
                            <div>
                                <h2 id="rubrica-evento" class="text-lg font-semibold text-gray-900">Rúbrica de evaluación</h2>
                                <p v-if="rubricaEvento?.modalidad" class="mt-1 text-sm text-gray-600">Modalidad · {{ rubricaEvento.modalidad }}</p>
                                <InputError class="mt-1" :message="form.errors.rubrica || form.errors['rubrica.id']" />
                            </div>
                            <CamposRubricaEvento v-if="form.rubrica" v-model="form.rubrica" :errores="form.errors"
                                :bloquear-criterios="rubricaEvento.evaluaciones_exists" :exigir-contenido="false" />
                            <p v-else class="text-sm text-gray-600">Este evento no tiene una rúbrica propia vinculada.</p>
                        </section>

                        <!-- Botones -->
                        <div class="mt-8 flex justify-end space-x-3">
                            <Link
                                :href="route('eventos.index')"
                                class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-6 py-2 rounded-md font-medium transition-colors duration-200"
                            >
                                Cancelar
                            </Link>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-md font-medium transition-colors duration-200 disabled:opacity-50"
                            >
                                {{ form.processing ? 'Guardando...' : 'Guardar Cambios' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useHoraProgramacion } from '@/utils/fechas';
import AppLayout from '@/Layouts/AppLayout.vue';
import CamposRubricaEvento from '@/Components/CamposRubricaEvento.vue';
import InputError from '@/Components/InputError.vue';
import SelectorFacultadesEvento from '@/Components/SelectorFacultadesEvento.vue';
import ConfiguracionModalidadesEvento from '@/Components/ConfiguracionModalidadesEvento.vue';

const props = defineProps({
    evento: Object,
    auth: Object,
    facultades: Array,
    modalidades: Array,
    fechaInicioLocal: String,
    fechaFinLocal: String,
    zonaHoraria: { type: String, required: true },
    rubricaEvento: { type: Object, default: null },
});

const rubricaOriginal = props.rubricaEvento ? {
    id: props.rubricaEvento.id,
    nombre: props.rubricaEvento.nombre,
    descripcion: props.rubricaEvento.descripcion ?? '',
    criterios: props.rubricaEvento.criterios.map(({ criterio, peso, puntaje_maximo }) => ({
        criterio,
        peso: Number(peso),
        puntaje_maximo: Number(puntaje_maximo),
    })),
} : null;

const form = useForm({
    titulo: props.evento.titulo || '',
    descripcion: props.evento.descripcion || '',
    imagen: null,
    modalidades_participacion: props.evento.opciones_participacion.map(({ modalidad, precio, enlace_pago }) => ({
        modalidad,
        precio: precio ?? '',
        enlace_pago: enlace_pago ?? '',
    })),
    fecha_inicio: props.fechaInicioLocal ?? '',
    fecha_fin: props.fechaFinLocal ?? '',
    ubicacion: props.evento.ubicacion || '',
    cupo_maximo: props.evento.cupo_maximo || '',
    alcance_facultades: props.evento.facultades_permitidas ? 'seleccionadas' : 'todas',
    facultades_permitidas: props.evento.facultades_permitidas ?? [],
    nota_aprobatoria: props.evento.nota_aprobatoria ?? 60,
    rubrica: rubricaOriginal ? { ...rubricaOriginal, criterios: rubricaOriginal.criterios.map((criterio) => ({ ...criterio })) } : null,
});

const horaActual = useHoraProgramacion(props.zonaHoraria);
const minFechaInicio = computed(() => form.fecha_inicio === props.fechaInicioLocal && form.fecha_inicio < horaActual.value
    ? undefined
    : horaActual.value);
const minFechaFin = computed(() => form.fecha_fin === (props.fechaFinLocal ?? '') || form.fecha_inicio > horaActual.value
    ? form.fecha_inicio
    : horaActual.value);

const imagePreview = ref(null);

const handleImageChange = (event) => {
    const file = event.target.files[0];
    if (file) {
        form.imagen = file;
        const reader = new FileReader();
        reader.onload = (e) => {
            imagePreview.value = e.target.result;
        };
        reader.readAsDataURL(file);
    }
};

const submit = () => {
    if (form.modalidades_participacion.length === 0) {
        form.setError('modalidades_participacion', 'Selecciona al menos una modalidad de participación.');
        return;
    }

    form.transform((data) => {
        const datos = { ...data, _method: 'PUT' };

        // Si no se eligió una imagen nueva, no se envía el campo: al mandarlo
        // vacío el servidor sobrescribiría la imagen actual del evento.
        if (!(datos.imagen instanceof File)) {
            delete datos.imagen;
        }

        if (datos.rubrica) {
            const { criterios, ...cabecera } = datos.rubrica;
            const cambiaronCriterios = !props.rubricaEvento.evaluaciones_exists
                && JSON.stringify(criterios) !== JSON.stringify(rubricaOriginal.criterios);
            const cambioCabecera = cabecera.nombre !== rubricaOriginal.nombre || cabecera.descripcion !== rubricaOriginal.descripcion;

            if (cambiaronCriterios) {
                datos.rubrica = { ...cabecera, criterios };
            } else if (cambioCabecera) {
                datos.rubrica = cabecera;
            } else {
                delete datos.rubrica;
            }
        } else {
            delete datos.rubrica;
        }

        return datos;
    }).post(route('eventos.update', props.evento.id), {
        forceFormData: true,
        preserveScroll: true,
    });
};
</script>



