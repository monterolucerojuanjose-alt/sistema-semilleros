<template>
    <Head title="Gestión de Usuarios" />

    <AppLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    Gestión de Usuarios
                </h2>
                <Link
                    :href="route('users.create')"
                    class="bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 shadow-md hover:shadow-lg flex items-center"
                >
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Crear Usuario
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

                <!-- Mensajes de éxito/error -->
                <div v-if="$page.props.flash?.success" class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative">
                    {{ $page.props.flash.success }}
                </div>
                <div v-if="$page.props.flash?.error" class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative">
                    {{ $page.props.flash.error }}
                </div>

                <!-- Estadísticas por Rol -->
                <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
                    <div v-for="(count, roleName) in roleStats" :key="roleName" class="tarjeta-interactiva animar-entrada rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs font-medium text-gray-600 uppercase tracking-wide">{{ roleName }}</p>
                                <p class="text-2xl font-bold text-gray-900 mt-1">{{ count }}</p>
                            </div>
                            <div :class="getRoleIconClass(roleName)" class="w-10 h-10 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="mb-6 space-y-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="min-w-0 flex-1 basis-56">
                            <label for="buscar-usuario" class="mb-2 block text-sm font-medium text-gray-700">Buscar usuarios</label>
                            <input
                                id="buscar-usuario"
                                v-model="search"
                                type="search"
                                placeholder="Nombre, correo o carrera"
                                class="w-full rounded-md border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                        <button
                            type="button"
                            @click="clearFilters"
                            class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Limpiar filtros
                        </button>
                    </div>
                    <div class="grid gap-4 border-t border-gray-100 pt-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,2fr)_minmax(0,2fr)]">
                        <div class="min-w-0">
                            <label for="filtro-rol" class="mb-2 block text-sm font-medium text-gray-700">Rol</label>
                            <select id="filtro-rol" v-model="selectedRole" :class="claseFiltro">
                                <option value="">Todos</option>
                                <option v-for="role in roles" :key="role.id" :value="role.name">{{ role.name }}</option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label for="filtro-estado" class="mb-2 block text-sm font-medium text-gray-700">Estado</label>
                            <select id="filtro-estado" v-model="selectedEstado" :class="claseFiltro">
                                <option value="">Todos</option>
                                <option value="pendiente">Pendiente</option>
                                <option value="activo">Activo</option>
                                <option value="inactivo">Inactivo</option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label for="filtro-facultad" class="mb-2 block text-sm font-medium text-gray-700">Facultad</label>
                            <select id="filtro-facultad" v-model="selectedFacultad" :title="selectedFacultad" :class="claseFiltro">
                                <option value="">Todas</option>
                                <option v-for="f in Object.keys(facultades ?? {})" :key="f" :value="f">{{ f }}</option>
                            </select>
                        </div>
                        <div class="min-w-0">
                            <label for="filtro-carrera" class="mb-2 block text-sm font-medium text-gray-700">Carrera</label>
                            <select id="filtro-carrera" v-model="selectedPrograma" :title="selectedPrograma" :class="claseFiltro">
                                <option value="">Todas</option>
                                <template v-if="selectedFacultad">
                                    <option v-for="p in (facultades?.[selectedFacultad] ?? [])" :key="p" :value="p">{{ p }}</option>
                                </template>
                                <template v-else>
                                    <optgroup v-for="(programas, f) in (facultades ?? {})" :key="f" :label="f">
                                        <option v-for="p in programas" :key="p" :value="p">{{ p }}</option>
                                    </optgroup>
                                </template>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Tabla de Usuarios -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="overflow-x-auto">
                        <table role="table" class="block w-full divide-y divide-gray-200 lg:table lg:min-w-[48rem]">
                                <thead role="rowgroup" class="sr-only bg-gray-50 lg:not-sr-only">
                                    <tr>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Usuario
                                    </th>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Correo electrónico
                                    </th>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Facultad / Carrera
                                    </th>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Rol
                                    </th>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Estado
                                    </th>
                                    <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Fecha Registro
                                    </th>
                                    <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Acciones
                                    </th>
                                    </tr>
                                </thead>
                                <tbody role="rowgroup" class="block divide-y divide-gray-200 bg-white lg:table-row-group">
                                <tr
                                    v-for="user in users.data"
                                    :key="user.id"
                                    role="row"
                                    class="grid grid-cols-[minmax(0,1fr)_max-content] items-center gap-3 p-4 hover:bg-gray-50 lg:table-row"
                                >
                                    <td role="cell" class="col-span-2 block min-w-0 lg:table-cell lg:px-3 lg:py-4">
                                        <div class="flex items-center">
                                            <Avatar :usuario="user" tamano="h-9 w-9" class="shrink-0" />
                                            <div class="ml-3 min-w-0 [overflow-wrap:anywhere]">
                                                <div class="text-sm font-medium text-gray-900">{{ user.name }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td role="cell" class="col-span-2 block min-w-0 lg:table-cell lg:px-3 lg:py-4">
                                        <div class="text-sm text-gray-900 [overflow-wrap:anywhere]">{{ user.email }}</div>
                                        </td>
                                    <td role="cell" class="col-span-2 block min-w-0 lg:table-cell lg:px-3 lg:py-4">
                                        <div v-if="user.programa" class="text-sm font-medium text-gray-900">{{ user.programa }}</div>
                                        <div v-if="user.facultad" class="text-xs text-gray-500 max-w-[14rem]">{{ user.facultad }}</div>
                                        <span v-if="!user.facultad && !user.programa" class="text-xs text-gray-400">—</span>
                                    </td>
                                        <td role="cell" class="block min-w-0 lg:table-cell lg:px-3 lg:py-4">
                                            <span
                                            v-if="user.roles && user.roles.length > 0"
                                            :class="getRoleBadgeClass(user.roles[0].name)"
                                            class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full"
                                            >
                                            {{ user.roles[0].name }}
                                        </span>
                                        <span v-else class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-gray-100 text-gray-800">
                                            Sin rol
                                            </span>
                                        </td>
                                    <td role="cell" class="block justify-self-end whitespace-nowrap lg:table-cell lg:px-3 lg:py-4">
                                        <span
                                            v-if="!user.email_verified_at"
                                            class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold leading-5 text-amber-800"
                                            title="Correo pendiente de verificar"
                                        >
                                            Pendiente
                                        </span>
                                        <button
                                            v-else
                                            @click="toggleEstado(user)"
                                            :class="getEstadoBadgeClass(user.estado)"
                                            class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-3 text-xs font-semibold leading-5 hover:opacity-80 lg:min-h-0 lg:px-2 lg:py-1"
                                            :aria-label="`${user.estado === 'activo' ? 'Desactivar' : 'Activar'} cuenta de ${user.name}`"
                                        >
                                            {{ user.estado === 'activo' ? 'Activo' : 'Inactivo' }}
                                        </button>
                                    </td>
                                    <td role="cell" class="block min-w-0 text-sm text-gray-500 lg:table-cell lg:whitespace-nowrap lg:px-3 lg:py-4">
                                        {{ formatDate(user.created_at) }}
                                    </td>
                                    <td role="cell" class="block whitespace-nowrap text-right text-sm font-medium lg:table-cell lg:px-3 lg:py-4">
                                        <div class="flex items-center justify-end gap-1">
                                            <Link
                                                :href="route('users.edit', user.id)"
                                                :aria-label="`Editar a ${user.name}`"
                                                class="grid size-11 place-items-center rounded-md text-blue-600 hover:bg-blue-50 lg:size-8"
                                            >
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </Link>
                                            <button
                                                @click="showResetPasswordModal(user)"
                                                :aria-label="`Cambiar contraseña de ${user.name}`"
                                                class="grid size-11 place-items-center rounded-md text-amber-700 hover:bg-amber-50 lg:size-8"
                                            >
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                                </svg>
                                            </button>
                                            <button
                                                @click="deleteUser(user)"
                                                :aria-label="`Eliminar a ${user.name}`"
                                                class="grid size-11 place-items-center rounded-md text-red-600 hover:bg-red-50 lg:size-8"
                                            >
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Paginación -->
                    <div v-if="users.links && users.links.length > 3" class="px-6 py-4 border-t border-gray-200 bg-gray-50">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="text-sm text-gray-700">
                                Mostrando <span class="font-medium">{{ users.from }}</span> a <span class="font-medium">{{ users.to }}</span> de <span class="font-medium">{{ users.total }}</span> usuarios
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <template v-for="(link, index) in users.links" :key="index">
                                    <Link
                                        v-if="link.url"
                                        :href="link.url"
                                        v-html="link.label"
                                        :class="[
                                            'px-3 py-2 text-sm rounded-md',
                                            link.active
                                                ? 'bg-blue-600 text-white'
                                                : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-300'
                                        ]"
                                    />
                                    <span
                                        v-else
                                        v-html="link.label"
                                        class="px-3 py-2 text-sm rounded-md bg-gray-100 text-gray-400 border border-gray-200 cursor-not-allowed"
                                    />
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <Modal
            :show="showPasswordModal"
            :closeable="!passwordForm.processing"
            max-width="md"
            aria-labelledby="cambiar-contrasena-titulo"
            @close="closePasswordModal"
        >
            <form class="p-5 sm:p-6" @submit.prevent="resetPassword">
                <h2 id="cambiar-contrasena-titulo" class="text-lg font-semibold text-gray-900">Cambiar contraseña</h2>
                <p class="mt-1 text-sm text-gray-600 [overflow-wrap:anywhere]">
                    Cuenta de <strong>{{ selectedUser?.name }}</strong> ({{ selectedUser?.email }})
                </p>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="nueva-contrasena" class="block text-sm font-medium text-gray-700">Nueva contraseña</label>
                        <input
                            id="nueva-contrasena"
                            v-model="passwordForm.password"
                            type="password"
                            autocomplete="new-password"
                            required
                            minlength="8"
                            autofocus
                            class="mt-1 w-full rounded-md border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <InputError class="mt-1" :message="passwordForm.errors.password" />
                    </div>
                    <div>
                        <label for="confirmar-contrasena" class="block text-sm font-medium text-gray-700">Confirmar contraseña</label>
                        <input
                            id="confirmar-contrasena"
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            required
                            minlength="8"
                            :aria-describedby="passwordForm.errors.password_confirmation ? 'error-confirmar-contrasena' : undefined"
                            class="mt-1 w-full rounded-md border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <InputError id="error-confirmar-contrasena" class="mt-1" :message="passwordForm.errors.password_confirmation" />
                    </div>
                </div>

                <div class="mt-5 flex flex-col gap-2 border-t border-gray-100 pt-4 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        :disabled="passwordForm.processing"
                        class="min-h-11 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50"
                        @click="closePasswordModal"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="passwordForm.processing"
                        class="min-h-11 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                    >
                        {{ passwordForm.processing ? 'Guardando…' : 'Cambiar contraseña' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>

<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Avatar from '@/Components/Avatar.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import { confirmarAccion } from '@/utils/confirmacion';

const props = defineProps({
    users: Object,
    roles: Array,
    roleStats: Object,
    filters: Object,
    facultades: Object,
});

const claseFiltro = 'w-full truncate rounded-md border-gray-300 py-2 pl-3 pr-10 text-sm focus:border-blue-500 focus:ring-blue-500';

const search = ref(props.filters?.search || '');
const selectedRole = ref(props.filters?.role || '');
const selectedEstado = ref(props.filters?.estado || '');
const selectedFacultad = ref(props.filters?.facultad || '');
const selectedPrograma = ref(props.filters?.programa || '');

// Si cambia la facultad y la carrera elegida no le pertenece, se limpia.
watch(selectedFacultad, (f) => {
    if (f && selectedPrograma.value && !(props.facultades?.[f] ?? []).includes(selectedPrograma.value)) {
        selectedPrograma.value = '';
    }
});

const showPasswordModal = ref(false);
const selectedUser = ref(null);

const passwordForm = useForm({
    password: '',
    password_confirmation: '',
});

// Watch para aplicar filtros
let searchTimeout;
watch([search, selectedRole, selectedEstado, selectedFacultad, selectedPrograma], () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        router.get(route('users.index'), {
            search: search.value,
            role: selectedRole.value,
            estado: selectedEstado.value,
            facultad: selectedFacultad.value,
            programa: selectedPrograma.value,
        }, {
            preserveState: true,
            preserveScroll: true,
        });
    }, 500);
});

