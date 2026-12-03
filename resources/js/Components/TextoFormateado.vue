<script setup>
/**
 * Muestra un texto largo (como la descripción de un evento) ordenado en
 * párrafos, títulos y listas, aunque se haya pegado desde un PDF con cortes
 * de línea a mitad de frase. Si es largo, muestra un resumen con «Leer más»
 * para que la página no se alargue.
 */
import { computed, ref } from 'vue';
import { formatearTexto } from '@/utils/textoFormateado';

const props = defineProps({
    texto: { type: String, default: '' },
    // Caracteres que se muestran antes de «Leer más» (0: todo).
    resumen: { type: Number, default: 700 },
});

const abierto = ref(false);
const bloques = computed(() => formatearTexto(props.texto));
const largo = (b) => (b.tipo === 'lista' ? b.items.join(' ').length : b.texto.length);
const total = computed(() => bloques.value.reduce((suma, b) => suma + largo(b), 0));
const colapsable = computed(() => props.resumen > 0 && total.value > props.resumen * 1.3);

const visibles = computed(() => {
    if (!colapsable.value || abierto.value) return bloques.value;
    const salida = [];
    let suma = 0;
    for (const bloque of bloques.value) {
        if (suma >= props.resumen && salida.length) break;
        salida.push(bloque);
        suma += largo(bloque);
    }
    return salida;
});

// «Investigación en curso. Proyectos que…» → resalta el nombre antes del punto.
const partirItem = (item) => {
    const corte = item.indexOf('. ');
    return corte > 0 && corte <= 70 ? [item.slice(0, corte + 1), item.slice(corte + 2)] : [null, item];
};
</script>

<template>
    <div class="text-[15px] leading-relaxed text-gray-700 [overflow-wrap:anywhere]">
        <div :class="['relative space-y-3', colapsable && !abierto ? 'max-h-[26rem] overflow-hidden' : '']">
            <template v-for="(bloque, i) in visibles" :key="i">
                <h3 v-if="bloque.tipo === 'titulo'" class="pt-2 text-base font-semibold text-gray-900">{{ bloque.texto }}</h3>
                <ul v-else-if="bloque.tipo === 'lista'" class="space-y-2 pl-1">
                    <li v-for="(item, j) in bloque.items" :key="j" class="flex gap-2.5">
                        <span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-indigo-500" aria-hidden="true"></span>
                        <span><strong v-if="partirItem(item)[0]" class="font-semibold text-gray-900">{{ partirItem(item)[0] }}</strong> {{ partirItem(item)[1] }}</span>
                    </li>
                </ul>
                <p v-else>{{ bloque.texto }}</p>
            </template>
            <div v-if="colapsable && !abierto" class="pointer-events-none absolute inset-x-0 bottom-0 h-20 bg-gradient-to-t from-white to-transparent" aria-hidden="true"></div>
        </div>
        <button v-if="colapsable" type="button" class="mt-3 inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm font-semibold text-indigo-700 hover:bg-indigo-50"
            :aria-expanded="abierto" @click="abierto = !abierto">
            {{ abierto ? 'Mostrar menos' : 'Leer descripción completa' }}
            <svg :class="['h-4 w-4 transition', abierto ? 'rotate-180' : '']" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
        </button>
    </div>
</template>
