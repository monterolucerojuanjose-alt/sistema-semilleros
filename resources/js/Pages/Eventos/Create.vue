<template>
    <Head title="Crear Evento" />

    <AppLayout :auth="auth">
        <div class="py-6">
            <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
                <div class="mb-8">
                    <div class="mb-4 flex items-center">
                        <Link :href="route('eventos.index')" class="mr-4 text-gray-600 hover:text-gray-900">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                        </Link>
                        <div>
                            <h1 class="text-3xl font-bold text-gray-900">Crear Nuevo Evento</h1>
                            <p class="mt-2 text-gray-600">Completa la información del evento académico</p>
                        </div>
                    </div>
                </div>

                <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
                    <form @submit.prevent="submit">
                        <div class="space-y-6">
                            <div>
                                <label for="titulo" class="mb-2 block text-sm font-medium text-gray-700">
                                    Título del evento <span class="text-red-500">*</span>
                                </label>
                                <input
                                    id="titulo"
                                    v-model="form.titulo"
                                    type="text"
                                    required
                                    class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="Ej.: Congreso Nacional de Investigación 2025"
                                />
                                <div v-if="form.errors.titulo" class="mt-1 text-sm text-red-600">{{ form.errors.titulo }}</div>
                            </div>

                            <div>
                                <label for="descripcion" class="mb-2 block text-sm font-medium text-gray-700">
                                    Descripción <span class="text-red-500">*</span>
                                </label>
                                <textarea
                                    id="descripcion"
                                    v-model="form.descripcion"
                                    required
                                    rows="5"
                                    class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="Describe el evento, actividades, objetivos, etc."
                                />
                                <div v-if="form.errors.descripcion" class="mt-1 text-sm text-red-600">{{ form.errors.descripcion }}</div>
                            </div>

                            <div>
                                <label for="imagen" class="mb-2 block text-sm font-medium text-gray-700">
                                    Imagen del Evento
                                </label>
                                <input
                                    id="imagen"
                                    type="file"
                                    accept="image/*"
                                    @change="handleImageChange"
                                    class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                                />
                                <p class="mt-1 text-sm text-gray-500">Formatos: JPG, PNG o WEBP. Máximo 5 MB.</p>
                                <div v-if="form.errors.imagen" class="mt-1 text-sm text-red-600">{{ form.errors.imagen }}</div>

                                <div v-if="imagePreview" class="mt-4">
                                    <img :src="imagePreview" alt="Preview" class="max-w-xs rounded-lg shadow-sm">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                                <div>
                                    <label for="fecha_inicio" class="mb-2 block text-sm font-medium text-gray-700">
                                        Fecha y Hora de Inicio <span class="text-red-500">*</span>
                                    </label>
                                    <input
                                        id="fecha_inicio"
                                        v-model="form.fecha_inicio"
                                        type="datetime-local"
                                        :min="horaActual"
                                        required
                                        class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    />
                                    <p class="mt-1 text-xs text-gray-500">Desde la hora actual del sistema ({{ zonaHoraria }}).</p>
                                    <div v-if="form.errors.fecha_inicio" class="mt-1 text-sm text-red-600">{{ form.errors.fecha_inicio }}</div>
                                </div>

                                <div>
                                    <label for="fecha_fin" class="mb-2 block text-sm font-medium text-gray-700">
                                        Fecha y Hora de Fin
                                    </label>
                                    <input
                                        id="fecha_fin"
                                        v-model="form.fecha_fin"
                                        type="datetime-local"
                                        :min="form.fecha_inicio > horaActual ? form.fecha_inicio : horaActual"
                                        class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    />
                                    <div v-if="form.errors.fecha_fin" class="mt-1 text-sm text-red-600">{{ form.errors.fecha_fin }}</div>
                                </div>
                            </div>

                            <div>
                                <label for="ubicacion" class="mb-2 block text-sm font-medium text-gray-700">
                                    Ubicación
                                </label>
                                <input
                                    id="ubicacion"
                                    v-model="form.ubicacion"
                                    type="text"
                                    class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="Ej.: Auditorio Principal - Campus Central"
                                />
                                <div v-if="form.errors.ubicacion" class="mt-1 text-sm text-red-600">{{ form.errors.ubicacion }}</div>
                            </div>

                            <div>
                                <label for="cupo_maximo" class="mb-2 block text-sm font-medium text-gray-700">
                                    Cupo máximo
                                </label>
                                <input
                                    id="cupo_maximo"
                                    v-model.number="form.cupo_maximo"
                                    type="number"
                                    min="1"
                                    class="w-full rounded-md border border-gray-300 px-3 py-2 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="Deja en blanco para cupos ilimitados"
                                />
                                <p class="mt-1 text-sm text-gray-500">Déjalo vacío si no hay límite de participantes</p>
                                <div v-if="form.errors.cupo_maximo" class="mt-1 text-sm text-red-600">{{ form.errors.cupo_maximo }}</div>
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

                        <section aria-labelledby="rubrica-evento" class="mt-6 space-y-5 rounded-xl border border-indigo-100 bg-indigo-50/40 p-4 sm:p-6">
                            <div>
                                <h2 id="rubrica-evento" class="text-lg font-semibold text-gray-900">Rúbrica de evaluación</h2>
                                <p class="mt-1 text-sm text-gray-600">Se publicará en el detalle del evento y se asignará a todos sus evaluadores.</p>
                                <InputError :message="form.errors.rubrica" class="mt-2" />
                            </div>
                            <!-- Reutilizar una rúbrica de un evento anterior -->
                            <div v-if="rubricasReutilizables.length" class="rounded-lg border border-indigo-200 bg-white p-4">
                                <label for="reutilizar-rubrica" class="block text-sm font-semibold text-gray-900">Reutilizar una rúbrica anterior</label>
                                <p class="mt-0.5 text-xs text-gray-600">Copia el nombre, las instrucciones y los criterios. Puedes ajustarlos aquí; la rúbrica original no cambia.</p>
                                <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                                    <select id="reutilizar-rubrica" v-model="rubricaElegida" class="min-h-11 w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        <option value="">Crear una rúbrica nueva desde cero</option>
                                        <option v-for="r in rubricasReutilizables" :key="r.id" :value="r.id">
                                            {{ r.nombre }}{{ r.evento ? ` · ${r.evento}` : '' }} ({{ r.criterios.length }} criterios)
                                        </option>
                                    </select>
                                </div>
                                <p v-if="rubricaElegida" class="mt-2 text-xs font-medium text-emerald-700">Rúbrica copiada. Revisa los criterios abajo.</p>
                            </div>
                            <!-- Nota con la que se aprueba el proyecto en ESTE evento -->
                            <div class="rounded-lg border border-indigo-200 bg-white p-4">
                                <label for="nota-aprobatoria" class="block text-sm font-semibold text-gray-900">Nota mínima para aprobar <span class="text-red-500">*</span></label>
                                <p class="mt-0.5 text-xs text-gray-600">Sobre 100. El proyecto aprueba si su nota final es igual o mayor. Cada evento puede usar una distinta.</p>
                                <div class="mt-2 flex items-center gap-2">
                                    <input id="nota-aprobatoria" v-model.number="form.nota_aprobatoria" type="number" min="1" max="100" step="0.01" required class="min-h-11 w-28 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                                    <span class="text-sm text-gray-600">/ 100</span>
                                </div>
                                <InputError :message="form.errors.nota_aprobatoria" class="mt-1" />
                            </div>
                            <CamposRubricaEvento v-model="form.rubrica" :errores="form.errors" />
                        </section>

                        <div class="mt-8 flex justify-end space-x-3">
                            <Link
                                :href="route('eventos.index')"
                                class="rounded-md bg-gray-100 px-6 py-2 font-medium text-gray-700 transition-colors duration-200 hover:bg-gray-200"
                            >
                                Cancelar
                            </Link>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="rounded-md bg-green-600 px-6 py-2 font-medium text-white transition-colors duration-200 hover:bg-green-700 disabled:opacity-50"
                            >
                                {{ form.processing ? 'Creando...' : 'Crear Evento' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import SelectorFacultadesEvento from '@/Components/SelectorFacultadesEvento.vue';
import ConfiguracionModalidadesEvento from '@/Components/ConfiguracionModalidadesEvento.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import CamposRubricaEvento from '@/Components/CamposRubricaEvento.vue';
import { useHoraProgramacion } from '@/utils/fechas';

const props = defineProps({
    auth: Object,
    facultades: Array,
    modalidades: Array,
    zonaHoraria: { type: String, required: true },
    rubricasReutilizables: { type: Array, default: () => [] },
});

const horaActual = useHoraProgramacion(props.zonaHoraria);

const form = useForm({
    titulo: '',
    descripcion: '',
    imagen: null,
    modalidades_participacion: [],
    fecha_inicio: '',
    fecha_fin: '',
    ubicacion: '',
    cupo_maximo: '',
    alcance_facultades: 'todas',
    facultades_permitidas: [],
    nota_aprobatoria: 60,
    rubrica: {
        nombre: '',
        descripcion: '',
        criterios: [{ criterio: '', peso: 100, puntaje_maximo: 5 }],
    },
});

const rubricaElegida = ref('');
const rubricaVacia = () => ({ nombre: '', descripcion: '', criterios: [{ criterio: '', peso: 100, puntaje_maximo: 5 }] });
watch(rubricaElegida, (id) => {
    const origen = props.rubricasReutilizables.find((r) => r.id === id);
    form.rubrica = origen
        ? { nombre: origen.nombre, descripcion: origen.descripcion ?? '', criterios: origen.criterios.map((c) => ({ ...c })) }
        : rubricaVacia();
});

const imagePreview = ref(null);

const handleImageChange = (event) => {
    const file = event.target.files[0];
    if (!file) {
        return;
    }

    form.imagen = file;
    const reader = new FileReader();
    reader.onload = (e) => {
        imagePreview.value = e.target.result;
    };
    reader.readAsDataURL(file);
};

const submit = () => {
    form.post(route('eventos.store'), {
        forceFormData: true,
    });
};
</script>
