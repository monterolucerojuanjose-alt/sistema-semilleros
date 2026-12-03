<script setup>
/**
 * Formato oficial de inscripción (RedCOLSI, Inst2025) que el estudiante
 * diligencia al postular, según la modalidad elegida:
 *   información general, integrantes y ponentes, contenido propio del
 *   formato y consentimiento de tratamiento de datos.
 *
 * Las preguntas vienen del servidor (App\Support\FormatosInscripcion), que
 * también valida lo enviado. `modelValue` es el objeto `formato` del
 * useForm del modal; se modifica en el mismo objeto.
 */
import { computed, watch } from 'vue';

const props = defineProps({
    modelValue: { type: Object, required: true },
    formatos: { type: Object, default: null },
    modalidad: { type: String, default: '' },
    integrantes: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
});

const datos = props.modelValue;

const esInvestigacion = computed(() => !!props.formatos?.modalidadesInvestigacion?.[props.modalidad]);
const claveFormato = computed(() => {
    if (!props.modalidad || !props.formatos) return null;
    if (esInvestigacion.value) return datos.artes ? 'artes' : 'investigacion';
    return props.formatos.porModalidad?.[props.modalidad] ?? null;
});
const formato = computed(() => (claveFormato.value ? props.formatos.formatos[claveFormato.value] : null));
const campos = computed(() => (formato.value?.campos ?? [])
    .filter((c) => !c.solo || c.solo.includes(props.modalidad))
    .map((c) => ({ ...c, etiqueta: c.etiqueta_por_modalidad?.[props.modalidad] ?? c.etiqueta })));

const completos = computed(() => campos.value.filter((c) => (datos.contenido[c.clave] ?? '').trim().length >= (c.tipo === 'texto' ? 1 : 20)).length);
const ponentes = computed(() => datos.integrantes.filter((i) => i.ponente).length);
// Extensión del formato oficial (hojas en Arial 10) convertida a caracteres:
// es un total para todas las respuestas, no un límite por pregunta.
const limite = computed(() => {
    const limites = props.formatos?.limites?.[claveFormato.value] ?? {};
    return limites[props.modalidad] ?? limites['*'] ?? { hojas: 2, caracteres: 4500 };
});
const parrafos = computed(() => campos.value.filter((c) => c.tipo !== 'texto'));
const usados = computed(() => parrafos.value.reduce((suma, c) => suma + (datos.contenido[c.clave] ?? '').trim().length, 0));
const restantes = computed(() => limite.value.caracteres - usados.value);
const porcentaje = computed(() => Math.min(100, Math.round((usados.value / limite.value.caracteres) * 100)));
const hojasAprox = computed(() => Math.max(1, Math.ceil(1 + (usados.value / limite.value.caracteres) * (limite.value.hojas - 1))));
// Cada respuesta puede crecer solo con lo que queda libre del total.
const maxCampo = (clave) => (datos.contenido[clave] ?? '').length + Math.max(0, restantes.value);
const formatoNumero = (n) => n.toLocaleString('es-CO');

// El equipo sale del proyecto elegido: se conservan los datos ya escritos.
watch(() => props.integrantes.map((i) => i.email).join('|'), () => {
    const previos = Object.fromEntries(datos.integrantes.map((i) => [String(i.email).toLowerCase(), i]));
    datos.integrantes.splice(0, datos.integrantes.length, ...props.integrantes.map((integrante, indice) => {
        const previo = previos[String(integrante.email).toLowerCase()] ?? {};
        const semestre = Number(previo.semestre) || '';
        return {
            nombre: integrante.nombre,
            email: integrante.email,
            programa: integrante.programa ?? null,
            nivel_formacion: previo.nivel_formacion || nivelSugerido(integrante.programa),
            // Un semestre guardado que ya no cabe en el programa se vuelve a elegir.
            semestre: semestre && semestre <= semestresDe(integrante.programa) ? semestre : '',
            identificacion: previo.identificacion ?? '',
            telefono: previo.telefono ?? '',
            ponente: previo.ponente ?? indice < 2,
        };
    }));
}, { immediate: true });

