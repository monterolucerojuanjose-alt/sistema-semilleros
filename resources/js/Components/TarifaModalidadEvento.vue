<template>
    <div class="text-sm">
        <p class="font-medium" :class="requierePago ? 'text-gray-900' : 'text-emerald-800'">
            {{ requierePago ? `Pago requerido · ${formatearTarifa(opcion.precio)}` : 'Gratis' }}
        </p>
        <template v-if="requierePago">
            <a
                v-if="opcion.enlace_pago"
                :href="opcion.enlace_pago"
                target="_blank"
                rel="noopener noreferrer"
                :aria-label="`Pagar ${opcion.modalidad} en una pestaña nueva`"
                class="inline-flex min-h-11 items-center font-medium text-indigo-700 underline underline-offset-2 hover:text-indigo-900"
            >
                Ir al enlace de pago
            </a>
            <p v-else class="mt-1 text-gray-600">Consulta al coordinador cómo realizar el pago.</p>
        </template>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { formatearTarifa } from '@/utils/tarifasEvento';

const props = defineProps({ opcion: { type: Object, required: true } });
const requierePago = computed(() => Number(props.opcion.precio) > 0);
</script>