const clearFilters = () => {
    search.value = '';
    selectedRole.value = '';
    selectedEstado.value = '';
    selectedFacultad.value = '';
    selectedPrograma.value = '';
};

const getInitials = (name) => {
    return name
        .split(' ')
        .map(word => word[0])
        .join('')
        .toUpperCase()
        .substring(0, 2);
};

const getRoleBadgeClass = (roleName) => {
    const classes = {
        'Administrador': 'bg-purple-100 text-purple-800',
        'Coordinador': 'bg-blue-100 text-blue-800',
        'Docente/Tutor': 'bg-green-100 text-green-800',
        'Estudiante': 'bg-yellow-100 text-yellow-800',
        'Jurado': 'bg-red-100 text-red-800',
    };
    return classes[roleName] || 'bg-gray-100 text-gray-800';
};

const getRoleIconClass = (roleName) => {
    const classes = {
        'Administrador': 'bg-purple-100 text-purple-600',
        'Coordinador': 'bg-blue-100 text-blue-600',
        'Docente/Tutor': 'bg-green-100 text-green-600',
        'Estudiante': 'bg-yellow-100 text-yellow-600',
        'Jurado': 'bg-red-100 text-red-600',
    };
    return classes[roleName] || 'bg-gray-100 text-gray-600';
};

