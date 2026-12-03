<script setup>
/**
 * Editar semillero (corrección 2): el formulario está en
 * Components/FormularioSemillero.vue, compartido con Crear.
 */
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import FormularioSemillero from '@/Components/FormularioSemillero.vue';

const props = defineProps({
    semillero: Object,
    tutores: Array,
    auth: Object,
    // Solo el administrador puede pasar el semillero a otra facultad.
    facultades: { type: Object, default: () => ({}) },
    facultadFija: { type: String, default: null },
    programaFijo: { type: String, default: null },
    // Inscripción de estudiantes (solo administrador y coordinador).
    puedeGestionarMiembros: { type: Boolean, default: false },
    estudiantes: { type: Array, default: () => [] },
    estudiantesInscritos: { type: Array, default: () => [] },
});

const form = useForm({
    nombre: props.semillero.nombre,
    descripcion: props.semillero.descripcion,
    linea_tematica: props.semillero.linea_tematica,
    facultad: props.semillero.facultad ?? '',
    programa: props.semillero.programa ?? '',
    tutor_id: props.semillero.tutor_id,
    estado: props.semillero.estado,
    // Marcados = inscritos. Desmarcar a alguien lo retira al guardar.
    estudiantes: [...props.estudiantesInscritos],
    permitir_otras_facultades: false,
});

const guardar = () => {
    form.transform((datos) => {
        if (props.puedeGestionarMiembros) return datos;
        const { nombre, descripcion, linea_tematica, estado } = datos;
        return { nombre, descripcion, linea_tematica, estado };
    }).put(route('semilleros.update', props.semillero.id), { preserveScroll: true });
};
</script>

<template>
    <Head title="Editar Semillero" />

    <AppLayout :auth="auth">
        <div class="py-8">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-600 text-white shadow-sm">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </span>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">Editar semillero</h1>
                            <p class="text-sm text-gray-500">{{ semillero.nombre }}</p>
                        </div>
                    </div>
                    <Link :href="route('semilleros.show', semillero.id)" class="text-sm font-medium text-gray-600 hover:text-gray-900">← Volver al semillero</Link>
                </div>

                <FormularioSemillero
                    :form="form"
                    :tutores="tutores"
                    :estudiantes="estudiantes"
                    :facultades="facultades"
                    :facultad-fija="facultadFija"
                    :programa-fijo="programaFijo"
                    :gestionar-estudiantes="puedeGestionarMiembros"
                    texto-boton="Guardar cambios"
                    texto-procesando="Guardando…"
                    @guardar="guardar"
                />
            </div>
        </div>
    </AppLayout>
</template>
