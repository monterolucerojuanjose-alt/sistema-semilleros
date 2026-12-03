<script setup>
/**
 * Crear semillero (corrección 2): el formulario está en
 * Components/FormularioSemillero.vue, compartido con Editar.
 */
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import FormularioSemillero from '@/Components/FormularioSemillero.vue';

const props = defineProps({
    tutores: Array,
    estudiantes: { type: Array, default: () => [] },
    auth: Object,
    // El coordinador tiene la facultad fija (la suya).
    facultades: { type: Object, default: () => ({}) },
    facultadFija: { type: String, default: null },
    programaFijo: { type: String, default: null },
});

const form = useForm({
    nombre: '',
    descripcion: '',
    linea_tematica: '',
    facultad: props.facultadFija ?? '',
    programa: props.programaFijo ?? '',
    tutor_id: '',
    // Los estudiantes se inscriben desde aquí (ya no hay cupo ni clave).
    estudiantes: [],
    permitir_otras_facultades: false,
});

// Solo se limpia si se guardó; con errores se conserva lo escrito.
const guardar = () => {
    form.post(route('semilleros.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
};
</script>

<template>
    <Head title="Crear Semillero" />

    <AppLayout :auth="auth">
        <div class="py-8">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-600 text-white shadow-sm">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                        </span>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">Crear semillero</h1>
                            <p class="text-sm text-gray-500">Completa los cuatro pasos. Los campos con * son obligatorios.</p>
                        </div>
                    </div>
                    <Link :href="route('semilleros.index')" class="text-sm font-medium text-gray-600 hover:text-gray-900">← Volver a semilleros</Link>
                </div>

                <FormularioSemillero
                    :form="form"
                    :tutores="tutores"
                    :estudiantes="estudiantes"
                    :facultades="facultades"
                    :facultad-fija="facultadFija"
                    :programa-fijo="programaFijo"
                    texto-boton="Crear semillero"
                    texto-procesando="Creando…"
                    @guardar="guardar"
                />
            </div>
        </div>
    </AppLayout>
</template>