// Semestres que tiene el programa del integrante (Sistemas 10, Enfermería 9…).
function semestresDe(programa) {
    return props.formatos?.semestresPorPrograma?.[programa] ?? props.formatos?.semestresPorDefecto ?? 10;
}
function nivelSugerido(programa) {
    return String(programa ?? '').startsWith('Tecnología') ? 'Tecnológico' : 'Profesional (pregrado)';
}
// Identificación y celular: solo dígitos, máximo 10.
const soloDigitos = (integrante, campo) => {
    integrante[campo] = String(integrante[campo] ?? '').replace(/\D/g, '').slice(0, 10);
};
const avisoTelefono = (telefono) => telefono && telefono.length > 0 && !telefono.startsWith('3')
    ? 'Los celulares en Colombia empiezan por 3.' : null;

const error = (clave) => props.errors?.[`formato.${clave}`];
const alternarPonente = (integrante) => {
    if (!integrante.ponente && ponentes.value >= 2) return;
    integrante.ponente = !integrante.ponente;
};
</script>

<template>
    <section v-if="formato" class="mt-6 rounded-xl border border-indigo-200 bg-indigo-50/40 p-4 sm:p-5" aria-labelledby="formato-titulo">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <h4 id="formato-titulo" class="text-base font-bold text-gray-900">{{ formato.titulo }}</h4>
                <p class="mt-0.5 text-xs text-gray-600">Formato oficial «{{ formato.documento }}». Lo diligencias aquí y el sistema lo adjunta a tu propuesta.</p>
            </div>
            <span class="shrink-0 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-200">
                {{ completos }} de {{ campos.length }} respondidas
            </span>
        </div>

        <label v-if="esInvestigacion" class="mt-3 flex cursor-pointer items-start gap-2 rounded-lg bg-white p-3 text-sm ring-1 ring-gray-200">
            <input v-model="datos.artes" type="checkbox" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
            <span><strong>Es una investigación-creación en artes.</strong> <span class="text-gray-600">Usa el formato de Artes (arte dramático, artes plásticas, literatura, música, diseño de modas o diseño gráfico).</span></span>
        </label>

        <!-- 1. Información general -->
        <fieldset class="mt-5">
            <legend class="text-sm font-semibold text-gray-900">1. Información general</legend>
            <p v-if="formatos.modalidadesInvestigacion[modalidad]" class="mt-1 text-xs text-gray-600">Categoría: <strong>{{ formatos.modalidadesInvestigacion[modalidad] }}</strong> (según la modalidad elegida).</p>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div v-if="claveFormato === 'artes'" class="sm:col-span-2">
                    <label for="f-subarea" class="block text-xs font-medium text-gray-700">Subárea de artes *</label>
                    <select id="f-subarea" v-model="datos.generales.subarea" class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="" disabled>Elige una…</option>
                        <option v-for="subarea in formatos.subareasArtes" :key="subarea" :value="subarea">{{ subarea }}</option>
                    </select>
                    <p v-if="error('generales.subarea')" class="mt-1 text-xs text-red-600">{{ error('generales.subarea') }}</p>
                </div>
                <div>
                    <label for="f-institucion" class="block text-xs font-medium text-gray-700">Institución *</label>
                    <input id="f-institucion" v-model="datos.generales.institucion" type="text" maxlength="200"
                        class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    <p v-if="error('generales.institucion')" class="mt-1 text-xs text-red-600">{{ error('generales.institucion') }}</p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="f-pais" class="block text-xs font-medium text-gray-700">País *</label>
                        <input id="f-pais" v-model="datos.generales.pais" type="text" maxlength="80"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </div>
                    <div>
                        <label for="f-nodo" class="block text-xs font-medium text-gray-700">Nodo *</label>
                        <input id="f-nodo" v-model="datos.generales.nodo" type="text" maxlength="120"
                            class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </div>
                </div>
            </div>
        </fieldset>

        <!-- 2. Integrantes y ponentes -->
        <fieldset class="mt-5">
            <legend class="text-sm font-semibold text-gray-900">2. Datos de cada integrante y ponentes</legend>
            <p class="mt-1 text-xs text-gray-600">El equipo es el de tu proyecto: completa los datos de cada integrante. El programa se toma de su cuenta en el sistema. Marca quién expone: máximo 2 ponentes.</p>
            <p v-if="error('integrantes')" class="mt-1 text-xs text-red-600">{{ error('integrantes') }}</p>
            <ul class="mt-3 space-y-3">
                <li v-for="(integrante, i) in datos.integrantes" :key="integrante.email" class="rounded-lg bg-white p-3 ring-1 ring-gray-200">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900">{{ integrante.nombre }}</p>
                            <p class="break-all text-xs text-gray-500">{{ integrante.email }}</p>
                        </div>
                        <button type="button" :aria-pressed="integrante.ponente" @click="alternarPonente(integrante)"
                            :disabled="!integrante.ponente && ponentes >= 2"
                            :class="['rounded-full px-3 py-1.5 text-xs font-semibold ring-1 transition disabled:cursor-not-allowed disabled:opacity-40',
                                integrante.ponente ? 'bg-indigo-600 text-white ring-indigo-600' : 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50']">
                            {{ integrante.ponente ? '✓ Ponente' : 'Marcar como ponente' }}
                        </button>
                    </div>
                    <p class="mt-2 text-xs text-gray-600">
                        Programa: <strong class="text-gray-800">{{ integrante.programa || 'Sin programa registrado' }}</strong>
                        <span class="text-gray-400"> · {{ semestresDe(integrante.programa) }} semestres</span>
                    </p>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <div>
                            <label :for="`f-nivel-${i}`" class="block text-xs font-medium text-gray-700">Nivel de formación *</label>
                            <select :id="`f-nivel-${i}`" v-model="integrante.nivel_formacion" class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="" disabled>Elige…</option>
                                <option v-for="nivel in formatos.niveles" :key="nivel" :value="nivel">{{ nivel }}</option>
                            </select>
                            <p v-if="error(`integrantes.${i}.nivel_formacion`)" class="mt-1 text-xs text-red-600">{{ error(`integrantes.${i}.nivel_formacion`) }}</p>
                        </div>
                        <div>
                            <label :for="`f-sem-${i}`" class="block text-xs font-medium text-gray-700">Semestre *</label>
                            <select :id="`f-sem-${i}`" v-model.number="integrante.semestre" class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="" disabled>Elige el semestre…</option>
                                <option v-for="n in semestresDe(integrante.programa)" :key="n" :value="n">{{ n }}.º semestre</option>
                            </select>
                            <p v-if="error(`integrantes.${i}.semestre`)" class="mt-1 text-xs text-red-600">{{ error(`integrantes.${i}.semestre`) }}</p>
                        </div>
                        <div>
                            <label :for="`f-id-${i}`" class="block text-xs font-medium text-gray-700">Identificación (6 a 10 dígitos) *</label>
                            <input :id="`f-id-${i}`" v-model="integrante.identificacion" type="text" inputmode="numeric" maxlength="10" autocomplete="off"
                                placeholder="1085123456" @input="soloDigitos(integrante, 'identificacion')"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                            <p v-if="error(`integrantes.${i}.identificacion`)" class="mt-1 text-xs text-red-600">{{ error(`integrantes.${i}.identificacion`) }}</p>
                            <p v-else-if="integrante.identificacion && integrante.identificacion.length < 6" class="mt-1 text-xs text-amber-700">Mínimo 6 dígitos.</p>
                        </div>
                        <div>
                            <label :for="`f-tel-${i}`" class="block text-xs font-medium text-gray-700">Celular (10 dígitos, empieza por 3) *</label>
                            <input :id="`f-tel-${i}`" v-model="integrante.telefono" type="tel" inputmode="numeric" maxlength="10" autocomplete="off"
                                placeholder="3001234567" @input="soloDigitos(integrante, 'telefono')"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                            <p v-if="error(`integrantes.${i}.telefono`)" class="mt-1 text-xs text-red-600">{{ error(`integrantes.${i}.telefono`) }}</p>
                            <p v-else-if="avisoTelefono(integrante.telefono)" class="mt-1 text-xs text-amber-700">{{ avisoTelefono(integrante.telefono) }}</p>
                            <p v-else-if="integrante.telefono && integrante.telefono.length < 10" class="mt-1 text-xs text-amber-700">Faltan {{ 10 - integrante.telefono.length }} dígitos.</p>
                        </div>
                    </div>
                </li>
            </ul>
        </fieldset>

        <!-- 3. Contenido propio del formato -->
        <fieldset class="mt-5">
            <legend class="text-sm font-semibold text-gray-900">3. {{ formato.seccion }}</legend>
            <p class="mt-1 text-xs text-gray-600">
                El formato oficial permite máximo <strong>{{ limite.hojas }} hojas</strong> en Arial 10; la primera es la información general.
                Por eso tus respuestas pueden sumar hasta <strong>{{ formatoNumero(limite.caracteres) }} caracteres</strong> en total
                (unas {{ limite.hojas - 1 }} {{ limite.hojas - 1 === 1 ? 'hoja' : 'hojas' }} de texto). El título y el documento son los de tu proyecto.
            </p>
            <!-- Contador de la extensión: se mantiene visible mientras se escribe. -->
            <div class="sticky top-0 z-10 mt-3 rounded-lg bg-white/95 p-3 ring-1 ring-gray-200 backdrop-blur" aria-live="polite">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 text-xs">
                    <span class="font-semibold text-gray-800">{{ formatoNumero(usados) }} de {{ formatoNumero(limite.caracteres) }} caracteres</span>
                    <span :class="restantes < 0 ? 'font-semibold text-red-600' : restantes <= limite.caracteres * 0.1 ? 'font-semibold text-amber-700' : 'text-gray-500'">
                        <template v-if="restantes >= 0">Quedan {{ formatoNumero(restantes) }} · ≈ {{ hojasAprox }} de {{ limite.hojas }} hojas</template>
                        <template v-else>Te pasaste por {{ formatoNumero(-restantes) }}: resume tus respuestas</template>
                    </span>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full transition-all" :class="restantes < 0 ? 'bg-red-500' : porcentaje >= 90 ? 'bg-amber-500' : 'bg-indigo-500'" :style="{ width: porcentaje + '%' }"></div>
                </div>
            </div>
            <p v-if="error('contenido')" class="mt-2 text-xs text-red-600">{{ error('contenido') }}</p>
            <ol class="mt-3 space-y-4">
                <li v-for="(campo, i) in campos" :key="campo.clave">
                    <label :for="`f-${campo.clave}`" class="block text-sm font-medium text-gray-800">{{ i + 1 }}. {{ campo.etiqueta }} *</label>
                    <p v-if="campo.ayuda" class="mt-0.5 text-xs leading-relaxed text-gray-500">{{ campo.ayuda }}</p>
                    <input v-if="campo.tipo === 'texto'" :id="`f-${campo.clave}`" v-model="datos.contenido[campo.clave]" type="text" maxlength="255"
                        class="mt-1.5 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    <template v-else>
                        <textarea :id="`f-${campo.clave}`" v-model="datos.contenido[campo.clave]" rows="4" :maxlength="maxCampo(campo.clave)"
                            class="mt-1.5 block w-full rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                        <p class="mt-0.5 text-right text-[11px] text-gray-400">
                            {{ formatoNumero((datos.contenido[campo.clave] ?? '').length) }} caracteres
                            <span v-if="restantes <= 0" class="text-amber-700"> · llegaste al máximo del formato</span>
                        </p>
                    </template>
                    <p v-if="error(`contenido.${campo.clave}`)" class="mt-1 text-xs text-red-600">{{ error(`contenido.${campo.clave}`) }}</p>
                </li>
            </ol>
        </fieldset>

        <!-- 4. Consentimiento -->
        <div class="mt-5 rounded-lg bg-white p-3 ring-1 ring-gray-200">
            <label class="flex cursor-pointer items-start gap-2 text-sm">
                <input v-model="datos.consentimiento" type="checkbox" class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
                <span><strong>Autorizo el tratamiento de datos personales</strong> (Ley 1581 de 2012 y Decreto 1377 de 2013) en nombre del equipo. *</span>
            </label>
            <details class="mt-2 text-xs text-gray-600">
                <summary class="cursor-pointer font-medium text-indigo-700">Leer el consentimiento completo</summary>
                <p class="mt-1 leading-relaxed">{{ formatos.consentimiento }}</p>
            </details>
            <p v-if="error('consentimiento')" class="mt-1 text-xs text-red-600">{{ error('consentimiento') }}</p>
        </div>
    </section>
</template>
