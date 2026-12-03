<template>
    <fieldset class="mt-6 rounded-xl border border-gray-200 p-4 sm:p-6">
        <legend class="px-2 text-lg font-semibold text-gray-900">Modalidades y precios</legend>
        <p class="text-sm text-gray-600">
            Toca una modalidad para ofrecerla en el evento. Deja el precio vacío si es gratuita; si tiene costo, puedes poner el enlace de pago.
        </p>
        <p v-if="errores.modalidades_participacion" role="alert" class="mt-2 text-sm text-red-600">
            {{ errores.modalidades_participacion }}
        </p>

        <!-- 1. Modalidades disponibles, como fichas que se activan con un clic -->
        <div class="mt-4 flex flex-wrap gap-2">
            <button
                v-for="modalidad in disponibles"
                :key="modalidad"
                type="button"
                :aria-pressed="seleccionada(modalidad)"
                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm transition-colors"
                :class="seleccionada(modalidad)
                    ? 'border-indigo-600 bg-indigo-600 text-white'
                    : 'border-gray-300 bg-white text-gray-700 hover:border-indigo-400 hover:text-indigo-700'"
                @click="alternar(modalidad)"
            >
                <span aria-hidden="true">{{ seleccionada(modalidad) ? '✓' : '+' }}</span>
                {{ modalidad }}
            </button>
        </div>

        <!-- 2. Agregar una modalidad propia del evento -->
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
            <input
                v-model.trim="nueva"
                type="text"
                maxlength="150"
                placeholder="Agregar otra modalidad, p. ej. «Póster científico»"
                class="min-h-10 flex-1 rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                @keydown.enter.prevent="agregarNueva"
            />
            <button
                type="button"
                :disabled="nueva.length < 3"
                class="min-h-10 rounded-lg border border-indigo-200 bg-white px-4 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 disabled:opacity-40"
                @click="agregarNueva"
            >
                + Agregar modalidad
            </button>
        </div>
        <p v-if="avisoNueva" class="mt-1 text-xs text-amber-700">{{ avisoNueva }}</p>

        <!-- 3. Precio y enlace de las elegidas, una fila por modalidad -->
        <div v-if="opciones.length" class="mt-5 overflow-hidden rounded-lg border border-gray-200">
            <div class="hidden grid-cols-[minmax(0,1.4fr)_9rem_minmax(0,1.6fr)_2.5rem] gap-3 bg-gray-50 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-gray-500 md:grid">
                <span>Modalidad</span><span>Precio (COP)</span><span>Enlace de pago</span><span></span>
            </div>
            <div
                v-for="(opcion, indice) in opciones"
                :key="opcion.modalidad"
                class="relative grid grid-cols-2 gap-2 border-t border-gray-100 px-4 py-3 first:border-t-0 md:grid-cols-[minmax(0,1.4fr)_9rem_minmax(0,1.6fr)_2.5rem] md:items-center md:gap-3"
            >
                <div class="col-span-2 min-w-0 pr-8 md:col-span-1 md:pr-0">
                    <span class="text-sm font-medium text-gray-900">{{ opcion.modalidad }}</span>
                    <span v-if="!catalogo.has(opcion.modalidad)" class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">Propia</span>
                    <p v-if="error(indice, 'modalidad')" class="mt-1 text-xs text-red-600">{{ error(indice, 'modalidad') }}</p>
                </div>

                <div>
                    <label :for="`precio-modalidad-${indice}`" class="sr-only">Precio de {{ opcion.modalidad }}</label>
                    <input
                        :id="`precio-modalidad-${indice}`"
                        v-model.number="opcion.precio"
                        type="number"
                        min="0"
                        max="99999999.99"
                        step="0.01"
                        placeholder="Gratis"
                        class="w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        @input="limpiarEnlaceSiEsGratis(opcion, $event)"
                    />
                    <p v-if="error(indice, 'precio')" class="mt-1 text-xs text-red-600">{{ error(indice, 'precio') }}</p>
                </div>

                <div class="min-w-0">
                    <template v-if="Number(opcion.precio) > 0">
                        <label :for="`pago-modalidad-${indice}`" class="sr-only">Enlace de pago de {{ opcion.modalidad }}</label>
                        <input
                            :id="`pago-modalidad-${indice}`"
                            v-model.trim="opcion.enlace_pago"
                            type="url"
                            maxlength="2048"
                            placeholder="https://… (opcional)"
                            class="w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        />
                        <p v-if="error(indice, 'enlace_pago')" class="mt-1 break-words text-xs text-red-600">{{ error(indice, 'enlace_pago') }}</p>
                    </template>
                    <span v-else class="inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Gratis · sin pago</span>
                </div>

                <button
                    type="button"
                    :aria-label="`Quitar ${opcion.modalidad}`"
                    class="absolute right-3 top-2.5 rounded-md p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600 md:static md:justify-self-end"
                    @click="quitar(opcion.modalidad)"
                >
                    ✕
                </button>
            </div>
        </div>
        <p v-else class="mt-5 rounded-lg border border-dashed border-gray-300 px-4 py-3 text-center text-sm text-gray-500">
            Aún no has elegido modalidades.
        </p>
    </fieldset>
</template>

<script setup>
/**
 * Modalidades de participación de un evento, con su precio y enlace de pago.
 *
 * Arriba, las modalidades como fichas (un clic las activa); debajo, una fila
 * compacta por cada elegida con su precio y, si tiene costo, el enlace de
 * pago. Además del catálogo institucional, el coordinador puede agregar
 * modalidades propias del evento con «Agregar modalidad».
 */
import { computed, ref } from 'vue';

const props = defineProps({ modalidades: Array, errores: Object });
const opciones = defineModel({ type: Array, required: true });

const nueva = ref('');
const avisoNueva = ref('');

const catalogo = computed(() => new Set(props.modalidades ?? []));

// Catálogo + las modalidades propias que ya tenga el evento.
const disponibles = computed(() => [
    ...(props.modalidades ?? []),
    ...opciones.value.map(({ modalidad }) => modalidad).filter((m) => !catalogo.value.has(m)),
]);

const normalizar = (texto) => texto.trim().toLocaleLowerCase('es');
const seleccionada = (modalidad) => opciones.value.some((o) => o.modalidad === modalidad);

const alternar = (modalidad) => {
    if (seleccionada(modalidad)) {
        quitar(modalidad);
    } else {
        opciones.value = [...opciones.value, { modalidad, precio: '', enlace_pago: '' }];
    }
};

const quitar = (modalidad) => {
    opciones.value = opciones.value.filter((o) => o.modalidad !== modalidad);
};

const agregarNueva = () => {
    avisoNueva.value = '';
    const nombre = nueva.value.replace(/\s+/g, ' ').trim();
    if (nombre.length < 3) return;

    const existente = disponibles.value.find((m) => normalizar(m) === normalizar(nombre));
    if (existente) {
        if (!seleccionada(existente)) alternar(existente);
        avisoNueva.value = `«${existente}» ya existe; quedó seleccionada.`;
    } else {
        opciones.value = [...opciones.value, { modalidad: nombre, precio: '', enlace_pago: '' }];
    }
    nueva.value = '';
};

const limpiarEnlaceSiEsGratis = (opcion, evento) => {
    if (!(evento.target.valueAsNumber > 0)) {
        opcion.enlace_pago = '';
    }
};

const error = (indice, campo) => props.errores[`modalidades_participacion.${indice}.${campo}`];
</script>
