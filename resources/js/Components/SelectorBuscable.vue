<script setup>
/**
 * Selector con buscador, para listas largas (eventos, semilleros…). Se
 * escribe parte del nombre y la lista se reduce; sin tildes ni mayúsculas
 * de por medio. Se maneja con el teclado (↑ ↓ Enter Esc) y en el celular.
 *
 *   <SelectorBuscable v-model="filtros.evento_id" :opciones="[{ valor: 1, etiqueta: 'Feria', detalle: '12/05/2026' }]"
 *       texto-todos="Todos los eventos" placeholder="Buscar evento…" />
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    opciones: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Buscar…' },
    textoTodos: { type: String, default: 'Todos' },
    id: { type: String, default: undefined },
});
const emit = defineEmits(['update:modelValue']);

const MAXIMO = 60;
const abierto = ref(false);
const texto = ref('');
const activo = ref(-1);
const raiz = ref(null);
const campo = ref(null);
const lista = ref(null);

const normalizar = (v) => String(v ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const elegida = computed(() => props.opciones.find((o) => String(o.valor) === String(props.modelValue)));

const filtradas = computed(() => {
    const buscado = normalizar(texto.value).trim();
    const todas = buscado
        ? props.opciones.filter((o) => buscado.split(/\s+/).every((parte) => normalizar(`${o.etiqueta} ${o.detalle ?? ''}`).includes(parte)))
        : props.opciones;
    return todas.slice(0, MAXIMO);
});
const totalCoincidencias = computed(() => {
    const buscado = normalizar(texto.value).trim();
    return buscado ? props.opciones.filter((o) => buscado.split(/\s+/).every((parte) => normalizar(`${o.etiqueta} ${o.detalle ?? ''}`).includes(parte))).length : props.opciones.length;
});

const abrir = () => {
    abierto.value = true;
    activo.value = -1;
};
const cerrar = () => {
    abierto.value = false;
    texto.value = '';
};
const elegir = (opcion) => {
    emit('update:modelValue', opcion ? opcion.valor : '');
    cerrar();
    campo.value?.blur();
};

const mover = (paso) => {
    if (!abierto.value) abrir();
    const total = filtradas.value.length + 1; // +1 por «Todos»
    activo.value = (activo.value + paso + 1 + total) % total - 1;
    nextTick(() => lista.value?.querySelector(`[data-indice="${activo.value}"]`)?.scrollIntoView({ block: 'nearest' }));
};
const confirmar = () => {
    if (!abierto.value) return abrir();
    if (activo.value === -1) return elegir(null);
    elegir(filtradas.value[activo.value] ?? null);
};

watch(texto, () => { activo.value = texto.value ? 0 : -1; });

const fuera = (evento) => { if (raiz.value && !raiz.value.contains(evento.target)) cerrar(); };
onMounted(() => document.addEventListener('pointerdown', fuera));
onBeforeUnmount(() => document.removeEventListener('pointerdown', fuera));
</script>

<template>
    <div ref="raiz" class="relative">
        <div class="relative">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
            <input
                :id="id"
                ref="campo"
                v-model="texto"
                type="text"
                role="combobox"
                autocomplete="off"
                :aria-expanded="abierto"
                :aria-controls="id ? `${id}-lista` : undefined"
                :placeholder="elegida ? elegida.etiqueta : (abierto ? placeholder : textoTodos)"
                :class="['block w-full rounded-lg border-gray-300 py-2 pl-9 pr-9 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500',
                    elegida && !abierto ? 'placeholder:font-medium placeholder:text-gray-900' : 'placeholder:text-gray-500']"
                @focus="abrir"
                @keydown.down.prevent="mover(1)"
                @keydown.up.prevent="mover(-1)"
                @keydown.enter.prevent="confirmar"
                @keydown.esc.prevent="cerrar(); campo?.blur()"
                @keydown.tab="cerrar"
            />
            <button v-if="elegida" type="button" class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded-md p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700"
                :aria-label="`Quitar «${elegida.etiqueta}»`" @click="elegir(null)">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
            <svg v-else class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
        </div>

        <ul v-if="abierto" :id="id ? `${id}-lista` : undefined" ref="lista" role="listbox"
            class="absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-lg border border-gray-200 bg-white py-1 text-sm shadow-lg">
            <li data-indice="-1" role="option" :aria-selected="!elegida"
                :class="['cursor-pointer px-3 py-2', activo === -1 ? 'bg-indigo-50 text-indigo-800' : 'text-gray-600 hover:bg-gray-50']"
                @pointerdown.prevent="elegir(null)">
                {{ textoTodos }}
            </li>
            <li v-for="(opcion, i) in filtradas" :key="opcion.valor" :data-indice="i" role="option"
                :aria-selected="String(opcion.valor) === String(modelValue)"
                :class="['cursor-pointer px-3 py-2', activo === i ? 'bg-indigo-50 text-indigo-800' : 'hover:bg-gray-50',
                    String(opcion.valor) === String(modelValue) ? 'font-semibold' : '']"
                @pointerdown.prevent="elegir(opcion)">
                <span class="block">{{ opcion.etiqueta }}</span>
                <span v-if="opcion.detalle" class="block text-xs text-gray-500">{{ opcion.detalle }}</span>
            </li>
            <li v-if="!filtradas.length" class="px-3 py-3 text-center text-gray-500">Sin coincidencias para «{{ texto }}».</li>
            <li v-else-if="totalCoincidencias > filtradas.length" class="px-3 py-2 text-center text-xs text-gray-500">
                Se muestran {{ filtradas.length }} de {{ totalCoincidencias }}. Escribe más para afinar la búsqueda.
            </li>
        </ul>
    </div>
</template>
