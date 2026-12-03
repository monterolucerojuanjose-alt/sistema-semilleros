<script setup>
/**
 * Formulario de semillero compartido por Crear y Editar (corrección 2).
 *
 * Diseño en pasos numerados (información, facultad y programa, tutor,
 * estudiantes) con un panel de resumen fijo a la derecha que muestra lo que
 * se va a guardar y los botones. Así Crear y Editar se ven y funcionan igual.
 *
 * Recibe el objeto `form` de useForm() y emite `guardar`.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import SelectorFacultadPrograma from '@/Components/SelectorFacultadPrograma.vue';
import SelectorTutor from '@/Components/SelectorTutor.vue';
import { useDocentesActivos } from '@/utils/docentes';
import SelectorEstudiantes from '@/Components/SelectorEstudiantes.vue';

const docentesActivos = useDocentesActivos();

const props = defineProps({
    form: { type: Object, required: true },
    tutores: { type: Array, default: () => [] },
    estudiantes: { type: Array, default: () => [] },
    facultades: { type: Object, default: () => ({}) },
    facultadFija: { type: String, default: null },
    programaFijo: { type: String, default: null },
    mostrarEstado: { type: Boolean, default: false },
    gestionarEstudiantes: { type: Boolean, default: true },
    textoBoton: { type: String, default: 'Guardar' },
    textoProcesando: { type: String, default: 'Guardando…' },
});

const emit = defineEmits(['guardar']);

const tutor = computed(() => props.tutores.find((t) => t.id === Number(props.form.tutor_id)) ?? null);

const campo = 'mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500';
const etiqueta = 'block text-sm font-medium text-gray-700';

// Pasos completos, para marcar el número en verde.
const listo = computed(() => ({
    info: !!(props.form.nombre && props.form.linea_tematica && props.form.descripcion),
    facultad: !!(props.form.facultad && props.form.programa),
    tutor: !!props.form.tutor_id,
    estudiantes: (props.form.estudiantes ?? []).length > 0,
}));

// El coordinador responsable es obligatorio; los estudiantes se agregan después.
const faltantes = computed(() => [
    !listo.value.tutor && 'el coordinador responsable',
].filter(Boolean));
</script>

<template>
    <form @submit.prevent="emit('guardar')" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <!-- Columna principal -->
        <div class="space-y-6 lg:col-span-2">
            <!-- 1. Información general -->
            <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <header class="mb-5 flex items-center gap-3">
                    <span v-if="gestionarEstudiantes" class="flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold"
                          :class="listo.info ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700'">1</span>
                    <div>
                        <h2 class="text-base font-semibold text-gray-900">Información general</h2>
                        <p class="text-xs text-gray-500">Cómo se llama el semillero y de qué trata.</p>
                    </div>
                </header>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="nombre" :class="etiqueta">Nombre del semillero <span class="text-red-500">*</span></label>
                        <input id="nombre" v-model="form.nombre" type="text" :class="campo" placeholder="Ej: Semillero de Inteligencia Artificial" required />
                        <InputError :message="form.errors.nombre" class="mt-1" />
                    </div>
                    <div class="md:col-span-2">
                        <label for="linea_tematica" :class="etiqueta">Línea temática <span class="text-red-500">*</span></label>
                        <input id="linea_tematica" v-model="form.linea_tematica" type="text" :class="campo" placeholder="Ej: Inteligencia Artificial y Machine Learning" required />
                        <InputError :message="form.errors.linea_tematica" class="mt-1" />
                    </div>
                    <div class="md:col-span-2">
                        <label for="descripcion" :class="etiqueta">Descripción <span class="text-red-500">*</span></label>
                        <textarea id="descripcion" v-model="form.descripcion" rows="4" :class="campo"
                                  placeholder="Objetivos, metodología y alcance del semillero…" required></textarea>
                        <InputError :message="form.errors.descripcion" class="mt-1" />
                    </div>
                </div>
            </section>

            <!-- 2. Facultad y programa -->
            <section v-if="gestionarEstudiantes" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <header class="mb-5 flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold"
                          :class="listo.facultad ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700'">2</span>
                    <div>
                        <h2 class="text-base font-semibold text-gray-900">Facultad y programa</h2>
                        <p class="text-xs text-gray-500">Define qué {{ docentesActivos ? 'docentes y estudiantes' : 'coordinadores y estudiantes' }} se pueden asignar.</p>
                    </div>
                </header>
                <SelectorFacultadPrograma
                    v-model:facultad="form.facultad"
                    v-model:programa="form.programa"
                    :facultades="facultades"
                    :errores="form.errors"
                    :facultad-fija="facultadFija"
                    :programa-fijo="programaFijo"
                    :programa-obligatorio="true"
                    texto-facultad="Selecciona la facultad"
                    texto-programa="Selecciona el programa"
                    :clase-select="campo"
                />
            </section>

            <!-- 3. Coordinador responsable (se guarda como tutor del semillero) -->
            <section v-if="gestionarEstudiantes" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <header class="mb-5 flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold"
                          :class="listo.tutor ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700'">3</span>
                    <div>
                        <h2 class="text-base font-semibold text-gray-900">Coordinador responsable <span class="text-red-500">*</span></h2>
                        <p class="text-xs text-gray-500">{{ docentesActivos ? 'Coordinadores y docentes' : 'Coordinadores' }} de {{ facultadFija ? 'tu programa académico' : 'la facultad seleccionada' }}.</p>
                    </div>
                </header>
                <SelectorTutor v-model="form.tutor_id" :tutores="tutores" :facultad="form.facultad" :error="form.errors.tutor_id" />
            </section>

            <!-- 4. Estudiantes -->
            <section v-if="gestionarEstudiantes" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                <header class="mb-5 flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold"
                          :class="listo.estudiantes ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700'">4</span>
                    <div>
                        <h2 class="text-base font-semibold text-gray-900">Estudiantes del semillero <span class="font-normal text-gray-400">(opcional)</span></h2>
                        <p class="text-xs text-gray-500">Puedes crear el semillero sin estudiantes y agregarlos después desde su ficha. Los que marques quedan inscritos al guardar. Cada estudiante pertenece a un solo semillero, así que solo aparecen los que aún no están en otro.</p>
                    </div>
                </header>
                <SelectorEstudiantes
                    :restringir-programa="Boolean(facultadFija)"
                    v-model="form.estudiantes"
                    v-model:otras-facultades="form.permitir_otras_facultades"
                    :estudiantes="estudiantes"
                    :facultad="form.facultad"
                    :programa="form.programa"
                    :error="form.errors.estudiantes"
                />
            </section>
        </div>

        <!-- Resumen y acciones -->
        <aside class="lg:col-span-1">
            <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm lg:sticky lg:top-6">
                <h2 class="text-base font-semibold text-gray-900">Resumen</h2>
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Nombre</dt>
                        <dd class="font-medium text-gray-900">{{ form.nombre || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Facultad · Programa</dt>
                        <dd class="font-medium text-gray-900">{{ form.facultad || '—' }}<template v-if="form.programa"> · {{ form.programa }}</template></dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Coordinador</dt>
                        <dd class="font-medium text-gray-900">{{ tutor?.name || '—' }}</dd>
                    </div>
                    <div v-if="gestionarEstudiantes">
                        <dt class="text-xs uppercase tracking-wide text-gray-500">Estudiantes</dt>
                        <dd class="font-medium text-gray-900">{{ (form.estudiantes ?? []).length }} inscrito(s) al guardar</dd>
                    </div>
                </dl>

                <div v-if="mostrarEstado">
                    <label for="estado" :class="etiqueta">Estado</label>
                    <select id="estado" v-model="form.estado" :class="campo">
                        <option value="activo">Activo</option>
                        <option value="inactivo">Inactivo</option>
                    </select>
                    <InputError :message="form.errors.estado" class="mt-1" />
                </div>

                <div class="flex flex-col gap-2 border-t border-gray-100 pt-4">
                    <button
                        type="submit"
                        :disabled="form.processing || faltantes.length > 0"
                        :title="faltantes.length ? `Falta elegir ${faltantes.join(' y ')}.` : undefined"
                        class="w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-50"
                    >
                        {{ form.processing ? textoProcesando : textoBoton }}
                    </button>
                    <Link :href="route('semilleros.index')" class="w-full rounded-lg px-4 py-2.5 text-center text-sm font-semibold text-gray-600 hover:bg-gray-100">
                        Cancelar
                    </Link>
                </div>
                <p v-if="faltantes.length" class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800" role="status">
                    Para guardar falta elegir {{ faltantes.join(' y ') }}.
                </p>
                <p v-if="Object.keys(form.errors).length" class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">
                    Revisa los campos marcados en rojo.
                </p>
            </div>
        </aside>
    </form>
</template>
