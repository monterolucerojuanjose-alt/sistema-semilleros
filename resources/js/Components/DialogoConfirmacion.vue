<script setup>
import { router } from '@inertiajs/vue3';
import { onUnmounted } from 'vue';
import Modal from '@/Components/Modal.vue';
import { confirmacionActiva, resolverConfirmacion } from '@/utils/confirmacion';

const dejarDeEscuchar = router.on('navigate', () => resolverConfirmacion(false));
onUnmounted(() => {
    dejarDeEscuchar();
    resolverConfirmacion(false);
});
</script>

<template>
    <Modal
        :show="!!confirmacionActiva"
        max-width="md"
        role="alertdialog"
        aria-labelledby="confirmacion-titulo"
        aria-describedby="confirmacion-mensaje"
        @close="resolverConfirmacion(false)"
    >
        <div v-if="confirmacionActiva" class="p-5 sm:p-6">
            <div class="flex items-start gap-3 sm:gap-4">
                <span
                    aria-hidden="true"
                    class="grid h-10 w-10 shrink-0 place-items-center rounded-full text-lg font-semibold"
                    :class="confirmacionActiva.peligrosa ? 'bg-red-100 text-red-700' : 'bg-indigo-100 text-indigo-700'"
                >
                    {{ confirmacionActiva.peligrosa ? '!' : '?' }}
                </span>
                <div class="min-w-0">
                    <h2 id="confirmacion-titulo" class="text-lg font-semibold text-gray-900 [overflow-wrap:anywhere]">
                        {{ confirmacionActiva.titulo }}
                    </h2>
                    <p id="confirmacion-mensaje" class="mt-1 whitespace-pre-line text-sm leading-relaxed text-gray-600 [overflow-wrap:anywhere]">
                        {{ confirmacionActiva.mensaje }}
                    </p>
                </div>
            </div>

            <div class="mt-5 flex flex-col gap-2 border-t border-gray-100 pt-4 sm:flex-row sm:justify-end">
                <button
                    type="button"
                    autofocus
                    class="min-h-11 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                    @click="resolverConfirmacion(false)"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    class="min-h-11 rounded-lg px-4 py-2 text-sm font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                    :class="confirmacionActiva.peligrosa
                        ? 'bg-red-700 hover:bg-red-800 focus-visible:outline-red-700'
                        : 'bg-indigo-600 hover:bg-indigo-700 focus-visible:outline-indigo-600'"
                    @click="resolverConfirmacion(true)"
                >
                    {{ confirmacionActiva.accion }}
                </button>
            </div>
        </div>
    </Modal>
</template>