const getEstadoBadgeClass = (estado) => {
    return estado === 'activo'
        ? 'bg-green-100 text-green-800'
        : 'bg-red-100 text-red-800';
};

const formatDate = (date) => {
    return new Date(date).toLocaleDateString('es-ES', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
};

const toggleEstado = async (user) => {
    const desactivar = user.estado === 'activo';
    const accion = desactivar ? 'Desactivar cuenta' : 'Activar cuenta';
    if (await confirmarAccion({
        titulo: accion,
        mensaje: `¿Quieres ${desactivar ? 'desactivar' : 'activar'} la cuenta de ${user.name} (${user.email})?`,
        accion,
        peligrosa: desactivar,
    })) {
        router.post(route('users.toggle-estado', user.id), {}, {
            preserveScroll: true,
        });
    }
};

const showResetPasswordModal = (user) => {
    selectedUser.value = user;
    showPasswordModal.value = true;
    passwordForm.reset();
};

const closePasswordModal = () => {
    showPasswordModal.value = false;
    selectedUser.value = null;
    passwordForm.reset();
    passwordForm.clearErrors();
};

const resetPassword = () => {
    passwordForm.clearErrors();
    if (passwordForm.password !== passwordForm.password_confirmation) {
        passwordForm.setError('password_confirmation', 'Las contraseñas no coinciden.');
        return;
    }

    passwordForm.post(route('users.reset-password', selectedUser.value.id), {
        onSuccess: () => {
            closePasswordModal();
        },
        preserveScroll: true,
    });
};

const deleteUser = async (user) => {
    if (await confirmarAccion({
        titulo: 'Eliminar usuario',
        mensaje: `Se eliminará la cuenta de ${user.name} (${user.email}). Esta acción no se puede deshacer.`,
        accion: 'Eliminar usuario',
        peligrosa: true,
    })) {
        router.delete(route('users.destroy', user.id), {
            preserveScroll: true,
        });
    }
};
</script>
