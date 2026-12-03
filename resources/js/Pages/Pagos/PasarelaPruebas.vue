<script setup>
/**
 * Pasarela de PRUEBAS (PAGOS_DEMO=true): simula el checkout de una pasarela
 * real para demostrar el flujo completo de pago sin dinero real.
 *
 * Al pagar, el servidor arma el aviso de pago firmado exactamente como lo hace
 * Wompi y lo procesa con el mismo código del webhook (firma, monto, cupo,
 * transacción, notificación y correo). Solo acepta datos de prueba.
 */
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    pago: { type: Object, required: true },
    evento: { type: String, default: '' },
    modalidad: { type: String, default: '' },
    proyecto: { type: String, default: '' },
    pagador: { type: Object, default: () => ({}) },
    estadoInscripcion: { type: String, default: null },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});

const metodos = [
    { id: 'CARD', nombre: 'Tarjeta', detalle: 'Crédito o débito' },
    { id: 'NEQUI', nombre: 'Nequi', detalle: 'Pago desde el celular' },
    { id: 'PSE', nombre: 'PSE', detalle: 'Débito bancario' },
];

const datosPrueba = {
    CARD: [
        { valor: '4242 4242 4242 4242', resultado: 'Aprobada' },
        { valor: '4111 1111 1111 1111', resultado: 'Rechazada' },
    ],
    NEQUI: [
        { valor: '399 111 1111', resultado: 'Aprobado' },
        { valor: '399 222 2222', resultado: 'Rechazado' },
    ],
};

const bancos = ['Bancolombia', 'Banco de Bogotá', 'Davivienda', 'BBVA', 'Banco de Occidente'];

const form = useForm({ metodo: 'CARD', dato: '', titular: props.pagador?.nombre ?? '', vence: '12/29', cvc: '123', banco: bancos[0] });
const procesando = ref(false);

const moneda = (valor) =>
    new Intl.NumberFormat('es-CO', { style: 'currency', currency: props.pago.moneda || 'COP', maximumFractionDigits: 0 }).format(valor);

const fecha = (iso) => (iso ? new Date(iso).toLocaleString('es-CO', { dateStyle: 'long', timeStyle: 'short' }) : '');

const nombreMetodo = (id) => metodos.find((m) => m.id === id)?.nombre ?? id;

const formatearTarjeta = (e) => {
    const digitos = e.target.value.replace(/\D/g, '').slice(0, 16);
    form.dato = digitos.replace(/(\d{4})(?=\d)/g, '$1 ');
};

const elegirMetodo = (id) => {
    form.metodo = id;
    form.dato = '';
    form.clearErrors();
};

const pagar = () => {
    procesando.value = true;
    // Breve espera para que se vea como una pasarela real procesando.
    setTimeout(() => {
        form.transform((d) => ({ metodo: d.metodo, dato: d.metodo === 'PSE' ? null : d.dato })).post(
            route('pagos.pasarela-pruebas.procesar', props.pago.id),
            { preserveScroll: true, onFinish: () => (procesando.value = false) },
        );
    }, 1400);
};

const aprobado = computed(() => props.pago.estado === 'aprobado');
const fallido = computed(() => ['rechazado', 'anulado', 'error'].includes(props.pago.estado));
</script>

