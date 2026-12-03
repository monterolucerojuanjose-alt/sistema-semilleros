<script setup>
/**
 * Paginador sencillo para listas que ya están en la página (entregas,
 * proyectos). Uso: <PaginadorLocal v-model="pagina" :total="lista.length" :por-pagina="5" />
 */
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: Number, default: 1 },
    total: { type: Number, required: true },
    porPagina: { type: Number, default: 5 },
    etiqueta: { type: String, default: 'elementos' },
});
const emit = defineEmits(['update:modelValue']);

const paginas = computed(() => Math.max(1, Math.ceil(props.total / props.porPagina)));
const desde = computed(() => (props.total ? (props.modelValue - 1) * props.porPagina + 1 : 0));
const hasta = computed(() => Math.min(props.modelValue * props.porPagina, props.total));
const ir = (p) => emit('update:modelValue', Math.min(Math.max(1, p), paginas.value));

/** Números a mostrar: primera, última y las vecinas de la actual. */
const numeros = computed(() => {
    if (paginas.value <= 5) return Array.from({ length: paginas.value }, (_, indice) => indice + 1);

    const actual = props.modelValue;
    const lista = [...new Set([1, actual - 1, actual, actual + 1, paginas.value])].filter((n) => n >= 1 && n <= paginas.value).sort((a, b) => a - b);
    return lista.flatMap((n, i) => (i && n - lista[i - 1] > 1 ? ['…', n] : [n]));
});
</script>

<template>
    <nav v-if="paginas > 1" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 text-sm text-gray-600 sm:justify-between" :aria-label="`Paginación de ${etiqueta}`">
        <span aria-live="polite">{{ desde === hasta ? desde : `${desde}–${hasta}` }} de {{ total }} {{ etiqueta }}</span>
        <div class="flex flex-wrap items-center justify-center gap-0.5">
            <button type="button" :disabled="modelValue === 1"
                class="min-h-11 min-w-8 rounded-lg text-lg hover:bg-gray-100 focus-visible:outline-indigo-600 disabled:opacity-40 sm:min-w-9"
                aria-label="Página anterior" @click="ir(modelValue - 1)">‹</button>
            <template v-for="(n, i) in numeros" :key="i">
                <span v-if="n === '…'" class="px-1" aria-hidden="true">…</span>
                <button v-else type="button" :aria-label="`Página ${n}`" :aria-current="n === modelValue ? 'page' : undefined"
                    :class="n === modelValue ? 'bg-indigo-600 text-white' : 'hover:bg-gray-100'"
                    class="min-h-11 min-w-8 rounded-lg px-1 font-semibold tabular-nums focus-visible:outline-indigo-600 sm:min-w-9" @click="ir(n)">{{ n }}</button>
            </template>
            <button type="button" :disabled="modelValue === paginas"
                class="min-h-11 min-w-8 rounded-lg text-lg hover:bg-gray-100 focus-visible:outline-indigo-600 disabled:opacity-40 sm:min-w-9"
                aria-label="Página siguiente" @click="ir(modelValue + 1)">›</button>
        </div>
    </nav>
</template>
