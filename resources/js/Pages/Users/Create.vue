<template>
    <Head title="Crear Usuario" />

    <AppLayout :auth="auth">
        <div class="py-6">
            <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
                <!-- Header -->
                <div class="mb-6 flex items-center">
                    <Link :href="route('users.index')" class="text-gray-600 hover:text-gray-900 mr-4">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                    </Link>
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">Crear Nuevo Usuario</h1>
                        <p class="text-sm text-gray-600">Complete el formulario para registrar un nuevo usuario</p>
                    </div>
                </div>

                <!-- Formulario -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                    <form @submit.prevent="submit">
                        <div class="space-y-6">
                            <!-- Nombre -->
                            <div>
                                <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                                    Nombre Completo <span class="text-red-500">*</span>
                                </label>
                                <input
                                    v-model="form.name"
                                    type="text"
                                    id="name"
                                    required
                                    maxlength="255"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="Ej: Juan Pérez"
                                />
                                <div v-if="form.errors.name" class="text-red-600 text-sm mt-1">{{ form.errors.name }}</div>
                            </div>

                            <!-- Email -->
                            <div>
                                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                                    Correo Electrónico <span class="text-red-500">*</span>
                                </label>
                                <input
                                    v-model="form.email"
                                    type="email"
                                    id="email"
                                    required
                                    maxlength="255"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    :placeholder="`juan.perez${dominio}`"
                                    aria-describedby="ayuda-correo"
                                />
                                <p id="ayuda-correo" class="mt-1 text-xs text-gray-600">
                                    Debe ser un correo {{ dominio }}. Allí se enviará el enlace de confirmación.
                                </p>
                                <div v-if="form.errors.email" class="text-red-600 text-sm mt-1">{{ form.errors.email }}</div>
                            </div>

                            <div>
                                <label for="role" class="block text-sm font-medium text-gray-700 mb-2">
                                    Rol <span class="text-red-500">*</span>
                                </label>
                                <select
                                    v-model="form.role"
                                    id="role"
                                    required
                                    class="w-full rounded-md border border-gray-300 py-2 pl-3 pr-10 focus:outline-none focus:ring-2 focus:ring-blue-500"
                                >
                                    <option value="">Seleccione un rol</option>
                                    <option v-for="role in roles" :key="role.id" :value="role.name">{{ role.name }}</option>
                                </select>
                                <div v-if="form.errors.role" class="text-red-600 text-sm mt-1">{{ form.errors.role }}</div>
                            </div>

                            <fieldset class="rounded-lg border border-gray-200 p-4">
                                <legend class="px-2 text-sm font-medium text-gray-700">Datos académicos</legend>
                                <SelectorFacultadPrograma
                                    v-model:facultad="form.facultad"
                                    v-model:programa="form.programa"
                                    :facultades="facultades"
                                    :errores="form.errors"
                                    :obligatorio="facultadObligatoria"
                                    :programa-obligatorio="carreraObligatoria"
                                    etiqueta-programa="Carrera"
                                    texto-facultad="Selecciona una facultad"
                                    texto-programa="Selecciona una carrera"
                                    clase-select="mt-2 block w-full rounded-md border-gray-300 py-2 pl-3 pr-10 text-sm focus:border-blue-500 focus:ring-blue-500 disabled:bg-gray-50 disabled:text-gray-500"
                                />
                            </fieldset>

                            <!-- Contraseña -->
                            <div>
                                <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                                    Contraseña <span class="text-red-500">*</span>
                                </label>
                                <input
                                    v-model="form.password"
                                    type="password"
                                    id="password"
                                    required
                                    minlength="8"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="Mínimo 8 caracteres"
                                />
                                <p class="text-xs text-gray-500 mt-1">La contraseña debe tener al menos 8 caracteres</p>
                                <div v-if="form.errors.password" class="text-red-600 text-sm mt-1">{{ form.errors.password }}</div>
                            </div>

                            <!-- Confirmar Contraseña -->
                            <div>
                                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                                    Confirmar Contraseña <span class="text-red-500">*</span>
                                </label>
                                <input
                                    v-model="form.password_confirmation"
                                    type="password"
                                    id="password_confirmation"
                                    required
                                    minlength="8"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="Confirme la contraseña"
                                />
                                <div v-if="form.errors.password_confirmation" class="text-red-600 text-sm mt-1">{{ form.errors.password_confirmation }}</div>
                            </div>

                        </div>

                        <!-- Botones -->
                        <div class="mt-8 flex flex-col gap-3 text-center sm:flex-row sm:justify-end">
                            <Link
                                :href="route('users.index')"
                                class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-md font-medium transition-colors duration-200"
                            >
                                Cancelar
                            </Link>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-md font-medium transition-colors duration-200 disabled:opacity-50"
                            >
                                {{ form.processing ? 'Creando...' : 'Crear Usuario' }}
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
import { computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SelectorFacultadPrograma from '@/Components/SelectorFacultadPrograma.vue';

const props = defineProps({
    roles: Array,
    facultades: { type: Object, default: () => ({}) },
    rolesConFacultad: { type: Array, required: true },
    rolesConCarrera: { type: Array, required: true },
    dominio: { type: String, required: true },
    auth: Object,
});

const form = useForm({
    name: '',
    email: '',
    facultad: '',
    programa: '',
    password: '',
    password_confirmation: '',
    role: '',
});

const facultadObligatoria = computed(() => props.rolesConFacultad.includes(form.role));
const carreraObligatoria = computed(() =>
    props.rolesConCarrera.includes(form.role) || (!!form.role && !facultadObligatoria.value && !!form.facultad),
);

const submit = () => {
    form.post(route('users.store'));
};
</script>
