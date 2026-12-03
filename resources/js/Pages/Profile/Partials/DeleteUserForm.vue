<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    nextTick(() => passwordInput.value?.focus());
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="space-y-6">
        <header>
            <h2 class="text-lg font-medium text-gray-900">
                Eliminar cuenta
            </h2>

            <p class="mt-1 text-sm text-gray-600">
                Si eliminas tu cuenta, se borrarán de forma permanente tus datos asociados. Antes de continuar, conserva lo que necesites.
            </p>
        </header>

        <DangerButton @click="confirmUserDeletion">Eliminar mi cuenta</DangerButton>

        <Modal
            :show="confirmingUserDeletion"
            :closeable="!form.processing"
            aria-labelledby="eliminar-mi-cuenta-titulo"
            @close="closeModal"
        >
            <div class="p-6">
                <h2
                    id="eliminar-mi-cuenta-titulo"
                    class="text-lg font-medium text-gray-900"
                >
                    ¿Seguro que quieres eliminar tu cuenta?
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    Esta acción no se puede deshacer. Escribe tu contraseña para confirmar.
                </p>

                <div class="mt-6">
                    <InputLabel
                        for="password"
                        value="Contraseña"
                        class="sr-only"
                    />

                    <TextInput
                        id="password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="mt-1 block w-full"
                        placeholder="Contraseña"
                        @keyup.enter="deleteUser"
                    />

                    <InputError :message="form.errors.password" class="mt-2" />
                </div>

                <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-end">
                    <SecondaryButton class="min-h-11 justify-center" :disabled="form.processing" @click="closeModal">
                        Cancelar
                    </SecondaryButton>

                    <DangerButton
                        class="min-h-11 justify-center"
                        :class="{ 'opacity-25': form.processing }"
                        :disabled="form.processing"
                        @click="deleteUser"
                    >
                        Eliminar definitivamente
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </section>
</template>
