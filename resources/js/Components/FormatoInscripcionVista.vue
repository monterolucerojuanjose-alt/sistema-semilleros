<script setup>
/**
 * Formato de inscripción diligenciado por el equipo (solo lectura), para el
 * coordinador, el jurado y el propio estudiante. Con `mostrarContacto` se
 * ven la identificación y el teléfono de cada integrante (solo gestión).
 */
import { ref } from 'vue';

const props = defineProps({
    formato: { type: Object, default: null },
    urlPdf: { type: String, default: null },
    mostrarContacto: { type: Boolean, default: false },
});

const abiertos = ref(new Set());
const alternar = (clave) => {
    const nuevo = new Set(abiertos.value);
    nuevo.has(clave) ? nuevo.delete(clave) : nuevo.add(clave);
    abiertos.value = nuevo;
};
const todosAbiertos = () => abiertos.value.size === (props.formato?.contenido?.length ?? 0);
const alternarTodos = () => {
    abiertos.value = todosAbiertos() ? new Set() : new Set(props.formato.contenido.map((c) => c.clave));
};
const vistaPrevia = (texto) => (texto ?? '').replace(/\s+/g, ' ').slice(0, 140) + ((texto ?? '').length > 140 ? '…' : '');
</script>

<template>
    <section v-if="formato" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="formato-diligenciado">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="formato-diligenciado" class="font-semibold text-gray-900">{{ formato.titulo }}</h2>
                <p class="mt-0.5 text-xs text-gray-500">
                    Formato oficial {{ formato.version }}<template v-if="formato.categoria"> · Categoría: {{ formato.categoria }}</template>
                    <template v-if="formato.generales?.subarea"> · Subárea: {{ formato.generales.subarea }}</template>
                </p>
            </div>
            <a v-if="urlPdf" :href="urlPdf" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3M6 20h12a2 2 0 002-2V8l-6-6H6a2 2 0 00-2 2v14a2 2 0 002 2z" /></svg>
                Descargar formato (PDF)
            </a>
        </div>

        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <!-- Formatos anteriores: nivel y semestre comunes a todo el equipo. -->
            <template v-if="formato.generales?.semestre">
                <div><dt class="text-xs text-gray-500">Nivel de formación</dt><dd class="font-medium text-gray-900">{{ formato.generales?.nivel_formacion }}</dd></div>
                <div><dt class="text-xs text-gray-500">Semestre</dt><dd class="font-medium text-gray-900">{{ formato.generales?.semestre }}</dd></div>
            </template>
            <div><dt class="text-xs text-gray-500">Institución</dt><dd class="font-medium text-gray-900">{{ formato.generales?.institucion }}</dd></div>
            <div><dt class="text-xs text-gray-500">País · Nodo</dt><dd class="font-medium text-gray-900">{{ formato.generales?.pais }} · {{ formato.generales?.nodo }}</dd></div>
        </dl>

        <h3 class="mt-5 text-xs font-semibold uppercase tracking-wide text-gray-500">Autores y ponentes</h3>
        <ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-100">
            <li v-for="integrante in formato.integrantes" :key="integrante.email" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900">{{ integrante.nombre }}</p>
                    <p v-if="integrante.programa || integrante.semestre" class="text-xs text-gray-700">
                        {{ [integrante.programa, integrante.semestre ? `${integrante.semestre}.º semestre` : null, integrante.nivel_formacion].filter(Boolean).join(' · ') }}
                    </p>
                    <p class="break-all text-xs text-gray-500">
                        {{ integrante.email }}
                        <template v-if="mostrarContacto"> · C.C./ID {{ integrante.identificacion }} · Tel. {{ integrante.telefono }}</template>
                    </p>
                </div>
                <span v-if="integrante.ponente" class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">Ponente</span>
            </li>
        </ul>

        <div class="mt-5 flex items-center justify-between gap-2">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ formato.seccion }}</h3>
            <button type="button" class="rounded-md px-2 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50" @click="alternarTodos">
                {{ todosAbiertos() ? 'Cerrar todo' : 'Abrir todo' }}
            </button>
        </div>
        <ol class="mt-2 space-y-2">
            <li v-for="(campo, i) in formato.contenido" :key="campo.clave" class="rounded-lg border border-gray-100">
                <button type="button" class="flex w-full items-start gap-3 px-3 py-2.5 text-left hover:bg-gray-50" :aria-expanded="abiertos.has(campo.clave)" @click="alternar(campo.clave)">
                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-gray-100 text-[11px] font-bold text-gray-600">{{ i + 1 }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-medium text-gray-900">{{ campo.etiqueta }}</span>
                        <span v-if="!abiertos.has(campo.clave)" class="block text-xs text-gray-500">{{ vistaPrevia(campo.texto) }}</span>
                    </span>
                    <svg :class="['mt-1 h-4 w-4 shrink-0 text-gray-400 transition', abiertos.has(campo.clave) ? 'rotate-180' : '']" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                </button>
                <p v-if="abiertos.has(campo.clave)" class="whitespace-pre-line px-3 pb-3 pl-11 text-sm leading-relaxed text-gray-700 [overflow-wrap:anywhere]">{{ campo.texto }}</p>
            </li>
        </ol>
        <p class="mt-3 text-xs text-gray-500">El equipo aceptó el tratamiento de datos (Ley 1581 de 2012) al enviar la propuesta.</p>
    </section>
</template>
