<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    show: { type: Boolean, default: false },
    maxWidth: { type: String, default: '2xl' },
    closeable: { type: Boolean, default: true },
});

const emit = defineEmits(['close']);
const dialogo = ref(null);
let overflowAnterior;
let focoAnterior;

function cerrarDialogo() {
    dialogo.value?.close();

    if (overflowAnterior !== undefined) {
        document.body.style.overflow = overflowAnterior;
        overflowAnterior = undefined;
        if (focoAnterior instanceof HTMLElement && focoAnterior.isConnected) {
            focoAnterior.focus({ preventScroll: true });
        }
        focoAnterior = undefined;
    }
}

function sincronizarDialogo() {
    if (!props.show) {
        cerrarDialogo();
        return;
    }
    if (dialogo.value.open) {
        return;
    }

    focoAnterior = document.activeElement;
    overflowAnterior = document.body.style.overflow;
    dialogo.value.showModal();
    document.body.style.overflow = 'hidden';
}

function solicitarCierre() {
    if (props.closeable) {
        emit('close');
    }
}

watch(() => props.show, sincronizarDialogo, { flush: 'post' });
onMounted(sincronizarDialogo);
onBeforeUnmount(cerrarDialogo);

const maxWidthClass = computed(() => ({
    sm: 'sm:max-w-sm',
    md: 'sm:max-w-md',
    lg: 'sm:max-w-lg',
    xl: 'sm:max-w-xl',
    '2xl': 'sm:max-w-2xl',
    '4xl': 'sm:max-w-4xl',
})[props.maxWidth]);
</script>

<template>
    <Teleport to="body">
        <dialog
            ref="dialogo"
            v-bind="$attrs"
            aria-modal="true"
            class="fixed inset-x-0 bottom-0 top-auto m-0 h-fit max-h-[calc(100%_-_1rem)] w-full max-w-none overflow-y-auto overscroll-contain rounded-t-2xl bg-white pb-[env(safe-area-inset-bottom)] shadow-xl backdrop:bg-slate-950/60 sm:inset-0 sm:m-auto sm:max-h-[calc(100%_-_2rem)] sm:w-[calc(100%_-_2rem)] sm:rounded-2xl sm:pb-0"
            :class="maxWidthClass"
            @click.self="solicitarCierre"
            @cancel.prevent="solicitarCierre"
        >
            <slot v-if="show" />
        </dialog>
    </Teleport>
</template>