<template>
    <Head title="Pasarela de pagos (pruebas)" />

    <div class="min-h-screen bg-slate-100">
        <div class="bg-amber-400 px-4 py-2 text-center text-sm font-semibold text-amber-950">
            MODO PRUEBAS · Pasarela de demostración: no se cobra dinero real
        </div>

        <div class="mx-auto max-w-4xl px-4 py-8">
            <div class="mb-6 flex items-center justify-between gap-4">
                <img src="/images/certificado/logo-umariana-acreditada.png" alt="Universidad Mariana" class="h-12 w-auto" />
                <div class="flex items-center gap-2 text-sm text-slate-500">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" />
                    </svg>
                    Pago seguro · firma SHA-256
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-5">
                <!-- Resumen de la orden -->
                <aside class="rounded-2xl bg-slate-900 p-6 text-white md:col-span-2">
                    <p class="text-xs uppercase tracking-wider text-slate-400">Pagas a</p>
                    <p class="font-semibold">Universidad Mariana · Semilleros de Investigación</p>

                    <div class="mt-6 space-y-3 text-sm">
                        <div>
                            <p class="text-slate-400">Evento</p>
                            <p class="font-medium">{{ evento }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400">Modalidad</p>
                            <p class="font-medium">{{ modalidad }}</p>
                        </div>
                        <div v-if="proyecto">
                            <p class="text-slate-400">Proyecto</p>
                            <p class="font-medium">{{ proyecto }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400">Referencia</p>
                            <p class="font-mono text-xs">{{ pago.referencia }}</p>
                        </div>
                    </div>

                    <div class="mt-6 border-t border-slate-700 pt-4">
                        <p class="text-sm text-slate-400">Total a pagar</p>
                        <p class="text-3xl font-bold">{{ moneda(pago.monto) }}</p>
                    </div>
                </aside>

                <!-- Comprobante: pago aprobado -->
                <section v-if="aprobado" class="rounded-2xl bg-white p-6 shadow-sm md:col-span-3">
                    <div class="flex flex-col items-center text-center">
                        <div class="flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100">
                            <svg class="h-9 w-9 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                        </div>
                        <h1 class="mt-4 text-2xl font-bold text-slate-900">Pago aprobado</h1>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ estadoInscripcion === 'pagado_sin_cupo'
                                ? 'El evento ya no tenía cupo: el coordinador gestionará tu reembolso.'
                                : 'Tu inscripción quedó confirmada automáticamente. Te enviamos el comprobante por correo.' }}
                        </p>
                    </div>

                    <dl class="mt-6 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm">
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-slate-500">Valor</dt><dd class="font-semibold">{{ moneda(pago.monto) }}</dd></div>
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-slate-500">Medio de pago</dt><dd>{{ nombreMetodo(pago.metodo_pago) }}</dd></div>
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-slate-500">Transacción</dt><dd class="font-mono text-xs">{{ pago.transaccion_id }}</dd></div>
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-slate-500">Fecha</dt><dd>{{ fecha(pago.pagado_en) }}</dd></div>
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-slate-500">Pagador</dt><dd class="text-right">{{ pagador.nombre }}<br /><span class="text-xs text-slate-500">{{ pagador.email }}</span></dd></div>
                    </dl>

                    <Link :href="route('mis-inscripciones')" class="mt-6 block w-full rounded-lg bg-indigo-600 py-3 text-center font-semibold text-white hover:bg-indigo-700">
                        Volver a mis inscripciones
                    </Link>
                </section>

                <!-- Pago rechazado -->
                <section v-else-if="fallido" class="rounded-2xl bg-white p-6 shadow-sm md:col-span-3">
                    <div class="flex flex-col items-center text-center">
                        <div class="flex h-16 w-16 items-center justify-center rounded-full bg-red-100">
                            <svg class="h-9 w-9 text-red-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </div>
                        <h1 class="mt-4 text-2xl font-bold text-slate-900">Pago {{ pago.estado === 'error' ? 'no válido' : 'rechazado' }}</h1>
                        <p class="mt-1 text-sm text-slate-600">No se hizo ningún cobro. Tu inscripción sigue con el pago pendiente.</p>
                    </div>
                    <div class="mt-6 flex flex-col gap-2 sm:flex-row">
                        <a :href="route('pagos.pagar', pago.id)" class="flex-1 rounded-lg bg-indigo-600 py-3 text-center font-semibold text-white hover:bg-indigo-700">Intentar de nuevo</a>
                        <Link :href="route('mis-inscripciones')" class="flex-1 rounded-lg border border-slate-300 py-3 text-center font-semibold text-slate-700 hover:bg-slate-50">Volver</Link>
                    </div>
                </section>

                <!-- Formulario de pago -->
                <section v-else class="relative rounded-2xl bg-white p-6 shadow-sm md:col-span-3">
                    <div v-if="flash.error" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ flash.error }}</div>

                    <h1 class="text-lg font-semibold text-slate-900">¿Cómo quieres pagar?</h1>
                    <div class="mt-3 grid grid-cols-3 gap-2">
                        <button
                            v-for="m in metodos"
                            :key="m.id"
                            type="button"
                            @click="elegirMetodo(m.id)"
                            :class="form.metodo === m.id ? 'border-indigo-600 bg-indigo-50 ring-1 ring-indigo-600' : 'border-slate-200 hover:border-slate-300'"
                            class="rounded-xl border px-3 py-3 text-left"
                        >
                            <span class="block font-semibold text-slate-900">{{ m.nombre }}</span>
                            <span class="block text-xs text-slate-500">{{ m.detalle }}</span>
                        </button>
                    </div>

                    <form @submit.prevent="pagar" class="mt-5 space-y-4" autocomplete="off">
                        <template v-if="form.metodo === 'CARD'">
                            <div>
                                <label for="tarjeta" class="text-sm font-medium text-slate-700">Número de la tarjeta</label>
                                <input id="tarjeta" :value="form.dato" @input="formatearTarjeta" inputmode="numeric" placeholder="4242 4242 4242 4242" autocomplete="off"
                                    class="mt-1 w-full rounded-lg border-slate-300 font-mono tracking-wider focus:border-indigo-500 focus:ring-indigo-500" />
                            </div>
                            <div class="grid grid-cols-3 gap-3">
                                <div class="col-span-1">
                                    <label for="vence" class="text-sm font-medium text-slate-700">Vence</label>
                                    <input id="vence" v-model="form.vence" maxlength="5" autocomplete="off" class="mt-1 w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500" />
                                </div>
                                <div class="col-span-1">
                                    <label for="cvc" class="text-sm font-medium text-slate-700">CVC</label>
                                    <input id="cvc" v-model="form.cvc" maxlength="4" autocomplete="off" class="mt-1 w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500" />
                                </div>
                                <div class="col-span-1">
                                    <label for="cuotas" class="text-sm font-medium text-slate-700">Cuotas</label>
                                    <select id="cuotas" class="mt-1 w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500"><option>1</option><option>2</option><option>3</option></select>
                                </div>
                            </div>
                            <div>
                                <label for="titular" class="text-sm font-medium text-slate-700">Nombre del titular</label>
                                <input id="titular" v-model="form.titular" autocomplete="off" class="mt-1 w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500" />
                            </div>
                        </template>

                        <div v-else-if="form.metodo === 'NEQUI'">
                            <label for="celular" class="text-sm font-medium text-slate-700">Celular de tu cuenta Nequi</label>
                            <input id="celular" v-model="form.dato" inputmode="numeric" placeholder="399 111 1111" autocomplete="off"
                                class="mt-1 w-full rounded-lg border-slate-300 font-mono tracking-wider focus:border-indigo-500 focus:ring-indigo-500" />
                            <p class="mt-1 text-xs text-slate-500">En una pasarela real llegaría una notificación al celular para aceptar el pago.</p>
                        </div>

                        <div v-else>
                            <label for="banco" class="text-sm font-medium text-slate-700">Banco</label>
                            <select id="banco" v-model="form.banco" class="mt-1 w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                                <option v-for="b in bancos" :key="b">{{ b }}</option>
                            </select>
                            <p class="mt-1 text-xs text-slate-500">En una pasarela real se abriría la página del banco para autorizar el débito.</p>
                        </div>

                        <p v-if="form.errors.dato" class="text-sm text-red-600">{{ form.errors.dato }}</p>

                        <div v-if="datosPrueba[form.metodo]" class="rounded-lg border border-dashed border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                            <p class="font-semibold">Datos de prueba (clic para usarlos):</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <button
                                    v-for="d in datosPrueba[form.metodo]"
                                    :key="d.valor"
                                    type="button"
                                    @click="form.dato = d.valor; form.clearErrors()"
                                    class="rounded-md bg-white px-2 py-1 font-mono ring-1 ring-amber-300 hover:bg-amber-100"
                                >
                                    {{ d.valor }} → {{ d.resultado }}
                                </button>
                            </div>
                        </div>

                        <button type="submit" :disabled="procesando || form.processing"
                            class="w-full rounded-lg bg-indigo-600 py-3 font-semibold text-white hover:bg-indigo-700 disabled:opacity-60">
                            Pagar {{ moneda(pago.monto) }}
                        </button>
                        <Link :href="route('mis-inscripciones')" class="block text-center text-sm text-slate-500 hover:text-slate-700">Cancelar y volver</Link>
                    </form>

                    <!-- Procesando -->
                    <div v-if="procesando || form.processing" class="absolute inset-0 flex flex-col items-center justify-center rounded-2xl bg-white/90">
                        <div class="h-10 w-10 animate-spin rounded-full border-4 border-indigo-200 border-t-indigo-600"></div>
                        <p class="mt-3 font-medium text-slate-700">Procesando el pago…</p>
                        <p class="text-xs text-slate-500">Validando la firma y confirmando la inscripción</p>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>
